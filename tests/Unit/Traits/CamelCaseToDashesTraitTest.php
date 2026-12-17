<?php
/**
 * A collection of reusable traits classes for Nextcloud apps.
 *
 * @author Claus-Justus Heine <himself@claus-justus-heine.de>
 * @copyright 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * @license AGPL-3.0-or-later
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as
 * published by the Free Software Foundation, either version 3 of the
 * License, or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <http://www.gnu.org/licenses/>.
 */

namespace OCA\RotDrop\Toolkit\Tests\Unit\Traits;

use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\TestCase;

use OCA\RotDrop\Toolkit\Traits\CamelCaseToDashesTrait;

#[Attributes\CoversTrait(CamelCaseToDashesTrait::class)]
class CamelCaseToDashesTraitTest extends TestCase
{
  public function testDashesToCamelCaseWithUnicodeCharacters(): void
  {
    $converter = new class {
      use CamelCaseToDashesTrait;

      public function convertDashesToCamelCase(
        string $string,
        bool $capitalizeFirstCharacter = false,
        string $dashes = '_-',
      ): string {
        return $this->dashesToCamelCase($string, $capitalizeFirstCharacter, $dashes);
      }

      public function convertCamelCaseToDashes(string $string, string $separator = '-'): string
      {
        return $this->camelCaseToDashes($string, $separator);
      }
    };

    $this->assertSame('überUns', $converter->convertDashesToCamelCase('über uns', false, ' '));
    $this->assertSame('ÜberUns', $converter->convertDashesToCamelCase('über uns', true, ' '));
    $this->assertSame('ÉlanVital', $converter->convertDashesToCamelCase('élan vital', true, ' '));
    $this->assertSame('überUns', $converter->convertDashesToCamelCase('über–uns', false, '–'));
    $this->assertSame('ßetaTest', $converter->convertDashesToCamelCase('ßeta-test', false));
    $this->assertSame('ßetaTest', $converter->convertDashesToCamelCase('ßetaTest', false, ''));
    $this->assertSame('SSetaTest', $converter->convertDashesToCamelCase('ßeta-test', true));
  }

  public function testCamelCaseToDashesWithUnicodeCharacters(): void
  {
    $converter = new class {
      use CamelCaseToDashesTrait;

      public function convertCamelCaseToDashes(string $string, string $separator = '-'): string
      {
        return $this->camelCaseToDashes($string, $separator);
      }
    };

    $this->assertSame('über_uns', $converter->convertCamelCaseToDashes('ÜberUns', '_'));
    $this->assertSame('élan_vital', $converter->convertCamelCaseToDashes('ÉlanVital', '_'));
  }

  public function testEmptyStrings(): void
  {
    $converter = new class {
      use CamelCaseToDashesTrait;

      public function convertDashesToCamelCase(string $string): string
      {
        return $this->dashesToCamelCase($string);
      }

      public function convertCamelCaseToDashes(string $string): string
      {
        return $this->camelCaseToDashes($string);
      }
    };

    $this->assertSame('', $converter->convertDashesToCamelCase(''));
    $this->assertSame('', $converter->convertCamelCaseToDashes(''));
  }
}
