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

namespace local_address;

use local_address\form\postcodes_form;
use local_address\local\postcodes;
use local_address\local\ready_table;
use local_address\local\table_download;
use local_address\output\postcodes_page;
use local_address\task\download_postcodes;
use local_address\task\import_postcodes;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests of the page of the postcode tables, through the page itself.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(postcodes_form::class)]
#[CoversClass(postcodes_page::class)]
final class postcodes_page_test extends \advanced_testcase {
    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        postcodes::import(
            ['postcode,latitude,longitude', '01310200,-23.5,-46.6', '40020000,-12.9,-38.5'],
            postcodes::FORMAT_TABLE,
            'BR',
            '<b>R&D</b>'
        );
    }

    #[\Override]
    protected function tearDown(): void {
        $_GET = $_POST = [];
        parent::tearDown();
    }

    /**
     * Ask for the page.
     *
     * @param array $get The query.
     * @param array $post The body; empty for a request that posts nothing.
     * @return string The page, or 'redirected' or the code of the error it ended with.
     */
    private function visit(array $get = [], array $post = []): string {
        // The page runs in this method's scope and reads these as its globals.
        global $CFG, $DB, $OUTPUT, $PAGE, $SESSION, $SITE, $USER, $ADMIN;
        require_once($CFG->libdir . '/adminlib.php');

        admin_get_root(true);
        $PAGE = new \moodle_page();
        $OUTPUT = new \core\output\bootstrap_renderer();
        $_GET = $get;
        $_POST = $post;
        ob_start();
        try {
            require($CFG->dirroot . '/local/address/postcodes.php');
            return ob_get_contents();
        } catch (\core\exception\moodle_exception $e) {
            return $e->errorcode === 'redirecterrordetected' ? 'redirected' : $e->errorcode;
        } finally {
            ob_end_clean();
        }
    }

    /**
     * The tables are listed, and the name somebody gave one is text.
     *
     * @return void
     */
    public function test_the_list(): void {
        $page = $this->visit();
        $this->assertStringContainsString('Brazil', $page);
        $this->assertStringContainsString('&lt;b&gt;R&amp;D&lt;/b&gt;', $page);
        $this->assertStringNotContainsString('<b>R&', $page);
        $this->assertStringContainsString('importheader', $page);

        postcodes::delete('BR', '<b>R&D</b>');
        $this->assertStringContainsString(get_string('nopostcodetables', 'local_address'), $this->visit());
    }

    /**
     * Only whoever configures the site opens the page or deletes with it.
     *
     * @return void
     */
    public function test_nobody_else_gets_in(): void {
        global $DB;
        $manager = $this->getDataGenerator()->create_user();
        role_assign($DB->get_field('role', 'id', ['shortname' => 'manager']), $manager->id, SYSCONTEXTID);
        $delete = ['delete' => 1, 'confirm' => 1, 'country' => 'BR', 'source' => 'Plain'];
        postcodes::import(['postcode,latitude,longitude', '30130010,-19.9,-43.9'], postcodes::FORMAT_TABLE, 'BR', 'Plain');
        $this->setUser($manager);
        $this->assertSame('accessdenied', $this->visit());
        $this->assertSame('accessdenied', $this->visit([], $delete + ['sesskey' => sesskey()]));
        $this->assertSame(3, $DB->count_records('local_address_postcode'));

        $this->setAdminUser();
        $this->assertSame('redirected', $this->visit([], $delete + ['sesskey' => sesskey()]));
        $this->assertSame(2, $DB->count_records('local_address_postcode'));
    }

    /**
     * A deletion is confirmed, posted and carries the session key, or nothing goes.
     *
     * @return void
     */
    public function test_a_deletion_is_a_confirmed_post(): void {
        global $DB;
        postcodes::import(['postcode,latitude,longitude', '30130010,-19.9,-43.9'], postcodes::FORMAT_TABLE, 'BR', 'R&D');
        $delete = ['delete' => 1, 'country' => 'BR', 'source' => 'R&D'];

        $confirm = $this->visit($delete);
        $this->assertStringContainsString('R&amp;D', $confirm);
        $this->assertStringContainsString('name="confirm"', $confirm);
        // A link with everything in it only asks again.
        $this->assertStringContainsString('name="confirm"', $this->visit($delete + ['confirm' => 1, 'sesskey' => sesskey()]));
        $this->assertSame('invalidsesskey', $this->visit([], $delete + ['confirm' => 1, 'sesskey' => 'wrong']));
        $this->assertSame(3, $DB->count_records('local_address_postcode'));

        $this->assertSame('redirected', $this->visit([], $delete + ['confirm' => 1, 'sesskey' => sesskey()]));
        $this->assertSame(2, $DB->count_records('local_address_postcode'));
    }

    /**
     * An upload is queued as whoever made it, and shown as waiting until it ran.
     *
     * @return void
     */
    public function test_an_upload(): void {
        global $DB, $USER;
        $draftid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => \core\context\user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftid,
            'filepath' => '/',
            'filename' => 'pt.csv',
        ], "postcode,latitude,longitude\n1200-093,38.7,-9.1\n");
        $post = [
            'sesskey' => sesskey(),
            '_qf__local_address_form_postcodes_form' => 1,
            'mform_isexpanded_id_importheader' => 1,
            'country' => 'PT',
            'format' => 'table',
            'source' => ' GeoNames ',
            'postcodefile' => $draftid,
            'submitbutton' => 'Import',
        ];
        // A blank name and a country that is not in the list are refused by the server.
        $this->assertStringContainsString('importheader', $this->visit([], ['source' => '  '] + $post));
        $this->assertStringContainsString('importheader', $this->visit([], ['country' => 'XX'] + $post));
        $this->assertStringContainsString('importheader', $this->visit([], ['format' => 'xml'] + $post));
        $this->assertStringContainsString('importheader', $this->visit([], ['source' => str_repeat('a', 51)] + $post));
        $this->assertCount(0, \core\task\manager::get_adhoc_tasks(import_postcodes::class));

        $this->assertSame('redirected', $this->visit([], $post));
        $tasks = \core\task\manager::get_adhoc_tasks(import_postcodes::class);
        $this->assertCount(1, $tasks);
        $this->assertSame((int) $USER->id, (int) reset($tasks)->get_userid());
        $this->assertStringContainsString(get_string('importswaiting', 'local_address', 1), $this->visit());

        ob_start();
        $this->runAdhocTasks(import_postcodes::class);
        ob_end_clean();
        $this->assertSame(1, $DB->count_records('local_address_postcode', ['country' => 'PT', 'source' => 'GeoNames']));
        $this->assertStringNotContainsString(get_string('importswaiting', 'local_address', 1), $this->visit());
    }

    /**
     * A ready table is offered, and asked for with a post that carries the session key, by whoever configures the site.
     *
     * @return void
     */
    public function test_a_ready_table(): void {
        global $DB;
        $page = $this->visit();
        $this->assertStringContainsString('931,493 postcodes', $page);
        $this->assertStringContainsString(ready_table::get('BR')->get_link(), $page);
        $this->assertStringContainsString('Source: IBGE 2022.', $page);
        $queued = fn(): int => $DB->count_records('task_adhoc', ['classname' => '\\' . download_postcodes::class]);

        $this->visit(['download' => 'BR', 'sesskey' => sesskey()]);
        $this->assertSame('invalidsesskey', $this->visit([], ['download' => 'BR', 'sesskey' => 'x']));
        $this->assertSame('errorimportoptions', $this->visit([], ['download' => 'PT', 'sesskey' => sesskey()]));
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertSame('accessdenied', $this->visit([], ['download' => 'BR', 'sesskey' => sesskey()]));
        $this->assertSame(0, $queued());

        $this->setAdminUser();
        $this->assertSame('redirected', $this->visit([], ['download' => 'BR', 'sesskey' => sesskey()]));
        $this->assertSame(1, $queued());
        $page = $this->visit();
        $this->assertStringContainsString('Waiting to be downloaded', $page);
        $this->assertStringNotContainsString('name="download"', $page);
    }

    /**
     * What the page says of a table in each state, and whether it can be asked for.
     *
     * @return void
     */
    public function test_the_states_of_a_ready_table(): void {
        global $DB;
        $table = ready_table::get('BR');
        $table->record_problem(table_download::BUSY);
        $page = $this->visit();
        $this->assertStringContainsString('GitHub refused the download for now', $page);
        $this->assertStringContainsString('No more attempts are planned', $page);
        $this->assertStringContainsString('name="download"', $page);

        download_postcodes::queue($table, 2);
        $table->record_problem(table_download::DAMAGED);
        $DB->set_field('task_adhoc', 'faildelay', 60, ['component' => 'local_address']);
        $page = $this->visit();
        $this->assertStringContainsString('is not the file this plugin expects', $page);
        $this->assertStringContainsString('Next attempt:', $page);
        $this->assertStringNotContainsString('name="download"', $page);

        $DB->delete_records('task_adhoc', ['component' => 'local_address']);
        postcodes::import(['postcode,latitude,longitude', '01310200,-23.5,-46.6'], postcodes::FORMAT_TABLE, 'BR', $table->source);
        $table->record_import();
        set_config('ready_BR', json_encode(['sha256' => 'x', 'problem' => 'missing', 'time' => 1]), 'local_address');
        $page = $this->visit();
        $this->assertStringContainsString('uses an earlier version of the table and tries again within a day', $page);
        $table->record_import();
        $page = $this->visit();
        $this->assertStringContainsString('This site uses this table.', $page);
        $this->assertStringContainsString('Download IBGE 2022 of Brazil again', $page);
    }
}
