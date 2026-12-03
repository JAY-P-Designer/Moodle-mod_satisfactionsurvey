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

use context_system;

/**
 * Manages the dedicated, read-only Quality role and its assignments.
 *
 * Capabilities are still granted through Moodle's role system, but the site
 * administrator can complete the whole workflow inside Ausculta: the service
 * creates the dedicated role, configures it and assigns selected users.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class permission_profile_service {
    /** @var string Read-only profile for institutional quality teams. */
    public const PROFILE_QUALITY = 'quality';

    /** @var string Stable shortname of the plugin-owned Quality role. */
    public const QUALITY_ROLE_SHORTNAME = 'satisfactionsurvey_quality';

    /**
     * Return the capabilities controlled by a profile.
     *
     * CAP_PREVENT is deliberately used instead of CAP_PROHIBIT. This keeps
     * normal Moodle inheritance available if the same person legitimately
     * receives a stronger role in a narrower course context.
     *
     * @param string $profile Profile identifier.
     * @return array<string, int> Capability => permission.
     */
    public static function capabilities(string $profile): array {
        if ($profile !== self::PROFILE_QUALITY) {
            throw new \invalid_parameter_exception('Unknown permission profile.');
        }

        return [
            'mod/satisfactionsurvey:viewdashboard' => CAP_ALLOW,
            'mod/satisfactionsurvey:viewreports' => CAP_ALLOW,
            'mod/satisfactionsurvey:export' => CAP_ALLOW,
            'mod/satisfactionsurvey:view' => CAP_ALLOW,
            'mod/satisfactionsurvey:preview' => CAP_ALLOW,
            'mod/satisfactionsurvey:viewquestions' => CAP_ALLOW,
            'mod/satisfactionsurvey:createfromdashboard' => CAP_PREVENT,
            'mod/satisfactionsurvey:quickedit' => CAP_PREVENT,
            'mod/satisfactionsurvey:duplicatesurveys' => CAP_PREVENT,
            'mod/satisfactionsurvey:sendreminders' => CAP_PREVENT,
            'mod/satisfactionsurvey:manageavailability' => CAP_PREVENT,
            'mod/satisfactionsurvey:manageblocking' => CAP_PREVENT,
            'mod/satisfactionsurvey:managedates' => CAP_PREVENT,
            'mod/satisfactionsurvey:deletesurveys' => CAP_PREVENT,
            'mod/satisfactionsurvey:managenotifications' => CAP_PREVENT,
            'mod/satisfactionsurvey:managepermissions' => CAP_PREVENT,
            'mod/satisfactionsurvey:diagnose' => CAP_PREVENT,
            'mod/satisfactionsurvey:configure' => CAP_PREVENT,
            'mod/satisfactionsurvey:viewaudit' => CAP_PREVENT,
            'mod/satisfactionsurvey:manage' => CAP_PREVENT,
            'mod/satisfactionsurvey:managequestions' => CAP_PREVENT,
            'mod/satisfactionsurvey:addinstance' => CAP_PREVENT,
        ];
    }

    /**
     * Apply one permission profile to an existing role at system context.
     *
     * @param string $profile Profile identifier.
     * @param int $roleid Existing Moodle role id.
     * @return array<int, array{capability: string, before: int, after: int}>
     */
    public function apply(string $profile, int $roleid): array {
        global $DB;

        if (!$DB->record_exists('role', ['id' => $roleid])) {
            throw new \invalid_parameter_exception('Unknown role.');
        }

        $context = context_system::instance();
        $changes = [];
        foreach (self::capabilities($profile) as $capability => $permission) {
            if (!$DB->record_exists('capabilities', ['name' => $capability])) {
                throw new \coding_exception('Missing capability ' . $capability);
            }
            $current = $DB->get_field('role_capabilities', 'permission', [
                'roleid' => $roleid,
                'contextid' => $context->id,
                'capability' => $capability,
            ]);
            $current = $current === false ? CAP_INHERIT : (int) $current;
            if ($current === $permission) {
                continue;
            }
            assign_capability($capability, $permission, $roleid, $context->id, true);
            $changes[] = [
                'capability' => $capability,
                'before' => $current,
                'after' => $permission,
            ];
        }
        accesslib_clear_all_caches(false);
        return $changes;
    }

    /**
     * Return the dedicated Quality role, creating it when it does not exist.
     *
     * The default profile is applied only when the role is first created. This
     * is important because later administrator changes in the advanced matrix
     * must not be overwritten whenever the page is opened.
     *
     * @return int Role id.
     */
    public function ensure_quality_role(): int {
        global $DB;

        $roleid = (int) $DB->get_field('role', 'id', [
            'shortname' => self::QUALITY_ROLE_SHORTNAME,
        ]);
        if ($roleid > 0) {
            $role = $DB->get_record(
                'role',
                ['id' => $roleid],
                'id,name,description',
                MUST_EXIST
            );
            $desiredname = get_string(
                'permissions_qualityrolename',
                'mod_satisfactionsurvey'
            );
            $desireddescription = get_string(
                'permissions_qualityroledescription',
                'mod_satisfactionsurvey'
            );
            if (
                $role->name !== $desiredname
                    || $role->description !== $desireddescription
            ) {
                $role->name = $desiredname;
                $role->description = $desireddescription;
                $DB->update_record('role', $role);
            }
            $contextlevels = array_map('intval', get_role_contextlevels($roleid));
            if (!in_array(CONTEXT_SYSTEM, $contextlevels, true)) {
                $contextlevels[] = CONTEXT_SYSTEM;
                set_role_contextlevels($roleid, array_values(array_unique($contextlevels)));
            }
            return $roleid;
        }

        $roleid = create_role(
            get_string('permissions_qualityrolename', 'mod_satisfactionsurvey'),
            self::QUALITY_ROLE_SHORTNAME,
            get_string('permissions_qualityroledescription', 'mod_satisfactionsurvey'),
            ''
        );
        if (!$roleid) {
            throw new \moodle_exception(
                'permissions_qualityrolecreatefailed',
                'mod_satisfactionsurvey'
            );
        }

        set_role_contextlevels($roleid, [CONTEXT_SYSTEM]);
        $this->apply(self::PROFILE_QUALITY, $roleid);
        return (int) $roleid;
    }

    /**
     * Assign the dedicated Quality role to valid Moodle users.
     *
     * Existing assignments are ignored, making repeated submissions safe.
     * The component marker records that the assignment is owned by Ausculta.
     *
     * @param int[] $userids User ids.
     * @return int[] Ids newly assigned by this call.
     */
    public function assign_quality_users(array $userids): array {
        global $DB;

        $roleid = $this->ensure_quality_role();
        $context = context_system::instance();
        $guestuser = guest_user();
        $guestid = $guestuser ? (int) $guestuser->id : 0;
        $added = [];

        foreach (array_unique(array_map('intval', $userids)) as $userid) {
            if ($userid <= 0 || $userid === $guestid) {
                continue;
            }
            if (!$DB->record_exists('user', ['id' => $userid, 'deleted' => 0])) {
                continue;
            }
            if (
                $DB->record_exists('role_assignments', [
                'roleid' => $roleid,
                'userid' => $userid,
                'contextid' => $context->id,
                ])
            ) {
                continue;
            }

            role_assign($roleid, $userid, $context->id, 'mod_satisfactionsurvey', 0);
            $added[] = $userid;
        }

        return $added;
    }

    /**
     * Remove the dedicated Quality role from one user at system context.
     *
     * The role is exclusive to Ausculta, so every matching assignment is
     * removed even if an administrator previously assigned it through a core
     * Moodle page instead of through this plugin page.
     *
     * @param int $userid User id.
     * @return bool Whether an assignment existed.
     */
    public function unassign_quality_user(int $userid): bool {
        global $DB;

        $roleid = $this->ensure_quality_role();
        $contextid = context_system::instance()->id;
        $assignments = $DB->get_records('role_assignments', [
            'roleid' => $roleid,
            'userid' => $userid,
            'contextid' => $contextid,
        ]);
        foreach ($assignments as $assignment) {
            role_unassign(
                $roleid,
                $userid,
                $contextid,
                (string) $assignment->component,
                (int) $assignment->itemid
            );
        }
        return !empty($assignments);
    }
}
