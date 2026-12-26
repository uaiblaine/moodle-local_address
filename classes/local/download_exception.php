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
 * A ready table could not be downloaded.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class download_exception extends \core\exception\moodle_exception {
    /**
     * Constructor.
     *
     * @param string $reason One of the reasons of {@see table_download}.
     */
    public function __construct(
        /** @var string One of the reasons of {@see table_download}. */
        public readonly string $reason
    ) {
        parent::__construct(match ($reason) {
            table_download::BUSY => 'errordownloadbusy',
            table_download::MISSING => 'errordownloadmissing',
            table_download::DAMAGED => 'errordownloaddamaged',
            default => 'errordownloadunreachable',
        }, 'local_address');
    }
}
