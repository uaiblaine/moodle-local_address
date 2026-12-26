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
 * Admin settings.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $ADMIN->add('localplugins', new admin_category(
        'local_address_category',
        new lang_string('pluginname', 'local_address')
    ));

    $settings = new admin_settingpage('local_address', new lang_string('settingspage', 'local_address'));
    $ADMIN->add('local_address_category', $settings);
    $ADMIN->add('local_address_category', new admin_externalpage(
        'local_address_postcodes',
        new lang_string('postcodetables', 'local_address'),
        new \core\url('/local/address/postcodes.php')
    ));

    if ($ADMIN->fulltree) {
        $settings->add(new admin_setting_configselect(
            'local_address/defaultcountry',
            new lang_string('defaultcountry', 'local_address'),
            new lang_string('defaultcountry_desc', 'local_address'),
            \local_address\local\settings::get_site_country(),
            ['' => new lang_string('defaultcountrynone', 'local_address')] + get_string_manager()->get_list_of_countries(true)
        ));

        $settings->add(new admin_setting_configtext(
            'local_address/maxspread',
            new lang_string('maxspread', 'local_address'),
            new lang_string('maxspread_desc', 'local_address'),
            \local_address\local\settings::MAX_SPREAD,
            '/^\d{1,8}$/',
            8
        ));

        $settings->add(new admin_setting_configcheckbox(
            'local_address/viacep',
            new lang_string('viacep', 'local_address'),
            new lang_string('viacep_desc', 'local_address'),
            1
        ));

        $settings->add(new admin_setting_heading(
            'local_address/googleheading',
            new lang_string('googleheading', 'local_address'),
            new lang_string('googleheading_desc', 'local_address')
        ));

        $settings->add(new admin_setting_configcheckbox(
            'local_address/google',
            new lang_string('google', 'local_address'),
            new lang_string('google_desc', 'local_address'),
            0
        ));

        $settings->add(new admin_setting_configpasswordunmask(
            'local_address/browserkey',
            new lang_string('browserkey', 'local_address'),
            new lang_string('browserkey_desc', 'local_address'),
            ''
        ));

        $settings->add(new admin_setting_configpasswordunmask(
            'local_address/serverkey',
            new lang_string('serverkey', 'local_address'),
            new lang_string('serverkey_desc', 'local_address'),
            ''
        ));

        $settings->add(new admin_setting_configtext(
            'local_address/refreshlimit',
            new lang_string('refreshlimit', 'local_address'),
            new lang_string('refreshlimit_desc', 'local_address'),
            \local_address\local\settings::REFRESH_LIMIT,
            '/^\d{1,9}$/',
            9
        ));
    }
}
