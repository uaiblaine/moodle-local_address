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

namespace local_address\fixtures;

/**
 * A field plugin that does not exist, whose lines a test writes.
 *
 * Loading the file gives it the name the library looks for: that of a
 * component called local_addressfake.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class test_source implements \local_address\source {
    /** @var string The component it answers for. */
    public const COMPONENT = 'local_addressfake';

    /** @var string[][] The stored lines: field => instance => line. */
    public static array $lines = [];

    /** @var string The country of every field. */
    public static string $country = 'BR';

    /** @var int How many times the lines were asked for. */
    public static int $calls = 0;

    /**
     * Forget what another test stored.
     *
     * @return void
     */
    public static function reset(): void {
        self::$lines = [];
        self::$country = 'BR';
        self::$calls = 0;
    }

    /**
     * The stored lines of some instances of a field.
     *
     * @param int $fieldid The field.
     * @param int[] $instanceids The instances.
     * @return string[] The line by instance id.
     */
    public static function get_lines(int $fieldid, array $instanceids): array {
        self::$calls++;
        return array_intersect_key(self::$lines[$fieldid] ?? [], array_flip($instanceids));
    }

    /**
     * The country of an address that names none.
     *
     * @param int $fieldid The field.
     * @return string Two-letter code.
     */
    public static function get_country(int $fieldid): string {
        return self::$country;
    }
}

class_alias(test_source::class, 'local_addressfake\address_source');
