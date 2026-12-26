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
 * The site's database as a second process sees it for one moment too early.
 *
 * The first reads of the named table find nothing, whatever is in it; every
 * other call goes through.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class late_db {
    /**
     * Constructor.
     *
     * @param \moodle_database $db The real database.
     * @param string $table The table that is read too early.
     * @param int $early How many reads are too early.
     */
    public function __construct(
        /** @var \moodle_database The real database. */
        private readonly \moodle_database $db,
        /** @var string The table that is read too early. */
        private readonly string $table,
        /** @var int How many reads are still too early. */
        public int $early = 1
    ) {
    }

    /**
     * Pass a call on.
     *
     * @param string $name The method.
     * @param array $arguments Its arguments.
     * @return mixed What the database answers.
     */
    public function __call(string $name, array $arguments) {
        $reads = ['get_record', 'get_field', 'record_exists'];
        if ($this->early > 0 && in_array($name, $reads, true) && $arguments[0] === $this->table) {
            $this->early--;
            return false;
        }
        return $this->db->$name(...$arguments);
    }
}
