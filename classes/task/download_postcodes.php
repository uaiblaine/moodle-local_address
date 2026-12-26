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

use local_address\local\download_exception;
use local_address\local\postcodes;
use local_address\local\ready_table;
use local_address\local\table_download;

/**
 * Downloads a ready postcode table and imports it.
 *
 * An attempt that fails throws, and core tries again a minute later, then two,
 * then four, up to a day and a dozen times. The table the site has answers
 * until the new one is in. The reason of the last failure is kept for the page.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class download_postcodes extends \core\task\adhoc_task {
    /**
     * Queue the download of the table of a country, unless it is queued already.
     *
     * @param ready_table $table The table.
     * @param int $userid Who asked; 0 for the site itself, that keeps a table somebody asked for up to date.
     * @return void
     */
    public static function queue(ready_table $table, int $userid): void {
        if (self::get_waiting($table->country)) {
            return;
        }
        $table->record_problem('');
        $task = new self();
        $task->set_userid($userid);
        $task->set_custom_data((object) ['country' => $table->country]);
        \core\task\manager::queue_adhoc_task($task);
    }

    /**
     * The task that will download the table of a country.
     *
     * @param string $country Two-letter code.
     * @return self|null The task; null for none, or for one that core will not run again.
     */
    public static function get_waiting(string $country): ?self {
        foreach (\core\task\manager::get_adhoc_tasks(self::class) as $task) {
            if (($task->get_custom_data()->country ?? '') === $country && $task->get_attempts_available() > 0) {
                return $task;
            }
        }
        return null;
    }

    /**
     * Take back what was asked for: somebody decided otherwise by hand.
     *
     * @param string $country Two-letter code.
     * @return void
     */
    public static function cancel(string $country): void {
        while ($task = self::get_waiting($country)) {
            \core\task\manager::delete_adhoc_task($task->get_id());
        }
    }

    /**
     * The name of the task.
     *
     * @return string The name.
     */
    public function get_name(): string {
        return get_string('taskdownloadpostcodes', 'local_address');
    }

    /**
     * Run the task.
     *
     * @return void
     * @throws \core\exception\moodle_exception When the file could not be downloaded or imported: core tries again.
     */
    public function execute(): void {
        $table = ready_table::get((string) ($this->get_custom_data()->country ?? ''));
        if (!$table) {
            mtrace('local_address: there is no ready table of this country any more.');
            return;
        }
        $userid = (int) $this->get_userid();
        if ($userid && !has_capability('moodle/site:config', \core\context\system::instance(), $userid)) {
            mtrace('local_address: whoever asked for the table may no longer do so.');
            return;
        }
        $result = self::run($table, fn(string $line) => mtrace("local_address: $line"));
        mtrace("local_address: {$result->imported} postcodes of {$table->country} imported, "
            . "{$result->skipped} lines left out, {$result->removed} old postcodes removed.");
    }

    /**
     * Download a table and import it now.
     *
     * @param ready_table $table The table.
     * @param callable $log Told what happens, a line at a time.
     * @return \stdClass What {@see postcodes::import()} returns.
     * @throws \core\exception\moodle_exception When it could not be downloaded or imported.
     */
    public static function run(ready_table $table, callable $log): \stdClass {
        try {
            $path = \core\di::get(table_download::class)->fetch($table, $log);
        } catch (download_exception $exception) {
            $table->record_problem($exception->reason);
            throw $exception;
        }
        $stream = fopen($path, 'rb');
        try {
            $result = postcodes::import($stream, postcodes::FORMAT_TABLE, $table->country, $table->source);
        } catch (\Throwable $exception) {
            $table->record_problem(ready_table::NOT_IMPORTED);
            throw $exception;
        } finally {
            fclose($stream);
            unlink($path);
        }
        $table->record_import();
        return $result;
    }
}
