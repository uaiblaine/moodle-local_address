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

use local_address\fixtures\fake_curl;
use local_address\local\postcodes;
use local_address\local\ready_table;
use local_address\local\table_download;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests of a ready table from the request to the table of the site, and of what the site then does by itself.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(download_postcodes::class)]
#[CoversClass(update_postcodes::class)]
#[CoversClass(ready_table::class)]
#[CoversClass(postcodes::class)]
final class download_postcodes_test extends \advanced_testcase {
    /** @var string The content of the table. */
    private const CONTENT = "postcode,latitude,longitude\n01310200,-23.5,-46.6\n";

    /** @var fake_curl What answers for the services. */
    private fake_curl $curl;

    /** @var \core\clock The clock, that stands still. */
    private \core\clock $clock;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        require_once(__DIR__ . '/../fixtures/fake_curl.php');
        $this->resetAfterTest();
        // Cron ends the transactions a failed task left open, and the one PHPUnit undoes a test with is among them.
        $this->preventResetByRollback();
        $this->setAdminUser();
        $this->clock = $this->mock_clock_with_frozen(1800000000);
        $this->curl = new fake_curl();
        \core\di::set(table_download::class, new table_download($this->curl));
        $this->offer(self::CONTENT);
    }

    #[\Override]
    protected function tearDown(): void {
        ready_table::replace_tables(null);
        parent::tearDown();
    }

    /**
     * Make a content the ready table of Brazil.
     *
     * @param string $content The content of its file.
     * @return ready_table The table.
     */
    private function offer(string $content): ready_table {
        $table = new ready_table('BR', 'Small 1', 'small.csv.gz', strlen($content), hash('sha256', $content), 1);
        ready_table::replace_tables(['BR' => $table]);
        return $table;
    }

    /**
     * Run the task that is due, as cron does: one that throws is planned again.
     *
     * @return string What it logged; '' when none was due.
     */
    private function run_due(): string {
        $task = \core\task\manager::get_next_adhoc_task($this->clock->time(), true, download_postcodes::class);
        if (!$task) {
            return '';
        }
        ob_start();
        \core\cron::run_inner_adhoc_task($task);
        return ob_get_clean();
    }

    /**
     * The postcodes of the site with their latitudes.
     *
     * @return string[] Latitude by postcode.
     */
    private function latitudes(): array {
        global $DB;
        return array_map(floatval(...), $DB->get_records_menu('local_address_postcode', null, 'postcode', 'postcode, latitude'));
    }

    /**
     * A table that is asked for is downloaded once, imported, and known as the one of the site.
     *
     * @return void
     */
    public function test_a_table_is_downloaded(): void {
        global $DB;
        $table = ready_table::get('BR');
        $this->assertSame(ready_table::NONE, $table->get_state()->status);
        download_postcodes::queue($table, (int) get_admin()->id);
        download_postcodes::queue($table, (int) get_admin()->id);
        $this->assertSame(1, $DB->count_records('task_adhoc', ['component' => 'local_address']));
        $this->assertSame(ready_table::WAITING, $table->get_state()->status);
        $this->assertSame(0, $table->get_state()->next);

        $this->curl->answers = [[200, self::CONTENT]];
        $this->assertStringContainsString('1 postcodes of BR imported', $this->run_due());
        $this->assertSame(['01310200' => -23.5], $this->latitudes());
        $this->assertSame(ready_table::CURRENT, $table->get_state()->status);
        $this->assertSame(0, $DB->count_records('task_adhoc', ['component' => 'local_address']));
    }

    /**
     * A download that fails is tried again later, by core, and the page can say why and when; the old table stays.
     *
     * @return void
     */
    public function test_a_download_that_fails(): void {
        global $DB;
        postcodes::import(['postcode,latitude,longitude', '01310200,-23.9,-46.9'], postcodes::FORMAT_TABLE, 'BR', 'Small 1');
        $table = ready_table::get('BR');
        download_postcodes::queue($table, (int) get_admin()->id);
        $this->curl->answers = [[429, ''], [503, '']];
        $this->run_due();
        $state = $table->get_state();
        $this->assertSame([ready_table::WAITING, table_download::BUSY], [$state->status, $state->problem]);
        $this->assertSame([$this->clock->time(), $this->clock->time() + 60], [$state->time, $state->next]);
        $this->assertSame(['01310200' => -23.9], $this->latitudes());
        $this->assertSame('', $this->run_due());

        // The last attempt core gives a task: nobody tries again, and the page says so.
        $DB->set_field('task_adhoc', 'attemptsavailable', 1, ['component' => 'local_address']);
        $this->clock->bump(61);
        $this->curl->answers = [[404, ''], [404, '']];
        $this->run_due();
        $state = $table->get_state();
        $this->assertSame([ready_table::FAILED, table_download::MISSING, 0], [$state->status, $state->problem, $state->next]);

        // Somebody asks again, and the reason of before is forgotten.
        download_postcodes::queue($table, (int) get_admin()->id);
        $this->assertSame([ready_table::WAITING, ''], [$table->get_state()->status, $table->get_state()->problem]);
        $this->curl->answers = [[429, ''], [200, self::CONTENT]];
        $this->run_due();
        $this->assertSame(ready_table::CURRENT, $table->get_state()->status);
        $this->assertSame(['01310200' => -23.5], $this->latitudes());
    }

    /**
     * An import that stops says that it was the import, and is tried again too.
     *
     * @return void
     */
    public function test_an_import_that_fails(): void {
        $table = $this->offer(substr((string) gzencode(self::CONTENT), 0, -4));
        download_postcodes::queue($table, (int) get_admin()->id);
        $this->curl->answers = [[200, substr((string) gzencode(self::CONTENT), 0, -4)]];
        $this->run_due();
        $state = $table->get_state();
        $this->assertSame([ready_table::WAITING, ready_table::NOT_IMPORTED], [$state->status, $state->problem]);
        $this->assertSame([], $this->latitudes());
    }

    /**
     * Whoever may no longer configure the site gets nothing downloaded, and nobody is asked. An administrator is the control.
     *
     * @return void
     */
    public function test_who_asked_is_asked_about_again(): void {
        $user = $this->getDataGenerator()->create_user();
        download_postcodes::queue(ready_table::get('BR'), (int) $user->id);
        $this->curl->answers = [[200, self::CONTENT]];
        $this->assertStringContainsString('may no longer do so', $this->run_due());
        $this->assertSame([], $this->curl->requests);
        $this->assertSame([], $this->latitudes());

        download_postcodes::queue(ready_table::get('BR'), (int) get_admin()->id);
        $this->run_due();
        $this->assertCount(1, $this->latitudes());
    }

    /**
     * The daily task gets a new version of a table the site downloaded, and nothing else, asking nobody by itself.
     *
     * @return void
     */
    public function test_a_new_version(): void {
        $daily = function (): void {
            ob_start();
            (new update_postcodes())->execute();
            ob_end_clean();
        };
        // Nobody asked for a table: a site never downloads one by itself.
        $daily();
        $this->assertNull(download_postcodes::get_waiting('BR'));

        ready_table::get('BR')->record_import();
        postcodes::import(['postcode,latitude,longitude', '01310200,-23.9,-46.9'], postcodes::FORMAT_TABLE, 'BR', 'Small 1');
        $daily();
        $this->assertNull(download_postcodes::get_waiting('BR'));

        $new = str_replace('-23.5', '-23.6', self::CONTENT);
        $table = $this->offer($new);
        $this->assertSame(ready_table::OLD, $table->get_state()->status);
        $daily();
        $this->assertNotNull(download_postcodes::get_waiting('BR'));
        $this->assertSame([], $this->curl->requests);
        $this->curl->answers = [[200, $new]];
        $this->run_due();
        $this->assertSame(['01310200' => -23.6], $this->latitudes());
        $this->assertSame(ready_table::CURRENT, $table->get_state()->status);

        // An update that used up its attempts is asked for again. One of the table the site has says nothing.
        $table->record_problem(table_download::BUSY);
        $this->assertSame(ready_table::CURRENT, $table->get_state()->status);
        $daily();
        $this->assertNull(download_postcodes::get_waiting('BR'));
        $table = $this->offer(self::CONTENT);
        $this->assertSame([ready_table::OLD, table_download::BUSY], [$table->get_state()->status, $table->get_state()->problem]);
        $daily();
        $this->assertNotNull(download_postcodes::get_waiting('BR'));
    }

    /**
     * What somebody does by hand takes back the download that waits for its next attempt.
     *
     * @return void
     */
    public function test_a_waiting_download_is_taken_back(): void {
        $table = ready_table::get('BR');
        $lines = ['postcode,latitude,longitude', '01310200,-23.7,-46.6'];
        $wait = function () use ($table): void {
            download_postcodes::queue($table, (int) get_admin()->id);
            $this->curl->answers = [[503, ''], [503, '']];
            $this->run_due();
            $this->assertSame([ready_table::WAITING, 'unreachable'], [$table->get_state()->status, $table->get_state()->problem]);
        };
        postcodes::import($lines, postcodes::FORMAT_TABLE, 'BR', 'Small 1');
        postcodes::import($lines, postcodes::FORMAT_TABLE, 'BR', 'Mine');
        postcodes::import(['postcode,latitude,longitude', '40020000,-12.9,-38.5'], postcodes::FORMAT_TABLE, 'BR', 'Small 1');

        $wait();
        // Another table of the country is no answer to it.
        postcodes::delete('BR', 'Mine');
        $this->assertSame(ready_table::WAITING, $table->get_state()->status);
        postcodes::delete('BR', 'SMALL 1');
        $this->assertSame([ready_table::NONE, ''], [$table->get_state()->status, $table->get_state()->problem]);

        $wait();
        postcodes::note_file('BR', 'Small 1', str_repeat('0', 64));
        $this->assertSame(ready_table::NONE, $table->get_state()->status);
        $this->clock->bump(DAYSECS);
        $this->assertSame('', $this->run_due());
    }

    /**
     * A table deleted, or replaced by hand, is not brought back; the same file imported by hand is the ready table.
     *
     * @return void
     */
    public function test_what_an_administrator_does_by_hand_stands(): void {
        $table = ready_table::get('BR');
        $byhand = function (string $content, string $source): void {
            get_file_storage()->create_file_from_string([
                'contextid' => \core\context\system::instance()->id,
                'component' => 'local_address',
                'filearea' => import_postcodes::FILEAREA,
                'itemid' => 1,
                'filepath' => '/',
                'filename' => 'br.csv',
            ], $content);
            import_postcodes::queue(1, 'table', 'BR', $source, (int) get_admin()->id);
            ob_start();
            $this->runAdhocTasks(import_postcodes::class);
            ob_end_clean();
        };
        // The name of the source may be typed in any case.
        $byhand(self::CONTENT, 'small 1');
        $this->assertSame(ready_table::CURRENT, $table->get_state()->status);
        // A table of another source leaves it as it is.
        $byhand("postcode,latitude,longitude\n40020000,-12.9,-38.5\n", 'Mine');
        $this->assertSame(ready_table::CURRENT, $table->get_state()->status);

        $byhand(str_replace('-23.5', '-23.7', self::CONTENT), 'Small 1');
        $this->assertSame(ready_table::NONE, $table->get_state()->status);

        $byhand(self::CONTENT, 'Small 1');
        postcodes::delete('BR', 'Small 1');
        $table = $this->offer(str_replace('-23.5', '-23.6', self::CONTENT));
        $this->assertSame(ready_table::NONE, $table->get_state()->status);
        $this->assertFalse($table->is_outdated());
    }

    /**
     * What is kept of a table, when somebody wrote something else there.
     *
     * @return void
     */
    public function test_a_damaged_record(): void {
        $table = ready_table::get('BR');
        foreach (['', 'x', '[]', '{"sha256":[1],"problem":5,"time":"x"}'] as $value) {
            set_config('ready_BR', $value, 'local_address');
            $this->assertSame([ready_table::NONE, '', 0], array_slice(array_values((array) $table->get_state()), 0, 3));
        }
    }
}
