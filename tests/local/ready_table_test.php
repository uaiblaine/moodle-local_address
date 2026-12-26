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

use local_address\fixtures\fake_curl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests of the tables a site can download, and of what a download takes for one.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(ready_table::class)]
#[CoversClass(table_download::class)]
#[CoversClass(download_exception::class)]
final class ready_table_test extends \advanced_testcase {
    /** @var string The content of a small table. */
    private const CONTENT = "postcode,latitude,longitude\n01310200,-23.5,-46.6\n";

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        require_once(__DIR__ . '/../fixtures/fake_curl.php');
        $this->resetAfterTest();
    }

    /**
     * A small table that is what CONTENT holds.
     *
     * @return ready_table The table.
     */
    private static function table(): ready_table {
        return new ready_table('BR', 'Small', 'small.csv.gz', strlen(self::CONTENT), hash('sha256', self::CONTENT), 1);
    }

    /**
     * What the plugin says of each file is what the file is. The files are in the repository and in no package.
     *
     * @return void
     */
    public function test_each_file_is_what_the_plugin_says(): void {
        $directory = __DIR__ . '/../../data/';
        if (!is_dir($directory)) {
            $this->markTestSkipped('This copy of the plugin came without the files.');
        }
        $names = [];
        foreach (ready_table::get_all() as $country => $table) {
            $this->assertSame($country, $table->country);
            $this->assertTrue($table->is_file($directory . $table->file), $table->file);
            $lines = 0;
            foreach (new \SplFileObject('compress.zlib://' . $directory . $table->file) as $line) {
                $lines += ($line === '') ? 0 : 1;
            }
            $this->assertSame($table->postcodes + 1, $lines);
            $this->assertNotSame('', $table->get_description());
            $this->assertLessThanOrEqual(postcodes::SOURCE_LENGTH, strlen($table->source));
            $names[] = $table->file;
        }
        $this->assertContains('br-ibge-2022.csv.gz', $names);
    }

    /**
     * The file comes from the first service; the server is checked, and it is not told which site asks.
     *
     * @return void
     */
    public function test_a_download(): void {
        global $CFG;
        $curl = new fake_curl();
        $curl->answers = [[200, self::CONTENT]];
        $log = [];
        $path = (new table_download($curl))->fetch(self::table(), function (string $line) use (&$log): void {
            $log[] = $line;
        });
        $this->assertSame(self::CONTENT, file_get_contents($path));
        $this->assertSame(['GitHub: downloaded (HTTP 200)'], $log);
        $this->assertSame(
            ['https://raw.githubusercontent.com/uaiblaine/moodle-local_address/main/data/small.csv.gz'],
            array_column($curl->requests, 'url')
        );
        $options = $curl->requests[0]['options'];
        $this->assertTrue($options['CURLOPT_SSL_VERIFYPEER']);
        $this->assertSame(2, $options['CURLOPT_SSL_VERIFYHOST']);
        $this->assertSame(0, $options['CURLOPT_FOLLOWLOCATION']);
        $this->assertSame('identity', $options['CURLOPT_ENCODING']);
        // Bounded, and long enough for a slow link: what ends early is a transfer that stands still.
        $this->assertGreaterThan(900, $options['CURLOPT_TIMEOUT']);
        $this->assertLessThanOrEqual(1800, $options['CURLOPT_TIMEOUT']);
        $this->assertSame([1024, 60], [$options['CURLOPT_LOW_SPEED_LIMIT'], $options['CURLOPT_LOW_SPEED_TIME']]);
        $this->assertFalse($options['CURLOPT_NOPROGRESS']);
        $this->assertStringContainsString(parse_url($CFG->wwwroot, PHP_URL_HOST), \core_useragent::get_moodlebot_useragent());
        $this->assertStringNotContainsString(parse_url($CFG->wwwroot, PHP_URL_HOST), $options['CURLOPT_USERAGENT']);
    }

    /**
     * What a service may give in the place of the file.
     *
     * @return array Data sets of [the answer, what it is taken for].
     */
    public static function answers_provider(): array {
        return [
            'too many requests' => [[429, 'Slow down'], table_download::BUSY],
            'refused' => [[403, 'No'], table_download::BUSY],
            'no such file' => [[404, '404: Not Found'], table_download::MISSING],
            'an error of the service' => [[503, ''], table_download::UNREACHABLE],
            'a redirect' => [[302, ''], table_download::UNREACHABLE],
            'no connection' => [[0, '', 7], table_download::UNREACHABLE],
            'a transfer that broke off' => [[200, 'postcode', 18], table_download::UNREACHABLE],
            'a transfer stopped for its length' => [[200, 'postcode', 42], table_download::DAMAGED],
            'half of the file' => [[200, substr(self::CONTENT, 0, 20)], table_download::DAMAGED],
            'another file as long' => [[200, str_replace('46.6', '46.7', self::CONTENT)], table_download::DAMAGED],
            'the page of a proxy' => [[200, '<html>Sign in</html>'], table_download::DAMAGED],
        ];
    }

    /**
     * Anything but the file is not used and sends the request to the second service, which gives it.
     *
     * @param array $answer What the first service answers.
     * @param string $reason What that is taken for.
     * @return void
     */
    #[DataProvider('answers_provider')]
    public function test_the_second_service(array $answer, string $reason): void {
        $curl = new fake_curl();
        $curl->answers = [$answer, [200, self::CONTENT]];
        $log = [];
        $path = (new table_download($curl))->fetch(self::table(), function (string $line) use (&$log): void {
            $log[] = $line;
        });
        $this->assertSame(self::CONTENT, file_get_contents($path));
        $said = "HTTP {$answer[0]}" . (isset($answer[2]) ? ", curl error {$answer[2]}" : '');
        $this->assertSame(["GitHub: $reason ($said)", 'jsDelivr: downloaded (HTTP 200)'], $log);
        $this->assertSame(
            'https://cdn.jsdelivr.net/gh/uaiblaine/moodle-local_address@main/data/small.csv.gz',
            $curl->requests[1]['url']
        );

        // From neither: the first one's reason, in words, and nobody else is asked.
        $curl->requests = [];
        $curl->answers = [$answer, [500, '']];
        try {
            (new table_download($curl))->fetch(self::table());
            $this->fail('A file came from nowhere.');
        } catch (download_exception $exception) {
            $this->assertSame($reason, $exception->reason);
            $this->assertSame(ready_table::get_problem_text($reason), $exception->getMessage());
        }
        $this->assertCount(2, $curl->requests);
    }

    /**
     * A transfer is stopped when it says it is longer than the file, and when it is.
     *
     * @return void
     */
    public function test_a_transfer_is_no_longer_than_the_file(): void {
        $stop = table_download::stop_after(100);
        $this->assertSame([0, 0, 1, 1], [
            $stop(null, 0, 0, 0, 0),
            $stop(null, 100, 100, 0, 0),
            $stop(null, 101, 0, 0, 0),
            $stop(null, 0, 101, 0, 0),
        ]);
        $curl = new fake_curl();
        $curl->answers = [[200, self::CONTENT]];
        (new table_download($curl))->fetch(self::table());
        $stop = $curl->requests[0]['options']['CURLOPT_PROGRESSFUNCTION'];
        $this->assertSame([0, 1], [$stop(null, 0, strlen(self::CONTENT)), $stop(null, 0, strlen(self::CONTENT) + 1)]);
    }
}
