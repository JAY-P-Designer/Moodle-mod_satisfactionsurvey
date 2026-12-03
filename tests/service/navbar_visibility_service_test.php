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

namespace mod_satisfactionsurvey\service;

use advanced_testcase;
use context_system;

/**
 * Navbar visibility service test.
 *
 * @package mod_satisfactionsurvey
 * @covers \mod_satisfactionsurvey\service\navbar_visibility_service
 *
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class navbar_visibility_service_test extends advanced_testcase {
    /**
     * The global setting preserves access and repeated submissions are idempotent.
     */
    public function test_global_state_and_existing_permissions(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        unset_config('shownavbar', 'mod_satisfactionsurvey');
        $this->assertTrue(navbar_visibility_service::is_enabled());
        $manager = $this->getDataGenerator()->create_user();
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'manager'], MUST_EXIST);
        $context = context_system::instance();
        role_assign($roleid, $manager->id, $context->id);
        navbar_visibility_service::set_enabled(false);
        $this->assertFalse(navbar_visibility_service::is_enabled());
        $this->assertTrue(has_capability('mod/satisfactionsurvey:viewdashboard', $context, $manager));
        $this->assertSame(1, $DB->count_records(
            'satisfactionsurvey_audit',
            ['action' => 'dashboard_navbar_visibility']
        ));
        navbar_visibility_service::set_enabled(false);
        $this->assertSame(1, $DB->count_records(
            'satisfactionsurvey_audit',
            ['action' => 'dashboard_navbar_visibility']
        ));
        navbar_visibility_service::set_enabled(true);
        $this->assertTrue(navbar_visibility_service::is_enabled());
    }

    /**
     * Dashboard access alone cannot modify the site configuration.
     */
    public function test_reject_without_configure(): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\required_capability_exception::class);
        navbar_visibility_service::set_enabled(false);
    }
}
