# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## Unreleased

### Added

- An address in parts, with the line a field stores of it, and the rules of
  Brazilian postcodes and states.
- The public class `\local_address\api`: locations of stored addresses,
  locating a typed text, the distance in a straight line, and the renewal of
  locations that ran out.
- Postcode tables from open data, imported from a page or from the command
  line, in a CSV format with the spread of each postcode or in the format of
  GeoNames.
- Optional locations from Google Maps, kept for 29 days with the person's
  consent, and renewed by the server within a monthly budget.
- The capability `local/address:usedistance`.
- A privacy provider for the addresses of people, and their deletion with the
  account.
- A ready postcode table of Brazil, 931,493 postcodes from the address register
  of the 2022 census. The page downloads it from this repository, or from
  jsDelivr, checks it to the byte and imports it in the background. It tries
  again by itself when that fails, says why, and links to the file for whoever
  has to import it by hand. `--download` does the same from the command line
  (2026100501).

### Changed

- The help of the *Table* format says that the spread of a postcode can also
  mark a point that is in doubt.

### Fixed

- *Default country* was never saved on a site that names no country, and came
  back as a new setting on every upgrade. Without it, an address with no country
  got the country `0`.
