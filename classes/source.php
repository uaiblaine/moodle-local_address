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

/**
 * What a field plugin tells the library about the addresses it stores.
 *
 * A plugin that stores addresses has a class \<component>\address_source that
 * implements this. It answers any caller: who may read an address is decided
 * by whoever asks for it, before asking.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface source {
    /**
     * The stored lines of some instances of a field.
     *
     * @param int $fieldid The field.
     * @param int[] $instanceids Users of a profile field, instances of a custom field.
     * @return string[] The line by instance id; an instance with nothing stored is left out.
     */
    public static function get_lines(int $fieldid, array $instanceids): array;

    /**
     * The country an address of the field is in when its text does not say.
     *
     * @param int $fieldid The field.
     * @return string Two-letter code, '' for none.
     */
    public static function get_country(int $fieldid): string;
}
