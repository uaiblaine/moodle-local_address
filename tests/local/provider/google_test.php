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

namespace local_address\local\provider;

use local_address\fixtures\fake_curl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests of what is sent to Google and of what its answers mean. Nothing is sent.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(google::class)]
final class google_test extends \advanced_testcase {
    #[\Override]
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        require_once(__DIR__ . '/../../fixtures/fake_curl.php');
    }

    /**
     * Ask with one answer waiting.
     *
     * @param int $status The HTTP status, 0 for no answer.
     * @param string $body The body.
     * @return \stdClass What the library makes of it.
     */
    private function ask(int $status, string $body): \stdClass {
        $curl = new fake_curl();
        $curl->answers[] = [$status, $body];
        return (new google($curl))->locate('ChIJold');
    }

    /**
     * The request names the place and nothing else, to a server that is verified.
     *
     * @return void
     */
    public function test_the_request(): void {
        $this->resetAfterTest();
        set_config('serverkey', " secret\r\nX-Other: 1 ", 'local_address');
        $curl = new fake_curl();
        $curl->answers = [[500, ''], [500, '']];
        $google = new google($curl);
        $google->locate('ChIJ-a_1');
        $google->locate('../other?x=1');
        $request = $curl->requests[0];
        $this->assertSame('https://geocode.googleapis.com/v4/geocode/places/ChIJ-a_1', $request['url']);
        $this->assertSame('https://geocode.googleapis.com/v4/geocode/places/..%2Fother%3Fx%3D1', $curl->requests[1]['url']);
        $this->assertSame([], $request['params']);
        $this->assertSame([
            'Accept: application/json',
            'X-Goog-Api-Key: secretX-Other: 1',
            'X-Goog-FieldMask: location,granularity,placeId',
        ], $request['headers']);
        $this->assertSame($request['headers'], $curl->requests[1]['headers']);
        $options = $request['options'];
        $this->assertTrue($options['CURLOPT_SSL_VERIFYPEER']);
        $this->assertSame(2, $options['CURLOPT_SSL_VERIFYHOST']);
        $this->assertSame(0, $options['CURLOPT_FOLLOWLOCATION']);
        $this->assertGreaterThan(0, $options['CURLOPT_TIMEOUT']);
        $this->assertGreaterThan(0, $options['CURLOPT_MAXFILESIZE']);
    }

    /**
     * An answer that locates, through core's own class.
     *
     * @return void
     */
    public function test_an_answer_through_core(): void {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        \curl::mock_response(json_encode([
            'location' => ['latitude' => -23.5613649, 'longitude' => -46.6561357],
            'granularity' => 'ROOFTOP',
            'placeId' => 'ChIJnew',
        ]));
        $this->assertEquals((object) [
            'result' => google::LOCATED,
            'latitude' => -23.561,
            'longitude' => -46.656,
            'accuracy' => 'building',
            'placeid' => 'ChIJnew',
        ], \core\di::get(google::class)->locate('ChIJold'));
    }

    /**
     * How exact each kind of answer is.
     *
     * @param mixed $granularity What Google says.
     * @param string $accuracy What it is worth.
     * @return void
     */
    #[DataProvider('granularities')]
    public function test_the_accuracy($granularity, string $accuracy): void {
        $answer = $this->ask(200, json_encode([
            'location' => ['latitude' => 1.5, 'longitude' => 2.5],
            'granularity' => $granularity,
            'placeId' => '../bad',
        ]));
        $this->assertSame([google::LOCATED, $accuracy], [$answer->result, $answer->accuracy]);
        // An identifier that does not read as one leaves the old one.
        $this->assertSame('ChIJold', $answer->placeid);
    }

    /**
     * Granularities of the service, and what is none of them.
     *
     * @return array[] Granularity and accuracy.
     */
    public static function granularities(): array {
        return [
            ['ROOFTOP', 'building'],
            ['RANGE_INTERPOLATED', 'street'],
            ['GEOMETRIC_CENTER', 'street'],
            ['APPROXIMATE', 'city'],
            ['GRANULARITY_UNSPECIFIED', 'city'],
            [null, 'city'],
            [['ROOFTOP'], 'city'],
        ];
    }

    /**
     * What an answer without a location means: only Google's own word makes a place gone.
     *
     * @param int $status The HTTP status.
     * @param string $body The body.
     * @param string $result The meaning.
     * @return void
     */
    #[DataProvider('answers')]
    public function test_the_meaning_of_an_answer(int $status, string $body, string $result): void {
        $this->assertEquals((object) ['result' => $result], $this->ask($status, $body));
    }

    /**
     * Answers and meanings.
     *
     * @return array[] Name => status, body, result.
     */
    public static function answers(): array {
        $error = fn(string $status, array $more = []): string => json_encode(['error' => ['status' => $status] + $more]);
        $key = ['details' => [['@type' => 'x'], ['reason' => 'API_KEY_INVALID', 'domain' => 'googleapis.com']]];
        return [
            'not found' => [404, $error('NOT_FOUND'), google::GONE],
            'not a place' => [400, $error('INVALID_ARGUMENT'), google::GONE],
            'not a place, with other details' => [400, $error('INVALID_ARGUMENT', ['details' => 'x']), google::GONE],
            'a key it does not know' => [400, $error('INVALID_ARGUMENT', $key), google::REFUSED],
            'a proxy that found nothing' => [404, '<h1>Not found</h1>', google::RETRY],
            'a bad request to a proxy' => [400, '', google::RETRY],
            'no right' => [403, $error('PERMISSION_DENIED'), google::REFUSED],
            'no key' => [401, '', google::REFUSED],
            'too many' => [429, $error('RESOURCE_EXHAUSTED'), google::RETRY],
            'down' => [503, 'Unavailable', google::RETRY],
            'no answer' => [0, 'Could not resolve host', google::RETRY],
            'moved' => [302, '{"location":{"latitude":1.5,"longitude":2.5}}', google::RETRY],
            'nothing in it' => [200, '{}', google::RETRY],
            'not JSON' => [200, 'OK', google::RETRY],
            'half a location' => [200, '{"location":{"latitude":1.5}}', google::RETRY],
            'a location as text' => [200, '{"location":"1.5,2.5"}', google::RETRY],
            'a latitude that is none' => [200, '{"location":{"latitude":1e400,"longitude":2.5}}', google::RETRY],
        ];
    }
}
