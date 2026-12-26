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

namespace local_address\form;

use local_address\local\postcodes;
use local_address\local\settings;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * The upload of a postcode file.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class postcodes_form extends \moodleform {
    /**
     * Define the form.
     *
     * @return void
     */
    protected function definition(): void {
        $mform = $this->_form;

        $mform->addElement('header', 'importheader', get_string('importpostcodes', 'local_address'));

        $mform->addElement(
            'select',
            'country',
            get_string('country'),
            ['' => get_string('choosedots')] + get_string_manager()->get_list_of_countries(true)
        );
        $mform->setDefault('country', settings::get_default_country());
        $mform->addRule('country', null, 'required', null, 'client');

        $mform->addElement('select', 'format', get_string('importformat', 'local_address'), [
            postcodes::FORMAT_TABLE => get_string('importformattable', 'local_address'),
            postcodes::FORMAT_GEONAMES => get_string('importformatgeonames', 'local_address'),
        ]);
        $mform->addHelpButton('format', 'importformat', 'local_address');

        $mform->addElement('text', 'source', get_string('importsource', 'local_address'), ['size' => 30]);
        $mform->setType('source', PARAM_TEXT);
        $mform->addHelpButton('source', 'importsource', 'local_address');
        $mform->addRule('source', null, 'required', null, 'client');
        $mform->addRule('source', null, 'maxlength', postcodes::SOURCE_LENGTH, 'client');

        $mform->addElement(
            'filepicker',
            'postcodefile',
            get_string('file'),
            null,
            ['accepted_types' => ['.csv', '.tsv', '.txt', '.gz']]
        );
        $mform->addRule('postcodefile', null, 'required');

        $this->add_action_buttons(false, get_string('importpostcodes', 'local_address'));
    }

    /**
     * Check what was posted.
     *
     * @param array $data The values.
     * @param array $files The files.
     * @return string[] Element => what is wrong.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (trim($data['source']) === '') {
            $errors['source'] = get_string('required');
        }
        // A value that is not in its list is dropped by the form, not refused.
        foreach (['country', 'format'] as $name) {
            if (empty($data[$name])) {
                $errors[$name] = get_string('required');
            }
        }
        return $errors;
    }
}
