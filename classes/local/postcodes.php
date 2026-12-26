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
 * The postcode tables: where each postcode of a country is, from open data.
 *
 * A postcode of a country has one row, whichever source it came from. An
 * import writes the postcodes of its file over the ones there, and at its end
 * removes what the same source had before and no longer has. Until then the old
 * rows answer, so a distance measured during an import finds a location. One
 * that fails before its end removes nothing.
 *
 * The names of sources have no accents and are compared without case, since
 * databases do not agree on either.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class postcodes {
    /** @var string The table. */
    private const TABLE = 'local_address_postcode';

    /** @var string A CSV file: country, postcode, latitude, longitude, spread. */
    public const FORMAT_TABLE = 'table';

    /** @var string The postal code files of GeoNames. */
    public const FORMAT_GEONAMES = 'geonames';

    /** @var string[] The formats. */
    public const FORMATS = [self::FORMAT_TABLE, self::FORMAT_GEONAMES];

    /** @var int The longest name of a source. */
    public const SOURCE_LENGTH = 50;

    /** @var int Postcodes written, or looked up, at a time. */
    private const CHUNK = 500;

    /** @var int The longest line of a file, in bytes; a longer one is read as several bad ones. */
    private const LINE = 4096;

    /** @var int Bytes read from a file at a time. A compressed file may make a thousand times as many of them. */
    private const BLOCK = 2048;

    /** @var int The most places of one GeoNames postcode that are kept to measure how spread it is. */
    private const PLACES = 1000;

    /** @var int Files a GeoNames file is parted in, so that one part fits in memory. */
    private const PARTS = 64;

    /** @var int The largest spread kept, in metres: half the Earth. */
    private const LARGEST_SPREAD = 20020000;

    /**
     * Where some postcodes are.
     *
     * @param string $country Two-letter code.
     * @param string[] $codes Postcodes in any spelling.
     * @return \stdClass[] Latitude, longitude and spread, by postcode in letters and digits only.
     */
    public static function lookup(string $country, array $codes): array {
        global $DB;
        // Strings, though PHP turns a key of digits into a number: the column is text.
        $codes = array_values(array_unique(array_map(fn($code): string => country::postcode_key((string) $code), $codes)));
        $found = [];
        foreach (array_chunk(array_filter($codes, fn(string $code): bool => $code !== ''), self::CHUNK) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
            $found += $DB->get_records_select(
                self::TABLE,
                "country = :country AND postcode $insql",
                $params + ['country' => $country],
                '',
                'postcode, latitude, longitude, spread'
            );
        }
        return $found;
    }

    /**
     * What the tables hold.
     *
     * @return \stdClass[] Country, source, number of postcodes and the time of the last import, by country and source.
     */
    public static function get_summary(): array {
        global $DB;
        $summary = [];
        $records = $DB->get_recordset_sql(
            'SELECT country, source, COUNT(1) AS total, MAX(timeimported) AS timeimported
               FROM {' . self::TABLE . '}
           GROUP BY country, source
           ORDER BY country, source'
        );
        foreach ($records as $record) {
            $summary[] = (object) [
                'country' => $record->country,
                'source' => $record->source,
                'total' => (int) $record->total,
                'timeimported' => (int) $record->timeimported,
            ];
        }
        $records->close();
        return $summary;
    }

    /**
     * Whether a country has postcodes from a source.
     *
     * @param string $country Two-letter code.
     * @param string $source The source, in any case.
     * @return bool True for one or more.
     */
    public static function has_source(string $country, string $source): bool {
        global $DB;
        return $DB->record_exists_select(
            self::TABLE,
            'country = :country AND ' . self::is_source(),
            ['country' => $country, 'source' => self::clean_source($source)]
        );
    }

    /**
     * Delete what one source gave for one country.
     *
     * @param string $country Two-letter code.
     * @param string $source The source, in any case.
     * @return int How many postcodes there were; with none, nothing happened.
     */
    public static function delete(string $country, string $source): int {
        global $DB;
        $key = ['country' => $country, 'source' => self::clean_source($source)];
        $where = 'country = :country AND ' . self::is_source();
        $count = $DB->count_records_select(self::TABLE, $where, $key);
        if ($count) {
            $DB->delete_records_select(self::TABLE, $where, $key);
            self::note_file($country, $source);
            \local_address\event\postcodes_deleted::create([
                'context' => \core\context\system::instance(),
                'other' => $key + ['total' => $count],
            ])->trigger();
        }
        return $count;
    }

    /**
     * Keep whether what a country has from a source is the table this plugin offers.
     *
     * After an import by hand, or a deletion. The ready table that a browser
     * downloaded is the same table; one with its name that somebody else made
     * is not to be written over, nor a deleted one brought back. So a download
     * that waits for its next attempt is not wanted any more.
     *
     * @param string $country Two-letter code.
     * @param string $source The source, in any case.
     * @param string $sha256 The SHA-256 of the file that was imported, in hexadecimal; '' after a deletion.
     * @return void
     */
    public static function note_file(string $country, string $source, string $sha256 = ''): void {
        $table = ready_table::get($country);
        if (!$table || \core_text::strtolower(self::clean_source($source)) !== \core_text::strtolower($table->source)) {
            return;
        }
        \local_address\task\download_postcodes::cancel($country);
        if (hash_equals($table->sha256, $sha256)) {
            $table->record_import();
        } else {
            $table->forget();
        }
    }

    /**
     * The name of a source as the table keeps it.
     *
     * @param string $source The name as it was typed.
     * @return string The name without accents.
     */
    private static function clean_source(string $source): string {
        return trim(\core_text::specialtoascii($source));
    }

    /**
     * The condition that a row is of a source, as SQL with the parameter :source.
     *
     * @return string SQL.
     */
    private static function is_source(): string {
        global $DB;
        return $DB->sql_equal('source', ':source', false);
    }

    /**
     * Import a file.
     *
     * Read once, line by line. A line that is not a postcode of the country is
     * counted and left out. A file with no good line at all changes nothing.
     * One that breaks off, or that does not fit in the temporary directory,
     * ends in an error: what was read of it stays, and nothing is removed.
     *
     * @param resource|iterable $from A stream open for reading, plain or compressed with gzip, or the lines.
     * @param string $format One of FORMATS.
     * @param string $country Two-letter code of the country to import; lines of another one are left out.
     * @param string $source What to call this data; importing it again under the same name replaces it, and keeps the
     *                       spelling the name had.
     * @param callable|null $maketemp What opens a temporary file; tmpfile() unless a test says otherwise.
     * @return \stdClass The postcodes that were 'imported', the lines 'skipped' and the old postcodes 'removed'.
     * @throws \core\exception\moodle_exception When the country, the source or the format is none, another import of
     *                                          the country is running, the file breaks off or the disk is full.
     */
    public static function import(
        $from,
        string $format,
        string $country,
        string $source,
        ?callable $maketemp = null
    ): \stdClass {
        global $DB;
        $source = self::clean_source($source);
        if (
            !in_array($format, self::FORMATS, true)
            || !array_key_exists($country, get_string_manager()->get_list_of_countries(true, 'en'))
            || $source === '' || \core_text::strlen($source) > self::SOURCE_LENGTH
        ) {
            throw new \core\exception\moodle_exception('errorimportoptions', 'local_address');
        }
        // Two imports of a country would each remove what the other wrote.
        $lock = \core\lock\lock_config::get_lock_factory('local_address')->get_lock('import_' . $country, 10);
        if (!$lock) {
            throw new \core\exception\moodle_exception('locktimeout');
        }
        try {
            $result = (object) ['imported' => 0, 'skipped' => 0, 'removed' => 0];
            // One spelling in the table: two would be one source to some databases and two to others.
            $known = $DB->get_fieldset_select(
                self::TABLE,
                'DISTINCT source',
                'country = :country AND ' . self::is_source(),
                ['country' => $country, 'source' => $source]
            );
            $source = reset($known) ?: $source;
            $latest = (int) $DB->get_field(self::TABLE, 'MAX(timeimported)', ['country' => $country]);
            // Later than any other import of the country, even one made in the same second.
            $stamp = max(\core\di::get(\core\clock::class)->time(), $latest + 1);
            $lines = self::read_lines($from);
            $entries = $format === self::FORMAT_TABLE
                ? self::read_table($lines, $country, $result)
                : self::read_geonames($lines, $country, $result, $maketemp ?? 'tmpfile');
            $chunk = [];
            foreach ($entries as [$postcode, $latitude, $longitude, $spread]) {
                // A postcode named twice keeps its last line.
                $chunk[$postcode] = [
                    'country' => $country,
                    'postcode' => $postcode,
                    'latitude' => $latitude,
                    'longitude' => $longitude,
                    'spread' => $spread,
                    'source' => $source,
                    'timeimported' => $stamp,
                ];
                if (count($chunk) === self::CHUNK) {
                    self::write($country, $chunk);
                    $chunk = [];
                }
            }
            if ($chunk) {
                self::write($country, $chunk);
            }
            $result->imported = $DB->count_records(self::TABLE, ['country' => $country, 'timeimported' => $stamp]);
            if ($result->imported) {
                $old = 'country = :country AND timeimported <> :stamp AND ' . self::is_source();
                $params = ['country' => $country, 'source' => $source, 'stamp' => $stamp];
                $result->removed = $DB->count_records_select(self::TABLE, $old, $params);
                $DB->delete_records_select(self::TABLE, $old, $params);
                \local_address\event\postcodes_imported::create([
                    'context' => \core\context\system::instance(),
                    'other' => ['country' => $country, 'source' => $source, 'format' => $format] + (array) $result,
                ])->trigger();
            }
        } finally {
            $lock->release();
        }
        return $result;
    }

    /**
     * Write some postcodes over the ones there.
     *
     * @param string $country Two-letter code.
     * @param array[] $chunk The rows by postcode.
     * @return void
     * @throws \Throwable When the database refuses; the postcodes there stay.
     */
    private static function write(string $country, array $chunk): void {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal(array_column($chunk, 'postcode'), SQL_PARAMS_NAMED);
        $transaction = $DB->start_delegated_transaction();
        try {
            $DB->delete_records_select(self::TABLE, "country = :country AND postcode $insql", $params + ['country' => $country]);
            $DB->insert_records(self::TABLE, array_values($chunk));
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }
    }

    /**
     * The lines of a file, without the mark some programs begin it with.
     *
     * @param resource|iterable $from An open stream, or the lines.
     * @return \Generator The lines.
     */
    private static function read_lines($from): \Generator {
        $first = true;
        foreach (is_iterable($from) ? $from : self::split_lines(self::read_blocks($from)) as $line) {
            if ($first) {
                $line = \core_text::trim_utf8_bom($line);
                $first = false;
            }
            $line = rtrim($line, "\r\n");
            if (trim($line) !== '') {
                yield $line;
            }
        }
    }

    /**
     * The lines of a text that comes in blocks.
     *
     * @param \Generator $blocks The blocks.
     * @return \Generator The lines, each of LINE bytes at most.
     */
    private static function split_lines(\Generator $blocks): \Generator {
        $rest = '';
        foreach ($blocks as $block) {
            $lines = explode("\n", $rest . $block);
            $rest = array_pop($lines);
            foreach ($lines as $line) {
                yield from str_split($line, self::LINE);
            }
            while (strlen($rest) > self::LINE) {
                yield substr($rest, 0, self::LINE);
                $rest = substr($rest, self::LINE);
            }
        }
        yield $rest;
    }

    /**
     * What is in a file, decompressed when it is compressed.
     *
     * PHP's own reader of compressed files ends one that was cut short, or
     * that does not match its checksum, as if it were whole.
     *
     * @param resource $stream The open file.
     * @return \Generator Blocks of text.
     * @throws \core\exception\moodle_exception When the file cannot be read to its end.
     */
    private static function read_blocks($stream): \Generator {
        $broken = fn(): \Throwable => new \core\exception\moodle_exception('errorimportbroken', 'local_address');
        $packed = null;
        $inflate = null;
        do {
            $block = @stream_get_contents($stream, self::BLOCK);
            if ($block === false || (strlen($block) < self::BLOCK && !feof($stream))) {
                throw $broken();
            }
            $packed ??= str_starts_with($block, "\x1f\x8b");
            if (!$packed) {
                yield $block;
                continue;
            }
            while ($block !== '') {
                if (!$inflate && $block[0] !== "\x1f") {
                    // Zeros may fill the end of a compressed file. Anything else there is damage.
                    if (trim($block, "\0") !== '') {
                        throw $broken();
                    }
                    break;
                }
                // One compressed file may follow another in the same file.
                $inflate ??= inflate_init(ZLIB_ENCODING_GZIP);
                $before = inflate_get_read_len($inflate);
                $text = @inflate_add($inflate, $block);
                if ($text === false) {
                    throw $broken();
                }
                yield $text;
                $ended = inflate_get_status($inflate) === ZLIB_STREAM_END;
                $block = $ended ? substr($block, inflate_get_read_len($inflate) - $before) : '';
                $inflate = $ended ? null : $inflate;
            }
        } while (!feof($stream));
        if ($inflate) {
            throw $broken();
        }
    }

    /**
     * The postcodes of a CSV file.
     *
     * The first line names the columns, in any order; 'spread' may be absent,
     * and so may 'country' in a file of one country. Without the others the
     * file is not read any further.
     *
     * @param \Generator $lines The lines.
     * @param string $country Two-letter code.
     * @param \stdClass $result Where the lines left out are counted.
     * @return \Generator Lists of postcode, latitude, longitude and spread.
     */
    private static function read_table(\Generator $lines, string $country, \stdClass $result): \Generator {
        $columns = null;
        $separator = ',';
        foreach ($lines as $line) {
            if ($columns === null) {
                $separator = substr_count($line, ';') > substr_count($line, ',') ? ';' : ',';
                $names = str_getcsv($line, $separator, '"', '');
                $columns = array_flip(array_map(fn(?string $name): string => strtolower(trim((string) $name)), $names));
                if (!isset($columns['postcode'], $columns['latitude'], $columns['longitude'])) {
                    $result->skipped++;
                    return;
                }
                continue;
            }
            $cells = str_getcsv($line, $separator, '"', '');
            $cell = fn(string $name): string => trim((string) ($cells[$columns[$name] ?? -1] ?? ''));
            $latitude = $cell('latitude');
            $longitude = $cell('longitude');
            if ($separator === ';') {
                // The file of a spreadsheet whose language writes decimals with a comma.
                [$latitude, $longitude] = str_replace(',', '.', [$latitude, $longitude]);
            }
            $code = isset($columns['country']) ? strtoupper($cell('country')) : $country;
            $entry = self::read_entry($country, $code, $cell('postcode'), $latitude, $longitude);
            if ($entry) {
                $spread = $cell('spread');
                $spread = preg_match('/^\d{1,9}([.,]\d+)?$/D', $spread) ? (int) ceil((float) str_replace(',', '.', $spread)) : 0;
                yield [...$entry, min($spread, self::LARGEST_SPREAD)];
            } else {
                $result->skipped++;
            }
        }
    }

    /**
     * One postcode of a file, if it is one.
     *
     * @param string $country Two-letter code of the import.
     * @param string $code Two-letter code of the line.
     * @param string $postcode The postcode as written.
     * @param string $latitude Degrees as written.
     * @param string $longitude Degrees as written.
     * @return array|null Postcode, latitude and longitude, or null.
     */
    private static function read_entry(
        string $country,
        string $code,
        string $postcode,
        string $latitude,
        string $longitude
    ): ?array {
        $key = country::postcode_key($postcode);
        $point = coordinates::read($latitude, $longitude);
        if (
            $code !== $country || !$point || $key === '' || !country::is_postcode($country, $key)
            || strlen(preg_replace('/[^A-Za-z0-9]/', '', $postcode)) > strlen($key)
        ) {
            return null;
        }
        return [$key, ...$point];
    }

    /**
     * The postcodes of a GeoNames file, which has a line for each place of a postcode.
     *
     * The places of a postcode become one point, in their middle, with the
     * distance to the farthest one as the spread. They may be anywhere in the
     * file, so the lines are first parted by postcode, on this node's own disk.
     * Of a postcode with more than PLACES places the box around all of them is
     * kept, and the distance to its corner is the spread.
     *
     * @param \Generator $lines The lines.
     * @param string $country Two-letter code.
     * @param \stdClass $result Where the lines left out are counted.
     * @param callable $maketemp What opens a temporary file.
     * @return \Generator Lists of postcode, latitude, longitude and spread.
     * @throws \core\exception\moodle_exception When the temporary files cannot be written.
     */
    private static function read_geonames(
        \Generator $lines,
        string $country,
        \stdClass $result,
        callable $maketemp
    ): \Generator {
        $parts = [];
        foreach ($lines as $line) {
            $cells = explode("\t", $line);
            $entry = count($cells) >= 11
                ? self::read_entry($country, trim($cells[0]), $cells[1], trim($cells[9]), trim($cells[10]))
                : null;
            if (!$entry) {
                $result->skipped++;
                continue;
            }
            $part = crc32($entry[0]) % self::PARTS;
            $parts[$part] ??= $maketemp();
            $text = implode("\t", $entry) . "\n";
            // A full disk writes less, or nothing, and says so only here.
            if (!$parts[$part] || @fwrite($parts[$part], $text) !== strlen($text)) {
                throw new \core\exception\moodle_exception('errorimportdisk', 'local_address');
            }
        }
        foreach ($parts as $part) {
            rewind($part);
            $places = [];
            while (($line = fgets($part)) !== false) {
                [$postcode, $latitude, $longitude] = explode("\t", $line);
                $places[$postcode] ??= ['points' => [], 'box' => null];
                self::add_place($places[$postcode], (float) $latitude, (float) $longitude);
            }
            fclose($part);
            foreach ($places as $postcode => $place) {
                yield self::merge((string) $postcode, $place['points'], $place['box']);
            }
        }
    }

    /**
     * Add a place to the ones of its postcode.
     *
     * @param array $place The 'points' that are kept, by their text, and the 'box' around every one: the least and the
     *                     greatest latitude, longitude, and longitude counted from 0 to 360.
     * @param float $latitude Degrees.
     * @param float $longitude Degrees.
     * @return void
     */
    private static function add_place(array &$place, float $latitude, float $longitude): void {
        $east = $longitude < 0 ? $longitude + 360 : $longitude;
        foreach ([$latitude, $longitude, $east] as $axis => $value) {
            [$least, $greatest] = $place['box'][$axis] ?? [$value, $value];
            $place['box'][$axis] = [min($least, $value), max($greatest, $value)];
        }
        // One more than PLACES says that there were more.
        if (count($place['points']) <= self::PLACES) {
            $place['points']["$latitude $longitude"] = [$latitude, $longitude];
        }
    }

    /**
     * The one point that stands for the places of a postcode.
     *
     * @param string $postcode The postcode.
     * @param array[] $points Lists of latitude and longitude, at least one.
     * @param array[] $box The box around the places, as {@see self::add_place()} keeps it.
     * @return array Postcode, latitude, longitude and spread.
     */
    private static function merge(string $postcode, array $points, array $box): array {
        [$latitudes, $longitudes, $easts] = $box;
        if ($easts[1] - $easts[0] < $longitudes[1] - $longitudes[0]) {
            // They are on both sides of the line where 180 becomes -180, and near one another across it.
            $longitudes = $easts;
        }
        $middle = [array_sum($latitudes) / 2, array_sum($longitudes) / 2];
        if (count($points) > self::PLACES) {
            // No place is farther than the corners. The two of the east are as far as these.
            $points = [[$latitudes[0], $longitudes[0]], [$latitudes[1], $longitudes[0]]];
        }
        $spread = max(array_map(fn(array $point): int => coordinates::distance(...$middle, ...$point), array_values($points)));
        return [
            $postcode,
            round($middle[0], \local_address\location::DECIMALS),
            round($middle[1] > 180 ? $middle[1] - 360 : $middle[1], \local_address\location::DECIMALS),
            $spread,
        ];
    }
}
