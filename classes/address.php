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

use local_address\local\country;

/**
 * A postal address in parts, and the one line that is stored of it. A read-only value.
 *
 * The line is what a field keeps; the parts travel in the library's own table
 * and are found again by the line's hash.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class address {
    /** @var int[] The parts, in the order of a form, with the longest text each one keeps. */
    public const PARTS = [
        'country' => 2,
        'postcode' => 16,
        'state' => 64,
        'city' => 100,
        'district' => 100,
        'street' => 255,
        'number' => 20,
        'complement' => 100,
    ];

    /** @var string What the number says when the building has none, in any language. */
    public const NO_NUMBER = 's/n';

    /**
     * Constructor. Use a named one: only {@see self::from_parts()} cleans what it is given.
     *
     * @param string[] $parts Every key of PARTS.
     */
    private function __construct(
        /** @var string[] The parts, all present, '' for an absent one. */
        private readonly array $parts
    ) {
    }

    /**
     * An address from parts of any origin.
     *
     * Every part is plain text on one line, bounded; an unknown key is ignored.
     *
     * @param array $parts Part => text.
     * @param string $country The country when the parts name none.
     * @return self The address.
     */
    public static function from_parts(array $parts, string $country = ''): self {
        $clean = [];
        foreach (self::PARTS as $name => $length) {
            $value = $parts[$name] ?? '';
            $value = is_scalar($value) ? fix_utf8((string) $value) : '';
            $value = trim(preg_replace('/[\s\p{Cc}]+/u', ' ', $value) ?? '');
            $clean[$name] = trim(\core_text::substr($value, 0, $length));
        }
        $code = strtoupper($clean['country'] !== '' ? $clean['country'] : $country);
        $clean['country'] = preg_match('/^[A-Z]{2}$/', $code) ? $code : '';
        $clean['postcode'] = country::format_postcode($clean['country'], $clean['postcode']);
        if (country::get_states($clean['country'])) {
            $clean['state'] = strtoupper($clean['state']);
        }
        $address = new self($clean);
        // The country a form presets is not an address by itself.
        return $address->is_empty()
            ? new self(['country' => $clean['country']] + array_fill_keys(array_keys(self::PARTS), ''))
            : $address;
    }

    /**
     * An address from its line, when nothing else is known of it.
     *
     * The country, the postcode and the state are recognised, and the city
     * written before a state as "<city> - <state>". Each leaves the street,
     * which keeps the rest whole: the line of a valid address comes back from
     * these parts as it was.
     *
     * Where the lines of $country end in a state (Brazil, the United States),
     * a final code that is a state of it is one, though a country may have the
     * same letters. Whoever knows the country passes parts, not a line.
     *
     * @param string $line The stored or imported text.
     * @param string $country The country when the line names none.
     * @return self The address.
     */
    public static function from_line(string $line, string $country = ''): self {
        $line = self::clean_line($line);
        $country = strtoupper($country);
        $parts = [];
        if (
            preg_match('/^(.*),\s*([A-Z]{2})$/Du', $line, $found)
            && array_key_exists($found[2], get_string_manager()->get_list_of_countries(true, 'en'))
            && !in_array($found[2], country::get_line_states($country), true)
        ) {
            [, $line, $parts['country']] = $found;
        }
        $code = $parts['country'] ?? $country;
        $postcode = country::find_postcode($code, $line);
        if ($postcode) {
            $line = $postcode->rest;
            $parts['postcode'] = $postcode->text;
        }
        // In "IL 62704" the postcode has no comma before it: only then may a state have none either.
        $separators = '\s+-\s*|\s*,\s*' . ($postcode && !$postcode->apart ? '|\s+' : '');
        if (
            preg_match("/^(?:(.*?)($separators))?([A-Z]{2})$/Du", $line, $found)
            && in_array($found[3], country::get_line_states($code), true)
        ) {
            $parts['state'] = $found[3];
            $line = $found[1];
            if (trim($found[2]) === '-') {
                [$line, $parts['city']] = self::split_city($line);
            }
        }
        $parts += self::spread($line, $code, isset($parts['state']));
        $parts['state'] ??= country::get_state_of($code, $parts['postcode'] ?? '');
        return self::from_parts($parts, $country);
    }

    /**
     * The city at the end of a text that a state followed.
     *
     * @param string $text The text before the state.
     * @return string[] The text without the city, and the city; '' when the end does not read as one.
     */
    private static function split_city(string $text): array {
        $comma = strrpos($text, ', ');
        $comma = $comma === false ? strrpos($text, ',') : $comma;
        $city = $comma === false ? $text : ltrim(substr($text, $comma + 1));
        $rest = $comma === false ? '' : substr($text, 0, $comma);
        $dash = strrpos($city, ' - ');
        if ($dash !== false && ($comma === false || preg_match('/^\d/', $city))) {
            // The number of the building or the district is written before it, and no comma after them.
            $rest = substr($text, 0, strrpos($text, ' - '));
            $city = substr($city, $dash + 3);
        }
        $iscity = preg_match('/\p{L}/u', $city) && \core_text::strlen($city) <= self::PARTS['city'];
        return $iscity ? [$rest, $city] : [$text, ''];
    }

    /**
     * The parts that keep a text longer than a street.
     *
     * A text that fits stays whole in the street. A longer one is parted where
     * {@see self::to_line()} would have joined it, so that nothing is cut from
     * a line this class wrote.
     *
     * @param string $text What is left of a line.
     * @param string $country The country of the line, '' when unknown.
     * @param bool $hastown Whether the state, with its city, was already taken out of it.
     * @return string[] Part => text.
     */
    private static function spread(string $text, string $country, bool $hastown): array {
        if (\core_text::strlen($text) <= self::PARTS['street']) {
            return ['street' => $text];
        }
        $town = [];
        $rest = $text;
        $comma = $hastown ? false : strrpos($text, ', ');
        if ($comma !== false) {
            $town = explode(' - ', substr($text, $comma + 2));
            // Where a state is one of a list, what was not recognised as one is none.
            $state = count($town) > 1 && !country::get_states($country) ? array_pop($town) : '';
            $town = ['city' => implode(' - ', $town)] + ($state === '' ? [] : ['state' => $state]);
            $rest = substr($text, 0, $comma);
        }
        foreach ($town as $name => $value) {
            if (\core_text::strlen($value) > self::PARTS[$name]) {
                [$town, $rest] = [[], $text];
                break;
            }
        }
        $place = self::part_place($rest, ['district' => ' - ', 'complement' => ', ', 'number' => ', ']);
        return $place === null ? ['street' => $text] : $town + $place;
    }

    /**
     * Part a text from its end until what is left fits in the street.
     *
     * @param string $text The text.
     * @param string[] $separators What joins each part that may still be taken, last part first.
     * @return string[]|null Part => text; null when it cannot be done without cutting.
     */
    private static function part_place(string $text, array $separators): ?array {
        $left = \core_text::strlen($text);
        if ($left <= self::PARTS['street']) {
            return ['street' => $text];
        }
        $room = self::PARTS['street'];
        foreach ($separators as $name => $separator) {
            $room += self::PARTS[$name] + strlen($separator);
        }
        if (!$separators || $left > $room) {
            return null;
        }
        $name = array_key_first($separators);
        $pieces = explode($separators[$name], $text);
        $others = array_slice($separators, 1, null, true);
        $tail = array_pop($pieces);
        while ($pieces && \core_text::strlen($tail) <= self::PARTS[$name]) {
            $found = self::part_place(implode($separators[$name], $pieces), $others);
            if ($found !== null) {
                return $found + [$name => $tail];
            }
            $tail = array_pop($pieces) . $separators[$name] . $tail;
        }
        return self::part_place($text, $others);
    }

    /**
     * An imported line as a field stores it: as it came, on one line of valid text.
     *
     * @param string $line The text.
     * @return string The line.
     */
    public static function clean_line(string $line): string {
        return trim(preg_replace('/[\s\p{Cc}]+/u', ' ', fix_utf8($line)) ?? '');
    }

    /**
     * One part.
     *
     * @param string $name A key of PARTS.
     * @return string Its text, '' when absent.
     */
    public function get(string $name): string {
        return $this->parts[$name];
    }

    /**
     * Every part.
     *
     * @return string[] Part => text, in the order of PARTS.
     */
    public function get_parts(): array {
        return $this->parts;
    }

    /**
     * Whether there is no address here. The country alone is none.
     *
     * @return bool True when empty.
     */
    public function is_empty(): bool {
        return implode('', array_diff_key($this->parts, ['country' => ''])) === '';
    }

    /**
     * The line a field stores, '' for no address.
     *
     * @return string Plain text.
     */
    public function to_line(): string {
        if ($this->is_empty()) {
            return '';
        }
        $join = fn(string $glue, string ...$texts): string => implode(
            $glue,
            array_filter($texts, fn(string $text): bool => $text !== '')
        );
        $place = $join(', ', $this->parts['street'], $this->parts['number'], $this->parts['complement']);
        $town = $join(' - ', $this->parts['city'], $this->parts['state']);
        return $join(
            ', ',
            $join(' - ', $place, $this->parts['district']),
            $town,
            $this->parts['postcode'],
            $this->parts['country']
        );
    }

    /**
     * What ties a row of the library to a stored line.
     *
     * @param string $line The stored line.
     * @return string SHA-256, in hexadecimal.
     */
    public static function hash(string $line): string {
        return hash('sha256', $line);
    }

    /**
     * What a location depends on: the address without the parts that never move it.
     *
     * Case, accents and spacing do not count, so that correcting them keeps the location.
     *
     * @return string The key.
     */
    public function location_key(): string {
        $parts = array_diff_key($this->parts, ['complement' => '', 'district' => '']);
        $parts['postcode'] = country::postcode_key($parts['postcode']);
        return implode('|', array_map(
            fn(string $part): string => trim(\core_text::strtolower(\core_text::specialtoascii($part))),
            $parts
        ));
    }

    /**
     * What is missing or wrong, for a form.
     *
     * @return string[] Part => the reason, in the current language; empty for a good address, and for none at all.
     */
    public function validate(): array {
        if ($this->is_empty()) {
            return [];
        }
        $errors = [];
        foreach (['country', 'city', 'street', 'number'] as $name) {
            if ($this->parts[$name] === '') {
                $errors[$name] = get_string('errorpartmissing', 'local_address', self::get_part_name($name));
            }
        }
        $country = $this->parts['country'];
        if ($this->parts['postcode'] === '') {
            if (country::needs_postcode($country)) {
                $errors['postcode'] = get_string('errorpartmissing', 'local_address', self::get_part_name('postcode'));
            }
        } else if (!country::is_postcode($country, $this->parts['postcode'])) {
            $errors['postcode'] = get_string('errorpostcode', 'local_address');
        }
        if ($states = country::get_states($country)) {
            if ($this->parts['state'] === '') {
                $errors['state'] = get_string('errorpartmissing', 'local_address', self::get_part_name('state'));
            } else if (!in_array($this->parts['state'], $states, true)) {
                $errors['state'] = get_string('errorstate', 'local_address');
            } else if (
                !isset($errors['postcode'])
                && country::get_state_of($country, $this->parts['postcode']) !== $this->parts['state']
            ) {
                $errors['state'] = get_string('errorstatepostcode', 'local_address');
            }
        }
        return $errors;
    }

    /**
     * The name of a part.
     *
     * @param string $name A key of PARTS.
     * @return string The name, in the current language.
     */
    public static function get_part_name(string $name): string {
        return match ($name) {
            'country' => get_string('country'),
            'postcode' => get_string('postcode', 'local_address'),
            'state' => get_string('state', 'local_address'),
            'city' => get_string('city'),
            'district' => get_string('district', 'local_address'),
            'street' => get_string('street', 'local_address'),
            'number' => get_string('number', 'local_address'),
            'complement' => get_string('complement', 'local_address'),
        };
    }
}
