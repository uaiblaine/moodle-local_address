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

namespace local_address\output;

use local_address\local\postcodes;
use local_address\task\import_postcodes;

/**
 * The postcode tables of the site, and what waits to be imported.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class postcodes_page implements \core\output\renderable, \core\output\templatable {
    /**
     * The data of the template.
     *
     * @param \core\output\renderer_base $output The renderer.
     * @return array The context of local_address/postcodes_page.
     */
    public function export_for_template(\core\output\renderer_base $output): array {
        $countries = get_string_manager()->get_list_of_countries(true);
        $tables = [];
        foreach (postcodes::get_summary() as $table) {
            $country = $countries[$table->country] ?? $table->country;
            $url = new \core\url('/local/address/postcodes.php', [
                'delete' => 1,
                'country' => $table->country,
                'source' => $table->source,
            ]);
            $tables[] = [
                'country' => $country,
                'source' => $table->source,
                'total' => number_format($table->total, 0, '', get_string('thousandssep', 'langconfig')),
                'timeimported' => userdate($table->timeimported, get_string('strftimedatetimeshort', 'langconfig')),
                'deleteurl' => $url->out(false),
                'deletelabel' => get_string('deletepostcodeslabel', 'local_address', [
                    'country' => $country,
                    'source' => $table->source,
                ]),
            ];
        }
        $waiting = count(\core\task\manager::get_adhoc_tasks(import_postcodes::class));
        return [
            'tables' => $tables,
            'hastables' => (bool) $tables,
            'waiting' => $waiting ? get_string('importswaiting', 'local_address', $waiting) : '',
        ];
    }
}
