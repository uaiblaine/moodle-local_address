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

namespace local_address\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_address\address;
use local_address\api;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests of the privacy provider.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(provider::class)]
final class provider_test extends \core_privacy\tests\provider_testcase {
    /** @var \stdClass Somebody with two addresses. */
    private \stdClass $user;

    /** @var \stdClass Somebody with one. */
    private \stdClass $other;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->user = $this->getDataGenerator()->create_user();
        $this->other = $this->getDataGenerator()->create_user();
        $this->save('local_x', (int) $this->user->id, (int) $this->user->id, '1');
        $this->save('local_y', 33, (int) $this->user->id, '2');
        $this->save('local_x', (int) $this->other->id, (int) $this->other->id, '3');
        // A thing, whose instance is numbered like the user.
        $this->save('local_z', (int) $this->user->id, 0, '4');
    }

    /**
     * Store an address.
     *
     * @param string $component The component.
     * @param int $instanceid The instance.
     * @param int $userid The person.
     * @param string $number The number of the building.
     * @return void
     */
    private function save(string $component, int $instanceid, int $userid, string $number): void {
        $address = address::from_parts(['country' => 'IE', 'city' => 'Cork', 'street' => 'Main Street', 'number' => $number]);
        api::save($component, 1, $instanceid, $userid, $address->to_line(), $address, ['latitude' => 51.9, 'longitude' => -8.4]);
    }

    /**
     * The numbers of the buildings that are still stored.
     *
     * @return string[] The numbers.
     */
    private function left(): array {
        global $DB;
        return array_values(array_map(
            fn(string $json): string => json_decode($json)->number,
            $DB->get_fieldset_select('local_address_location', 'partsjson', 'id > 0 ORDER BY id')
        ));
    }

    /**
     * Core accepts the provider, and its metadata names every column that says something of a person.
     *
     * @return void
     */
    public function test_the_provider_is_complete(): void {
        global $DB;
        $this->assertTrue((new \core_privacy\manager())->component_is_compliant('local_address'));
        $items = provider::get_metadata(new \core_privacy\local\metadata\collection('local_address'))->get_collection();
        $this->assertSame(
            ['local_address_location', 'google', 'viacep', 'core_files'],
            array_map(fn($item) => $item->get_name(), $items)
        );
        $this->assertEqualsCanonicalizing(
            array_keys($DB->get_columns('local_address_location')),
            array_merge(array_keys($items[0]->get_privacy_fields()), ['id', 'component', 'fieldid', 'instanceid'])
        );
    }

    /**
     * The person's own context, and them alone in it.
     *
     * @return void
     */
    public function test_finding(): void {
        $context = \core\context\user::instance($this->user->id);
        $this->assertSame(
            [(int) $context->id],
            array_map('intval', provider::get_contexts_for_userid((int) $this->user->id)->get_contextids())
        );
        $nobody = $this->getDataGenerator()->create_user();
        $this->assertSame([], provider::get_contexts_for_userid((int) $nobody->id)->get_contextids());

        $userlist = new userlist($context, 'local_address');
        provider::get_users_in_context($userlist);
        $this->assertSame([(int) $this->user->id], array_map('intval', $userlist->get_userids()));
        $userlist = new userlist(\core\context\system::instance(), 'local_address');
        provider::get_users_in_context($userlist);
        $this->assertCount(0, $userlist);
    }

    /**
     * Both addresses are exported whoever runs the request, and nobody else's.
     *
     * @return void
     */
    public function test_export(): void {
        $this->setAdminUser();
        $context = \core\context\user::instance($this->user->id);
        $foreign = \core\context\user::instance($this->other->id);
        provider::export_user_data(new approved_contextlist($this->user, 'local_address', [$context->id, $foreign->id]));
        $data = writer::with_context($context)->get_data([get_string('pluginname', 'local_address')]);
        $this->assertSame(
            [['local_x', '1', 'manual'], ['local_y', '2', 'manual']],
            array_map(fn($address): array => [$address->component, $address->parts->number, $address->provider], $data->addresses)
        );
        $this->assertEqualsWithDelta(51.9, (float) $data->addresses[0]->latitude, 0.0001);
        $this->assertNull($data->addresses[0]->timeexpires);
        $this->assertFalse(writer::with_context($foreign)->has_any_data());
    }

    /**
     * Each way to delete takes one person's rows, and another context takes none.
     *
     * @return void
     */
    public function test_deletion(): void {
        $context = \core\context\user::instance($this->user->id);
        $foreign = \core\context\user::instance($this->other->id);
        $all = ['1', '2', '3', '4'];

        provider::delete_data_for_all_users_in_context(\core\context\system::instance());
        provider::delete_data_for_user(new approved_contextlist($this->user, 'local_address', [$foreign->id]));
        provider::delete_data_for_users(new approved_userlist($foreign, 'local_address', [$this->user->id]));
        $system = \core\context\system::instance();
        provider::delete_data_for_users(new approved_userlist($system, 'local_address', [$this->user->id]));
        $this->assertSame($all, $this->left());

        provider::delete_data_for_user(new approved_contextlist($this->user, 'local_address', [$context->id]));
        $this->assertSame(['3', '4'], $this->left());
        provider::delete_data_for_users(new approved_userlist($foreign, 'local_address', [$this->other->id]));
        $this->assertSame(['4'], $this->left());

        $this->save('local_x', (int) $this->user->id, (int) $this->user->id, '5');
        provider::delete_data_for_all_users_in_context($context);
        $this->assertSame(['4'], $this->left());
    }
}
