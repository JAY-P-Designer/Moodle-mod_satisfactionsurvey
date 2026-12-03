<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

declare(strict_types=1);

namespace mod_satisfactionsurvey;

use advanced_testcase;

/**
 * Installation and uninstallation lifecycle tests.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::xmldb_satisfactionsurvey_install
 * @covers     ::xmldb_satisfactionsurvey_uninstall
 */
final class lifecycle_test extends advanced_testcase {
    /**
     * Fresh installations receive deterministic operational and privacy
     * defaults without requiring the administrator to open the settings UI.
     */
    public function test_install_sets_expected_defaults(): void {
        global $CFG;
        $this->resetAfterTest();
        require_once($CFG->dirroot . '/mod/satisfactionsurvey/db/install.php');

        $keys = [
            'institutionname', 'supportphone', 'supportemail',
            'supportwhatsapp', 'forcetimezone', 'remindinterval',
            'keepblockafterclose', 'storeip', 'storeauditip',
            'ratelimitwindow', 'ratelimitsubmit', 'ratelimitreport',
            'ratelimitexport', 'auditretention',
        ];
        foreach ($keys as $key) {
            unset_config($key, 'mod_satisfactionsurvey');
        }

        $this->assertTrue(\xmldb_satisfactionsurvey_install());
        $this->assertSame('', get_config('mod_satisfactionsurvey', 'institutionname'));
        $this->assertSame('', get_config('mod_satisfactionsurvey', 'supportphone'));
        $this->assertSame('', get_config('mod_satisfactionsurvey', 'supportemail'));
        $this->assertSame('', get_config('mod_satisfactionsurvey', 'supportwhatsapp'));
        $this->assertSame('', get_config('mod_satisfactionsurvey', 'forcetimezone'));
        $this->assertSame(
            4 * HOURSECS,
            (int) get_config('mod_satisfactionsurvey', 'remindinterval')
        );
        $this->assertSame(0, (int) get_config('mod_satisfactionsurvey', 'keepblockafterclose'));
        $this->assertSame(0, (int) get_config('mod_satisfactionsurvey', 'storeip'));
        $this->assertSame(0, (int) get_config('mod_satisfactionsurvey', 'storeauditip'));
        $this->assertSame(60, (int) get_config('mod_satisfactionsurvey', 'ratelimitwindow'));
        $this->assertSame(10, (int) get_config('mod_satisfactionsurvey', 'ratelimitsubmit'));
        $this->assertSame(60, (int) get_config('mod_satisfactionsurvey', 'ratelimitreport'));
        $this->assertSame(10, (int) get_config('mod_satisfactionsurvey', 'ratelimitexport'));
        $this->assertSame(365, (int) get_config('mod_satisfactionsurvey', 'auditretention'));
    }

    /**
     * The uninstall hook removes only this plugin's preferences and clears
     * all three cache definitions, including the session cache.
     */
    public function test_uninstall_cleanup_is_complete_and_prefix_safe(): void {
        global $CFG;
        $this->resetAfterTest();
        $this->setAdminUser();
        require_once($CFG->dirroot . '/mod/satisfactionsurvey/db/uninstall.php');

        $user = $this->getDataGenerator()->create_user();
        set_user_preference('mod_satisfactionsurvey_lastreminder', 123, $user->id);
        set_user_preference('mod_satisfactionsurvey_dashboardfilters', '{}', $user->id);
        set_user_preference('modXsatisfactionsurveyXlastreminder', 'keep', $user->id);

        $caches = [
            \cache::make('mod_satisfactionsurvey', 'pendingblock'),
            \cache::make('mod_satisfactionsurvey', 'surveystats'),
            \cache::make('mod_satisfactionsurvey', 'pendinglist'),
        ];
        foreach ($caches as $cache) {
            $cache->set('lifecycle', ['present' => true]);
            $this->assertNotFalse($cache->get('lifecycle'));
        }

        $this->assertTrue(\xmldb_satisfactionsurvey_uninstall());
        $this->assertFalse(get_user_preferences(
            'mod_satisfactionsurvey_lastreminder',
            false,
            $user->id
        ));
        $this->assertFalse(get_user_preferences(
            'mod_satisfactionsurvey_dashboardfilters',
            false,
            $user->id
        ));
        $this->assertSame('keep', get_user_preferences(
            'modXsatisfactionsurveyXlastreminder',
            '',
            $user->id
        ));
        foreach ($caches as $cache) {
            $this->assertFalse($cache->get('lifecycle'));
        }
    }
}
