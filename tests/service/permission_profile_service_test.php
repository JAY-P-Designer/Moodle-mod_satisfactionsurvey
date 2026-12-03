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
 * Tests for administrator-applied permission profiles.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey\service\permission_profile_service
 */
final class permission_profile_service_test extends advanced_testcase {
    /**
     * Quality staff receive reporting access without mutation capabilities.
     */
    public function test_quality_profile_is_read_only(): void {
        global $DB;
        $this->resetAfterTest();

        $roleid = create_role('Quality reviewer', 'qualityreviewer', 'Read-only quality role');
        $changes = (new permission_profile_service())->apply(
            permission_profile_service::PROFILE_QUALITY,
            $roleid
        );

        $this->assertNotEmpty($changes);
        $contextid = context_system::instance()->id;
        $permissions = $DB->get_records_menu('role_capabilities', [
            'roleid' => $roleid,
            'contextid' => $contextid,
        ], '', 'capability, permission');

        $this->assertSame(
            CAP_ALLOW,
            (int) $permissions['mod/satisfactionsurvey:viewdashboard']
        );
        $this->assertSame(
            CAP_ALLOW,
            (int) $permissions['mod/satisfactionsurvey:viewreports']
        );
        $this->assertSame(
            CAP_ALLOW,
            (int) $permissions['mod/satisfactionsurvey:export']
        );
        $this->assertSame(
            CAP_ALLOW,
            (int) $permissions['mod/satisfactionsurvey:preview']
        );
        $this->assertSame(
            CAP_ALLOW,
            (int) $permissions['mod/satisfactionsurvey:viewquestions']
        );
        $this->assertSame(
            CAP_PREVENT,
            (int) $permissions['mod/satisfactionsurvey:createfromdashboard']
        );
        $this->assertSame(
            CAP_PREVENT,
            (int) $permissions['mod/satisfactionsurvey:quickedit']
        );
        $this->assertSame(
            CAP_PREVENT,
            (int) $permissions['mod/satisfactionsurvey:deletesurveys']
        );
        $this->assertSame(
            CAP_PREVENT,
            (int) $permissions['mod/satisfactionsurvey:managequestions']
        );
        $this->assertSame(
            CAP_PREVENT,
            (int) $permissions['mod/satisfactionsurvey:addinstance']
        );
        $this->assertSame(CAP_PREVENT, (int) $permissions['mod/satisfactionsurvey:viewaudit']);
    }

    /**
     * Reapplying an unchanged profile performs no writes.
     */
    public function test_quality_profile_is_idempotent(): void {
        $this->resetAfterTest();
        $roleid = create_role('Quality reviewer', 'qualityreviewer', 'Read-only quality role');
        $service = new permission_profile_service();

        $this->assertNotEmpty($service->apply(
            permission_profile_service::PROFILE_QUALITY,
            $roleid
        ));
        $this->assertSame([], $service->apply(
            permission_profile_service::PROFILE_QUALITY,
            $roleid
        ));
    }

    /**
     * The dedicated role is created once and is assignable at system level.
     */
    public function test_ensure_quality_role_is_idempotent(): void {
        global $DB;
        $this->resetAfterTest();

        $service = new permission_profile_service();
        $firstroleid = $service->ensure_quality_role();
        $secondroleid = $service->ensure_quality_role();

        $this->assertSame($firstroleid, $secondroleid);
        $this->assertEquals(1, $DB->count_records('role', [
            'shortname' => permission_profile_service::QUALITY_ROLE_SHORTNAME,
        ]));
        $this->assertTrue($DB->record_exists('role_context_levels', [
            'roleid' => $firstroleid,
            'contextlevel' => CONTEXT_SYSTEM,
        ]));
        $this->assertEquals(CAP_ALLOW, $DB->get_field(
            'role_capabilities',
            'permission',
            [
                'roleid' => $firstroleid,
                'contextid' => context_system::instance()->id,
                'capability' => 'mod/satisfactionsurvey:viewreports',
            ]
        ));
    }

    /**
     * Existing dedicated role names are normalised to the current label.
     */
    public function test_existing_quality_role_name_is_normalised(): void {
        global $DB;
        $this->resetAfterTest();

        $roleid = create_role(
            'Qualidade - Ausculta',
            permission_profile_service::QUALITY_ROLE_SHORTNAME,
            'Quality role'
        );
        $resolvedroleid = (new permission_profile_service())->ensure_quality_role();

        $this->assertSame($roleid, $resolvedroleid);
        $this->assertSame(
            get_string('permissions_qualityrolename', 'mod_satisfactionsurvey'),
            $DB->get_field('role', 'name', ['id' => $roleid])
        );
    }

    /**
     * Users can be assigned idempotently and removed from the dedicated role.
     */
    public function test_assign_and_unassign_quality_users(): void {
        global $DB;
        $this->resetAfterTest();

        $user = $this->getDataGenerator()->create_user();
        $service = new permission_profile_service();
        $roleid = $service->ensure_quality_role();
        $contextid = context_system::instance()->id;

        $this->assertSame([(int) $user->id], $service->assign_quality_users([(int) $user->id]));
        $this->assertSame([], $service->assign_quality_users([$user->id]));
        $assignment = $DB->get_record('role_assignments', [
            'roleid' => $roleid,
            'userid' => $user->id,
            'contextid' => $contextid,
        ], '*', MUST_EXIST);
        $this->assertSame('mod_satisfactionsurvey', $assignment->component);

        $this->assertTrue($service->unassign_quality_user((int) $user->id));
        $this->assertFalse($service->unassign_quality_user((int) $user->id));
        $this->assertFalse($DB->record_exists('role_assignments', [
            'roleid' => $roleid,
            'userid' => $user->id,
            'contextid' => $contextid,
        ]));
    }
}
