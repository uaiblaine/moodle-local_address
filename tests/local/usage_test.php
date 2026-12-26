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

namespace local_address\local;

use local_address\fixtures\late_db;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests of the monthly budget.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(usage::class)]
final class usage_test extends \advanced_testcase {
    /**
     * The budget is spent one by one and never passed.
     *
     * @return void
     */
    public function test_the_budget_is_not_passed(): void {
        global $DB;
        $this->resetAfterTest();
        $this->mock_clock_with_frozen(gmmktime(12, 0, 0, 12, 10, 2026));
        $this->assertSame([true, true, true, false, false], array_map(fn(): bool => usage::claim('google', 3), range(1, 5)));
        $this->assertSame(3, usage::get_requests('google'));
        $this->assertSame(0, usage::get_requests('other'));
        $this->assertTrue(usage::claim('other', 1));
        $this->assertFalse(usage::claim('new', 0));
        $this->assertSame(
            ['google 202612 3', 'other 202612 1'],
            array_values(array_map(
                fn(\stdClass $row): string => "$row->provider $row->period $row->requests",
                $DB->get_records('local_address_usage', null, 'provider')
            ))
        );
    }

    /**
     * A month begins at zero and leaves the last one counted.
     *
     * @return void
     */
    public function test_a_new_month_has_its_own_budget(): void {
        global $DB;
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(gmmktime(23, 59, 59, 12, 31, 2026));
        $this->assertTrue(usage::claim('google', 1));
        $this->assertFalse(usage::claim('google', 1));
        $clock->bump(1);
        $this->assertSame(202701, usage::get_period());
        $this->assertTrue(usage::claim('google', 1));
        $this->assertSame(2, $DB->count_records('local_address_usage'));
    }

    /**
     * A task that read the budget before another spent the last request does not get it too.
     *
     * The second one still saw an empty month: the refusal is decided from the
     * count the database raised, and its row was refused by the unique index.
     *
     * @return void
     */
    public function test_two_tasks_do_not_share_the_last_request(): void {
        global $DB;
        $this->resetAfterTest();
        $this->mock_clock_with_frozen(gmmktime(12, 0, 0, 12, 10, 2026));
        $this->assertTrue(usage::claim('google', 1));
        $claim = function (int $limit): bool {
            global $DB;
            $real = $DB;
            $late = new late_db($real, 'local_address_usage', 2);
            try {
                $DB = $late;
                return usage::claim('google', $limit);
            } finally {
                $DB = $real;
                $this->assertSame(0, $late->early);
            }
        };
        $this->assertFalse($claim(1));
        $this->assertSame(1, $DB->count_records('local_address_usage'));
        // Control: with room left the same late reader gets its request.
        $this->assertTrue($claim(5));
        $this->assertSame(3, usage::get_requests('google'));
    }

    #[\Override]
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        require_once(__DIR__ . '/../fixtures/late_db.php');
    }
}
