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

use local_address\event\postcodes_deleted;
use local_address\event\postcodes_imported;
use local_address\fixtures\fake_lock_factory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests of the postcode tables.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(postcodes::class)]
#[CoversClass(postcodes_imported::class)]
#[CoversClass(postcodes_deleted::class)]
final class postcodes_test extends \advanced_testcase {
    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->mock_clock_with_frozen(1790000000);
    }

    /**
     * An open stream over a text.
     *
     * @param string $text The text.
     * @return resource The stream.
     */
    private function stream(string $text) {
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $text);
        rewind($stream);
        return $stream;
    }

    /**
     * The table as text: one line for each row.
     *
     * @return string[] Country, postcode, latitude, longitude, spread and source.
     */
    private function rows(): array {
        global $DB;
        return array_values(array_map(fn(\stdClass $row): string => implode(' ', [
            $row->country, $row->postcode, (float) $row->latitude, (float) $row->longitude, $row->spread, $row->source,
        ]), $DB->get_records('local_address_postcode', null, 'country, postcode')));
    }

    /**
     * A table is read from a stream; a line that is no postcode is counted and left out.
     *
     * @return void
     */
    public function test_a_table(): void {
        $result = postcodes::import($this->stream(implode("\r\n", [
            "\u{FEFF}country,postcode,latitude,longitude,spread",
            'BR,01310-200,-23.5613,-46.6561,300',
            'br,"40020-000",-12.97,-38.51,',
            '',
            'PT,1200-093,38.71,-9.14,100',
            'BR,00100-000,-23.5,-46.6,1',
            'BR,01310-201,NAN,-46.6,1',
            'BR,01310-202,1e400,-46.6,1',
            'BR,01310-203,-23.5',
            'BR,,-23.5,-46.6,1',
            'BR,01310-2004,-23.5,-46.6,1',
            'BR,01310-205,-23.5,-46.6,-7',
            str_repeat('x', 10000),
            'BR,01310-200,-23.5,-46.7,250.2',
        ])), postcodes::FORMAT_TABLE, 'BR', ' IBGE 2022 ');
        $this->assertSame([
            'BR 01310200 -23.5 -46.7 251 IBGE 2022',
            'BR 01310205 -23.5 -46.6 0 IBGE 2022',
            'BR 40020000 -12.97 -38.51 0 IBGE 2022',
        ], $this->rows());
        // Seven bad lines, and one so long that it counts as three.
        $this->assertSame(['imported' => 3, 'skipped' => 10, 'removed' => 0], (array) $result);
    }

    /**
     * A spreadsheet in Portuguese writes semicolons and decimal commas; the columns may be in any order.
     *
     * @return void
     */
    public function test_a_table_with_semicolons(): void {
        postcodes::import(
            ['Postcode;Latitude;Longitude', '01310-200;-23,561;-46,656'],
            postcodes::FORMAT_TABLE,
            'BR',
            'X'
        );
        $this->assertSame(['BR 01310200 -23.561 -46.656 0 X'], $this->rows());
    }

    /**
     * The places of a GeoNames postcode become their middle, wherever they are in the file.
     *
     * @return void
     */
    public function test_geonames(): void {
        $line = fn(string $code, string $latitude, string $longitude, string $country = 'PT'): string => implode("\t", [
            $country, $code, 'Place', 'Lisboa', '11', 'Lisboa', '1106', 'Sé', '110655', $latitude, $longitude, '6',
        ]);
        $result = postcodes::import($this->stream(implode("\n", [
            $line('1200-093', '38.70', '-9.14'),
            $line('4000-001', '41.15', '-8.61'),
            $line('1200-093', '38.72', '-9.14'),
            $line('1200-093', '38.71', '-9.14'),
            $line('1200-094', '', ''),
            $line('01310-200', '-23.5', '-46.6', 'BR'),
            'PT,1200-095,38.7,-9.1',
        ])), postcodes::FORMAT_GEONAMES, 'PT', 'GeoNames');
        $this->assertSame([
            'PT 1200093 38.71 -9.14 1112 GeoNames',
            'PT 4000001 41.15 -8.61 0 GeoNames',
        ], $this->rows());
        $this->assertSame(['imported' => 2, 'skipped' => 3, 'removed' => 0], (array) $result);
    }

    /**
     * Importing again replaces what the source had, and only that; the last import has a postcode two sources share.
     *
     * @return void
     */
    public function test_importing_again_replaces_the_source(): void {
        global $DB;
        $import = fn(string $source, string $country, string ...$lines): array => (array) postcodes::import(
            ['country,postcode,latitude,longitude,spread', ...$lines],
            postcodes::FORMAT_TABLE,
            $country,
            $source
        );
        $import('A', 'PT', 'PT,1200093,38.7,-9.1,1');
        $import('B', 'BR', 'BR,20040002,-22.9,-43.1,1');
        $import('A', 'BR', 'BR,01310200,-23.5,-46.6,1', 'BR,40020000,-12.9,-38.5,1');
        $first = $this->rows();
        // The same file again changes nothing, in the same second.
        $this->assertSame(['imported' => 2, 'skipped' => 0, 'removed' => 0], $import(
            'A',
            'BR',
            'BR,01310200,-23.5,-46.6,1',
            'BR,40020000,-12.9,-38.5,1'
        ));
        $this->assertSame($first, $this->rows());

        $this->assertSame(['imported' => 2, 'skipped' => 0, 'removed' => 1], $import(
            'A',
            'BR',
            'BR,01310200,-23.6,-46.7,1',
            'BR,30130010,-19.9,-43.9,1'
        ));
        $this->assertSame([
            'BR 01310200 -23.6 -46.7 1 A',
            'BR 20040002 -22.9 -43.1 1 B',
            'BR 30130010 -19.9 -43.9 1 A',
            'PT 1200093 38.7 -9.1 1 A',
        ], $this->rows());

        $import('B', 'BR', 'BR,01310200,-23.7,-46.8,1');
        $this->assertSame('BR 01310200 -23.7 -46.8 1 B', $this->rows()[0]);
        $this->assertSame(3, $DB->count_records('local_address_postcode'));
    }

    /**
     * The name of a source has no case and no accents: on every database alike.
     *
     * @return void
     */
    public function test_a_source_in_another_case_is_the_same(): void {
        $import = fn(string $source, string ...$lines): array => (array) postcodes::import(
            ['postcode,latitude,longitude', ...$lines],
            postcodes::FORMAT_TABLE,
            'BR',
            $source
        );
        $import('IBGE', '01310200,-23.5,-46.6', '40020000,-12.9,-38.5');
        $import('Correios', '20040002,-22.9,-43.1');
        $this->assertSame(['imported' => 1, 'skipped' => 0, 'removed' => 1], $import('ibgé', '01310200,-23.6,-46.7'));
        $this->assertSame(['BR 01310200 -23.6 -46.7 0 IBGE', 'BR 20040002 -22.9 -43.1 0 Correios'], $this->rows());
        $this->assertCount(2, postcodes::get_summary());
        $this->assertSame(1, postcodes::delete('BR', 'Ibgé'));
        $this->assertSame(['BR 20040002 -22.9 -43.1 0 Correios'], $this->rows());
    }

    /**
     * A compressed file.
     *
     * @param int $count How many postcodes it has.
     * @return string The compressed text of a table.
     */
    private function compressed(int $count): string {
        $text = "postcode,latitude,longitude\n";
        for ($i = 0; $i < $count; $i++) {
            $text .= (30000000 + $i) . ',' . (-10 - crc32("$i") % 9000 / 1000) . ",-43.9\n";
        }
        return gzencode($text);
    }

    /**
     * What can be wrong with a compressed file.
     *
     * @return array[] Name => what makes it wrong.
     */
    public static function damaged_files(): array {
        return [
            'cut in the middle' => [fn(string $file): string => substr($file, 0, intdiv(strlen($file), 2))],
            'cut before its checksum' => [fn(string $file): string => substr($file, 0, -8)],
            'cut in its beginning' => [fn(string $file): string => substr($file, 0, 5)],
            'another checksum' => [fn(string $file): string => substr($file, 0, -8) . 'abcd' . substr($file, -4)],
            'text after its end' => [fn(string $file): string => $file . "30000001,-10,-43\n"],
            'a second file that is cut' => [fn(string $file): string => $file . substr($file, 0, 100)],
        ];
    }

    /**
     * A compressed file that breaks off, or is damaged, ends in an error and removes nothing.
     *
     * The control is the same file whole, which removes what it does not have.
     *
     * @param callable $damage What makes the file wrong.
     * @return void
     */
    #[DataProvider('damaged_files')]
    public function test_a_damaged_file_removes_nothing(callable $damage): void {
        global $DB;
        $old = ['postcode,latitude,longitude', '01310200,-23.5,-46.6', '40020000,-12.9,-38.5'];
        postcodes::import($old, postcodes::FORMAT_TABLE, 'BR', 'A');
        $file = $this->compressed(1200);
        $sink = $this->redirectEvents();
        try {
            postcodes::import($this->stream($damage($file)), postcodes::FORMAT_TABLE, 'BR', 'A');
            $this->fail('It was taken for a whole file.');
        } catch (\core\exception\moodle_exception $e) {
            $this->assertSame('errorimportbroken', $e->errorcode);
        }
        $this->assertCount(2, postcodes::lookup('BR', ['01310200', '40020000']));
        $this->assertSame([], $sink->get_events());

        $result = postcodes::import($this->stream($file), postcodes::FORMAT_TABLE, 'BR', 'A');
        $this->assertSame(1200, $result->imported);
        $this->assertSame([], postcodes::lookup('BR', ['01310200', '40020000']));
        $this->assertSame(1200, $DB->count_records('local_address_postcode'));
    }

    /**
     * Two compressed files in one, and zeros after them, are whole.
     *
     * @return void
     */
    public function test_compressed_files_that_are_whole(): void {
        $file = gzencode("postcode,latitude,longitude\n01310200,-23.5,-46.6\n") . gzencode("40020000,-12.9,-38.5");
        $result = postcodes::import($this->stream($file . str_repeat("\0", 5000)), postcodes::FORMAT_TABLE, 'BR', 'A');
        $this->assertSame(['imported' => 2, 'skipped' => 0, 'removed' => 0], (array) $result);
    }

    /**
     * A disk that is full, or a directory that cannot be written, ends the import before anything is removed.
     *
     * @return void
     */
    public function test_a_full_disk_removes_nothing(): void {
        $line = fn(string $code): string => "PT\t$code\tPlace\t\t\t\t\t\t\t38.7\t-9.1\t6";
        $import = fn(?callable $maketemp = null): \stdClass => postcodes::import(
            [$line('1200-094')],
            postcodes::FORMAT_GEONAMES,
            'PT',
            'A',
            $maketemp
        );
        postcodes::import([$line('1200-093')], postcodes::FORMAT_GEONAMES, 'PT', 'A');
        $before = $this->rows();
        foreach ([fn() => fopen('/dev/full', 'r+b'), fn() => false] as $maketemp) {
            try {
                $import($maketemp);
                $this->fail('The file was not written and nobody noticed.');
            } catch (\core\exception\moodle_exception $e) {
                $this->assertSame('errorimportdisk', $e->errorcode);
            }
            $this->assertSame($before, $this->rows());
        }
        $this->assertEquals((object) ['imported' => 1, 'skipped' => 0, 'removed' => 1], $import());
        $this->assertSame(['PT 1200094 38.7 -9.1 0 A'], $this->rows());
    }

    /**
     * A stream that fails is not one that ended.
     *
     * @return void
     */
    public function test_a_stream_that_fails(): void {
        $wrapper = new class {
            /** @var resource|null The context, set by PHP. */
            public $context;
            /** @var bool Whether the file ends where the text does. */
            public static bool $ends = false;
            /** @var bool Whether the text was read. */
            private bool $read = false;

            // phpcs:disable moodle.Commenting -- PHP names these methods, and their manual is its own.
            public function stream_open() {
                return true;
            }
            public function stream_read() {
                $text = $this->read ? false : "postcode,latitude,longitude\n01310200,-23.5,-46.6\n";
                $this->read = true;
                return $text;
            }
            public function stream_eof() {
                return self::$ends && $this->read;
            }
            // phpcs:enable
        };
        stream_wrapper_register('localaddressbroken', $wrapper::class);
        try {
            postcodes::import(['postcode,latitude,longitude', '40020000,-12.9,-38.5'], postcodes::FORMAT_TABLE, 'BR', 'A');
            try {
                postcodes::import(fopen('localaddressbroken://x', 'rb'), postcodes::FORMAT_TABLE, 'BR', 'A');
                $this->fail('The failure was taken for the end.');
            } catch (\core\exception\moodle_exception $e) {
                $this->assertSame('errorimportbroken', $e->errorcode);
            }
            $this->assertCount(1, postcodes::lookup('BR', ['40020000']));
            $wrapper::$ends = true;
            $result = postcodes::import(fopen('localaddressbroken://x', 'rb'), postcodes::FORMAT_TABLE, 'BR', 'A');
            $this->assertSame(['imported' => 1, 'skipped' => 0, 'removed' => 1], (array) $result);
        } finally {
            stream_wrapper_unregister('localaddressbroken');
        }
    }

    /**
     * Import places of one postcode in the format of GeoNames.
     *
     * @param iterable $points Lists of latitude and longitude.
     * @return string The one row they make: latitude, longitude and spread.
     */
    private function merge(iterable $points): string {
        $lines = (function () use ($points): \Generator {
            foreach ($points as [$latitude, $longitude]) {
                yield "FJ\tAB12\tPlace\t\t\t\t\t\t\t$latitude\t$longitude\t6";
            }
        })();
        postcodes::import($lines, postcodes::FORMAT_GEONAMES, 'FJ', 'A');
        $row = $this->rows()[0];
        return substr($row, strlen('FJ AB12 '), -strlen(' A'));
    }

    /**
     * Places on both sides of the line where 180 degrees become -180 have their middle there.
     *
     * @return void
     */
    public function test_places_across_the_antimeridian(): void {
        $this->assertSame('0 180 11120', $this->merge([[0, 179.9], [0, -179.9]]));
        $this->assertSame('0 -179.95 16679', $this->merge([[0, 179.9], [0, -179.8]]));
        // Control: the same distance around 0 is not moved.
        $this->assertSame('0 0 11120', $this->merge([[0, 0.1], [0, -0.1]]));
    }

    /**
     * However many places a postcode has, the memory is the same, and its spread is not made smaller.
     *
     * @return void
     */
    public function test_a_postcode_with_very_many_places(): void {
        $grid = function (int $side, int $times): \Generator {
            for ($i = 0; $i < $side * $side * $times; $i++) {
                yield [($i % $side) / 1000, (intdiv($i, $side) % $side) / 1000];
            }
        };
        $peak = function (int $side, int $times) use ($grid): int {
            gc_collect_cycles();
            memory_reset_peak_usage();
            $before = memory_get_usage();
            $this->merge($grid($side, $times));
            return memory_get_peak_usage() - $before;
        };
        $peak(32, 1);
        $small = $peak(32, 1);
        $this->assertLessThan($small + 200000, $peak(120, 2));

        // The farthest places come last, after more than are kept.
        $corners = [[0.001, 0.001], [1, 1]];
        $exact = $this->merge([[0, 0.001], [0.001, 0], ...$corners]);
        $this->assertSame('0.5 0.5 78623', $exact);
        $many = (function () use ($grid, $corners): \Generator {
            yield from $grid(40, 1);
            yield from $corners;
        })();
        // Three metres more: a corner of the box, where there may be no place.
        $this->assertSame('0.5 0.5 78626', $this->merge($many));
        // Control: a handful of places repeated in thousands of lines is measured from the places.
        $few = fn(int $times): array => array_merge(...array_fill(0, $times, [[0, 0.5], [1, 0.5], [0.5, 0], [0.5, 1]]));
        $this->assertSame($this->merge($few(1)), $this->merge($few(1000)));
        $this->assertStringEndsNotWith(' 78626', $this->merge($few(1000)));
    }

    /**
     * A file in another format leaves the table that is there.
     *
     * @return void
     */
    public function test_an_unreadable_file_changes_nothing(): void {
        $good = ['country,postcode,latitude,longitude,spread', 'BR,01310200,-23.5,-46.6,1'];
        postcodes::import($good, postcodes::FORMAT_TABLE, 'BR', 'A');
        $before = $this->rows();
        $sink = $this->redirectEvents();
        foreach (
            [
                [$good, postcodes::FORMAT_GEONAMES, 'BR'],
                [$good, postcodes::FORMAT_TABLE, 'PT'],
                [['BR,01310200,-23.5,-46.6,1'], postcodes::FORMAT_TABLE, 'BR'],
                [[], postcodes::FORMAT_TABLE, 'BR'],
            ] as [$lines, $format, $country]
        ) {
            $this->assertSame(0, postcodes::import($lines, $format, $country, 'A')->imported);
        }
        $this->assertSame($before, $this->rows());
        $this->assertSame([], $sink->get_events());

        postcodes::import($good, postcodes::FORMAT_TABLE, 'BR', 'A');
        $this->assertCount(1, $sink->get_events());
    }

    /**
     * An import that names no country, source or format is refused before the file is read.
     *
     * @return void
     */
    public function test_options_that_are_none(): void {
        $lines = ['postcode,latitude,longitude', '01310200,-23.5,-46.6'];
        foreach (
            [
                ['xml', 'BR', 'A'],
                [postcodes::FORMAT_TABLE, 'XX', 'A'],
                [postcodes::FORMAT_TABLE, 'br', 'A'],
                [postcodes::FORMAT_TABLE, 'BR', ' '],
                [postcodes::FORMAT_TABLE, 'BR', str_repeat('é', 51)],
            ] as $options
        ) {
            try {
                postcodes::import($lines, ...$options);
                $this->fail('Accepted: ' . implode(' ', $options));
            } catch (\core\exception\moodle_exception $e) {
                $this->assertSame('errorimportoptions', $e->errorcode);
            }
        }
        $this->assertSame([], $this->rows());
        $this->assertSame(1, postcodes::import($lines, postcodes::FORMAT_TABLE, 'BR', str_repeat('é', 50))->imported);
    }

    /**
     * A second import of a country waits for the first, and one of another country does not.
     *
     * @return void
     */
    public function test_one_import_of_a_country_at_a_time(): void {
        global $CFG;
        require_once(__DIR__ . '/../fixtures/fake_lock_factory.php');
        $CFG->lock_factory = fake_lock_factory::class;
        fake_lock_factory::$held = ['import_BR'];
        fake_lock_factory::$log = [];
        $lines = ['country,postcode,latitude,longitude', 'BR,01310200,-23.5,-46.6', 'PT,1200093,38.7,-9.1'];
        try {
            postcodes::import($lines, postcodes::FORMAT_TABLE, 'BR', 'A');
            $this->fail('The lock was not asked for.');
        } catch (\core\exception\moodle_exception $e) {
            $this->assertSame('locktimeout', $e->errorcode);
        }
        $this->assertSame([], $this->rows());
        $this->assertSame(1, postcodes::import($lines, postcodes::FORMAT_TABLE, 'PT', 'A')->imported);
        $this->assertSame(['+import_PT', '-import_PT'], fake_lock_factory::$log);
    }

    /**
     * A file of any size is read in the same memory, and every chunk of it is written.
     *
     * @return void
     */
    public function test_memory_stays_flat(): void {
        global $DB;
        $peak = function (int $count): int {
            $lines = (function () use ($count): \Generator {
                yield 'country,postcode,latitude,longitude,spread';
                for ($i = 0; $i < $count; $i++) {
                    yield 'BR,' . (30000000 + $i) . ',-19.9,-43.9,100';
                }
            })();
            gc_collect_cycles();
            memory_reset_peak_usage();
            $before = memory_get_usage();
            $this->assertSame($count, postcodes::import($lines, postcodes::FORMAT_TABLE, 'BR', 'A')->imported);
            return memory_get_peak_usage() - $before;
        };
        $peak(1000);
        $small = $peak(1000);
        $this->assertLessThan(1.5 * $small + 200000, $peak(12001));
        $this->assertSame(12001, $DB->count_records('local_address_postcode'));
    }

    /**
     * What the tables answer: any spelling, any number, no other country.
     *
     * @return void
     */
    public function test_lookup(): void {
        global $DB;
        $lines = ['country,postcode,latitude,longitude,spread'];
        for ($i = 0; $i < 1200; $i++) {
            $lines[] = 'BR,' . (30000000 + $i) . ',-19.9,-43.9,' . $i;
        }
        postcodes::import($lines, postcodes::FORMAT_TABLE, 'BR', 'A');
        postcodes::import([$lines[0], 'BR,01310200,-23.5,-46.6,7'], postcodes::FORMAT_TABLE, 'BR', 'B');
        $found = postcodes::lookup('BR', ['01310-200', '01310200', '', '99999999', '30000.011']);
        $this->assertSame([7, 11], array_values(array_map(fn(\stdClass $entry): int => (int) $entry->spread, $found)));
        $this->assertCount(1200, postcodes::lookup('BR', range(30000000, 30001199)));
        $this->assertSame([], postcodes::lookup('PT', ['01310200']));
        $reads = $DB->perf_get_reads();
        $this->assertSame([], postcodes::lookup('BR', ['', '-']));
        $this->assertSame($reads, $DB->perf_get_reads());
    }

    /**
     * The summary, and a deletion that takes one source of one country and says so.
     *
     * @return void
     */
    public function test_the_summary_and_a_deletion(): void {
        $this->setAdminUser();
        $import = fn(string $country, string $source, string $line) => postcodes::import(
            ['postcode,latitude,longitude', ...explode(' ', $line)],
            postcodes::FORMAT_TABLE,
            $country,
            $source
        );
        $sink = $this->redirectEvents();
        $import('BR', 'IBGE', '01310200,-23.5,-46.6 40020000,-12.9,-38.5');
        $import('BR', 'Other', '30130010,-19.9,-43.9');
        $import('PT', 'IBGE', '1200093,38.7,-9.1');
        $summary = fn(): array => array_map(
            fn(\stdClass $table): string => "$table->country $table->source $table->total",
            postcodes::get_summary()
        );
        $this->assertSame(['BR IBGE 2', 'BR Other 1', 'PT IBGE 1'], $summary());
        $this->assertSame(1790000000, postcodes::get_summary()[2]->timeimported);
        [$imported] = $sink->get_events();
        $this->assertInstanceOf(postcodes_imported::class, $imported);
        $this->assertSame(['BR', 'IBGE', 2], [
            $imported->other['country'], $imported->other['source'], $imported->other['imported'],
        ]);
        $this->assertStringContainsString('IBGE', $imported->get_description());
        $sink->clear();

        $this->assertSame(0, postcodes::delete('BR', 'IBG'));
        $this->assertSame(0, postcodes::delete('PT', 'Other'));
        $this->assertSame([], $sink->get_events());
        $this->assertSame(2, postcodes::delete('BR', 'IBGE'));
        $this->assertSame(['BR Other 1', 'PT IBGE 1'], $summary());
        [$deleted] = $sink->get_events();
        $this->assertInstanceOf(postcodes_deleted::class, $deleted);
        $this->assertSame(['country' => 'BR', 'source' => 'IBGE', 'total' => 2], $deleted->other);
        $this->assertStringContainsString("'2'", $deleted->get_description());
    }
}
