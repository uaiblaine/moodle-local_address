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
 * How many requests the site made to an outside service this month.
 *
 * The count is in the database, so that every node and every task spends from
 * the same budget.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class usage {
    /** @var string The table. */
    private const TABLE = 'local_address_usage';

    /**
     * The month that is being counted.
     *
     * @return int The month, as YYYYMM in UTC.
     */
    public static function get_period(): int {
        return (int) gmdate('Ym', \core\di::get(\core\clock::class)->time());
    }

    /**
     * The requests of this month.
     *
     * @param string $provider The service.
     * @return int How many.
     */
    public static function get_requests(string $provider): int {
        global $DB;
        return (int) $DB->get_field(self::TABLE, 'requests', ['period' => self::get_period(), 'provider' => $provider]);
    }

    /**
     * Take one request from the budget, before making it.
     *
     * The count is raised by the database and read back: two tasks at once
     * never get the last one both. They may leave it unused, which costs nothing.
     *
     * @param string $provider The service.
     * @param int $limit Requests allowed in a month.
     * @return bool Whether the request may be made.
     */
    public static function claim(string $provider, int $limit): bool {
        global $DB;
        if (self::get_requests($provider) >= $limit) {
            return false;
        }
        $key = ['period' => self::get_period(), 'provider' => $provider];
        if (!$DB->record_exists(self::TABLE, $key)) {
            try {
                $DB->insert_record(self::TABLE, (object) ($key + ['requests' => 0]));
            } catch (\dml_write_exception $e) {
                // Another task began the month in between: its row serves both.
                if (!$DB->record_exists(self::TABLE, $key)) {
                    throw $e;
                }
            }
        }
        $DB->execute(
            'UPDATE {' . self::TABLE . '} SET requests = requests + 1 WHERE period = :period AND provider = :provider',
            $key
        );
        return self::get_requests($provider) <= $limit;
    }
}
