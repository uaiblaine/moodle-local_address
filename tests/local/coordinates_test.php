<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_address\local;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests of the coordinates that come from outside.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(coordinates::class)]
final class coordinates_test extends \basic_testcase {
    /**
     * What is read as a point and what is not.
     *
     * @param mixed $latitude The latitude.
     * @param mixed $longitude The longitude.
     * @param float[]|null $expected The point.
     * @return void
     */
    #[DataProvider('values')]
    public function test_reading($latitude, $longitude, ?array $expected): void {
        $this->assertSame($expected, coordinates::read($latitude, $longitude));
    }

    /**
     * Values and points.
     *
     * @return array[] Name => latitude, longitude, point.
     */
    public static function values(): array {
        return [
            'text' => ['-23.5613649', '-46.6561357', [-23.561, -46.656]],
            'numbers' => [-23.5613649, -46, [-23.561, -46.0]],
            'spaces and a sign' => [' +10.5 ', '20.', [10.5, 20.0]],
            'the limits' => ['-90', '180.000', [-90.0, 180.0]],
            'on the equator' => ['0', '-78.467', [0.0, -78.467]],
            'close to zero' => ['-0.0001', '10', [0.0, 10.0]],
            'nowhere' => ['0', '0', null],
            'nowhere, once rounded' => ['0.0001', '-0.0002', null],
            'above 90' => ['90.001', '10', null],
            'below -180' => ['10', '-180.001', null],
            'NAN as text' => ['NAN', '10', null],
            'NAN' => [NAN, 10.0, null],
            'infinity' => [10.0, INF, null],
            'an exponent' => ['1e1', '10', null],
            'too large to hold' => ['1e400', '10', null],
            'hexadecimal' => ['0x1A', '10', null],
            'a decimal comma' => ['10,5', '10', null],
            'text after it' => ["10.5\n<b>", '10', null],
            'empty' => ['', '10', null],
            'null' => [null, 10.0, null],
            'a list' => [['10'], '10', null],
            'a boolean' => [true, '10', null],
        ];
    }
}
