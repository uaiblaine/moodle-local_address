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
use local_address\local\ready_table;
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
            'ready' => array_map(
                fn(ready_table $table): array => self::export_ready($table, $countries[$table->country] ?? $table->country),
                array_values(ready_table::get_all())
            ),
            'actionurl' => (new \core\url('/local/address/postcodes.php'))->out(false),
            'sesskey' => sesskey(),
        ];
    }

    /**
     * A table that can be downloaded, what the site has of it and what comes next.
     *
     * @param ready_table $table The table.
     * @param string $country The name of its country.
     * @return array One entry of 'ready'.
     */
    private static function export_ready(ready_table $table, string $country): array {
        $state = $table->get_state();
        $date = fn(int $time): string => userdate($time, get_string('strftimedatetimeshort', 'langconfig'));
        $a = [
            'reason' => $state->problem === '' ? '' : ready_table::get_problem_text($state->problem),
            'time' => $date($state->time),
            'next' => $date($state->next),
        ];
        [$message, $type] = match (true) {
            $state->status === ready_table::WAITING && $state->problem !== ''
                => [get_string('readyretry', 'local_address', $a), 'warning'],
            $state->status === ready_table::WAITING => [get_string('readywaiting', 'local_address'), 'info'],
            $state->status === ready_table::FAILED => [get_string('readyfailed', 'local_address', $a), 'danger'],
            $state->status === ready_table::CURRENT => [get_string('readycurrent', 'local_address'), 'success'],
            $state->status === ready_table::OLD && $state->problem !== ''
                => [get_string('readyoldfailed', 'local_address', $a), 'warning'],
            $state->status === ready_table::OLD => [get_string('readyold', 'local_address'), 'info'],
            default => ['', ''],
        };
        $first = $state->status === ready_table::NONE || $state->status === ready_table::FAILED;
        $names = ['country' => $country, 'source' => $table->source];
        return [
            'code' => $table->country,
            'country' => $country,
            'source' => $table->source,
            'about' => get_string('readytablesize', 'local_address', [
                'postcodes' => number_format($table->postcodes, 0, '', get_string('thousandssep', 'langconfig')),
                'size' => display_size($table->bytes),
            ]),
            'description' => $table->get_description(),
            'message' => $message,
            'type' => $type,
            'canask' => $state->status !== ready_table::WAITING,
            'first' => $first,
            'asklabel' => $first
                ? get_string('downloadtablelabel', 'local_address', $names)
                : get_string('downloadtableagainlabel', 'local_address', $names),
            'link' => $table->get_link(),
            'steps' => get_string('manualimport', 'local_address', $names + [
                'format' => get_string('importformattable', 'local_address'),
            ]),
        ];
    }
}
