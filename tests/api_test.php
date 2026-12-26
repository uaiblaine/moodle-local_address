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

use local_address\fixtures\late_db;
use local_address\fixtures\test_source;
use local_address\local\postcodes;
use local_address\local\store;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests of what the library answers and of what it accepts to keep.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(api::class)]
#[CoversClass(store::class)]
final class api_test extends \advanced_testcase {
    /** @var string The component of the fixture. */
    private const COMPONENT = 'local_addressfake';

    /** @var int A field. */
    private const FIELD = 7;

    /** @var int The moment every test starts at. */
    private const NOW = 1790000000;

    /** @var string[] A Brazilian address. */
    private const HOME = [
        'country' => 'BR',
        'postcode' => '01310-200',
        'state' => 'SP',
        'city' => 'São Paulo',
        'district' => 'Bela Vista',
        'street' => 'Avenida Paulista',
        'number' => '1578',
        'complement' => 'Apto 42',
    ];

    /** @var \core\clock The frozen clock. */
    private \core\clock $clock;

    #[\Override]
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        require_once(__DIR__ . '/fixtures/test_source.php');
        require_once(__DIR__ . '/fixtures/late_db.php');
    }

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        test_source::reset();
        set_config('google', 1, 'local_address');
        $this->clock = $this->mock_clock_with_frozen(self::NOW);
    }

    /**
     * Store an address as a field plugin does: the line first, then the library.
     *
     * @param int $id The instance.
     * @param array $parts Parts that differ from HOME.
     * @param array $choice The location keys a form posts.
     * @param int $userid Whose address it is.
     * @return address The address.
     */
    private function store(int $id, array $parts = [], array $choice = [], int $userid = 0): address {
        $address = address::from_parts($parts + self::HOME);
        test_source::$lines[self::FIELD][$id] = $address->to_line();
        api::save(self::COMPONENT, self::FIELD, $id, $userid, $address->to_line(), $address, $choice);
        return $address;
    }

    /**
     * A choice made in the search box, as the form posts it.
     *
     * @param array $parts Parts that differ from HOME: the address that was searched.
     * @param array $changes Keys that differ.
     * @return array The choice.
     */
    private function google_choice(array $parts = [], array $changes = []): array {
        return $changes + [
            'placeid' => 'ChIJrTLr-GyuEmsRBfy61i59si0',
            'latitude' => '-23.5613649',
            'longitude' => '-46.6561357',
            'accuracy' => 'building',
            'locatedfor' => address::from_parts($parts + self::HOME)->location_key(),
            'consent' => '1',
            'remove' => '0',
        ];
    }

    /**
     * The location of one instance.
     *
     * @param int $id The instance.
     * @return location The location.
     */
    private function locate(int $id): location {
        return api::get_locations(self::COMPONENT, self::FIELD, [$id])[$id];
    }

    /**
     * The row of one instance.
     *
     * @param int $id The instance.
     * @return \stdClass|false The row.
     */
    private function row(int $id) {
        global $DB;
        return $DB->get_record('local_address_location', [
            'component' => self::COMPONENT,
            'fieldid' => self::FIELD,
            'instanceid' => $id,
        ]);
    }

    /**
     * Put postcodes in the table.
     *
     * @param array $rows Lists of postcode, latitude, longitude and spread.
     * @param string $country The country.
     * @return void
     */
    private function import(array $rows, string $country = 'BR'): void {
        $lines = ['country,postcode,latitude,longitude,spread'];
        foreach ($rows as $row) {
            $lines[] = $country . ',' . implode(',', $row);
        }
        postcodes::import($lines, postcodes::FORMAT_TABLE, $country, 'Test');
    }

    /**
     * A choice that is not whole, or not for this address, is dropped.
     *
     * The control is the same choice untouched, accepted for the same instance.
     *
     * @param array $changes What is wrong with it.
     * @return void
     */
    #[DataProvider('refused_choices')]
    public function test_a_broken_google_choice_is_dropped(array $changes): void {
        $this->store(1, [], $this->google_choice([], $changes));
        $this->assertSame(location::NOT_LOCATED, $this->locate(1)->status);
        $row = $this->row(1);
        $this->assertNull($row->provider);
        $this->assertNull($row->latitude);
        $this->assertNull($row->placeid);
        $this->assertSame(0, (int) $row->timeconsent);

        $this->store(1, [], $this->google_choice());
        $this->assertSame(location::LOCATED, $this->locate(1)->status);
        $this->assertSame('google', $this->row(1)->provider);
    }

    /**
     * What can be wrong with a posted choice.
     *
     * @return array[] Name => the changed keys.
     */
    public static function refused_choices(): array {
        return [
            'no consent' => [['consent' => '0']],
            'consent as a list' => [['consent' => ['1']]],
            'another address' => [['locatedfor' => address::from_parts(['number' => '1'] + self::HOME)->location_key()]],
            'no address named' => [['locatedfor' => null]],
            'latitude is not a number' => [['latitude' => 'NAN']],
            'latitude too large to hold' => [['latitude' => '1e400']],
            'latitude infinite' => [['latitude' => INF]],
            'latitude as a list' => [['latitude' => ['-23.5']]],
            'latitude out of range' => [['latitude' => '-90.001']],
            'longitude out of range' => [['longitude' => '180.5']],
            'longitude missing' => [['longitude' => '']],
            'nowhere' => [['latitude' => '0', 'longitude' => '0.0']],
            'unknown accuracy' => [['accuracy' => 'exact']],
            'accuracy as a list' => [['accuracy' => ['building']]],
            'a path for a place' => [['placeid' => 'ChIJ/../../v4/other']],
            'a query for a place' => [['placeid' => 'ChIJ?key=1']],
            'a line break in a place' => [['placeid' => "ChIJrTLr\n"]],
            'a place too long' => [['placeid' => str_repeat('a', 513)]],
            'a place as a list' => [['placeid' => ['ChIJrTLr']]],
        ];
    }

    /**
     * With Google off nobody can hand in a location of its.
     *
     * @return void
     */
    public function test_a_google_choice_needs_the_setting(): void {
        set_config('google', 0, 'local_address');
        $this->store(1, [], $this->google_choice());
        $this->assertNull($this->row(1)->provider);

        set_config('google', 1, 'local_address');
        $this->store(1, [], $this->google_choice());
        $this->assertSame('google', $this->row(1)->provider);
    }

    /**
     * What a good choice leaves in the row.
     *
     * @return void
     */
    public function test_a_google_choice_is_kept_for_29_days(): void {
        $this->store(1, [], $this->google_choice(), 42);
        $row = $this->row(1);
        $this->assertSame('ChIJrTLr-GyuEmsRBfy61i59si0', $row->placeid);
        $this->assertEqualsWithDelta(-23.561, (float) $row->latitude, 0.000001);
        $this->assertEqualsWithDelta(-46.656, (float) $row->longitude, 0.000001);
        $this->assertSame(42, (int) $row->userid);
        $this->assertSame('01310200', $row->postcode);
        $this->assertSame(self::NOW, (int) $row->timeconsent);
        $this->assertSame(self::NOW + 29 * DAYSECS, (int) $row->timeexpires);

        $location = $this->locate(1);
        $this->assertSame(['building', 'google', 'BR', 'SP'], [
            $location->accuracy, $location->provider, $location->country, $location->state,
        ]);

        $this->clock->set_to(self::NOW + 29 * DAYSECS - 1);
        $this->assertTrue($this->locate(1)->is_located());
        $this->clock->set_to(self::NOW + 29 * DAYSECS);
        $this->assertSame(location::EXPIRED, $this->locate(1)->status);
        $this->assertNull($this->locate(1)->latitude);
    }

    /**
     * Posting back what the row already has does not make Google's answer last longer.
     *
     * The control is another place, which starts its own 29 days.
     *
     * @return void
     */
    public function test_an_echo_of_the_choice_does_not_extend_it(): void {
        $this->store(1, [], $this->google_choice());
        $expires = (int) $this->row(1)->timeexpires;
        $this->clock->bump(10 * DAYSECS);

        $this->store(1, [], $this->google_choice());
        $this->assertSame($expires, (int) $this->row(1)->timeexpires);

        // Without the place it does not turn into coordinates somebody typed.
        $this->store(1, [], ['latitude' => '-23.561', 'longitude' => '-46.656']);
        $this->assertSame(['google', $expires], [$this->row(1)->provider, (int) $this->row(1)->timeexpires]);

        $this->store(1, [], $this->google_choice([], ['placeid' => 'ChIJother']));
        $this->assertSame($expires + 10 * DAYSECS, (int) $this->row(1)->timeexpires);
    }

    /**
     * The same place chosen again after its answer ran out is a new answer, before the daily task has run.
     *
     * The control is the second before: the same choice changes nothing. The same point without its place is
     * Google's for as long as the row has it.
     *
     * @return void
     */
    public function test_the_same_place_chosen_after_it_expired(): void {
        $this->store(1, [], $this->google_choice());
        $expires = (int) $this->row(1)->timeexpires;
        $this->clock->set_to($expires - 1);
        $this->store(1, [], $this->google_choice());
        $this->assertSame($expires, (int) $this->row(1)->timeexpires);

        $this->clock->set_to($expires);
        $this->assertNotNull($this->row(1)->latitude);
        $this->store(1, [], ['latitude' => '-23.561', 'longitude' => '-46.656']);
        $this->assertSame(['google', $expires], [$this->row(1)->provider, (int) $this->row(1)->timeexpires]);
        $this->assertSame(location::EXPIRED, $this->locate(1)->status);

        $this->store(1, [], $this->google_choice());
        $this->assertSame($expires + 29 * DAYSECS, (int) $this->row(1)->timeexpires);
        $this->assertTrue($this->locate(1)->is_located());
    }

    /**
     * Saving again with nothing new keeps the location; another street loses it.
     *
     * @return void
     */
    public function test_the_location_goes_with_the_address_it_was_for(): void {
        $this->store(1, [], $this->google_choice());
        $this->store(1);
        $this->assertTrue($this->locate(1)->is_located());

        // The flat never moves a building.
        $this->store(1, ['complement' => 'Apto 7']);
        $this->assertTrue($this->locate(1)->is_located());

        $this->store(1, ['number' => '900']);
        $this->assertSame(location::NOT_LOCATED, $this->locate(1)->status);
        $row = $this->row(1);
        $this->assertNull($row->placeid);
        $this->assertNull($row->latitude);
        $this->assertSame([0, 0, 0], [(int) $row->timeexpires, (int) $row->timeconsent, (int) $row->timeplace]);
    }

    /**
     * Typed coordinates never expire, and are as exact as the person was.
     *
     * @return void
     */
    public function test_typed_coordinates_are_manual(): void {
        $this->store(1, [], ['latitude' => -23.5164, 'longitude' => '-46.625', 'placeid' => '']);
        $this->clock->bump(400 * DAYSECS);
        $location = $this->locate(1);
        $this->assertSame([location::LOCATED, 'manual', 'building'], [$location->status, $location->provider, $location->accuracy]);
        $this->assertSame([-23.516, -46.625], [$location->latitude, $location->longitude]);
        $this->assertSame(0, (int) $this->row(1)->timeexpires);

        // Coordinates that are no place are not kept, and take nothing away.
        $this->store(1, [], ['latitude' => 'NAN', 'longitude' => '1e400']);
        $this->assertSame('manual', $this->locate(1)->provider);
    }

    /**
     * Typed coordinates stay with a new address, posted back or not spoken of, until somebody takes them out.
     *
     * @return void
     */
    public function test_typed_coordinates_outlive_an_edit(): void {
        $point = ['latitude' => '-23.516', 'longitude' => '-46.625', 'placeid' => ''];
        $this->store(1, [], $point);
        $this->store(1, ['street' => 'Rua Augusta'], $point);
        $this->assertSame([location::LOCATED, 'manual', -23.516], [
            $this->locate(1)->status, $this->locate(1)->provider, $this->locate(1)->latitude,
        ]);
        // A line that came by a web service.
        $this->store(1, ['street' => 'Rua da Consolação']);
        $this->assertSame('manual', $this->locate(1)->provider);

        // Both boxes empty, beside another address: the point was of the old one.
        $this->store(1, [], ['latitude' => '', 'longitude' => '', 'placeid' => '']);
        $this->assertSame(location::NOT_LOCATED, $this->locate(1)->status);
        $this->assertNull($this->row(1)->latitude);

        // Control: Google's goes with the address it was for.
        $this->store(1, [], $this->google_choice());
        $this->store(1, ['street' => 'Rua Augusta']);
        $this->assertNull($this->row(1)->latitude);
    }

    /**
     * A removed location stays removed, whatever else changes, until the person asks again.
     *
     * @return void
     */
    public function test_a_removal_outlives_an_edit(): void {
        $this->import([['01310200', -23.561, -46.656, 300], ['04538133', -23.59, -46.68, 300]]);
        $this->store(1, [], $this->google_choice());
        // The removal wins over a choice posted with it.
        $this->store(1, [], $this->google_choice([], ['remove' => '1']));
        $row = $this->row(1);
        $this->assertSame('none', $row->provider);
        $this->assertNull($row->placeid);
        $this->assertNull($row->latitude);
        $this->assertSame(0, (int) $row->timeconsent);
        $this->assertSame(location::REMOVED, $this->locate(1)->status);

        $this->store(1, ['postcode' => '04538-133', 'street' => 'Avenida Brigadeiro Faria Lima']);
        $this->assertSame('none', $this->row(1)->provider);
        $this->assertSame(location::REMOVED, $this->locate(1)->status);

        // Control: asked again, the table answers for the same address.
        $this->store(1, ['postcode' => '04538-133', 'street' => 'Avenida Brigadeiro Faria Lima'], ['restore' => '1']);
        $this->assertSame([location::LOCATED, 'table'], [$this->locate(1)->status, $this->locate(1)->provider]);
    }

    /**
     * Emptying an address does not take back the removal of its location: whoever types it again finds it removed.
     *
     * The controls are a thing, which nobody removed for themselves, and a person who removed nothing.
     *
     * @return void
     */
    public function test_a_removal_outlives_an_emptied_address(): void {
        global $DB;
        $this->import([['01310200', -23.561, -46.656, 300]]);
        $empty = fn(int $id, int $userid) => api::save(
            self::COMPONENT,
            self::FIELD,
            $id,
            $userid,
            '',
            address::from_parts([])
        );
        foreach ([1 => 55, 2 => 0] as $id => $userid) {
            $this->store($id, [], ['remove' => '1'], $userid);
            unset(test_source::$lines[self::FIELD][$id]);
            $empty($id, $userid);
            $this->assertSame(location::NO_ADDRESS, $this->locate($id)->status);
        }
        $row = $this->row(1);
        $this->assertSame(['none', null, null, null], [$row->provider, $row->partsjson, $row->postcode, $row->state]);
        $this->assertFalse($DB->record_exists('local_address_location', ['instanceid' => 2]));

        $this->store(1, [], [], 55);
        $this->store(2);
        $this->assertSame(location::REMOVED, $this->locate(1)->status);
        $this->assertTrue($this->locate(2)->is_located());

        $this->store(3, [], [], 56);
        $empty(3, 56);
        $this->assertFalse($DB->record_exists('local_address_location', ['instanceid' => 3]));
    }

    /**
     * A removal outlives a line written by a route that tells the library nothing, such as a synchronisation.
     *
     * The control is somebody at the same two addresses who removed nothing.
     *
     * @return void
     */
    public function test_a_removal_outlives_a_line_written_elsewhere(): void {
        $this->import([['01310200', -23.561, -46.656, 300], ['20040002', -22.906, -43.177, 300]]);
        $this->store(1, [], ['remove' => 1], 55);
        $this->store(2, [], [], 56);
        $line = 'Praça Floriano, 1, Rio de Janeiro - RJ, 20040-002, BR';
        test_source::$lines[self::FIELD] = [1 => $line, 2 => $line];
        $this->assertSame([location::REMOVED, null, 'RJ'], [
            $this->locate(1)->status, $this->locate(1)->latitude, $this->locate(1)->state,
        ]);
        $this->assertSame([location::LOCATED, -22.906], [$this->locate(2)->status, $this->locate(2)->latitude]);
    }

    /**
     * The order in which locations win.
     *
     * @return void
     */
    public function test_which_location_wins(): void {
        $this->import([['01310200', -23.5, -46.6, 300]]);
        $this->store(1);
        $this->store(2, [], $this->google_choice());
        $this->store(3, [], ['latitude' => '-23.1', 'longitude' => '-46.1']);
        $this->store(4, [], ['remove' => 1]);
        $found = fn(): array => array_map(
            fn(location $location): string => $location->status . ' ' . $location->provider . ' ' . $location->accuracy,
            api::get_locations(self::COMPONENT, self::FIELD, [4, 3, 2, 1, 1, 5])
        );
        $this->assertSame([
            4 => 'removed  ',
            3 => 'located manual building',
            2 => 'located google building',
            1 => 'located table postcode',
            5 => 'noaddress  ',
        ], $found());

        // The table takes over from what expired, with no task having run.
        $this->clock->bump(29 * DAYSECS);
        $this->assertSame('located table postcode', $found()[2]);
        $this->assertSame('located manual building', $found()[3]);
        $this->assertNotNull($this->row(2)->latitude);
    }

    /**
     * A town is worth less than the postcode of the same address, and still more than nothing.
     *
     * @return void
     */
    public function test_a_town_gives_way_to_its_postcode(): void {
        $town = ['accuracy' => 'city'];
        $this->store(1, [], $this->google_choice([], $town));
        $this->assertSame([location::CITY, 'google'], [$this->locate(1)->status, $this->locate(1)->provider]);

        $this->import([['01310200', -23.5, -46.6, 300]]);
        $this->assertSame([location::LOCATED, 'table'], [$this->locate(1)->status, $this->locate(1)->provider]);
        // Control: a street of Google's does not give way.
        $this->store(2, [], $this->google_choice([], ['accuracy' => 'street']));
        $this->assertSame([location::LOCATED, 'google'], [$this->locate(2)->status, $this->locate(2)->provider]);
    }

    /**
     * Things at one address are located once, and each copy ends when the first would.
     *
     * Not shared: a person's, another field's, one that expired, and a removed one.
     *
     * @return void
     */
    public function test_things_at_one_address_share_its_location(): void {
        $this->store(1, [], $this->google_choice());
        $this->clock->bump(10 * DAYSECS);
        $this->store(2);
        $first = $this->row(1);
        $copy = $this->row(2);
        foreach (['provider', 'placeid', 'latitude', 'longitude', 'accuracy', 'timeexpires', 'timelocated'] as $column) {
            $this->assertSame($first->$column, $copy->$column, $column);
        }

        $this->store(3, [], [], 55);
        $this->assertNull($this->row(3)->provider, 'A person');
        $this->store(4, ['number' => '1500']);
        $this->assertNull($this->row(4)->provider, 'Another address');
        $address = address::from_parts(self::HOME);
        api::save(self::COMPONENT, self::FIELD + 1, 5, 0, $address->to_line(), $address);
        global $DB;
        $this->assertNull($DB->get_field('local_address_location', 'provider', ['fieldid' => self::FIELD + 1]), 'Another field');
        $this->store(6, [], ['remove' => 1]);
        $this->assertSame('none', $this->row(6)->provider, 'A removal is not answered with a copy');

        $this->clock->bump(20 * DAYSECS);
        $this->store(7);
        $this->assertNull($this->row(7)->provider, 'It expired');
    }

    /**
     * A thing that was there first takes the location at its next save, though nothing in it changed.
     *
     * Not a person, one who removed it, or one that already has a location of its own.
     *
     * @return void
     */
    public function test_a_thing_takes_the_location_when_it_is_saved_again(): void {
        $this->store(1);
        $this->store(2, [], [], 55);
        $this->store(3, [], ['remove' => 1]);
        $this->store(4, [], ['latitude' => '-23.1', 'longitude' => '-46.1']);
        $this->clock->bump(DAYSECS);
        $this->store(5, [], $this->google_choice());
        $expires = (int) $this->row(5)->timeexpires;
        // The typed one is a twin too, and the location of the last search is the newer one.
        $this->clock->bump(DAYSECS);
        foreach ([1, 3, 4] as $id) {
            $this->store($id);
        }
        $this->store(2, [], [], 55);
        $row = $this->row(1);
        $this->assertSame(['google', $expires, self::NOW + DAYSECS], [
            $row->provider, (int) $row->timeexpires, (int) $row->timelocated,
        ]);
        $this->assertNull($this->row(2)->provider);
        $this->assertSame('none', $this->row(3)->provider);
        $this->assertSame('manual', $this->row(4)->provider);
    }

    /**
     * A thing whose location ran out takes a newer one of the same address, and keeps its place where there is none.
     *
     * @return void
     */
    public function test_a_location_that_ran_out_gives_way_to_a_newer_one(): void {
        $this->store(1, [], $this->google_choice());
        $this->clock->bump(30 * DAYSECS);
        $this->store(1);
        $row = $this->row(1);
        $this->assertSame(['google', 'ChIJrTLr-GyuEmsRBfy61i59si0'], [$row->provider, $row->placeid]);
        $this->assertSame(location::EXPIRED, $this->locate(1)->status);

        $this->store(2, [], $this->google_choice([], ['placeid' => 'ChIJnew']));
        $this->store(1);
        $this->assertSame(['ChIJnew', $this->row(2)->timeexpires], [$this->row(1)->placeid, $this->row(1)->timeexpires]);
        $this->assertTrue($this->locate(1)->is_located());
    }

    /**
     * An address chosen among the known ones brings no coordinates, and takes its twin's with the dates they had.
     *
     * The control is the same address searched at Google, which starts its own 29 days.
     *
     * @return void
     */
    public function test_an_address_used_again_does_not_date_its_location_again(): void {
        $this->store(1, [], $this->google_choice());
        $expires = (int) $this->row(1)->timeexpires;
        $typed = ['latitude' => '-23.1', 'longitude' => '-46.1', 'placeid' => ''];
        $this->store(2, ['street' => 'Rua Augusta'], $typed);
        $this->clock->bump(28 * DAYSECS);

        // What the form posts then: the parts, and boxes the choice left empty.
        $empty = ['latitude' => '', 'longitude' => '', 'placeid' => '', 'accuracy' => '', 'locatedfor' => '', 'consent' => false];
        foreach ([2, 3] as $id) {
            $this->store($id, [], $empty);
            $row = $this->row($id);
            $this->assertSame(['google', $expires, self::NOW], [
                $row->provider, (int) $row->timeexpires, (int) $row->timelocated,
            ]);
        }

        $this->store(4, [], $this->google_choice());
        $this->assertSame($expires + 28 * DAYSECS, (int) $this->row(4)->timeexpires);
    }

    /**
     * What a person located is not copied to a thing at the same address.
     *
     * @return void
     */
    public function test_a_home_is_not_copied_to_a_thing(): void {
        $this->store(1, [], $this->google_choice(), 55);
        $this->store(2);
        $this->assertNull($this->row(2)->provider);
        // Control: the same choice made for a thing is.
        $this->store(3, [], $this->google_choice());
        $this->store(4);
        $this->assertSame('google', $this->row(4)->provider);
    }

    /**
     * A postcode locates only when its addresses are near one another.
     *
     * @param int $spread The spread of the table.
     * @param string $postcode The postcode.
     * @param string $status What it comes to.
     * @return void
     */
    #[DataProvider('spreads')]
    public function test_the_spread_decides_what_a_postcode_is_worth(int $spread, string $postcode, string $status): void {
        $this->import([[$postcode, -23.5, -46.6, $spread]]);
        $this->store(1, ['postcode' => $postcode]);
        $location = $this->locate(1);
        $this->assertSame($status, $location->status);
        $this->assertSame([-23.5, -46.6, $spread, 'table'], [
            $location->latitude, $location->longitude, $location->spread, $location->provider,
        ]);
        $this->assertSame($status === location::LOCATED ? 'postcode' : 'city', $location->accuracy);
    }

    /**
     * Spreads around the limit, which is 2000 metres by default.
     *
     * @return array[] Name => spread, postcode, status.
     */
    public static function spreads(): array {
        return [
            'at the limit' => [2000, '01310200', location::LOCATED],
            'above it' => [2001, '01310200', location::CITY],
            'unknown, of a street' => [0, '01310200', location::LOCATED],
            'unknown, of a town' => [0, '13900000', location::CITY],
            'known, though it ends like a town' => [900, '01310000', location::LOCATED],
        ];
    }

    /**
     * The limit is the site's.
     *
     * @return void
     */
    public function test_the_largest_spread_is_a_setting(): void {
        $this->import([['01310200', -23.5, -46.6, 900]]);
        $this->store(1);
        $this->assertTrue($this->locate(1)->is_located());
        set_config('maxspread', 899, 'local_address');
        $this->assertFalse($this->locate(1)->is_located());
        $this->assertSame(location::CITY, $this->locate(1)->status);
    }

    /**
     * A town that only the table knows does not hide that Google can be asked again.
     *
     * @return void
     */
    public function test_a_town_does_not_replace_an_expired_building(): void {
        $this->import([['01310200', -23.5, -46.6, 9000]]);
        $this->store(1, [], $this->google_choice());
        $this->clock->bump(30 * DAYSECS);
        $this->assertSame(location::EXPIRED, $this->locate(1)->status);

        // Control: with no place to ask about, the town is all there is.
        global $DB;
        $DB->set_field('local_address_location', 'placeid', null, ['id' => $this->row(1)->id]);
        $this->assertSame(location::CITY, $this->locate(1)->status);
    }

    /**
     * A line changed behind the library's back is read by itself, and the row is left alone.
     *
     * @return void
     */
    public function test_a_line_without_its_row(): void {
        global $DB;
        $this->import([['01310200', -23.5, -46.6, 300], ['40020000', -12.97, -38.51, 1500]]);
        $this->store(1, [], ['latitude' => '-23.1', 'longitude' => '-46.1']);
        test_source::$lines[self::FIELD] = [
            1 => 'Praça da Sé, 1 - Centro, Salvador - BA, 40020-000, BR',
            2 => 'Praça da Sé, 1, Salvador, 40020000',
            3 => 'Somewhere',
            4 => '',
        ];
        $before = $DB->get_records('local_address_location');
        $locations = api::get_locations(self::COMPONENT, self::FIELD, [1, 2, 3, 4]);
        foreach ([1, 2] as $id) {
            $this->assertSame([location::LOCATED, 'table', -12.97, 'BA'], [
                $locations[$id]->status, $locations[$id]->provider, $locations[$id]->latitude, $locations[$id]->state,
            ]);
        }
        $this->assertSame(location::NOT_LOCATED, $locations[3]->status);
        $this->assertSame(location::NO_ADDRESS, $locations[4]->status);
        $this->assertEquals($before, $DB->get_records('local_address_location'));
    }

    /**
     * The parts come back as they were typed while the line is the same, and are guessed after that.
     *
     * @return void
     */
    public function test_the_parts_of_a_stored_line(): void {
        $address = $this->store(1);
        $line = $address->to_line();
        $read = api::get_address(self::COMPONENT, self::FIELD, 1, $line);
        $this->assertSame($address->get_parts(), $read->get_parts());

        $read = api::get_address(self::COMPONENT, self::FIELD, 1, 'Rua Nova, 3, Santos, 11010-000');
        $this->assertSame('Rua Nova, 3, Santos', $read->get('street'));
        $this->assertSame(['11010-000', 'SP', 'BR'], [$read->get('postcode'), $read->get('state'), $read->get('country')]);

        // A field with another country reads the same digits another way.
        test_source::$country = 'US';
        $this->assertSame('', api::get_address(self::COMPONENT, self::FIELD, 1, 'Rua Nova 3')->get('postcode'));
        $this->assertSame('US', api::get_address(self::COMPONENT, self::FIELD, 1, 'Rua Nova 3')->get('country'));
    }

    /**
     * Two saves of a new address at once end in one row, with the address of the last.
     *
     * The second one read the table before the first had written: the unique index refuses its row.
     *
     * @return void
     */
    public function test_two_saves_at_once_leave_one_row(): void {
        global $DB;
        $this->store(1, ['number' => '1']);
        $real = $DB;
        $late = new late_db($real, 'local_address_location');
        try {
            $DB = $late;
            $this->store(1, ['number' => '2'], $this->google_choice(['number' => '2']));
        } finally {
            $DB = $real;
        }
        $this->assertSame(0, $late->early);
        $rows = $DB->get_records('local_address_location');
        $this->assertCount(1, $rows);
        $this->assertSame(address::hash(test_source::$lines[self::FIELD][1]), reset($rows)->texthash);
        $this->assertTrue($this->locate(1)->is_located());
    }

    /**
     * An empty line leaves no row, and a field that goes takes only its own.
     *
     * @return void
     */
    public function test_forgetting(): void {
        global $DB;
        foreach ([1, 2, 3] as $id) {
            $this->store($id);
        }
        api::save(self::COMPONENT, self::FIELD + 1, 1, 0, 'Rua Nova, 3', address::from_line('Rua Nova, 3'));
        api::save('local_other', self::FIELD, 1, 0, 'Rua Nova, 3', address::from_line('Rua Nova, 3'));
        $this->assertSame(5, $DB->count_records('local_address_location'));

        api::save(self::COMPONENT, self::FIELD, 1, 0, '', address::from_parts([]));
        $this->assertFalse($this->row(1));
        $this->assertSame(4, $DB->count_records('local_address_location'));

        api::forget(self::COMPONENT, self::FIELD, 2);
        $this->assertFalse($this->row(2));
        $this->assertNotFalse($this->row(3));

        api::forget(self::COMPONENT, self::FIELD);
        $this->assertFalse($this->row(3));
        $this->assertSame(2, $DB->count_records('local_address_location'));
    }

    /**
     * What a person may type for a place of arrival.
     *
     * @param string $text The text.
     * @param string $status What it comes to.
     * @param float[]|null $point Where it is.
     * @return void
     */
    #[DataProvider('texts')]
    public function test_locating_a_text(string $text, string $status, ?array $point = null): void {
        $this->import([['01310200', -23.561, -46.656, 300], ['20040002', -22.906, -43.177, 5000]]);
        $location = api::locate_text($text, 'BR');
        $this->assertSame($status, $location->status);
        $this->assertSame($point, $location->latitude === null ? null : [$location->latitude, $location->longitude]);
    }

    /**
     * Texts and what they are.
     *
     * @return array[] Name => text, status, point.
     */
    public static function texts(): array {
        $here = [-23.516, -46.625];
        return [
            'dots' => ['-23.516, -46.625', location::LOCATED, $here],
            'dots, no space' => ['-23.516,-46.625', location::LOCATED, $here],
            'dots, only a space' => [' -23.5161  -46.6249 ', location::LOCATED, $here],
            'dots and a semicolon' => ['-23.516; -46.625', location::LOCATED, $here],
            'the minus of a word processor' => ["\u{2212}23.516, \u{2212}46.625", location::LOCATED, $here],
            'decimal commas' => ['-23,516, -46,625', location::LOCATED, $here],
            'decimal commas and a semicolon' => ['-23,516;-46,625', location::LOCATED, $here],
            'decimal commas and a space' => ['-23,516 -46,625', location::LOCATED, $here],
            'whole degrees' => ['-23, -46', location::LOCATED, [-23.0, -46.0]],
            'one number with a decimal comma' => ['23,51', location::NOT_LOCATED],
            'two ways to write a decimal' => ['-23.516, -46,625', location::NOT_LOCATED],
            'latitude out of range' => ['-93.516, -46.625', location::NOT_LOCATED],
            'longitude out of range' => ['-23.516, 190.5', location::NOT_LOCATED],
            'not a number' => ['NAN, NAN', location::NOT_LOCATED],
            'an exponent' => ['1e400, 2', location::NOT_LOCATED],
            'a postcode' => ['01310-200', location::LOCATED, [-23.561, -46.656]],
            'a postcode in digits' => ['01310200', location::LOCATED, [-23.561, -46.656]],
            'a postcode spread too wide' => ['20040-002', location::CITY, [-22.906, -43.177]],
            'a postcode nobody knows' => ['99999-999', location::NOT_LOCATED],
            'an address' => ['Avenida Paulista, 1578, São Paulo - SP, 01310-200', location::LOCATED, [-23.561, -46.656]],
            'an address with no postcode' => ['Avenida Paulista, 1578', location::NOT_LOCATED],
            'nothing' => ["  \n ", location::NO_ADDRESS],
        ];
    }

    /**
     * A text that names no country is read in the site's.
     *
     * @return void
     */
    public function test_locating_a_text_in_the_country_of_the_site(): void {
        $this->import([['10115', 52.532, 13.385, 800]], 'DE');
        $this->assertSame(location::NOT_LOCATED, api::locate_text('10115')->status);
        set_config('defaultcountry', 'DE', 'local_address');
        $this->assertSame([location::LOCATED, 'DE'], [api::locate_text('10115')->status, api::locate_text('10115')->country]);
        $this->assertSame(location::LOCATED, api::locate_text('Invalidenstraße 117, Berlin, 10115')->status);
        $this->assertSame(location::LOCATED, api::locate_text('Berlin 10115')->status);
        // A postcode after its state, short enough to be read as one word, and one shorter than a line would show.
        $this->import([['62704', 39.77, -89.68, 800]], 'US');
        $this->import([['101', 64.14, -21.93, 800]], 'IS');
        $this->assertSame([location::LOCATED, 'IL'], [
            api::locate_text('IL 62704', 'US')->status, api::locate_text('IL 62704', 'US')->state,
        ]);
        $this->assertSame(location::LOCATED, api::locate_text('123 Main St, Springfield, IL 62704', 'US')->status);
        $this->assertSame(location::NOT_LOCATED, api::locate_text('123 Main St, Springfield, IL 62705', 'US')->status);
        $this->assertSame(location::LOCATED, api::locate_text('101', 'IS')->status);
    }

    /**
     * Distances between known places, in whole metres.
     *
     * @return void
     */
    public function test_distance(): void {
        $at = fn(float $latitude, float $longitude): location => new location(location::LOCATED, $latitude, $longitude);
        // One degree of latitude is a 360th of the circumference.
        $this->assertSame(111195, api::distance($at(0.0, 0.0), $at(1.0, 0.0)));
        $this->assertSame(0, api::distance($at(-23.5, -46.6), $at(-23.5, -46.6)));
        // São Paulo to Rio de Janeiro: about 360 km.
        $this->assertEqualsWithDelta(360000, api::distance($at(-23.55, -46.633), $at(-22.906, -43.177)), 3000);
        // The far side of the globe is half its circumference, not an error of rounding.
        $this->assertSame(20015114, api::distance($at(0.0, 0.0), $at(0.0, 180.0)));

        $this->expectException(\coding_exception::class);
        api::distance($at(1.0, 1.0), new location(location::NOT_LOCATED));
    }

    /**
     * A question about nobody, about a component that has no addresses, or about many people.
     *
     * @return void
     */
    public function test_asking_for_many(): void {
        $this->assertSame([], api::get_locations(self::COMPONENT, self::FIELD, []));
        $none = api::get_locations('local_nothinghere', self::FIELD, [3]);
        $this->assertSame(location::NO_ADDRESS, $none[3]->status);
        $this->assertDebuggingCalled();

        $this->import([['01310200', -23.561, -46.656, 300]]);
        $line = address::from_parts(self::HOME)->to_line();
        $ids = range(1, 2500);
        test_source::$lines[self::FIELD] = array_fill_keys($ids, $line);
        $locations = api::get_locations(self::COMPONENT, self::FIELD, $ids);
        $this->assertSame($ids, array_keys($locations));
        $this->assertCount(2500, array_filter($locations, fn(location $location): bool => $location->is_located()));
        $this->assertSame(3, test_source::$calls);
    }

    /**
     * Whether Google may be asked again.
     *
     * @return void
     */
    public function test_can_refresh(): void {
        $this->assertFalse(api::can_refresh());
        set_config('serverkey', ' key ', 'local_address');
        $this->assertTrue(api::can_refresh());
        set_config('refreshlimit', 0, 'local_address');
        $this->assertFalse(api::can_refresh());
        set_config('refreshlimit', 5, 'local_address');
        $this->assertTrue(api::can_refresh());
        set_config('google', 0, 'local_address');
        $this->assertFalse(api::can_refresh());
    }

    /**
     * Only what expired, and still belongs to the address, is asked for again.
     *
     * @return void
     */
    public function test_request_refresh(): void {
        $this->store(1, [], $this->google_choice());
        $this->store(2, [], $this->google_choice());
        $this->store(3, [], ['latitude' => '-23.1', 'longitude' => '-46.1']);
        $this->clock->bump(30 * DAYSECS);
        $this->store(4, [], $this->google_choice());
        test_source::$lines[self::FIELD][2] = 'Another address, 1, BR';
        $ids = [1, 2, 3, 4, 5];
        $queued = fn(): array => \core\task\manager::get_adhoc_tasks(task\refresh_locations::class);

        // Without a key nothing is queued.
        $this->assertSame(0, api::request_refresh(self::COMPONENT, self::FIELD, $ids));
        $this->assertCount(0, $queued());

        set_config('serverkey', 'key', 'local_address');
        $this->assertSame(1, api::request_refresh(self::COMPONENT, self::FIELD, $ids));
        $tasks = $queued();
        $this->assertCount(1, $tasks);
        $this->assertEquals([1], reset($tasks)->get_custom_data()->instanceids);

        // Asked twice, queued once.
        $this->assertSame(1, api::request_refresh(self::COMPONENT, self::FIELD, $ids));
        $this->assertCount(1, $queued());
        $this->assertSame(0, api::request_refresh(self::COMPONENT, self::FIELD, [3, 4]));
    }
}
