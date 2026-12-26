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

use local_address\address;
use local_address\location;
use local_address\source;

/**
 * The rows that say where an address is: what is kept of a choice, and what a row is worth when it is read.
 *
 * Nothing here asks who is asking: see {@see \local_address\api}.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class store {
    /** @var string The table. */
    private const TABLE = 'local_address_location';

    /** @var string A location of Google's. */
    public const GOOGLE = 'google';

    /** @var string Coordinates somebody typed. */
    public const MANUAL = 'manual';

    /** @var string The person removed the location. */
    public const NONE = 'none';

    /** @var string A postcode table. Never in a row: the table is read each time. */
    public const POSTCODES = 'table';

    /** @var int Days a coordinate of Google's may be kept: its terms allow 30. */
    public const GOOGLE_DAYS = 29;

    /** @var int How many ids go in one query. */
    private const CHUNK = 1000;

    /** @var array What a row says when it has no location. */
    private const NOWHERE = [
        'placeid' => null,
        'timeplace' => 0,
        'latitude' => null,
        'longitude' => null,
        'accuracy' => null,
        'provider' => null,
        'timelocated' => 0,
        'timeexpires' => 0,
        'timeconsent' => 0,
    ];

    /**
     * The class that reads the addresses of a component.
     *
     * @param string $component The plugin that stores them.
     * @return string|null The class, a {@see source}; null when the component stores no addresses.
     */
    public static function get_source(string $component): ?string {
        $class = $component . '\address_source';
        $known = preg_match('/^[a-z][a-z0-9_]*$/D', $component) && class_exists($class) && is_subclass_of($class, source::class);
        return $known ? $class : null;
    }

    /**
     * The rows of some instances.
     *
     * @param string $component The plugin that stores the text.
     * @param int $fieldid The field.
     * @param int[] $instanceids At most CHUNK of them.
     * @return \stdClass[] The rows by instance id.
     */
    private static function get_rows(string $component, int $fieldid, array $instanceids): array {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal($instanceids, SQL_PARAMS_NAMED);
        return $DB->get_records_select(
            self::TABLE,
            "component = :component AND fieldid = :fieldid AND instanceid $insql",
            $params + ['component' => $component, 'fieldid' => $fieldid],
            '',
            'instanceid, id, texthash, country, postcode, state, placeid, latitude, longitude, accuracy, provider, timeexpires'
        );
    }

    /**
     * Where the addresses of some instances are.
     *
     * @param string $component The plugin that stores the text.
     * @param int $fieldid The field.
     * @param int[] $instanceids The instances.
     * @return location[] One for every instance, in the same order, keyed by it.
     */
    public static function get_locations(string $component, int $fieldid, array $instanceids): array {
        $instanceids = array_values(array_unique(array_map('intval', $instanceids)));
        $locations = array_fill_keys($instanceids, new location(location::NO_ADDRESS));
        if (!$instanceids) {
            return [];
        }
        $source = self::get_source($component);
        if (!$source) {
            debugging("local_address: '$component' has no address_source.", DEBUG_DEVELOPER);
            return $locations;
        }
        $country = $source::get_country($fieldid) ?: settings::get_default_country();
        foreach (array_chunk($instanceids, self::CHUNK) as $chunk) {
            $locations = self::locate_chunk($component, $fieldid, $chunk, $source, $country) + $locations;
        }
        return array_replace(array_flip($instanceids), $locations);
    }

    /**
     * Where the addresses of one chunk of instances are.
     *
     * @param string $component The plugin that stores the text.
     * @param int $fieldid The field.
     * @param int[] $instanceids At most CHUNK of them.
     * @param string $source The class that reads the lines.
     * @param string $country The country of a line that names none.
     * @return location[] One for every instance with an address.
     */
    private static function locate_chunk(
        string $component,
        int $fieldid,
        array $instanceids,
        string $source,
        string $country
    ): array {
        $locations = [];
        $pending = [];
        $towns = [];
        $rows = self::get_rows($component, $fieldid, $instanceids);
        foreach ($source::get_lines($fieldid, $instanceids) as $id => $line) {
            if ($line === '') {
                continue;
            }
            $row = $rows[$id] ?? null;
            if (!$row || $row->texthash !== address::hash($line)) {
                $address = address::from_line($line, $country);
                $row = (object) [
                    // A removal is of the person and not of one text: it outlives a line changed by any route.
                    'provider' => $row && $row->provider === self::NONE ? self::NONE : null,
                    'country' => $address->get('country'),
                    'postcode' => country::postcode_key($address->get('postcode')),
                    'state' => $address->get('state'),
                ];
            }
            $location = self::read_row($row);
            if ($location && $location->status !== location::CITY) {
                $locations[$id] = $location;
            } else {
                // A town is worth less than its postcode, when a table knows it.
                $towns[$id] = $location;
                $pending[$id] = $row;
            }
        }
        $found = self::look_up($pending);
        foreach ($pending as $id => $row) {
            $location = self::read_postcode($row, $found[(string) $row->country][(string) $row->postcode] ?? null);
            if (!$location->is_located() && $towns[$id]) {
                $location = $towns[$id];
            } else if (!$location->is_located() && self::is_expired($row) && (string) $row->placeid !== '') {
                $location = new location(
                    location::EXPIRED,
                    country: (string) $row->country,
                    state: (string) $row->state
                );
            }
            $locations[$id] = $location;
        }
        return $locations;
    }

    /**
     * Where one address is, by its postcode alone.
     *
     * @param address $address The address.
     * @return location The location.
     */
    public static function locate_address(address $address): location {
        $row = (object) [
            'country' => $address->get('country'),
            'postcode' => country::postcode_key($address->get('postcode')),
            'state' => $address->get('state'),
        ];
        $found = self::look_up([$row]);
        return self::read_postcode($row, $found[$row->country][$row->postcode] ?? null);
    }

    /**
     * The postcode table for some addresses.
     *
     * @param \stdClass[] $rows Objects with a country and a postcode.
     * @return \stdClass[][] The entries by country and postcode.
     */
    private static function look_up(array $rows): array {
        $wanted = [];
        foreach ($rows as $row) {
            if ((string) $row->country !== '' && (string) $row->postcode !== '') {
                $wanted[$row->country][] = (string) $row->postcode;
            }
        }
        $found = [];
        foreach ($wanted as $country => $codes) {
            $found[$country] = postcodes::lookup($country, $codes);
        }
        return $found;
    }

    /**
     * What a row says by itself, without the postcode table.
     *
     * @param \stdClass $row The row, or an object without a provider for an address with none.
     * @return location|null The location; null when the table has to answer.
     */
    private static function read_row(\stdClass $row): ?location {
        $provider = $row->provider ?? null;
        $country = (string) $row->country;
        $state = (string) $row->state;
        if ($provider === self::NONE) {
            return new location(location::REMOVED, country: $country, state: $state);
        }
        if ($provider === null || $row->latitude === null || $row->longitude === null || self::is_expired($row)) {
            return null;
        }
        return new location(
            $row->accuracy === 'city' ? location::CITY : location::LOCATED,
            (float) $row->latitude,
            (float) $row->longitude,
            (string) $row->accuracy,
            $provider,
            0,
            $country,
            $state
        );
    }

    /**
     * Whether a row holds a location of Google's that may no longer be used.
     *
     * One that says it never expires is expired too: nothing of Google's is kept for good.
     *
     * @param \stdClass $row The row.
     * @return bool True when it ran out.
     */
    private static function is_expired(\stdClass $row): bool {
        return ($row->provider ?? null) === self::GOOGLE
            && (int) $row->timeexpires <= \core\di::get(\core\clock::class)->time();
    }

    /**
     * What an entry of the postcode table is worth for an address.
     *
     * @param \stdClass $row An object with the country, the postcode and the state of the address.
     * @param \stdClass|null $entry The entry, null when the table has none.
     * @return location The location.
     */
    private static function read_postcode(\stdClass $row, ?\stdClass $entry): location {
        $country = (string) $row->country;
        $state = (string) $row->state;
        if (!$entry) {
            return new location(location::NOT_LOCATED, country: $country, state: $state);
        }
        $spread = (int) $entry->spread;
        $near = $spread > 0
            ? $spread <= settings::get_max_spread()
            : !country::is_town_postcode($country, (string) $row->postcode);
        return new location(
            $near ? location::LOCATED : location::CITY,
            (float) $entry->latitude,
            (float) $entry->longitude,
            $near ? 'postcode' : 'city',
            self::POSTCODES,
            $spread,
            $country,
            $state
        );
    }

    /**
     * The parts of a stored line.
     *
     * @param string $component The plugin that stores the text.
     * @param int $fieldid The field.
     * @param int $instanceid The instance.
     * @param string $line The stored line.
     * @return address The address.
     */
    public static function get_address(string $component, int $fieldid, int $instanceid, string $line): address {
        global $DB;
        $row = $DB->get_record(
            self::TABLE,
            ['component' => $component, 'fieldid' => $fieldid, 'instanceid' => $instanceid],
            'id, texthash, partsjson'
        );
        $address = $row && $row->texthash === address::hash($line) ? self::read_parts($row) : null;
        if ($address) {
            return $address;
        }
        $source = self::get_source($component);
        return address::from_line($line, ($source ? $source::get_country($fieldid) : '') ?: settings::get_default_country());
    }

    /**
     * The address a row was written for.
     *
     * @param \stdClass $row The row.
     * @return address|null The address; null when the row does not say.
     */
    private static function read_parts(\stdClass $row): ?address {
        $parts = json_decode((string) $row->partsjson, true);
        return is_array($parts) ? address::from_parts($parts) : null;
    }

    /**
     * Keep an address and what was chosen for it.
     *
     * @param string $component The plugin that stores the text.
     * @param int $fieldid The field.
     * @param int $instanceid The instance.
     * @param int $userid The person whose address it is, 0 for a thing.
     * @param string $line The stored line, not empty.
     * @param address $address Its parts.
     * @param array $choice The location keys of the form, as they were posted.
     * @return void
     * @throws \dml_exception When the row cannot be written.
     */
    public static function save(
        string $component,
        int $fieldid,
        int $instanceid,
        int $userid,
        string $line,
        address $address,
        array $choice
    ): void {
        global $DB;
        $key = ['component' => $component, 'fieldid' => $fieldid, 'instanceid' => $instanceid];
        $new = [
            'userid' => $userid,
            'texthash' => address::hash($line),
            'country' => $address->get('country'),
            'postcode' => country::postcode_key($address->get('postcode')),
            'state' => $address->get('state'),
            'partsjson' => json_encode($address->get_parts(), JSON_UNESCAPED_UNICODE),
        ];
        $row = $DB->get_record(self::TABLE, $key);
        if (!$row) {
            $place = self::decide(null, $address, $choice);
            $place = $place === self::NOWHERE ? self::copy_place($key, $new) : $place;
            try {
                $DB->insert_record(self::TABLE, (object) ($key + $new + $place + self::NOWHERE + [
                    'timemodified' => \core\di::get(\core\clock::class)->time(),
                ]));
                return;
            } catch (\dml_write_exception $e) {
                // The same address was saved twice at once, and the other one was first.
                $row = $DB->get_record(self::TABLE, $key);
                if (!$row) {
                    throw $e;
                }
            }
        }
        $place = self::decide($row, $address, $choice);
        if ($place === self::NOWHERE || (!$place && ($row->provider === null || self::is_expired($row)))) {
            // An expired row with no twin keeps its place, which can be asked about again.
            $place = self::copy_place($key, $new) + $place;
        }
        $new += $place;
        $changed = array_filter(
            $new,
            fn($value, string $name): bool => is_float($value)
                ? $value !== (float) $row->$name
                : (string) $value !== (string) $row->$name,
            ARRAY_FILTER_USE_BOTH
        );
        if ($changed) {
            $DB->update_record(self::TABLE, (object) (['id' => $row->id] + $new + [
                'timemodified' => \core\di::get(\core\clock::class)->time(),
            ]));
        }
    }

    /**
     * The location another thing of the same field has for the same address, with its own expiry.
     *
     * A campus is searched once, however many groups are there, and Google's
     * answer about it ends for all of them on the day it would for the first.
     * Only things share it: what a person let the site know of their home
     * stays theirs.
     *
     * @param array $key The component, the field and the instance being saved.
     * @param array $new What is being saved: at least 'userid' and 'texthash'.
     * @return array The columns of the location, none when no other thing has one.
     */
    private static function copy_place(array $key, array $new): array {
        global $DB;
        if ($new['userid'] !== 0) {
            return [];
        }
        $twins = $DB->get_records_select(
            self::TABLE,
            'component = :component AND fieldid = :fieldid AND texthash = :texthash AND userid = 0
                AND instanceid <> :instanceid AND latitude IS NOT NULL
                AND (provider = :manual OR (provider = :google AND timeexpires > :now))',
            $key + [
                'texthash' => $new['texthash'],
                'manual' => self::MANUAL,
                'google' => self::GOOGLE,
                'now' => \core\di::get(\core\clock::class)->time(),
            ],
            'timelocated DESC, id DESC',
            implode(', ', ['id', ...array_keys(self::NOWHERE)]),
            0,
            1
        );
        $twin = reset($twins);
        return $twin ? array_intersect_key((array) $twin, self::NOWHERE) : [];
    }

    /**
     * What the location of a row becomes.
     *
     * @param \stdClass|null $row The row as it is, null for a new one.
     * @param address $address The address that is being saved.
     * @param array $choice The location keys of the form, as they were posted.
     * @return array The columns to write; none when the location stays as it is.
     */
    private static function decide(?\stdClass $row, address $address, array $choice): array {
        $now = \core\di::get(\core\clock::class)->time();
        if (self::is_ticked($choice, 'remove')) {
            return ['provider' => self::NONE] + self::NOWHERE;
        }
        $point = coordinates::read($choice['latitude'] ?? null, $choice['longitude'] ?? null);
        // What the row already has, posted back or typed again.
        $echo = $point && $row && $row->latitude !== null
            && $point === [(float) $row->latitude, (float) $row->longitude];
        $placeid = $choice['placeid'] ?? '';
        if ($placeid !== '' && $placeid !== null) {
            if ($point && self::is_google_choice($choice, $address)) {
                if ($echo && $row->provider === self::GOOGLE && $row->placeid === $placeid && !self::is_expired($row)) {
                    // Google was not asked again, so its answer does not last longer. After it ran out, the same place
                    // chosen again is a new answer.
                    return [];
                }
                return [
                    'placeid' => $placeid,
                    'timeplace' => $now,
                    'latitude' => $point[0],
                    'longitude' => $point[1],
                    'accuracy' => $choice['accuracy'],
                    'provider' => self::GOOGLE,
                    'timelocated' => $now,
                    'timeexpires' => $now + self::GOOGLE_DAYS * DAYSECS,
                    'timeconsent' => $now,
                ];
            }
        } else if ($point && !($echo && $row->provider === self::GOOGLE)) {
            // Coordinates of Google's that come back without their place are not typed: they would never
            // expire, and that holds for as long as the row still has them, run out or not.
            return $echo ? [] : [
                'latitude' => $point[0],
                'longitude' => $point[1],
                'accuracy' => 'building',
                'provider' => self::MANUAL,
                'timelocated' => $now,
            ] + self::NOWHERE;
        }
        if ($row && $row->provider === self::NONE) {
            return self::is_ticked($choice, 'consent') || self::is_ticked($choice, 'restore') ? self::NOWHERE : [];
        }
        $old = $row ? self::read_parts($row) : null;
        if ($old && $old->location_key() === $address->location_key()) {
            return [];
        }
        // Typed coordinates are read beside the address, so whoever changes it decides on them. A line that comes
        // by another route says nothing of them.
        $emptied = ($choice['latitude'] ?? null) === '' && ($choice['longitude'] ?? null) === '';
        return $row && $row->provider === self::MANUAL && !$emptied ? [] : self::NOWHERE;
    }

    /**
     * Whether a posted choice of a place at Google is whole, agreed to and for this address.
     *
     * @param array $choice The posted keys.
     * @param address $address The address that is being saved.
     * @return bool True when it may be kept.
     */
    private static function is_google_choice(array $choice, address $address): bool {
        return settings::is_google_enabled()
            && self::is_ticked($choice, 'consent')
            && self::is_placeid($choice['placeid'])
            && in_array($choice['accuracy'] ?? null, location::ACCURACIES, true)
            && ($choice['locatedfor'] ?? null) === $address->location_key();
    }

    /**
     * Whether a value reads as a place ID. It goes in the address of a request.
     *
     * @param mixed $value The value.
     * @return bool True when it does.
     */
    public static function is_placeid($value): bool {
        return is_string($value) && preg_match('/^[A-Za-z0-9_-]{1,512}$/D', $value);
    }

    /**
     * Whether a posted key says yes.
     *
     * @param array $choice The posted keys.
     * @param string $name The key.
     * @return bool True for a single value other than '' and '0'.
     */
    private static function is_ticked(array $choice, string $name): bool {
        $value = $choice[$name] ?? null;
        return is_scalar($value) && (bool) $value;
    }

    /**
     * Delete the row of one instance, or every row of a field.
     *
     * @param string $component The plugin that stores the text.
     * @param int $fieldid The field.
     * @param int|null $instanceid The instance, null for all.
     * @return void
     */
    public static function forget(string $component, int $fieldid, ?int $instanceid): void {
        global $DB;
        $key = ['component' => $component, 'fieldid' => $fieldid];
        // One statement on the unique index, however many rows the field has.
        $DB->delete_records(self::TABLE, $instanceid === null ? $key : $key + ['instanceid' => $instanceid]);
    }

    /**
     * What happens to a row when its address is emptied.
     *
     * The row goes, except for a person who removed their location: that stays,
     * with nothing of the address, or whoever emptied the field and typed the
     * address again would have taken the removal back for them.
     *
     * @param string $component The plugin that stores the addresses.
     * @param int $fieldid The field.
     * @param int $instanceid The instance.
     * @return void
     */
    public static function clear(string $component, int $fieldid, int $instanceid): void {
        global $DB;
        $key = ['component' => $component, 'fieldid' => $fieldid, 'instanceid' => $instanceid];
        $row = $DB->get_record(self::TABLE, $key, 'id, userid, provider');
        if (!$row || !(int) $row->userid || $row->provider !== self::NONE) {
            self::forget($component, $fieldid, $instanceid);
            return;
        }
        $DB->update_record(self::TABLE, (object) [
            'id' => $row->id,
            'texthash' => address::hash(''),
            'country' => null,
            'postcode' => null,
            'state' => null,
            'partsjson' => null,
            'timemodified' => \core\di::get(\core\clock::class)->time(),
        ]);
    }

    /**
     * Delete every address of some people.
     *
     * @param int[] $userids The people.
     * @return void
     */
    public static function forget_users(array $userids): void {
        global $DB;
        // The rows of things carry 0.
        $userids = array_filter(array_map('intval', $userids), fn(int $userid): bool => $userid > 0);
        foreach (array_chunk($userids, self::CHUNK) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
            $DB->delete_records_select(self::TABLE, "userid $insql", $params);
        }
    }

    /**
     * The rows whose location of Google's ran out and may be asked for again.
     *
     * A row whose text changed meanwhile is left out: nobody asks where an address is that nobody has.
     *
     * @param string $component The plugin that stores the text.
     * @param int $fieldid The field.
     * @param int[] $instanceids The instances.
     * @return \stdClass[] The rows by instance id.
     */
    public static function get_expired(string $component, int $fieldid, array $instanceids): array {
        $source = self::get_source($component);
        if (!$source) {
            return [];
        }
        $expired = [];
        foreach (array_chunk(array_unique(array_map('intval', $instanceids)), self::CHUNK) as $chunk) {
            $rows = array_filter(
                self::get_rows($component, $fieldid, $chunk),
                fn(\stdClass $row): bool => self::is_expired($row) && self::is_placeid($row->placeid)
            );
            $lines = $rows ? $source::get_lines($fieldid, array_keys($rows)) : [];
            foreach ($rows as $id => $row) {
                if (isset($lines[$id]) && address::hash($lines[$id]) === $row->texthash) {
                    $expired[$id] = $row;
                }
            }
        }
        return $expired;
    }

    /**
     * Write what Google answered about an expired row.
     *
     * The row is written only as it was when the question was asked: a new
     * address, a new choice or a removal made meanwhile stands.
     *
     * @param \stdClass $row A row of {@see self::get_expired()}.
     * @param array $columns The columns to write.
     * @return void
     */
    private static function write_answer(\stdClass $row, array $columns): void {
        global $DB;
        $columns['timemodified'] = \core\di::get(\core\clock::class)->time();
        $sets = implode(', ', array_map(fn(string $name): string => "$name = :$name", array_keys($columns)));
        $DB->execute(
            'UPDATE {' . self::TABLE . "} SET $sets
              WHERE id = :rowid AND texthash = :oldhash AND provider = :oldprovider
                    AND placeid = :oldplace AND timeexpires = :oldexpires",
            $columns + [
                'rowid' => $row->id,
                'oldhash' => $row->texthash,
                'oldprovider' => self::GOOGLE,
                'oldplace' => $row->placeid,
                'oldexpires' => $row->timeexpires,
            ]
        );
    }

    /**
     * Renew an expired row.
     *
     * The same place is as exact as it was: the browser is told what a place is, and the server only how its
     * coordinates were made, which may say less.
     *
     * @param \stdClass $row A row of {@see self::get_expired()}.
     * @param float $latitude Degrees.
     * @param float $longitude Degrees.
     * @param string $accuracy One of the accuracies of a location, for a place that has another ID now.
     * @param string $placeid The place ID Google now has for the place.
     * @return void
     */
    public static function renew(\stdClass $row, float $latitude, float $longitude, string $accuracy, string $placeid): void {
        $now = \core\di::get(\core\clock::class)->time();
        self::write_answer($row, [
            'placeid' => $placeid,
            'timeplace' => $now,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'accuracy' => $placeid === $row->placeid && $row->accuracy !== null ? $row->accuracy : $accuracy,
            'timelocated' => $now,
            'timeexpires' => $now + self::GOOGLE_DAYS * DAYSECS,
        ]);
    }

    /**
     * Forget a place that no longer exists at Google.
     *
     * @param \stdClass $row A row of {@see self::get_expired()}.
     * @return void
     */
    public static function drop_place(\stdClass $row): void {
        self::write_answer($row, self::NOWHERE);
    }

    /**
     * Delete every coordinate of Google's that ran out, keeping the place it came from and how exact it was.
     *
     * @return int How many there were.
     */
    public static function expire(): int {
        global $DB;
        $where = 'provider = :provider AND timeexpires <= :now AND latitude IS NOT NULL';
        $params = ['provider' => self::GOOGLE, 'now' => \core\di::get(\core\clock::class)->time()];
        $count = $DB->count_records_select(self::TABLE, $where, $params);
        if ($count) {
            $DB->execute(
                'UPDATE {' . self::TABLE . "} SET latitude = NULL, longitude = NULL WHERE $where",
                $params
            );
        }
        return $count;
    }
}
