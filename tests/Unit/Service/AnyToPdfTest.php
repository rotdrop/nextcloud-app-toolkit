<?php
/**
 * @license AGPL-3.0-or-later
 */

namespace OCA\RotDrop\Toolkit\Tests\Unit\Service;

use ReflectionMethod;
use RuntimeException;
use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use OCP\Files\IMimeTypeDetector;
use OCP\IL10N;
use OCP\ITempManager;
use OCA\RotDrop\Toolkit\Exceptions\EnduserNotificationException;
use OCA\RotDrop\Toolkit\Service\AnyToPdf;
use OCA\RotDrop\Toolkit\Service\ExecutableFinder;

/**
 * The tests use small shell scripts as stand-ins for the real converters, so
 * the real Symfony process handling is exercised.
 */
#[Attributes\CoversClass(AnyToPdf::class)]
#[Attributes\AllowMockObjectsWithoutExpectations]
#[Attributes\RequiresOperatingSystemFamily('Linux')]
class AnyToPdfTest extends TestCase
{
  private string $binDir;
  private ?string $savedLcAll;
  /** @var string[] */
  private array $tempFiles = [];
  private IMimeTypeDetector&MockObject $mimeTypeDetector;
  private ITempManager&MockObject $tempManager;
  private ExecutableFinder&MockObject $executableFinder;

  protected function setUp():void
  {
    $this->binDir = sys_get_temp_dir() . '/anytopdf-test-' . bin2hex(random_bytes(6));
    mkdir($this->binDir);
    $saved = getenv('LC_ALL');
    $this->savedLcAll = $saved === false ? null : $saved;

    $this->mimeTypeDetector = $this->createMock(IMimeTypeDetector::class);
    $this->tempManager = $this->createMock(ITempManager::class);
    $this->executableFinder = $this->createMock(ExecutableFinder::class);
    $this->executableFinder->method('find')->willReturnCallback(function(string $program):string {
      $path = $this->binDir . '/' . $program;
      if (!is_executable($path)) {
        throw new RuntimeException('Not found: ' . $program);
      }
      return $path;
    });
  }

  protected function tearDown():void
  {
    putenv($this->savedLcAll === null ? 'LC_ALL' : 'LC_ALL=' . $this->savedLcAll);
    foreach (array_merge(glob($this->binDir . '/*') ?: [], $this->tempFiles) as $file) {
      if (file_exists($file)) {
        unlink($file);
      }
    }
    rmdir($this->binDir);
  }

  /**
   * @param string $name Executable name.
   * @param string $body Shell script body.
   *
   * @return void
   */
  private function installStub(string $name, string $body):void
  {
    $path = $this->binDir . '/' . $name;
    file_put_contents($path, "#!/bin/sh\n" . $body . "\n");
    chmod($path, 0755);
  }

  private function installFailing(string $name):void
  {
    $this->installStub($name, "echo boom >&2\nexit 1");
  }

  private function installEcho(string $name):void
  {
    $this->installStub($name, 'cat');
  }

  /**
   * Install a stub which logs every call and fails the first $failures calls.
   *
   * @param string $name Executable name.
   * @param int $failures Number of calls to fail before succeeding.
   *
   * @return string The path of the call log.
   */
  private function installFlaky(string $name, int $failures):string
  {
    $log = $this->binDir . '/' . $name . '.calls';
    $this->installStub($name, <<<SH
echo x >> '$log'
if [ "\$(wc -l < '$log')" -le $failures ]; then
  echo boom >&2
  exit 1
fi
cat
SH);
    return $log;
  }

  private function attempts(string $log):int
  {
    return file_exists($log) ? count(file($log)) : 0;
  }

  private function makeService(?float $timeout = null):AnyToPdf
  {
    $l10n = $this->createStub(IL10N::class);
    $service = new class(
      $this->mimeTypeDetector,
      $this->tempManager,
      $this->executableFinder,
      $this->createStub(LoggerInterface::class),
      $l10n,
    ) extends AnyToPdf {
      public ?float $timeout = null;

      protected function createProcess(array $command):Process
      {
        $process = parent::createProcess($command);
        if ($this->timeout !== null) {
          $process->setTimeout($this->timeout);
        }
        return $process;
      }
    };
    $service->timeout = $timeout;
    return $service;
  }

  private function callProtected(AnyToPdf $service, string $method, string $data):string
  {
    return (new ReflectionMethod($service, $method))->invoke($service, $data);
  }

  public function testConstructionFailsWithoutAnyFallbackConverter():void
  {
    $this->expectException(EnduserNotificationException::class);
    $this->makeService();
  }

  public function testSuccessfulConverterOutputIsReturned():void
  {
    $this->installEcho('unoconvert');
    $this->installEcho('ps2pdf');
    $this->assertSame('%!PS data', $this->makeService()->convertData('%!PS data', 'application/postscript'));
  }

  public function testMimeTypeIsDetectedWhenMissingOrGeneric():void
  {
    $this->installEcho('unoconvert');
    $this->mimeTypeDetector->expects($this->once())
      ->method('detectString')
      ->with('data')
      ->willReturn('application/pdf');
    $this->assertSame('data', $this->makeService()->convertData('data', 'application/octet-stream'));
  }

  public function testFailingConverterIsReportedAsException():void
  {
    $this->installEcho('unoconvert');
    $this->installFailing('ps2pdf');
    $this->expectException(RuntimeException::class);
    $this->makeService()->convertData('data', 'application/postscript');
  }

  public function testChainFallsThroughToNextAlternative():void
  {
    $this->installEcho('unoconvert');
    $this->installFailing('wkhtmltopdf');
    $this->installStub('weasyprint', 'cat; echo weasy');
    $this->assertSame("<html>\nweasy\n", $this->makeService()->convertData("<html>\n", 'text/html'));
  }

  public function testFailingUniversalConverterIsFatalWithoutBuiltins():void
  {
    $this->installEcho('unoconvert');
    $this->installFailing('universal');
    $service = $this->makeService()->setUniversalConverter('universal')->disableBuiltinConverters();
    try {
      $service->convertData('data', 'application/pdf');
      $this->fail('Expected an exception.');
    } catch (RuntimeException $e) {
      $this->assertInstanceOf(ProcessFailedException::class, $e->getPrevious());
    }
  }

  public function testFailingUniversalConverterIsIgnoredWithBuiltins():void
  {
    $this->installEcho('unoconvert');
    $this->installFailing('universal');
    $service = $this->makeService()->setUniversalConverter('universal');
    $this->assertSame('data', $service->convertData('data', 'application/pdf'));
  }

  public function testUnoconvertSucceedsAfterRetries():void
  {
    $log = $this->installFlaky('unoconvert', 2);
    $this->assertSame('data', $this->callProtected($this->makeService(), 'unoconvertConvert', 'data'));
    $this->assertSame(3, $this->attempts($log));
  }

  public function testUnoconvertRethrowsAfterRetriesAreExhausted():void
  {
    $log = $this->installFlaky('unoconvert', 100);
    try {
      $this->callProtected($this->makeService(), 'unoconvertConvert', 'data');
      $this->fail('Expected an exception.');
    } catch (ProcessFailedException $e) {
      $this->assertSame(4, $this->attempts($log));
    }
  }

  public function testUnoconvRethrowsAfterRetriesAreExhausted():void
  {
    $this->installEcho('unoconvert');
    $log = $this->installFlaky('unoconv', 100);
    $this->expectException(ProcessFailedException::class);
    try {
      $this->callProtected($this->makeService(), 'unoconvConvert', 'data');
    } finally {
      $this->assertSame(4, $this->attempts($log));
    }
  }

  public function testTimeoutIsRethrownWithoutRetry():void
  {
    $this->installEcho('unoconvert');
    $this->installStub('unoconv', "echo x >> '" . $this->binDir . "/unoconv.calls'\nexec sleep 5");
    $this->expectException(ProcessTimedOutException::class);
    try {
      $this->callProtected($this->makeService(0.2), 'unoconvConvert', 'data');
    } finally {
      $this->assertSame(1, $this->attempts($this->binDir . '/unoconv.calls'));
    }
  }

  public function testTiffTempFilesAreRemovedOnFailure():void
  {
    $this->installEcho('unoconvert');
    $this->installFailing('tiff2pdf');
    $input = tempnam(sys_get_temp_dir(), 'anytopdf');
    $output = tempnam(sys_get_temp_dir(), 'anytopdf');
    $this->tempFiles = [ $input, $output ];
    $this->tempManager->method('getTemporaryFile')->willReturnOnConsecutiveCalls($input, $output);

    try {
      $this->callProtected($this->makeService(), 'tiff2pdfConvert', 'data');
      $this->fail('Expected an exception.');
    } catch (ProcessFailedException $e) {
      $this->assertFileDoesNotExist($input);
      $this->assertFileDoesNotExist($output);
    }
  }

  public function testImg2pdfVersionProbeFailureIsReported():void
  {
    $this->installEcho('unoconvert');
    $this->installFailing('img2pdf');
    $this->expectException(RuntimeException::class);
    $this->callProtected($this->makeService(), 'img2pdfConvert', 'data');
  }
}
