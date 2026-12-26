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

use local_address\fixtures\fake_lock_factory;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests of the import in the background, and of what happens to its file.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(import_postcodes::class)]
final class import_postcodes_test extends \advanced_testcase {
    /**
     * Put a file in the file area.
     *
     * @param int $itemid The item.
     * @param string $content The content.
     * @param int $time When it was uploaded.
     * @return void
     */
    private function upload(int $itemid, string $content, int $time = 0): void {
        get_file_storage()->create_file_from_string([
            'contextid' => \core\context\system::instance()->id,
            'component' => 'local_address',
            'filearea' => import_postcodes::FILEAREA,
            'itemid' => $itemid,
            'filepath' => '/',
            'filename' => 'br.csv',
            'timecreated' => $time ?: time(),
        ], $content);
    }

    /**
     * The items of the file area that hold a file.
     *
     * @return int[] The items.
     */
    private function waiting(): array {
        global $DB;
        return array_map('intval', $DB->get_fieldset_select(
            'files',
            'itemid',
            "component = 'local_address' AND filename <> '.' ORDER BY itemid"
        ));
    }

    /**
     * Run the tasks that are queued.
     *
     * @return string What they logged.
     */
    private function run_queue(): string {
        ob_start();
        try {
            $this->runAdhocTasks(import_postcodes::class);
        } finally {
            $log = ob_get_clean();
        }
        return $log;
    }

    /**
     * A file is imported, plain or compressed, and deleted.
     *
     * @return void
     */
    public function test_an_import(): void {
        global $DB;
        $this->resetAfterTest();
        $csv = "country,postcode,latitude,longitude,spread\nBR,01310200,-23.5,-46.6,10\nBR,bad,1,1,1\n";
        $this->upload(1, $csv);
        $this->upload(2, gzencode(str_replace('01310200', '40020000', $csv)));
        import_postcodes::queue(1, 'table', 'BR', 'A', (int) get_admin()->id);
        import_postcodes::queue(2, 'table', 'BR', 'B', (int) get_admin()->id);
        $this->assertSame([1, 2], $this->waiting());
        $log = $this->run_queue();
        $this->assertSame(2, substr_count($log, '1 postcodes of BR imported, 1 lines left out'));
        $this->assertSame(2, $DB->count_records('local_address_postcode'));
        $this->assertSame([], $this->waiting());
    }

    /**
     * A file nobody can read ends its task, with the reason in the log.
     *
     * @return void
     */
    public function test_a_file_that_is_something_else(): void {
        global $DB;
        $this->resetAfterTest();
        $this->upload(1, "\x89PNG\r\n\x1a\n" . str_repeat("\0", 9000));
        import_postcodes::queue(1, 'table', 'BR', 'A', (int) get_admin()->id);
        $this->assertStringContainsString('nothing changed', $this->run_queue());
        $this->assertSame([], $this->waiting());
        $this->assertSame(0, $DB->count_records('task_adhoc', ['component' => 'local_address']));
    }

    /**
     * A file that is cut fails the task, and stays with the table that was there. The control is the whole file.
     *
     * @return void
     */
    public function test_a_file_that_is_cut_fails_the_task(): void {
        global $DB;
        $this->resetAfterTest();
        $csv = fn(string $lines): string => "postcode,latitude,longitude\n$lines";
        $task = function (int $itemid): import_postcodes {
            $task = new import_postcodes();
            $task->set_userid((int) get_admin()->id);
            $task->set_custom_data((object) ['itemid' => $itemid, 'format' => 'table', 'country' => 'BR', 'source' => 'A']);
            return $task;
        };
        $this->expectOutputRegex('/1 old postcodes removed/');
        $this->upload(1, $csv("40020000,-12.9,-38.5\n"));
        $task(1)->execute();
        $file = gzencode($csv("01310200,-23.5,-46.6\n"));
        $this->upload(2, substr($file, 0, -4));
        try {
            $task(2)->execute();
            $this->fail('The file was taken for a whole one.');
        } catch (\core\exception\moodle_exception $e) {
            $this->assertSame('errorimportbroken', $e->errorcode);
        }
        $this->assertTrue($DB->record_exists('local_address_postcode', ['postcode' => '40020000']));
        $this->assertSame([2], $this->waiting());

        $this->upload(3, $file);
        $task(3)->execute();
        $this->assertSame(['01310200'], $DB->get_fieldset('local_address_postcode', 'postcode'));
        $this->assertSame([2], $this->waiting());
    }

    /**
     * Whoever may no longer configure the site imports nothing with what they queued.
     *
     * @return void
     */
    public function test_the_right_is_asked_again(): void {
        global $DB;
        $this->resetAfterTest();
        $context = \core\context\system::instance();
        $user = $this->getDataGenerator()->create_user();
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability('moodle/site:config', CAP_ALLOW, $roleid, $context->id);
        role_assign($roleid, $user->id, $context->id);
        $csv = "postcode,latitude,longitude\n01310200,-23.5,-46.6\n";
        $this->upload(1, $csv);
        import_postcodes::queue(1, 'table', 'BR', 'A', (int) $user->id);
        role_unassign($roleid, $user->id, $context->id);
        $this->assertStringContainsString('may no longer do so', $this->run_queue());
        $this->assertSame(0, $DB->count_records('local_address_postcode'));
        $this->assertSame([], $this->waiting());

        role_assign($roleid, $user->id, $context->id);
        $this->upload(2, $csv);
        import_postcodes::queue(2, 'table', 'BR', 'A', (int) $user->id);
        $this->run_queue();
        $this->assertSame(1, $DB->count_records('local_address_postcode'));
    }

    /**
     * While another import of the country runs the file stays, for the next attempt.
     *
     * @return void
     */
    public function test_the_file_waits_for_another_import(): void {
        global $CFG;
        require_once(__DIR__ . '/../fixtures/fake_lock_factory.php');
        $this->resetAfterTest();
        $CFG->lock_factory = fake_lock_factory::class;
        fake_lock_factory::$held = ['import_BR'];
        $this->upload(1, "postcode,latitude,longitude\n01310200,-23.5,-46.6\n");
        $task = new import_postcodes();
        $task->set_userid((int) get_admin()->id);
        $task->set_custom_data((object) ['itemid' => 1, 'format' => 'table', 'country' => 'BR', 'source' => 'A']);
        try {
            $task->execute();
            $this->fail('The lock was not asked for.');
        } catch (\core\exception\moodle_exception $e) {
            $this->assertSame('locktimeout', $e->errorcode);
        }
        $this->assertSame([1], $this->waiting());

        fake_lock_factory::$held = ['import_PT'];
        $this->expectOutputRegex('/1 postcodes of BR imported/');
        $task->execute();
        $this->assertSame([], $this->waiting());
    }

    /**
     * A file whose task is long gone is deleted; one that may still be read is not.
     *
     * @return void
     */
    public function test_files_left_behind(): void {
        $this->resetAfterTest();
        $this->mock_clock_with_frozen(1790000000);
        $this->upload(1, 'x', 1790000000 - 36 * DAYSECS);
        $this->upload(2, 'x', 1790000000 - 30 * DAYSECS);
        import_postcodes::delete_old_files();
        $this->assertSame([2], $this->waiting());
    }
}
