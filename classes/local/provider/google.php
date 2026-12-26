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

use local_address\local\coordinates;
use local_address\local\settings;
use local_address\local\store;

/**
 * Asks Google where a place is, by its place ID, from the server.
 *
 * The place ID is all that is sent: no address, no name, nothing about whose
 * it is. What comes back is read as input of a stranger.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class google {
    /** @var string The address of the request, less the place ID. */
    private const URL = 'https://geocode.googleapis.com/v4/geocode/places/';

    /** @var string Only what is read is asked for. */
    private const FIELDS = 'location,granularity,placeId';

    /** @var string It was located. */
    public const LOCATED = 'located';

    /** @var string There is no such place any more. */
    public const GONE = 'gone';

    /** @var string No answer, or none that says anything about the place: ask another time. */
    public const RETRY = 'retry';

    /** @var string The key is not accepted: asking for another place is no use. */
    public const REFUSED = 'refused';

    /** @var string[] How exact an answer is, in the words of the library. */
    private const ACCURACY = [
        'ROOFTOP' => 'building',
        'RANGE_INTERPOLATED' => 'street',
        'GEOMETRIC_CENTER' => 'street',
        'APPROXIMATE' => 'city',
    ];

    /**
     * Constructor.
     *
     * @param \curl|null $curl What makes the requests; core's own unless a test says otherwise.
     */
    public function __construct(
        /** @var \curl|null What makes the requests. */
        private readonly ?\curl $curl = null
    ) {
    }

    /**
     * Ask where a place is.
     *
     * @param string $placeid The place ID.
     * @return \stdClass The 'result', one of the constants; when located, also 'latitude', 'longitude', 'accuracy' and 'placeid'.
     */
    public function locate(string $placeid): \stdClass {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $curl = $this->curl ?? new \curl();
        $curl->resetHeader();
        $curl->setHeader([
            'Accept: application/json',
            'X-Goog-Api-Key: ' . settings::get_server_key(),
            'X-Goog-FieldMask: ' . self::FIELDS,
        ]);
        // Core's class follows redirects and does not check the server unless it is told.
        $body = $curl->get(self::URL . rawurlencode($placeid), [], [
            'CURLOPT_SSL_VERIFYPEER' => true,
            'CURLOPT_SSL_VERIFYHOST' => 2,
            'CURLOPT_FOLLOWLOCATION' => 0,
            'CURLOPT_CONNECTTIMEOUT' => 5,
            'CURLOPT_TIMEOUT' => 10,
            'CURLOPT_MAXFILESIZE' => 65536,
        ]);
        $status = (int) (((array) $curl->get_info())['http_code'] ?? 0);
        $answer = is_string($body) ? json_decode($body, true, 16) : null;
        return self::read_answer($status, is_array($answer) ? $answer : null, $placeid);
    }

    /**
     * What an answer means.
     *
     * @param int $status The HTTP status, 0 for no answer.
     * @param array|null $answer The body, null when it is not JSON.
     * @param string $placeid The place ID that was asked for.
     * @return \stdClass See {@see self::locate()}.
     */
    private static function read_answer(int $status, ?array $answer, string $placeid): \stdClass {
        if ($status === 401 || $status === 403) {
            return (object) ['result' => self::REFUSED];
        }
        if ($status === 400 || $status === 404) {
            // A proxy or a wrong address answers 404 too, and only Google can say that a place is gone.
            $error = $answer['error'] ?? null;
            if (!is_array($error)) {
                return (object) ['result' => self::RETRY];
            }
            // Google answers 400 to a key it does not know: that says nothing about the place.
            return (object) ['result' => self::is_about_key($error) ? self::REFUSED : self::GONE];
        }
        $location = $answer['location'] ?? null;
        $point = $status === 200 && is_array($location)
            ? coordinates::read($location['latitude'] ?? null, $location['longitude'] ?? null)
            : null;
        if (!$point) {
            return (object) ['result' => self::RETRY];
        }
        $granularity = $answer['granularity'] ?? null;
        $newid = $answer['placeId'] ?? null;
        return (object) [
            'result' => self::LOCATED,
            'latitude' => $point[0],
            'longitude' => $point[1],
            // A word that is not known yet is worth the least.
            'accuracy' => is_string($granularity) ? self::ACCURACY[$granularity] ?? 'city' : 'city',
            'placeid' => store::is_placeid($newid) ? $newid : $placeid,
        ];
    }

    /**
     * Whether an error is about the key and not about the place.
     *
     * @param array $error The error of the answer.
     * @return bool True when it names the key.
     */
    private static function is_about_key(array $error): bool {
        foreach (is_array($error['details'] ?? null) ? $error['details'] : [] as $detail) {
            $reason = is_array($detail) ? $detail['reason'] ?? null : null;
            if (is_string($reason) && str_starts_with($reason, 'API_KEY_')) {
                return true;
            }
        }
        return false;
    }
}
