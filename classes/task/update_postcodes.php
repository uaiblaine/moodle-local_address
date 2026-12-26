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

namespace local_address\task;

use local_address\local\ready_table;

/**
 * Keeps the ready postcode tables a site downloaded up to date.
 *
 * A new version of a table comes with a new version of the plugin, which knows
 * its size and signature. So this asks nobody anything: it only queues the
 * download of a table the site has in an earlier version. A table nobody asked
 * for, or that was deleted or replaced by hand, is left alone.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class update_postcodes extends \core\task\scheduled_task {
    /**
     * The name of the task.
     *
     * @return string The name.
     */
    public function get_name(): string {
        return get_string('taskupdatepostcodes', 'local_address');
    }

    /**
     * Run the task.
     *
     * @return void
     */
    public function execute(): void {
        foreach (ready_table::get_all() as $table) {
            if ($table->is_outdated()) {
                download_postcodes::queue($table, 0);
                mtrace("local_address: a new version of the table of {$table->country} will be downloaded.");
            }
        }
    }
}
