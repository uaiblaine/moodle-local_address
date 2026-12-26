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

namespace local_address;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests of a location, and of the coarser one that is given to whoever may not read the address.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(location::class)]
final class location_test extends \basic_testcase {
    /**
     * Only one status measures.
     *
     * @return void
     */
    public function test_which_status_is_located(): void {
        $this->assertTrue((new location(location::LOCATED, 1.0, 1.0))->is_located());
        foreach ([location::NO_ADDRESS, location::NOT_LOCATED, location::CITY, location::EXPIRED] as $status) {
            $this->assertFalse((new location($status, 1.0, 1.0))->is_located(), $status);
        }
    }

    /**
     * Two homes in one cell become the same point, and nothing measured from it tells them apart.
     *
     * @return void
     */
    public function test_homes_of_a_cell_become_one_point(): void {
        $snap = fn(float $latitude, float $longitude): array => [
            (new location(location::LOCATED, $latitude, $longitude))->snap()->latitude,
            (new location(location::LOCATED, $latitude, $longitude))->snap()->longitude,
        ];
        $seen = [];
        $points = 0;
        // Every point the library can store in about five kilometres of São Paulo.
        for ($latitude = -23580; $latitude < -23530; $latitude++) {
            for ($longitude = -46680; $longitude < -46630; $longitude++) {
                $seen[implode(' ', $snap($latitude / 1000, $longitude / 1000))] = true;
                $points++;
            }
        }
        $this->assertSame(2500, $points);
        // Five rows of cells, and at most six columns, as the cells are not aligned with the square.
        $this->assertLessThanOrEqual(30, count($seen));
        $this->assertGreaterThanOrEqual(20, count($seen));
    }

    /**
     * Snapping again gives the same point: the grid cannot be walked.
     *
     * @param float $latitude Degrees.
     * @param float $longitude Degrees.
     * @return void
     */
    #[DataProvider('places')]
    public function test_snapping_is_stable_and_bounded(float $latitude, float $longitude): void {
        $exact = new location(location::LOCATED, $latitude, $longitude, 'building', 'google', 0, 'BR', 'SP');
        $snapped = $exact->snap();
        $again = $snapped->snap();
        $this->assertSame([$snapped->latitude, $snapped->longitude], [$again->latitude, $again->longitude]);
        $this->assertLessThanOrEqual(90, abs($snapped->latitude));
        $this->assertLessThanOrEqual(180, abs($snapped->longitude));
        // Half the diagonal of a cell of 1112 metres, and what rounding to four decimals adds.
        $this->assertLessThan(800, api::distance($exact, $snapped));
        $this->assertSame(
            [$exact->status, $exact->accuracy, $exact->provider, $exact->country, $exact->state],
            [$snapped->status, $snapped->accuracy, $snapped->provider, $snapped->country, $snapped->state]
        );
    }

    /**
     * Places on both sides of everything.
     *
     * @return array[] Name => latitude, longitude.
     */
    public static function places(): array {
        return [
            'São Paulo' => [-23.561, -46.656],
            'on the edge of a cell' => [-23.56, -46.65],
            'the equator' => [0.0, 0.0],
            'Quito' => [-0.18, -78.467],
            'Tromsø' => [69.649, 18.955],
            'Auckland' => [-36.848, 174.763],
            'the date line, from the west' => [-16.8, 180.0],
            'the date line, from the east' => [-16.8, -180.0],
            'the north pole' => [90.0, 0.0],
            'the south pole' => [-90.0, 12.0],
        ];
    }

    /**
     * A location without coordinates stays as it is.
     *
     * @return void
     */
    public function test_snapping_nothing(): void {
        $location = new location(location::EXPIRED, country: 'BR');
        $this->assertSame($location, $location->snap());
    }
}
