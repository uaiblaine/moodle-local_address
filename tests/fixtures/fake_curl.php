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

namespace local_address\fixtures;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/filelib.php');

/**
 * A curl that sends nothing: it answers what a test queued and keeps what it was asked.
 *
 * Core's own mock always answers with status 200, and the statuses are what the
 * library decides from.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class fake_curl extends \curl {
    /** @var array[] Answers to give, in order: [status, body]. */
    public array $answers = [];

    /** @var array[] What was asked: url, options and headers of each request. */
    public array $requests = [];

    /** @var callable|null Runs during each request, as another process would. */
    public $meanwhile = null;

    /** @var int The status of the last answer. */
    private int $status = 0;

    /**
     * Answer a request.
     *
     * @param string $url The address.
     * @param array $params The query.
     * @param array $options The options of the request.
     * @return string The body.
     */
    public function get($url, $params = [], $options = []) {
        $this->requests[] = ['url' => $url, 'params' => $params, 'options' => $options, 'headers' => $this->header];
        [$this->status, $body] = array_shift($this->answers) ?? [0, 'Nothing queued.'];
        if ($this->meanwhile) {
            ($this->meanwhile)();
        }
        return $body;
    }

    /**
     * Answer the request of a file, as core's class does: the body is in the file, whatever its status says, and
     * nothing is there when the transfer broke off.
     *
     * An answer may have a third element, the number of curl's error.
     *
     * @param string $url The address.
     * @param array|null $params The query.
     * @param array $options The options of the request.
     * @return bool|string True, or curl's error.
     */
    public function download_one($url, $params, $options = []) {
        $this->requests[] = ['url' => $url, 'params' => $params, 'options' => $options, 'headers' => $this->header];
        $answer = array_shift($this->answers) ?? [0, 'Nothing queued.', 7];
        $this->status = $answer[0];
        $this->errno = $answer[2] ?? 0;
        file_put_contents($options['filepath'], $answer[1]);
        if ($this->meanwhile) {
            ($this->meanwhile)();
        }
        if ($this->errno) {
            unlink($options['filepath']);
            return 'Something went wrong.';
        }
        return true;
    }

    /**
     * The transfer information core's class would have.
     *
     * @return array The status, or nothing when there was no answer.
     */
    public function get_info() {
        return $this->status ? ['http_code' => $this->status] : [];
    }
}
