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

namespace local_address\event;

/**
 * A postcode table was imported.
 *
 * Its 'other' holds the country, the source, the format, and the postcodes
 * imported, the lines skipped and the old postcodes removed.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class postcodes_imported extends \core\event\base {
    /**
     * Initialise the event.
     *
     * @return void
     */
    protected function init(): void {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    /**
     * The name of the event.
     *
     * @return string The name.
     */
    public static function get_name(): string {
        return get_string('eventpostcodesimported', 'local_address');
    }

    /**
     * What happened, for the log.
     *
     * @return string The description.
     */
    public function get_description(): string {
        return "The user with id '{$this->userid}' imported '{$this->other['imported']}' postcodes of the country "
            . "'{$this->other['country']}' from the source '" . s($this->other['source']) . "'.";
    }

    /**
     * Where the tables are managed.
     *
     * @return \core\url The page.
     */
    public function get_url(): \core\url {
        return new \core\url('/local/address/postcodes.php');
    }

    /**
     * Check what the event was given.
     *
     * @return void
     * @throws \coding_exception When something is missing.
     */
    protected function validate_data(): void {
        parent::validate_data();
        if (!isset($this->other['country'], $this->other['source'], $this->other['imported'])) {
            throw new \coding_exception('The country, source and imported values must be set in other.');
        }
    }
}
