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
 * A form with addresses, for the tests of the element.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_address\fixtures;

use local_address\form\address_element;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * A form with one address, or more.
 *
 * Its custom data: names (string[]), label (string), options (array), required (bool), freeze (bool),
 * value (mixed, the default) and error (string, what validation() answers).
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class address_element_form extends \moodleform {
    /**
     * Defines the form.
     *
     * @return void
     */
    protected function definition() {
        $data = $this->_customdata;
        address_element::register();
        foreach ($data['names'] ?? ['home'] as $name) {
            $this->_form->addElement(
                address_element::TYPE,
                $name,
                $data['label'] ?? 'Home address',
                null,
                $data['options'] ?? []
            );
            if (array_key_exists('value', $data)) {
                $this->_form->setDefault($name, $data['value']);
            }
            if (!empty($data['required'])) {
                $this->_form->addRule($name, get_string('required'), 'required', null, 'client');
            }
            if (!empty($data['freeze'])) {
                $this->_form->hardFreeze($name);
            }
        }
        $this->add_action_buttons();
    }

    /**
     * Validates the form.
     *
     * @param array $data The values.
     * @param array $files The files.
     * @return string[] Element => error.
     */
    public function validation($data, $files) {
        return empty($this->_customdata['error']) ? [] : ['home' => $this->_customdata['error']];
    }

    /**
     * The error of an element.
     *
     * @param string $name Name of the element.
     * @return string The error, '' for none.
     */
    public function get_error(string $name = 'home'): string {
        return (string) $this->_form->getElementError($name);
    }
}
