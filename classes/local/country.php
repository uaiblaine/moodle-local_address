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
 * What the library knows of a country's addresses: its postcodes and its states.
 *
 * A country without rules of its own accepts any postcode and any state.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class country {
    /**
     * First and last five digits of the postcodes of each Brazilian state.
     *
     * @var array[] State => list of [first, last].
     */
    private const BRAZIL = [
        'AC' => [[69900, 69999]],
        'AL' => [[57000, 57999]],
        'AM' => [[69000, 69299], [69400, 69899]],
        'AP' => [[68900, 68999]],
        'BA' => [[40000, 48999]],
        'CE' => [[60000, 63999]],
        'DF' => [[70000, 72799], [73000, 73699]],
        'ES' => [[29000, 29999]],
        'GO' => [[72800, 72999], [73700, 76799]],
        'MA' => [[65000, 65999]],
        'MG' => [[30000, 39999]],
        'MS' => [[79000, 79999]],
        'MT' => [[78000, 78899]],
        'PA' => [[66000, 68899]],
        'PB' => [[58000, 58999]],
        'PE' => [[50000, 56999]],
        'PI' => [[64000, 64999]],
        'PR' => [[80000, 87999]],
        'RJ' => [[20000, 28999]],
        'RN' => [[59000, 59999]],
        'RO' => [[76800, 76999]],
        'RR' => [[69300, 69399]],
        'RS' => [[90000, 99999]],
        'SC' => [[88000, 89999]],
        'SE' => [[49000, 49999]],
        'SP' => [[1000, 19999]],
        'TO' => [[77000, 77999]],
    ];

    /** @var string The codes that end an address of the United States, one space between them. */
    private const UNITED_STATES = 'AK AL AR AZ CA CO CT DC DE FL GA HI IA ID IL IN KS KY LA MA MD ME MI MN MO MS MT NC ND NE '
        . 'NH NJ NM NV NY OH OK OR PA RI SC SD TN TX UT VA VT WA WI WV WY';

    /** @var string[] How the postcodes of some countries are written, as a regular expression that ignores case. */
    private const SHAPES = [
        'AR' => '[A-Z]?\d{4}(?:[A-Z]{3})?',
        'AU' => '\d{4}',
        'CA' => '[A-Z]\d[A-Z][ -]?\d[A-Z]\d',
        'CZ' => '\d{3} ?\d{2}',
        'GB' => '[A-Z]{1,2}\d[A-Z\d]? ?\d[A-Z]{2}',
        'GR' => '\d{3} ?\d{2}',
        'IE' => '[A-Z]\d[\dW] ?[A-Z\d]{4}',
        'NL' => '\d{4} ?[A-Z]{2}',
        'PT' => '\d{4}(?:[ -]?\d{3})?',
        'SE' => '\d{3} ?\d{2}',
        'SK' => '\d{3} ?\d{2}',
        'US' => '\d{5}(?:[ -]\d{4})?',
    ];

    /** @var int The fewest letters and digits a postcode has where its country has no shape. */
    private const SHORTEST = 4;

    /**
     * The states a country's addresses choose from.
     *
     * @param string $country Two-letter code.
     * @return string[] The codes, in alphabetical order; empty when the state is free text.
     */
    public static function get_states(string $country): array {
        return $country === 'BR' ? array_keys(self::BRAZIL) : [];
    }

    /**
     * The codes of the states that end an address of the country, as it is written on one line.
     *
     * @param string $country Two-letter code.
     * @return string[] The codes; empty where a line does not end that way, or nothing is known.
     */
    public static function get_line_states(string $country): array {
        return $country === 'US' ? explode(' ', self::UNITED_STATES) : self::get_states($country);
    }

    /**
     * The postcode in a line of the country.
     *
     * In Brazil it is known by its digits wherever it is. Elsewhere it ends the
     * line, with a comma before it or only a space.
     *
     * @param string $country Two-letter code, '' when unknown.
     * @param string $text The line without its country.
     * @return \stdClass|null Its 'text', the 'rest' of the line, and whether it stood 'apart', after a comma; or null.
     */
    public static function find_postcode(string $country, string $text): ?\stdClass {
        if ($country === 'BR') {
            return self::find_brazilian_postcode($text);
        }
        $any = '[A-Z0-9-]*\d[A-Z0-9-]*';
        $shape = self::SHAPES[$country] ?? $any;
        $found = [];
        if (!isset(self::SHAPES[$country]) && preg_match('/^(?:(.*)(,)\s*)?([^,]+)$/Du', $text, $found)) {
            // Letters may come before the digits, as in "VLT 1117": a word may not.
            $whole = preg_match("/^(?:[A-Z]{1,3} )?(?i:$any)(?: (?:(?i:$any)|[A-Z]{1,3}))?$/D", $found[3]);
            $found = $whole && strlen($found[3]) <= 16 ? $found : [];
        }
        if (!$found && !preg_match("/^(?:(.*?)(\s*,\s*|\s+))?($shape)$/Diu", $text, $found)) {
            return null;
        }
        [, $rest, $separator, $postcode] = $found;
        if (!isset(self::SHAPES[$country]) && strlen(self::postcode_key($postcode)) < self::SHORTEST) {
            return null;
        }
        return (object) ['text' => $postcode, 'rest' => $rest, 'apart' => $rest === '' || trim($separator) !== ''];
    }

    /**
     * The last eight digits of a line that read as a Brazilian postcode: a building number may come before them.
     *
     * @param string $text The line without its country.
     * @return \stdClass|null As {@see self::find_postcode()} returns it.
     */
    private static function find_brazilian_postcode(string $text): ?\stdClass {
        if (!preg_match_all('/(?<!\d)(\d{5})[-. ]?(\d{3})(?!\d)/', $text, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return null;
        }
        [[$postcode, $start], [$prefix], [$suffix]] = end($found);
        $before = substr($text, 0, $start);
        $after = substr($text, $start + strlen($postcode));
        $glue = preg_match('/[,-]\s*$/D', $before) || preg_match('/^\s*[,-]/', $after) ? ', ' : ' ';
        // One separator goes with the postcode, and no more: the rest is the person's.
        $before = preg_replace('/(?:\s*,|(?:^|\s+)-)?\s*$/D', '', $before, 1);
        $after = preg_replace('/^\s*(?:,|-(?=\s|$))?\s*/', '', $after);
        return (object) [
            'text' => $prefix . $suffix,
            'rest' => $before . ($before !== '' && $after !== '' ? $glue : '') . $after,
            'apart' => true,
        ];
    }

    /**
     * Whether an address of the country must have a postcode.
     *
     * @param string $country Two-letter code.
     * @return bool True when it must.
     */
    public static function needs_postcode(string $country): bool {
        return $country === 'BR';
    }

    /**
     * A postcode as the tables are keyed: letters and digits only, in upper case.
     *
     * @param string $postcode The postcode as written.
     * @return string The key; '' when nothing is left.
     */
    public static function postcode_key(string $postcode): string {
        return substr(strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $postcode)), 0, 16);
    }

    /**
     * A postcode as people write it in its country.
     *
     * @param string $country Two-letter code.
     * @param string $postcode The postcode as written.
     * @return string The usual spelling, or the text as it came where there is no rule or it does not fit.
     */
    public static function format_postcode(string $country, string $postcode): string {
        $key = self::postcode_key($postcode);
        if ($country === 'BR' && preg_match('/^\d{8}$/', $key)) {
            return substr($key, 0, 5) . '-' . substr($key, 5);
        }
        return trim($postcode);
    }

    /**
     * Whether a postcode can exist in its country.
     *
     * @param string $country Two-letter code.
     * @param string $postcode The postcode as written.
     * @return bool True when it can, and always where there is no rule.
     */
    public static function is_postcode(string $country, string $postcode): bool {
        return $country !== 'BR' || self::get_state_of($country, $postcode) !== '';
    }

    /**
     * The state a postcode belongs to.
     *
     * @param string $country Two-letter code.
     * @param string $postcode The postcode as written.
     * @return string The state's code, '' when unknown or when there is no such postcode.
     */
    public static function get_state_of(string $country, string $postcode): string {
        $key = self::postcode_key($postcode);
        if ($country !== 'BR' || !preg_match('/^\d{8}$/', $key)) {
            return '';
        }
        $prefix = (int) substr($key, 0, 5);
        foreach (self::BRAZIL as $state => $ranges) {
            foreach ($ranges as [$first, $last]) {
                if ($prefix >= $first && $prefix <= $last) {
                    return $state;
                }
            }
        }
        return '';
    }

    /**
     * Whether a postcode is the one of a whole town, as far as its spelling tells.
     *
     * Only for a table that does not say how spread a postcode is.
     *
     * @param string $country Two-letter code.
     * @param string $postcode The postcode as written.
     * @return bool True for a general postcode.
     */
    public static function is_town_postcode(string $country, string $postcode): bool {
        return $country === 'BR' && str_ends_with(self::postcode_key($postcode), '000');
    }
}
