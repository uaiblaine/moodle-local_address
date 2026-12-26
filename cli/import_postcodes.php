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

/**
 * Imports a postcode file from the server's disk, for files too big to upload.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options, $unrecognised] = cli_get_params(
    [
        'help' => false,
        'file' => '',
        'country' => '',
        'source' => '',
        'format' => \local_address\local\postcodes::FORMAT_TABLE,
        'download' => false,
    ],
    ['h' => 'help', 'f' => 'file', 'c' => 'country', 's' => 'source']
);
if ($unrecognised) {
    cli_error(get_string('cliunknowoption', 'admin', implode(PHP_EOL . '  ', $unrecognised)));
}
if ($options['help'] || (!$options['file'] && !$options['download'])) {
    cli_writeln("Import a table of postcodes and their coordinates.

The postcodes of the file replace the ones the same source gave for the country.

Options:
-f, --file=PATH      The file, plain or compressed with gzip
-c, --country=CODE   Two-letter code of the country, as BR
-s, --source=NAME    What to call the data, as \"IBGE 2022\"
    --format=FORMAT  table (default): CSV with the columns country, postcode, latitude, longitude, spread
                     geonames: a postal code file of GeoNames
    --download       Download the ready table of the country and import it, in the place of a file of yours
-h, --help           This text

Examples:
\$ sudo -u www-data /usr/bin/php local/address/cli/import_postcodes.php --country=BR --download
\$ sudo -u www-data /usr/bin/php local/address/cli/import_postcodes.php --file=/tmp/br.csv.gz --country=BR --source=\"IBGE 2022\"");
    exit($options['help'] ? 0 : 1);
}
if ($options['download']) {
    $table = \local_address\local\ready_table::get(strtoupper((string) $options['country']));
    if (!$table) {
        cli_error('There is no ready table of this country.');
    }
    try {
        $result = \local_address\task\download_postcodes::run($table, fn(string $line) => cli_writeln($line));
    } catch (\core\exception\moodle_exception $e) {
        cli_error($e->getMessage());
    }
    // One that was asked for in the page and waits for its next attempt has nothing left to do.
    \local_address\task\download_postcodes::cancel($table->country);
    cli_writeln("{$result->imported} postcodes imported, {$result->removed} old postcodes removed.");
    exit(0);
}
if (!is_file($options['file']) || !is_readable($options['file'])) {
    cli_error("The file {$options['file']} cannot be read.");
}

$stream = fopen($options['file'], 'rb');
try {
    $result = \local_address\local\postcodes::import(
        $stream,
        (string) $options['format'],
        strtoupper((string) $options['country']),
        (string) $options['source']
    );
} catch (\core\exception\moodle_exception $e) {
    cli_error($e->getMessage());
} finally {
    fclose($stream);
}
cli_writeln("{$result->imported} postcodes imported, {$result->skipped} lines left out, {$result->removed} old postcodes removed.");
if (!$result->imported) {
    cli_error('No line could be read, so nothing changed. Check the format and the country.');
}
\local_address\local\postcodes::note_file(
    strtoupper((string) $options['country']),
    (string) $options['source'],
    hash_file('sha256', $options['file'])
);
