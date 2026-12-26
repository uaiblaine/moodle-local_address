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
use local_address\local\store;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests of the daily task.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(expire_locations::class)]
#[CoversClass(store::class)]
final class expire_locations_test extends \advanced_testcase {
    /**
     * Run the task.
     *
     * @return string What it logged.
     */
    private function run_task(): string {
        ob_start();
        try {
            (new expire_locations())->execute();
        } finally {
            $log = ob_get_clean();
        }
        return $log;
    }

    /**
     * Coordinates of Google's go when their time comes; the place and its kind stay, and so does what was typed.
     *
     * @return void
     */
    public function test_only_what_ran_out_is_deleted(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('google', 1, 'local_address');
        $clock = $this->mock_clock_with_frozen(1790000000);
        $address = address::from_parts(['country' => 'IE', 'city' => 'Cork', 'street' => 'Main Street', 'number' => '1']);
        $save = fn(int $id, array $choice) => api::save('local_x', 1, $id, 0, $address->to_line(), $address, $choice + [
            'latitude' => 51.9,
            'longitude' => -8.4,
        ]);
        $google = ['placeid' => 'place', 'accuracy' => 'street', 'locatedfor' => $address->location_key(), 'consent' => 1];
        $save(1, $google);
        $save(2, []);
        $clock->bump(DAYSECS);
        $save(3, $google);
        $located = fn(): array => array_map(
            'intval',
            $DB->get_fieldset_select('local_address_location', 'instanceid', 'latitude IS NOT NULL ORDER BY instanceid')
        );

        $clock->bump(28 * DAYSECS - 1);
        $this->assertSame('', $this->run_task());
        $this->assertSame([1, 2, 3], $located());

        $clock->bump(1);
        $this->assertStringContainsString('1 locations', $this->run_task());
        $this->assertSame([2, 3], $located());
        $row = $DB->get_record('local_address_location', ['instanceid' => 1]);
        $this->assertSame(['place', 'google', null, 'street'], [$row->placeid, $row->provider, $row->longitude, $row->accuracy]);

        // With nothing left to do it asks the database twice, and writes nothing.
        $reads = $DB->perf_get_reads();
        $writes = $DB->perf_get_writes();
        $this->assertSame('', $this->run_task());
        $this->assertLessThanOrEqual(2, $DB->perf_get_reads() - $reads);
        $this->assertSame($writes, $DB->perf_get_writes());
    }
}
