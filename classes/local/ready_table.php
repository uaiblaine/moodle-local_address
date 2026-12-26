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
 * A postcode table made for this plugin, that a site can download instead of making its own.
 *
 * The file is in the plugin's public repository and not in its package. What
 * it must be, to the byte, is written here: a file that is anything else is
 * not used, wherever it came from. A new version of a table has another file
 * name, since a mirror may keep serving the old one.
 *
 * What became of a download is kept in one setting for each country, so that
 * the page tells the same on every node.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class ready_table {
    /** @var string The repository that has the files, in its directory 'data'. */
    private const REPOSITORY = 'uaiblaine/moodle-local_address';

    /** @var array[] Country => what its table is called when it is imported, its file, bytes, SHA-256 and postcodes. */
    private const TABLES = [
        'BR' => [
            'source' => 'IBGE 2022',
            'file' => 'br-ibge-2022.csv.gz',
            'bytes' => 6580214,
            'sha256' => '59645bdd0a77a48feb168978e5570bb7830c2ca0d7bbc8ba4d96009f2cf9d6aa',
            'postcodes' => 931493,
        ],
    ];

    /** @var string Nobody asked for it. */
    public const NONE = 'none';

    /** @var string A task will download it. */
    public const WAITING = 'waiting';

    /** @var string The site does not have it: it could not be downloaded, and no task tries again. */
    public const FAILED = 'failed';

    /** @var string It is in the site's tables. */
    public const CURRENT = 'current';

    /** @var string An earlier version of it is in the site's tables. The daily task asks for this one until it comes. */
    public const OLD = 'old';

    /** @var string Why an attempt failed: the file came and the import of it stopped. */
    public const NOT_IMPORTED = 'import';

    /** @var self[]|null The tables a test puts in the place of the real ones. */
    private static ?array $replacement = null;

    /**
     * Constructor.
     *
     * @param string $country Two-letter code.
     * @param string $source What it is called when it is imported.
     * @param string $file The name of the file.
     * @param int $bytes The size of the file.
     * @param string $sha256 The SHA-256 of the file, in hexadecimal.
     * @param int $postcodes How many postcodes it has.
     */
    public function __construct(
        /** @var string Two-letter code. */
        public readonly string $country,
        /** @var string What it is called when it is imported. */
        public readonly string $source,
        /** @var string The name of the file. */
        public readonly string $file,
        /** @var int The size of the file. */
        public readonly int $bytes,
        /** @var string The SHA-256 of the file, in hexadecimal. */
        public readonly string $sha256,
        /** @var int How many postcodes it has. */
        public readonly int $postcodes
    ) {
    }

    /**
     * Every table there is.
     *
     * @return self[] The tables by country.
     */
    public static function get_all(): array {
        if (self::$replacement !== null) {
            return self::$replacement;
        }
        $tables = [];
        foreach (self::TABLES as $country => $table) {
            $tables[$country] = new self($country, ...$table);
        }
        return $tables;
    }

    /**
     * The table of a country.
     *
     * @param string $country Two-letter code.
     * @return self|null The table, null when there is none.
     */
    public static function get(string $country): ?self {
        return self::get_all()[$country] ?? null;
    }

    /**
     * Put other tables in the place of the real ones.
     *
     * @param self[]|null $tables The tables by country; null gives the real ones back.
     * @return void
     * @throws \coding_exception Outside a unit test.
     */
    public static function replace_tables(?array $tables): void {
        if (!defined('PHPUNIT_TEST') || !PHPUNIT_TEST) {
            throw new \coding_exception('Only a unit test replaces the postcode tables.');
        }
        self::$replacement = $tables;
    }

    /**
     * Where the server gets the file, in the order to try.
     *
     * The second serves public repositories of the first from machines of its
     * own, so that neither a limit nor a failure of one is the other's.
     *
     * @return string[] Name of the service => address.
     */
    public function get_urls(): array {
        return [
            'GitHub' => 'https://raw.githubusercontent.com/' . self::REPOSITORY . '/main/data/' . $this->file,
            'jsDelivr' => 'https://cdn.jsdelivr.net/gh/' . self::REPOSITORY . '@main/data/' . $this->file,
        ];
    }

    /**
     * Where a person gets the file with their browser.
     *
     * @return string The address.
     */
    public function get_link(): string {
        return 'https://github.com/' . self::REPOSITORY . '/raw/main/data/' . $this->file;
    }

    /**
     * What the table was made from.
     *
     * @return string The sentence, '' for a table nothing is said of.
     */
    public function get_description(): string {
        return match ($this->country) {
            'BR' => get_string('readytablebr', 'local_address'),
            default => '',
        };
    }

    /**
     * Why an attempt to download failed, for whoever reads the page.
     *
     * @param string $reason What was kept.
     * @return string The sentence.
     */
    public static function get_problem_text(string $reason): string {
        return match ($reason) {
            table_download::BUSY => get_string('errordownloadbusy', 'local_address'),
            table_download::MISSING => get_string('errordownloadmissing', 'local_address'),
            table_download::DAMAGED => get_string('errordownloaddamaged', 'local_address'),
            self::NOT_IMPORTED => get_string('errordownloadimport', 'local_address'),
            default => get_string('errordownloadunreachable', 'local_address'),
        };
    }

    /**
     * Whether a file is this table, to the byte.
     *
     * @param string $path The file.
     * @return bool True when it is.
     */
    public function is_file(string $path): bool {
        return filesize($path) === $this->bytes && hash_equals($this->sha256, (string) hash_file('sha256', $path));
    }

    /**
     * Keep that the table was imported, whoever got the file.
     *
     * @return void
     */
    public function record_import(): void {
        $this->write_record(['sha256' => $this->sha256]);
    }

    /**
     * Keep why the last attempt to download failed.
     *
     * @param string $reason What {@see self::get_problem_text()} words, or '' to forget it.
     * @return void
     */
    public function record_problem(string $reason): void {
        $this->write_record(
            ['sha256' => $this->read_record()['sha256']]
            + ($reason === '' ? [] : ['problem' => $reason, 'time' => \core\di::get(\core\clock::class)->time()])
        );
    }

    /**
     * Forget what was kept: the table was deleted, or another file took its place.
     *
     * @return void
     */
    public function forget(): void {
        unset_config('ready_' . $this->country, 'local_address');
    }

    /**
     * What the site has of this table, and what comes next.
     *
     * @return \stdClass 'status' (one of the constants), 'problem' (why the last attempt failed, '' for none), 'time' (of
     *                   that attempt) and 'next' (when a waiting task runs, 0 for as soon as it can).
     */
    public function get_state(): \stdClass {
        $record = $this->read_record();
        $task = \local_address\task\download_postcodes::get_waiting($this->country);
        $here = $record['sha256'] !== '' && postcodes::has_source($this->country, $this->source);
        return (object) [
            'status' => match (true) {
                $task !== null => self::WAITING,
                // What the site has comes before how the last attempt went.
                $here => $record['sha256'] === $this->sha256 ? self::CURRENT : self::OLD,
                $record['problem'] !== '' => self::FAILED,
                default => self::NONE,
            },
            'problem' => $record['problem'],
            'time' => $record['time'],
            'next' => $task && $task->get_fail_delay() ? (int) $task->get_next_run_time() : 0,
        ];
    }

    /**
     * Whether the site downloaded an earlier version of this table and still uses it.
     *
     * @return bool True when it did.
     */
    public function is_outdated(): bool {
        return $this->get_state()->status === self::OLD;
    }

    /**
     * What was kept of the table.
     *
     * @return array 'sha256' of the file that was imported and 'problem', '' for none, and 'time' of the problem.
     */
    private function read_record(): array {
        $record = json_decode((string) get_config('local_address', 'ready_' . $this->country), true);
        $record = is_array($record) ? $record : [];
        $text = fn(string $name): string => is_string($record[$name] ?? null) ? $record[$name] : '';
        return ['sha256' => $text('sha256'), 'problem' => $text('problem'), 'time' => (int) ($record['time'] ?? 0)];
    }

    /**
     * Keep something of the table in the place of what was kept.
     *
     * @param array $record What to keep.
     * @return void
     */
    private function write_record(array $record): void {
        set_config('ready_' . $this->country, json_encode($record), 'local_address');
    }
}
