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

use local_address\address;
use local_address\api;
use local_address\fixtures\fake_curl;
use local_address\fixtures\fake_lock_factory;
use local_address\fixtures\test_source;
use local_address\local\provider\google;
use local_address\local\store;
use local_address\local\usage;
use local_address\location;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests of the renewal of the locations that ran out.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(refresh_locations::class)]
#[CoversClass(store::class)]
final class refresh_locations_test extends \advanced_testcase {
    /** @var int A field. */
    private const FIELD = 7;

    /** @var \core\clock The frozen clock. */
    private \core\clock $clock;

    /** @var fake_curl What answers for Google. */
    private fake_curl $curl;

    #[\Override]
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        foreach (['test_source', 'fake_curl', 'fake_lock_factory'] as $name) {
            require_once(__DIR__ . "/../fixtures/$name.php");
        }
    }

    #[\Override]
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        test_source::reset();
        fake_lock_factory::$held = [];
        fake_lock_factory::$log = [];
        $CFG->lock_factory = fake_lock_factory::class;
        set_config('google', 1, 'local_address');
        set_config('serverkey', 'secretkey', 'local_address');
        $this->clock = $this->mock_clock_with_frozen(1790000000);
        $this->curl = new fake_curl();
        \core\di::set(google::class, new google($this->curl));
    }

    /**
     * Store addresses located by Google, and let them run out.
     *
     * @param int $count How many: instances 1 to this.
     * @return void
     */
    private function expired(int $count): void {
        for ($id = 1; $id <= $count; $id++) {
            $this->store($id, "$id");
        }
        $this->clock->bump(30 * DAYSECS);
    }

    /**
     * Store an address located by Google.
     *
     * @param int $id The instance.
     * @param string $number The number of the building.
     * @param array $choice Keys that differ.
     * @return void
     */
    private function store(int $id, string $number, array $choice = []): void {
        $address = address::from_parts(['country' => 'IE', 'city' => 'Cork', 'street' => 'Main Street', 'number' => $number]);
        test_source::$lines[self::FIELD][$id] = $address->to_line();
        api::save(test_source::COMPONENT, self::FIELD, $id, 0, $address->to_line(), $address, $choice + [
            'placeid' => "place$id",
            'latitude' => '51.9',
            'longitude' => '-8.4',
            'accuracy' => 'street',
            'locatedfor' => $address->location_key(),
            'consent' => 1,
        ]);
    }

    /**
     * Answers that locate.
     *
     * @param int $count How many.
     * @return array[] The answers.
     */
    private function found(int $count = 1): array {
        return array_fill(0, $count, [200, json_encode([
            'location' => ['latitude' => 52.0004, 'longitude' => -8.5],
            'granularity' => 'ROOFTOP',
            'placeId' => 'newplace',
        ])]);
    }

    /**
     * Run a task over some instances.
     *
     * @param int[] $ids The instances.
     * @return string What it logged, and the code of the exception it ended with.
     */
    private function run_task(array $ids): string {
        $task = new refresh_locations();
        $task->set_custom_data((object) ['component' => test_source::COMPONENT, 'fieldid' => self::FIELD, 'instanceids' => $ids]);
        ob_start();
        try {
            $task->execute();
            $thrown = '';
        } catch (\core\exception\moodle_exception $e) {
            $thrown = 'threw ' . $e->errorcode;
        } finally {
            $log = ob_get_clean();
        }
        $this->assertStringNotContainsString('secretkey', $log);
        return $log . $thrown;
    }

    /**
     * The places that were asked for.
     *
     * @return string[] The place IDs, in order.
     */
    private function asked(): array {
        return array_map(fn(array $request): string => basename($request['url']), $this->curl->requests);
    }

    /**
     * The status of some instances.
     *
     * @param int[] $ids The instances.
     * @return string[] Status by instance.
     */
    private function statuses(array $ids): array {
        return array_map(
            fn(location $location): string => $location->status,
            api::get_locations(test_source::COMPONENT, self::FIELD, $ids)
        );
    }

    /**
     * What ran out is located again for another 29 days, once, and nothing else is asked for.
     *
     * @return void
     */
    public function test_what_ran_out_is_renewed(): void {
        global $DB;
        $this->expired(2);
        $this->store(3, '3');
        test_source::$lines[self::FIELD][2] = 'Another address';
        $this->curl->answers = $this->found(5);
        $this->assertStringContainsString('1 locations renewed', $this->run_task([1, 2, 3, 4]));
        $this->assertSame(['place1'], $this->asked());
        $location = api::get_locations(test_source::COMPONENT, self::FIELD, [1])[1];
        $this->assertSame([location::LOCATED, 52.0, -8.5, 'building', 'google'], [
            $location->status, $location->latitude, $location->longitude, $location->accuracy, $location->provider,
        ]);
        $row = $DB->get_record('local_address_location', ['instanceid' => 1]);
        $this->assertSame('newplace', $row->placeid);
        $this->assertSame($this->clock->time() + 29 * DAYSECS, (int) $row->timeexpires);
        // The consent is the person's and is not given again by a task.
        $this->assertSame(1790000000, (int) $row->timeconsent);
        $this->assertSame(1, usage::get_requests('google'));

        // A second task for the same people finds nothing to pay for.
        $this->run_task([1, 2, 3, 4]);
        $this->assertCount(1, $this->curl->requests);
        $once = ['+refresh_local_addressfake_7', '-refresh_local_addressfake_7'];
        $this->assertSame([...$once, ...$once], fake_lock_factory::$log);
    }

    /**
     * A place that several addresses share is paid for once, and its answer reaches every one of them.
     *
     * @return void
     */
    public function test_a_shared_place_is_asked_once(): void {
        set_config('refreshlimit', 2, 'local_address');
        foreach ([1 => '10', 2 => 'other', 3 => '10', 4 => '10'] as $id => $placeid) {
            $this->store($id, "$id", ['placeid' => $placeid]);
        }
        $this->clock->bump(30 * DAYSECS);
        $this->curl->answers = $this->found(4);
        // One of them is given another address meanwhile: that one keeps its own.
        $this->curl->meanwhile = fn() => count($this->curl->requests) === 1 ? $this->store(4, '400') : null;
        $this->assertStringContainsString('renewed from 2 places', $this->run_task([1, 2, 3, 4]));
        $this->assertSame(['10', 'other'], $this->asked());
        $this->assertSame(2, usage::get_requests('google'));
        $this->assertSame(array_fill_keys([1, 2, 3], location::LOCATED), $this->statuses([1, 2, 3]));
        $this->assertSame(51.9, api::get_locations(test_source::COMPONENT, self::FIELD, [4])[4]->latitude);
    }

    /**
     * A shared place that is gone is forgotten by all, and counts as one lost.
     *
     * @return void
     */
    public function test_a_shared_place_that_is_gone(): void {
        for ($id = 1; $id <= 12; $id++) {
            $this->store($id, "$id", ['placeid' => $id === 12 ? 'last' : 'shared']);
        }
        $this->clock->bump(30 * DAYSECS);
        $this->curl->answers = [[404, '{"error":{"status":"NOT_FOUND"}}'], ...$this->found()];
        $this->run_task(range(1, 12));
        $this->assertSame(['shared', 'last'], $this->asked());
        $this->assertSame(
            array_fill_keys(range(1, 11), location::NOT_LOCATED) + [12 => location::LOCATED],
            $this->statuses(range(1, 12))
        );
    }

    /**
     * A place with the same ID is as exact as it was, though its coordinates were deleted; another ID is another answer.
     *
     * @return void
     */
    public function test_the_accuracy_of_the_same_place_is_kept(): void {
        foreach ([1, 2] as $id) {
            $this->store($id, "$id", ['accuracy' => 'postcode']);
        }
        $this->clock->bump(30 * DAYSECS);
        store::expire();
        $answer = fn(string $placeid): array => [200, json_encode([
            'location' => ['latitude' => 52.0, 'longitude' => -8.5], 'granularity' => 'APPROXIMATE', 'placeId' => $placeid,
        ])];
        $this->curl->answers = [$answer('place1'), $answer('another')];
        $this->run_task([1, 2]);
        $this->assertSame([1 => location::LOCATED, 2 => location::CITY], $this->statuses([1, 2]));
        $this->assertSame('postcode', api::get_locations(test_source::COMPONENT, self::FIELD, [1])[1]->accuracy);
    }

    /**
     * What the person did while Google was being asked stands.
     *
     * @return void
     */
    public function test_a_change_made_meanwhile_stands(): void {
        global $DB;
        $this->expired(4);
        $during = [
            fn() => $this->store(1, '100'),
            fn() => $this->store(2, '2', ['remove' => 1]),
            fn() => $this->store(3, '3', ['placeid' => 'chosen']),
            fn() => null,
        ];
        $this->curl->meanwhile = function () use (&$during): void {
            array_shift($during)();
        };
        $this->curl->answers = $this->found(4);
        $this->run_task([1, 2, 3, 4]);
        $this->assertCount(4, $this->curl->requests);
        $rows = $DB->get_records('local_address_location', null, '', 'instanceid, provider, placeid, latitude');
        $this->assertSame(['google', 'place1', 51.9], [$rows[1]->provider, $rows[1]->placeid, (float) $rows[1]->latitude]);
        $this->assertSame(['none', null, null], [$rows[2]->provider, $rows[2]->placeid, $rows[2]->latitude]);
        $this->assertSame(['google', 'chosen', 51.9], [$rows[3]->provider, $rows[3]->placeid, (float) $rows[3]->latitude]);
        // Control: the one nobody touched.
        $this->assertSame(['google', 'newplace', 52.0], [$rows[4]->provider, $rows[4]->placeid, (float) $rows[4]->latitude]);
    }

    /**
     * A place that is gone is forgotten; one without an answer waits, and the task says so to core.
     *
     * @return void
     */
    public function test_gone_and_unanswered(): void {
        $this->expired(3);
        $this->curl->answers = [[404, '{"error":{"status":"NOT_FOUND"}}'], [503, ''], ...$this->found()];
        $this->assertStringContainsString('threw errorrefreshunfinished', $this->run_task([1, 2, 3]));
        $this->assertSame(
            [1 => location::NOT_LOCATED, 2 => location::EXPIRED, 3 => location::LOCATED],
            $this->statuses([1, 2, 3])
        );
        $this->assertStringEndsWith('refresh_local_addressfake_7', end(fake_lock_factory::$log));
        $this->assertStringStartsWith('-', end(fake_lock_factory::$log));

        // Run again, only the one that is left is asked for.
        $this->curl->answers = $this->found();
        $this->assertStringNotContainsString('threw', $this->run_task([1, 2, 3]));
        $this->assertSame(['place1', 'place2', 'place3', 'place2'], $this->asked());
    }

    /**
     * A service that is down is not asked a thousand times.
     *
     * @return void
     */
    public function test_a_service_that_is_down(): void {
        $this->expired(6);
        $this->assertStringContainsString('threw errorrefreshunfinished', $this->run_task(range(1, 6)));
        $this->assertCount(3, $this->curl->requests);
    }

    /**
     * A refused key stops the task, changes nothing and is not tried again by core.
     *
     * @return void
     */
    public function test_a_refused_key(): void {
        $this->expired(3);
        $key = '{"error":{"status":"INVALID_ARGUMENT","details":[{"reason":"API_KEY_INVALID"}]}}';
        $this->curl->answers = [[400, $key], ...$this->found(2)];
        $log = $this->run_task([1, 2, 3]);
        $this->assertStringContainsString('refused the server key', $log);
        $this->assertStringNotContainsString('threw', $log);
        $this->assertCount(1, $this->curl->requests);
        $this->assertSame(array_fill_keys([1, 2, 3], location::EXPIRED), $this->statuses([1, 2, 3]));
    }

    /**
     * When every place is gone it is the answer that is wrong: the rest is not forgotten.
     *
     * The control is the same run with one place found first.
     *
     * @return void
     */
    public function test_too_many_places_gone(): void {
        $gone = [400, '{"error":{"status":"INVALID_ARGUMENT"}}'];
        $this->expired(13);
        $this->curl->answers = array_fill(0, 13, $gone);
        $this->run_task(range(1, 13));
        $this->assertCount(10, $this->curl->requests);
        $this->assertSame(location::EXPIRED, $this->statuses([11])[11]);

        $this->expired(13);
        $this->curl->requests = [];
        $this->curl->answers = [...$this->found(), ...array_fill(0, 12, $gone)];
        $this->run_task(range(1, 13));
        $this->assertCount(13, $this->curl->requests);
    }

    /**
     * The budget of the month is not passed, by one task or by two.
     *
     * @return void
     */
    public function test_the_budget(): void {
        set_config('refreshlimit', 2, 'local_address');
        $this->expired(4);
        $this->curl->answers = $this->found(4);
        $this->assertStringContainsString('budget is spent', $this->run_task([1, 2, 3]));
        $this->assertSame(['place1', 'place2'], $this->asked());
        $this->assertFalse(api::can_refresh());
        $this->assertStringNotContainsString('threw', $this->run_task([4]));
        $this->assertCount(2, $this->curl->requests);

        // Control: the next month has its own.
        $this->clock->bump(31 * DAYSECS);
        $this->run_task([4]);
        $this->assertCount(3, $this->curl->requests);
    }

    /**
     * A task queued before Google was switched off asks nothing.
     *
     * @return void
     */
    public function test_switched_off_after_it_was_queued(): void {
        $this->expired(1);
        $this->curl->answers = $this->found(2);
        set_config('google', 0, 'local_address');
        $this->run_task([1]);
        $this->assertSame([], $this->curl->requests);
        set_config('google', 1, 'local_address');
        $this->run_task([1]);
        $this->assertCount(1, $this->curl->requests);
    }

    /**
     * Two tasks of one field do not run together; core tries the second one later.
     *
     * @return void
     */
    public function test_one_task_of_a_field_at_a_time(): void {
        $this->expired(1);
        $this->curl->answers = $this->found();
        fake_lock_factory::$held = ['refresh_local_addressfake_7'];
        $this->assertStringContainsString('threw locktimeout', $this->run_task([1]));
        $this->assertSame([], $this->curl->requests);
        // Control: another field's task is no obstacle.
        fake_lock_factory::$held = ['refresh_local_addressfake_8'];
        $this->run_task([1]);
        $this->assertCount(1, $this->curl->requests);
    }

    /**
     * A field that was deleted leaves its task with nothing to do.
     *
     * @return void
     */
    public function test_a_field_that_is_gone(): void {
        $this->expired(1);
        api::forget(test_source::COMPONENT, self::FIELD);
        $this->assertStringNotContainsString('threw', $this->run_task([1]));
        $this->assertSame([], $this->curl->requests);
    }
}
