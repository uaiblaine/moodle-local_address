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

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests of the settings, as the code and as the page see them.
 *
 * @package    local_address
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(settings::class)]
final class settings_test extends \advanced_testcase {
    /**
     * What a setting means before it is saved and when it was written past its page.
     *
     * @return void
     */
    public function test_reading(): void {
        global $CFG;
        $this->resetAfterTest();
        foreach (['defaultcountry', 'viacep', 'google', 'refreshlimit', 'maxspread', 'serverkey', 'browserkey'] as $name) {
            unset_config($name, 'local_address');
        }
        $CFG->country = 'PT';
        $this->assertSame('PT', settings::get_default_country());
        $this->assertTrue(settings::is_viacep_enabled());
        $this->assertFalse(settings::is_google_enabled());
        $this->assertSame(10000, settings::get_refresh_limit());
        $this->assertSame(2000, settings::get_max_spread());
        $this->assertSame(['', ''], [settings::get_server_key(), settings::get_browser_key()]);

        // Core keeps 0 for a site that names no country.
        foreach (['0', '', null, 'XX'] as $none) {
            $CFG->country = $none;
            $this->assertSame('', settings::get_default_country(), var_export($none, true));
        }

        set_config('defaultcountry', '', 'local_address');
        set_config('viacep', '0', 'local_address');
        set_config('refreshlimit', '-5', 'local_address');
        set_config('maxspread', '-1', 'local_address');
        $this->assertSame('', settings::get_default_country());
        $this->assertFalse(settings::is_viacep_enabled());
        $this->assertSame(0, settings::get_refresh_limit());
        $this->assertSame(0, settings::get_max_spread());
    }

    /**
     * The default of each setting can be saved, so that none comes back as new on every upgrade.
     *
     * @return void
     */
    public function test_every_default_is_saved(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        foreach (['0' => '', 'PT' => 'PT'] as $country => $saved) {
            $CFG->country = (string) $country;
            unset_config('defaultcountry', 'local_address');
            $page = admin_get_root(true)->locate('local_address');
            foreach ($page->settings as $setting) {
                if (!$setting instanceof \admin_setting_heading) {
                    $this->assertSame('', $setting->write_setting($setting->get_defaultsetting()), $setting->name);
                    $this->assertNotNull($setting->get_setting(), $setting->name);
                }
            }
            $this->assertSame($saved, get_config('local_address', 'defaultcountry'));
        }
    }

    /**
     * The page refuses a negative limit, and only whoever configures the site sees it.
     *
     * @return void
     */
    public function test_the_page(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $root = admin_get_root(true);
        $page = $root->locate('local_address');
        $this->assertInstanceOf(\admin_settingpage::class, $page);
        $this->assertNotNull($root->locate('local_address_postcodes'));
        foreach (['refreshlimit', 'maxspread'] as $name) {
            $this->assertNotSame('', $page->settings->{'local_address' . $name}->write_setting('-1'), $name);
            $this->assertSame('', $page->settings->{'local_address' . $name}->write_setting('0'), $name);
            $this->assertSame('0', get_config('local_address', $name));
        }

        $this->setUser($this->getDataGenerator()->create_user());
        $root = admin_get_root(true);
        $this->assertNull($root->locate('local_address'));
        $this->assertNull($root->locate('local_address_postcodes'));
    }
}
