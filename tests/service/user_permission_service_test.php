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
 * User permission service test.
 *
 * @package mod_satisfactionsurvey
 * @copyright 2026 Joaquim Pascoal Mulima Júnior
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_satisfactionsurvey\service\user_permission_service
 */
final class user_permission_service_test extends advanced_testcase {
    /**
     * Individual prohibitions override the shared role without changing peers.
     */
    public function test_restrict_and_restore_one_of_two_managers(): void {
        global $DB;
        $this->resetAfterTest();
        $context = context_system::instance();
        $managerrole = $DB->get_field('role', 'id', ['shortname' => 'manager'], MUST_EXIST);
        $first = $this->getDataGenerator()->create_user();
        $second = $this->getDataGenerator()->create_user();
        role_assign($managerrole, $first->id, $context->id);
        role_assign($managerrole, $second->id, $context->id);
        $this->setAdminUser();
        $caps = ['mod/satisfactionsurvey:viewaudit', 'mod/satisfactionsurvey:manageavailability'];
        foreach ($caps as $cap) {
            $this->assertTrue(has_capability($cap, $context, $first));
            $this->assertTrue(has_capability($cap, $context, $second));
        }
        $service = new user_permission_service();
        $service->set_denied((int) $first->id, $caps);
        foreach ($caps as $cap) {
            $this->assertFalse(has_capability($cap, $context, $first));
            $this->assertTrue(has_capability($cap, $context, $second));
        }
        $this->assertTrue(has_capability('mod/satisfactionsurvey:managepermissions', $context, $first));
        $this->assertFalse(has_capability('moodle/site:config', $context, $first));
        $this->assertTrue($DB->record_exists('satisfactionsurvey_audit', [
            'action' => 'permissions_user_restrictions', 'objecttype' => 'user', 'objectid' => $first->id,
        ]));
        $service->set_denied((int) $first->id, []);
        foreach ($caps as $cap) {
            $this->assertTrue(has_capability($cap, $context, $first));
        }
    }

    /**
     * Clearing a restriction never grants a capability absent from the roles.
     */
    public function test_restoring_inheritance_does_not_grant_new_access(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setAdminUser();
        $cap = 'mod/satisfactionsurvey:viewaudit';
        $service = new user_permission_service();
        $service->set_denied((int) $user->id, [$cap]);
        $service->set_denied((int) $user->id, []);
        $this->assertFalse(has_capability($cap, context_system::instance(), $user));
    }

    /**
     * Only plugin capabilities may be changed through the individual matrix.
     */
    public function test_core_capability_is_rejected(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setAdminUser();
        $this->expectException(\invalid_parameter_exception::class);
        (new user_permission_service())->set_denied((int) $user->id, ['moodle/site:config']);
    }

    /**
     * A revoked permission also protects direct service calls.
     */
    public function test_user_without_permission_cannot_change_restrictions(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $this->expectException(\required_capability_exception::class);
        (new user_permission_service())->set_denied((int) $user->id, []);
    }
}
