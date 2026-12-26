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
 * Gets the file of a ready table from outside, or says why it could not.
 *
 * Two services have it, and the second is asked when the first gives anything
 * but the file. Nothing is sent that says which site asks: core would name it
 * in the user agent. What comes back is measured while it arrives and read
 * only when it is the file, to the byte.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class table_download {
    /** @var string The service gave up on us for a while: it was asked too often, from this address or by everybody. */
    public const BUSY = 'busy';

    /** @var string The service answers and has no such file. */
    public const MISSING = 'missing';

    /** @var string No answer, an error of the service, or a transfer that did not end. */
    public const UNREACHABLE = 'unreachable';

    /** @var string What came is not the file. */
    public const DAMAGED = 'damaged';

    /** @var int The most seconds one service may take. */
    private const SECONDS = 1800;

    /** @var int Bytes a second under which a transfer is taken to have stopped, after STALLED seconds. */
    private const SLOWEST = 1024;

    /** @var int Seconds a transfer may stand still: a slow link is no failure. */
    private const STALLED = 60;

    /** @var string What the last service answered, for the log. */
    private string $answer = '';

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
     * Get the file.
     *
     * @param ready_table $table The table.
     * @param callable|null $log Told what each service answered, in one line of text.
     * @return string The path of the file, in a directory of this request.
     * @throws download_exception When no service gave it, with what the first one answered.
     */
    public function fetch(ready_table $table, ?callable $log = null): string {
        $path = make_request_directory() . '/' . $table->file;
        $reasons = [];
        foreach ($table->get_urls() as $service => $url) {
            $reason = $this->download($table, $url, $path);
            if ($log) {
                $log($service . ': ' . ($reason ?? 'downloaded') . " ({$this->answer})");
            }
            if ($reason === null) {
                return $path;
            }
            $reasons[] = $reason;
        }
        throw new download_exception($reasons[0]);
    }

    /**
     * Get the file from one service.
     *
     * @param ready_table $table The table.
     * @param string $url The address.
     * @param string $path Where to write it.
     * @return string|null Null when the file is there, otherwise one of the reasons.
     */
    private function download(ready_table $table, string $url, string $path): ?string {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $curl = $this->curl ?? new \curl();
        $curl->resetHeader();
        $curl->download_one($url, null, [
            'filepath' => $path,
            // Core's class does not check the server and follows redirects unless it is told.
            'CURLOPT_SSL_VERIFYPEER' => true,
            'CURLOPT_SSL_VERIFYHOST' => 2,
            'CURLOPT_FOLLOWLOCATION' => 0,
            'CURLOPT_USERAGENT' => 'Moodle local_address',
            // The file is compressed as it is: a service that said so would have it unpacked on the way.
            'CURLOPT_ENCODING' => 'identity',
            'CURLOPT_CONNECTTIMEOUT' => 15,
            'CURLOPT_TIMEOUT' => self::SECONDS,
            'CURLOPT_LOW_SPEED_LIMIT' => self::SLOWEST,
            'CURLOPT_LOW_SPEED_TIME' => self::STALLED,
            'CURLOPT_NOPROGRESS' => false,
            'CURLOPT_PROGRESSFUNCTION' => self::stop_after($table->bytes),
        ]);
        $status = (int) (((array) $curl->get_info())['http_code'] ?? 0);
        $errno = (int) $curl->get_errno();
        $this->answer = "HTTP $status" . ($errno ? ", curl error $errno" : '');
        return match (true) {
            $status === 403 || $status === 429 => self::BUSY,
            $status === 404 => self::MISSING,
            $status !== 200 => self::UNREACHABLE,
            // A transfer that broke off, or was stopped for being too long, leaves no file.
            !is_file($path) => $errno === CURLE_ABORTED_BY_CALLBACK ? self::DAMAGED : self::UNREACHABLE,
            default => $table->is_file($path) ? null : self::DAMAGED,
        };
    }

    /**
     * What stops a transfer that is, or says it will be, longer than the file.
     *
     * @param int $bytes The size of the file.
     * @return \Closure Fn (handle, bytes to come, bytes so far, ...) => 1 to stop, 0 to go on.
     */
    public static function stop_after(int $bytes): \Closure {
        return fn($handle, $total, $now): int => ($total > $bytes || $now > $bytes) ? 1 : 0;
    }
}
