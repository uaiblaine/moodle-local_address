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
