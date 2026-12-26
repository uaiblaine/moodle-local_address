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

use local_address\location;

/**
 * Coordinates that come from outside: a form, a file, another server.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class coordinates {
    /** @var float Mean radius of the Earth, in metres. */
    private const RADIUS = 6371008.8;

    /**
     * A point from two values of any origin.
     *
     * Zero and zero is what a program writes when it has no answer, and there
     * is no address there: it is refused like any other value that is no place.
     *
     * @param mixed $latitude Degrees, as a number or as text with a decimal point.
     * @param mixed $longitude Degrees, likewise.
     * @return float[]|null Latitude and longitude with the decimals the library keeps, or null.
     */
    public static function read($latitude, $longitude): ?array {
        $point = [self::read_degrees($latitude, 90), self::read_degrees($longitude, 180)];
        return in_array(null, $point, true) || $point === [0.0, 0.0] ? null : $point;
    }

    /**
     * One coordinate.
     *
     * The shape of the text is checked before it is converted: PHP reads
     * '1e400' as infinity and stops at the first letter of anything else.
     *
     * @param mixed $value The value.
     * @param int $limit Largest absolute value, in degrees.
     * @return float|null Degrees, or null.
     */
    private static function read_degrees($value, int $limit): ?float {
        if (is_string($value) && preg_match('/^\s*[+-]?\d{1,3}(\.\d{0,30})?\s*$/D', $value)) {
            $value = (float) $value;
        }
        if (!is_int($value) && !is_float($value) || !is_finite($value) || abs($value) > $limit) {
            return null;
        }
        // Adding zero turns a negative zero into the only one there should be.
        return round((float) $value, location::DECIMALS) + 0.0;
    }

    /**
     * The straight line between two points, over the surface.
     *
     * @param float $latitude Degrees of the first.
     * @param float $longitude Degrees of the first.
     * @param float $otherlatitude Degrees of the second.
     * @param float $otherlongitude Degrees of the second.
     * @return int Whole metres.
     */
    public static function distance(float $latitude, float $longitude, float $otherlatitude, float $otherlongitude): int {
        $half = sin(deg2rad($otherlatitude - $latitude) / 2) ** 2
            + cos(deg2rad($latitude)) * cos(deg2rad($otherlatitude)) * sin(deg2rad($otherlongitude - $longitude) / 2) ** 2;
        // Rounding may push opposite points past 1, which has no arcsine.
        return (int) round(2 * self::RADIUS * asin(sqrt(min(1.0, $half))));
    }
}
