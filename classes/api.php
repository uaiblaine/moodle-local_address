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

use local_address\local\coordinates;
use local_address\local\settings;
use local_address\local\store;
use local_address\local\usage;

/**
 * What the library does for other plugins. The only class they use by name.
 *
 * It answers any caller. Who may read an address, or a distance to it, is
 * decided by whoever calls, before calling: a consumer that lets somebody use
 * a distance and not read the address measures from {@see location::snap()}.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class api {
    /** @var int What this class offers; it grows when a caller may count on more. */
    public const VERSION = 1;

    /**
     * Where the addresses of some instances are.
     *
     * Nothing is written, no outside service is asked, and a location that ran
     * out is not returned even when no task has removed it yet.
     *
     * @param string $component The plugin that stores the addresses.
     * @param int $fieldid The field.
     * @param int[] $instanceids Users of a profile field, instances of a custom field.
     * @return location[] One for every id asked, keyed by it.
     */
    public static function get_locations(string $component, int $fieldid, array $instanceids): array {
        return store::get_locations($component, $fieldid, $instanceids);
    }

    /**
     * A place somebody typed: coordinates, a postcode, or the line of an address.
     *
     * Coordinates are read with a decimal point or a decimal comma, as long as
     * there is one way to read them: "23,51" is not two numbers.
     *
     * @param string $text The text.
     * @param string $country Two-letter code for a text that names none; the site's when empty.
     * @return location The location.
     */
    public static function locate_text(string $text, string $country = ''): location {
        $text = str_replace("\u{2212}", '-', address::clean_line($text));
        if ($text === '') {
            return new location(location::NO_ADDRESS);
        }
        $pair = self::split_coordinates($text);
        if ($pair) {
            $point = coordinates::read(...$pair);
            return $point
                ? new location(location::LOCATED, $point[0], $point[1], 'building', store::MANUAL)
                : new location(location::NOT_LOCATED);
        }
        $country = strtoupper($country ?: settings::get_default_country());
        $address = address::from_line($text, $country);
        // Digits, and nothing that an address would have more of: a postcode shorter than a line shows by itself.
        if ($address->get('postcode') === '' && preg_match('/^(?=.*\d)[a-z0-9][a-z0-9 -]{1,14}$/iD', $text)) {
            $address = address::from_parts(['postcode' => $text], $country);
        }
        return store::locate_address($address);
    }

    /**
     * The two numbers of a text that is a pair of coordinates.
     *
     * @param string $text The text, on one line.
     * @return string[]|null Latitude and longitude with a decimal point; null for any other text.
     */
    private static function split_coordinates(string $text): ?array {
        $between = '(\s*[;,]\s*|\s+)';
        if (preg_match('/^([+-]?\d{1,3},\d+)' . $between . '([+-]?\d{1,3},\d+)$/D', $text, $found)) {
            return [str_replace(',', '.', $found[1]), str_replace(',', '.', $found[3])];
        }
        if (!preg_match('/^([+-]?\d{1,3}(?:\.\d+)?)' . $between . '([+-]?\d{1,3}(?:\.\d+)?)$/D', $text, $found)) {
            return null;
        }
        [, $latitude, $separator, $longitude] = $found;
        if (!str_contains($latitude . $longitude, '.')) {
            // Whole degrees: a bare comma may be a decimal one, and a bare space may part two house numbers.
            $clear = trim($separator) !== '' && ($separator !== ',' || preg_match('/^[+-]/', $longitude));
            return $clear ? [$latitude, $longitude] : null;
        }
        return [$latitude, $longitude];
    }

    /**
     * The straight line between two locations.
     *
     * @param location $a One, with coordinates.
     * @param location $b The other, with coordinates.
     * @return int Whole metres.
     * @throws \coding_exception When one of them has no coordinates.
     */
    public static function distance(location $a, location $b): int {
        if ($a->latitude === null || $a->longitude === null || $b->latitude === null || $b->longitude === null) {
            throw new \coding_exception('A location without coordinates has no distance: ask is_located() first.');
        }
        return coordinates::distance($a->latitude, $a->longitude, $b->latitude, $b->longitude);
    }

    /**
     * Whether locations that ran out can be asked for again.
     *
     * @return bool True with Google switched on, a server key and room in this month's budget.
     */
    public static function can_refresh(): bool {
        return settings::is_google_enabled()
            && settings::get_server_key() !== ''
            && usage::get_requests(store::GOOGLE) < settings::get_refresh_limit();
    }

    /**
     * Queue the renewal of the locations that ran out, among some instances.
     *
     * Asking again before the task ran queues nothing twice and still counts.
     *
     * @param string $component The plugin that stores the addresses.
     * @param int $fieldid The field.
     * @param int[] $instanceids The instances.
     * @return int How many will be asked for, as far as the budget goes.
     */
    public static function request_refresh(string $component, int $fieldid, array $instanceids): int {
        if (!self::can_refresh()) {
            return 0;
        }
        $expired = array_keys(store::get_expired($component, $fieldid, $instanceids));
        sort($expired);
        foreach (array_chunk($expired, task\refresh_locations::SIZE) as $chunk) {
            task\refresh_locations::queue($component, $fieldid, $chunk);
        }
        return count($expired);
    }

    /**
     * Keep what a field just stored, and where it is. For field plugins only.
     *
     * Call it after the field's own row is written, with the line as it was
     * written, on every save, the unchanged ones included.
     *
     * The library cannot know who is asking, so the caller checks, before
     * calling: who may write the field; who may type coordinates, and leaves
     * them out of $choice where the field or the person may not; and who may
     * take back a removal, which is the person of the address and nobody in
     * their place, and leaves out 'restore' and 'consent' for anybody else.
     *
     * The keys of $choice are read as posted: 'remove'; a place of Google's
     * ('placeid', 'latitude', 'longitude', 'accuracy', 'locatedfor',
     * 'consent'), kept only whole, for this address and with Google switched
     * on; coordinates alone, which stay whatever happens to the address until
     * both come empty with another one, or 'remove' does; 'restore', which lets
     * an address whose location was removed be located again.
     *
     * An address chosen among the ones already typed is passed like any other,
     * with no coordinates: a thing takes the location another thing of the
     * field has for the same line, with the dates it had.
     *
     * @param string $component The plugin that stores the addresses.
     * @param int $fieldid The field.
     * @param int $instanceid The instance.
     * @param int $userid The person whose address it is, 0 for a thing.
     * @param string $line The stored line; an empty one deletes the row.
     * @param address $address The parts of the line.
     * @param array $choice What the form posted about the location.
     * @return void
     */
    public static function save(
        string $component,
        int $fieldid,
        int $instanceid,
        int $userid,
        string $line,
        address $address,
        array $choice = []
    ): void {
        if ($line === '') {
            store::clear($component, $fieldid, $instanceid);
            return;
        }
        store::save($component, $fieldid, $instanceid, $userid, $line, $address, $choice);
    }

    /**
     * The parts of a stored line. For field plugins only.
     *
     * They are the ones that were typed while the line is the same, and the
     * ones that can be recognised in it otherwise.
     *
     * @param string $component The plugin that stores the addresses.
     * @param int $fieldid The field.
     * @param int $instanceid The instance.
     * @param string $line The stored line.
     * @return address The address.
     */
    public static function get_address(string $component, int $fieldid, int $instanceid, string $line): address {
        return store::get_address($component, $fieldid, $instanceid, $line);
    }

    /**
     * Forget one instance, or a whole field. For field plugins only.
     *
     * @param string $component The plugin that stores the addresses.
     * @param int $fieldid The field.
     * @param int|null $instanceid The instance, null for every one.
     * @return void
     */
    public static function forget(string $component, int $fieldid, ?int $instanceid = null): void {
        store::forget($component, $fieldid, $instanceid);
    }
}
