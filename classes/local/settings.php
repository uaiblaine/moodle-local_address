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

/**
 * The settings of the library, as the code that uses them needs them.
 *
 * One reader for each, so that a value that was never saved, or was written
 * past the settings page, means the same everywhere.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class settings {
    /** @var int Requests a month to Google when the setting was never saved. */
    public const REFRESH_LIMIT = 10000;

    /** @var int Metres of spread up to which a postcode is a location, when the setting was never saved. */
    public const MAX_SPREAD = 2000;

    /**
     * The country of an address that names none and whose field names none.
     *
     * @return string Two-letter code, '' for none.
     */
    public static function get_default_country(): string {
        $country = get_config('local_address', 'defaultcountry');
        return $country === false ? self::get_site_country() : (string) $country;
    }

    /**
     * The country of the site.
     *
     * @return string Two-letter code, '' when the site names none: core keeps that as 0.
     */
    public static function get_site_country(): string {
        global $CFG;
        $country = (string) ($CFG->country ?? '');
        return array_key_exists($country, get_string_manager()->get_list_of_countries(true, 'en')) ? $country : '';
    }

    /**
     * Whether the browser may ask ViaCEP for the address of a Brazilian postcode.
     *
     * @return bool True unless it was switched off.
     */
    public static function is_viacep_enabled(): bool {
        return get_config('local_address', 'viacep') !== '0';
    }

    /**
     * Whether locations may come from Google.
     *
     * @return bool True when it was switched on.
     */
    public static function is_google_enabled(): bool {
        return (bool) get_config('local_address', 'google');
    }

    /**
     * The key the search box uses in the browser. Whoever opens the form can read it.
     *
     * @return string The key, '' for none.
     */
    public static function get_browser_key(): string {
        return trim((string) get_config('local_address', 'browserkey'));
    }

    /**
     * The key the server uses. It never leaves the server but to Google.
     *
     * @return string The key, '' for none.
     */
    public static function get_server_key(): string {
        return trim((string) get_config('local_address', 'serverkey'));
    }

    /**
     * How many requests a month the server may make to Google.
     *
     * @return int The limit; 0 for none at all.
     */
    public static function get_refresh_limit(): int {
        $limit = get_config('local_address', 'refreshlimit');
        return $limit === false ? self::REFRESH_LIMIT : max(0, (int) $limit);
    }

    /**
     * The largest spread, in metres, with which a postcode still says where an address is.
     *
     * @return int Metres.
     */
    public static function get_max_spread(): int {
        $spread = get_config('local_address', 'maxspread');
        return $spread === false ? self::MAX_SPREAD : max(0, (int) $spread);
    }
}
