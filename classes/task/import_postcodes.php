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

use local_address\local\postcodes;

/**
 * Imports a postcode file an administrator uploaded.
 *
 * The file waits in the plugin's own file area, which nothing serves, and is
 * deleted when the task ends.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_postcodes extends \core\task\adhoc_task {
    /** @var string The file area. */
    public const FILEAREA = 'import';

    /** @var int Days after which a file that is still there has no task left: core gives up on one sooner. */
    private const KEPT_DAYS = 35;

    /**
     * Queue the import of a file that is already in the file area.
     *
     * @param int $itemid The item of the file area that holds the file.
     * @param string $format One of the formats.
     * @param string $country Two-letter code.
     * @param string $source What to call the data.
     * @param int $userid Who asked.
     * @return void
     */
    public static function queue(int $itemid, string $format, string $country, string $source, int $userid): void {
        $task = new self();
        $task->set_userid($userid);
        $task->set_custom_data((object) [
            'itemid' => $itemid,
            'format' => $format,
            'country' => $country,
            'source' => $source,
        ]);
        \core\task\manager::queue_adhoc_task($task);
    }

    /**
     * The name of the task.
     *
     * @return string The name.
     */
    public function get_name(): string {
        return get_string('taskimportpostcodes', 'local_address');
    }

    /**
     * Run the task.
     *
     * A file with no good line ends the task: running it again would read the
     * same. What throws is a lock, the database, the disk or a file that breaks
     * off: the task fails, the file stays and core tries again.
     *
     * @return void
     * @throws \core\exception\moodle_exception When the import fails.
     */
    public function execute(): void {
        $data = $this->get_custom_data();
        $context = \core\context\system::instance();
        $itemid = (int) $data->itemid;
        $files = get_file_storage()->get_area_files($context->id, 'local_address', self::FILEAREA, $itemid, 'id', false);
        $file = reset($files);
        if (!$file) {
            mtrace('local_address: the file is no longer there.');
            return;
        }
        if (has_capability('moodle/site:config', $context, $this->get_userid())) {
            $stream = $file->get_content_file_handle();
            try {
                $result = postcodes::import($stream, (string) $data->format, (string) $data->country, (string) $data->source);
                if ($result->imported) {
                    rewind($stream);
                    $hash = hash_init('sha256');
                    hash_update_stream($hash, $stream);
                    postcodes::note_file((string) $data->country, (string) $data->source, hash_final($hash));
                }
            } finally {
                fclose($stream);
            }
            mtrace("local_address: {$result->imported} postcodes of {$data->country} imported, "
                . "{$result->skipped} lines left out, {$result->removed} old postcodes removed.");
            if (!$result->imported) {
                mtrace('local_address: no line could be read, so nothing changed. Check the format and the country.');
            }
        } else {
            mtrace('local_address: whoever asked for the import may no longer do so.');
        }
        get_file_storage()->delete_area_files($context->id, 'local_address', self::FILEAREA, $itemid);
    }

    /**
     * Delete the files whose task is gone, with the account of who asked or after its last failure.
     *
     * @return void
     */
    public static function delete_old_files(): void {
        $files = get_file_storage()->get_area_files(
            \core\context\system::instance()->id,
            'local_address',
            self::FILEAREA,
            false,
            'id',
            false
        );
        $limit = \core\di::get(\core\clock::class)->time() - self::KEPT_DAYS * DAYSECS;
        foreach ($files as $file) {
            if ($file->get_timecreated() < $limit) {
                $file->delete();
            }
        }
    }
}
