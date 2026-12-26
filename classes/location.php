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

namespace local_address;

/**
 * Where an address is, as far as the site knows. A read-only value.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class location {
    /** @var string It has coordinates good enough for a distance. */
    public const LOCATED = 'located';

    /** @var string Nothing is stored. */
    public const NO_ADDRESS = 'noaddress';

    /** @var string There is an address and nothing locates it. */
    public const NOT_LOCATED = 'notlocated';

    /** @var string Its owner removed the location: nothing locates this address until they ask again. */
    public const REMOVED = 'removed';

    /** @var string Only the town is known: there are coordinates, too coarse for a distance. */
    public const CITY = 'city';

    /** @var string A location of Google's ran out, and {@see api::request_refresh()} may bring it back. */
    public const EXPIRED = 'expired';

    /** @var string[] How exact a location is, best first. */
    public const ACCURACIES = ['building', 'street', 'postcode', 'city'];

    /** @var int Decimals a coordinate is kept with: about 110 metres. */
    public const DECIMALS = 3;

    /**
     * Constructor.
     *
     * @param string $status One of the constants above.
     * @param float|null $latitude Degrees, null without coordinates.
     * @param float|null $longitude Degrees, null without coordinates.
     * @param string $accuracy One of ACCURACIES, '' without coordinates.
     * @param string $provider What located it: 'google', 'manual' or 'table', '' for nothing.
     * @param int $spread For a postcode, the metres that hold 90 % of its addresses; 0 when unknown.
     * @param string $country Two-letter code of the address, '' when unknown.
     * @param string $state State of the address as it was written, '' when unknown.
     */
    public function __construct(
        /** @var string Status. */
        public readonly string $status,
        /** @var float|null Latitude. */
        public readonly ?float $latitude = null,
        /** @var float|null Longitude. */
        public readonly ?float $longitude = null,
        /** @var string Accuracy. */
        public readonly string $accuracy = '',
        /** @var string Provider. */
        public readonly string $provider = '',
        /** @var int Spread in metres. */
        public readonly int $spread = 0,
        /** @var string Country. */
        public readonly string $country = '',
        /** @var string State. */
        public readonly string $state = '',
    ) {
    }

    /**
     * Whether a distance may be measured from here.
     *
     * @return bool True when located.
     */
    public function is_located(): bool {
        return $this->status === self::LOCATED;
    }

    /**
     * The same location moved to the centre of a cell of about one kilometre.
     *
     * For whoever may use a distance and not read the address: however many
     * times they measure, they learn the cell and nothing finer.
     *
     * @return self The coarser location; one without coordinates is returned as it is.
     */
    public function snap(): self {
        if ($this->latitude === null || $this->longitude === null) {
            return $this;
        }
        // The pole itself belongs to the last cell before it.
        $latitude = min((floor($this->latitude * 100) + 0.5) / 100, 89.995);
        // A degree of longitude shrinks towards the poles: the cell widens in degrees to keep its size.
        $cell = 0.01 / max(0.05, cos(deg2rad($latitude)));
        $longitude = (floor($this->longitude / $cell) + 0.5) * $cell;
        return new self(
            $this->status,
            round($latitude, 4),
            round(max(-180.0, min(180.0, $longitude)), 4),
            $this->accuracy,
            $this->provider,
            $this->spread,
            $this->country,
            $this->state
        );
    }
}
