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

/**
 * Locks that another process may hold.
 *
 * The locks of PostgreSQL let one session take the same lock twice, so a test
 * cannot stand in for a second process with a real one. Use it by naming the
 * class in $CFG->lock_factory.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class fake_lock_factory implements \core\lock\lock_factory {
    /** @var string[] The locks somebody else holds. */
    public static array $held = [];

    /** @var string[] The locks taken and released, in order, with a sign before each. */
    public static array $log = [];

    /**
     * Constructor.
     *
     * @param string $type What the locks are for.
     */
    public function __construct(
        /** @var string What the locks are for. */
        private $type
    ) {
    }

    /**
     * Whether a lock can be waited for.
     *
     * @return bool True.
     */
    public function supports_timeout() {
        return true;
    }

    /**
     * Whether a lock goes with the process.
     *
     * @return bool True.
     */
    public function supports_auto_release() {
        return true;
    }

    /**
     * Whether the locks work here.
     *
     * @return bool True.
     */
    public function is_available() {
        return true;
    }

    /**
     * Take a lock, unless somebody else holds it.
     *
     * @param string $resource The name.
     * @param int $timeout Seconds to wait.
     * @param int $maxlifetime Seconds it may last.
     * @return \core\lock\lock|bool The lock, or false.
     */
    public function get_lock($resource, $timeout, $maxlifetime = DAYSECS) {
        if (in_array($resource, self::$held, true)) {
            return false;
        }
        self::$log[] = "+$resource";
        return new \core\lock\lock($resource, $this);
    }

    /**
     * Release a lock.
     *
     * @param \core\lock\lock $lock The lock.
     * @return bool True.
     */
    public function release_lock(\core\lock\lock $lock) {
        self::$log[] = '-' . $lock->get_key();
        return true;
    }
}
