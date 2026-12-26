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

use local_address\api;
use local_address\local\provider\google;
use local_address\local\settings;
use local_address\local\store;
use local_address\local\usage;

/**
 * Asks Google again where some addresses are, by their place IDs.
 *
 * Which of them ran out is asked when the task runs, so one that was queued
 * twice, or that starts again after a failure, pays for nothing twice. A
 * place that several addresses share is asked about once in a run.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class refresh_locations extends \core\task\adhoc_task {
    /** @var int Addresses in one task. */
    public const SIZE = 1000;

    /** @var int Requests in a row without an answer after which the service is taken to be down. */
    private const FAILURES = 3;

    /** @var int Places in a row that Google says are gone, with none found, after which the answer is not believed. */
    private const LOSSES = 10;

    /**
     * Queue the renewal of some locations.
     *
     * @param string $component The plugin that stores the addresses.
     * @param int $fieldid The field.
     * @param int[] $instanceids At most SIZE of them.
     * @return void
     */
    public static function queue(string $component, int $fieldid, array $instanceids): void {
        $task = new self();
        $task->set_custom_data((object) [
            'component' => $component,
            'fieldid' => $fieldid,
            'instanceids' => array_values($instanceids),
        ]);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    /**
     * The name of the task.
     *
     * @return string The name.
     */
    public function get_name(): string {
        return get_string('taskrefreshlocations', 'local_address');
    }

    /**
     * Run the task.
     *
     * @return void
     * @throws \core\exception\moodle_exception When the service did not answer for every address: core runs the task again later.
     */
    public function execute(): void {
        $data = $this->get_custom_data();
        $component = (string) $data->component;
        $fieldid = (int) $data->fieldid;
        if (!api::can_refresh()) {
            mtrace('local_address: Google is switched off, has no server key, or this month\'s budget is spent.');
            return;
        }
        $lock = \core\lock\lock_config::get_lock_factory('local_address')->get_lock("refresh_{$component}_{$fieldid}", 10);
        if (!$lock) {
            throw new \core\exception\moodle_exception('locktimeout');
        }
        try {
            $unanswered = $this->refresh(store::get_expired($component, $fieldid, (array) $data->instanceids));
        } finally {
            $lock->release();
        }
        if ($unanswered) {
            throw new \core\exception\moodle_exception('errorrefreshunfinished', 'local_address');
        }
    }

    /**
     * Ask for each place, while it is any use, and write the answer to every row that has it.
     *
     * @param \stdClass[] $rows The expired rows.
     * @return bool Whether some were left without an answer.
     */
    private function refresh(array $rows): bool {
        $google = \core\di::get(google::class);
        $limit = settings::get_refresh_limit();
        $counts = [google::LOCATED => 0, google::GONE => 0, google::RETRY => 0];
        $failures = 0;
        $renewed = 0;
        $places = [];
        foreach ($rows as $row) {
            // The prefix keeps an ID of digits a text: PHP makes a number of it as a key.
            $places["id:$row->placeid"][] = $row;
        }
        foreach ($places as $sharing) {
            if (!usage::claim(store::GOOGLE, $limit)) {
                mtrace('local_address: this month\'s budget is spent.');
                break;
            }
            $answer = $google->locate(reset($sharing)->placeid);
            if ($answer->result === google::REFUSED) {
                mtrace('local_address: Google refused the server key. Check it in the settings of the address library.');
                break;
            }
            $counts[$answer->result]++;
            if ($answer->result === google::RETRY) {
                if (++$failures >= self::FAILURES) {
                    mtrace('local_address: Google does not answer.');
                    break;
                }
                continue;
            }
            $failures = 0;
            if ($answer->result === google::LOCATED) {
                foreach ($sharing as $row) {
                    store::renew($row, $answer->latitude, $answer->longitude, $answer->accuracy, $answer->placeid);
                }
                $renewed += count($sharing);
                continue;
            }
            foreach ($sharing as $row) {
                store::drop_place($row);
            }
            if ($counts[google::GONE] >= self::LOSSES && !$counts[google::LOCATED]) {
                mtrace('local_address: no place was found and too many are gone. The run stops before it forgets the rest.');
                break;
            }
        }
        mtrace("local_address: $renewed locations renewed from {$counts[google::LOCATED]} places, "
            . "{$counts[google::GONE]} places gone, {$counts[google::RETRY]} without an answer.");
        return $counts[google::RETRY] > 0;
    }
}
