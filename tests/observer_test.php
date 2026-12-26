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

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests of what happens to an address with its account.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(observer::class)]
final class observer_test extends \advanced_testcase {
    /**
     * An account takes its addresses with it, in every field, and nobody else's.
     *
     * @return void
     */
    public function test_a_deleted_account(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $line = 'Main Street, 1, Cork, IE';
        $save = fn(string $component, int $instanceid, int $userid) =>
            api::save($component, 1, $instanceid, $userid, $line, address::from_line($line));
        $save('local_x', (int) $user->id, (int) $user->id);
        $save('local_y', 5, (int) $user->id);
        $save('local_x', (int) $other->id, (int) $other->id);
        // A thing whose id is the same number.
        $save('local_z', (int) $user->id, 0);
        $this->assertSame(4, $DB->count_records('local_address_location'));

        delete_user($user);
        $this->assertSame(['local_x', 'local_z'], $DB->get_fieldset_select(
            'local_address_location',
            'component',
            'id > 0 ORDER BY component'
        ));
        $this->assertSame(0, $DB->count_records('local_address_location', ['userid' => $user->id]));
    }
}
