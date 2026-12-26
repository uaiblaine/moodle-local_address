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
 * The postcode tables of the site: what there is, an import, and a deletion.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('local_address_postcodes');

$pageurl = new \core\url('/local/address/postcodes.php');

if (optional_param('delete', 0, PARAM_BOOL)) {
    $country = required_param('country', PARAM_ALPHA);
    $source = required_param('source', PARAM_TEXT);
    if (data_submitted() && optional_param('confirm', 0, PARAM_BOOL)) {
        require_sesskey();
        core_php_time_limit::raise();
        $deleted = \local_address\local\postcodes::delete($country, $source);
        redirect(
            $pageurl,
            get_string('postcodesdeleted', 'local_address', $deleted),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    $names = get_string_manager()->get_list_of_countries(true);
    $confirmurl = new \core\url($pageurl, ['delete' => 1, 'confirm' => 1, 'country' => $country, 'source' => $source]);
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('deletepostcodesconfirm', 'local_address', ['country' => $names[$country] ?? $country, 'source' => s($source)]),
        new \core\output\single_button($confirmurl, get_string('delete'), 'post', \core\output\single_button::BUTTON_DANGER),
        $pageurl
    );
    echo $OUTPUT->footer();
    return;
}

if (data_submitted() && ($country = optional_param('download', '', PARAM_ALPHA)) !== '') {
    require_sesskey();
    $table = \local_address\local\ready_table::get($country);
    if (!$table) {
        throw new \core\exception\moodle_exception('errorimportoptions', 'local_address', $pageurl);
    }
    \local_address\task\download_postcodes::queue($table, (int) $USER->id);
    redirect($pageurl, get_string('downloadqueued', 'local_address'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$form = new \local_address\form\postcodes_form($pageurl->out(false));
if ($data = $form->get_data()) {
    $itemid = (int) $data->postcodefile;
    $file = $form->save_stored_file(
        'postcodefile',
        \core\context\system::instance()->id,
        'local_address',
        \local_address\task\import_postcodes::FILEAREA,
        $itemid,
        '/',
        null,
        true
    );
    if ($file) {
        \local_address\task\import_postcodes::queue($itemid, $data->format, $data->country, trim($data->source), (int) $USER->id);
        redirect($pageurl, get_string('importqueued', 'local_address'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('postcodetables', 'local_address'));
echo $OUTPUT->render_from_template(
    'local_address/postcodes_page',
    (new \local_address\output\postcodes_page())->export_for_template($OUTPUT)
);
$form->display();
echo $OUTPUT->footer();
