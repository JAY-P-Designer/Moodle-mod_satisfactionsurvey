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
 * Individually revocable plugin access using Moodle's native prohibitions.
 *
 * @package mod_satisfactionsurvey
 * @copyright 2026 Joaquim Pascoal Mulima Júnior
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class user_permission_service {
    /** @var string Reserved shortname prefix of a per-user restriction role. */
    public const ROLE_PREFIX = 'satisfactionsurvey_restrict_';

    /**
     * Capabilities.
     *
     * @return \stdClass[] Registered plugin capabilities only.
     */
    public function capabilities(): array {
        global $DB;
        require_capability('mod/satisfactionsurvey:managepermissions', context_system::instance());
        $capabilities = [];
        foreach ($DB->get_records('capabilities', ['component' => 'mod_satisfactionsurvey'], 'name ASC') as $capability) {
            $capabilities[$capability->name] = $capability;
        }
        return $capabilities;
    }

    /**
     * Return restrictions configured for one user.
     *
     * @param int $userid Account id.
     * @return string[] Prohibited plugin capabilities.
     */
    public function denied(int $userid): array {
        global $DB;
        require_capability('mod/satisfactionsurvey:managepermissions', context_system::instance());
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => self::ROLE_PREFIX . $userid]);
        if (!$roleid) {
            return [];
        }
        $records = $DB->get_records('role_capabilities', [
            'roleid' => $roleid, 'contextid' => context_system::instance()->id, 'permission' => CAP_PROHIBIT,
        ]);
        return array_values(array_intersect(
            array_keys($this->capabilities()),
            array_column(array_values($records), 'capability')
        ));
    }

    /**
     * Set restrictions for one account without editing its existing roles.
     * A native CAP_PROHIBIT applies in every plugin endpoint using capabilities,
     * even when another assigned role allows the same action.
     *
     * @param int $userid Target account.
     * @param string[] $denied Plugin capabilities to remove.
     */
    public function set_denied(int $userid, array $denied): void {
        global $DB;
        require_capability('mod/satisfactionsurvey:managepermissions', context_system::instance());
        $target = $DB->get_record('user', ['id' => $userid, 'deleted' => 0], 'id', MUST_EXIST);
        if (isguestuser($target) || is_siteadmin($userid)) {
            throw new \moodle_exception('permissions_individual_admin', 'mod_satisfactionsurvey');
        }
        $capabilities = $this->capabilities();
        foreach ($denied as $capability) {
            if (!is_string($capability) || !isset($capabilities[$capability])) {
                throw new \invalid_parameter_exception('Unknown plugin capability');
            }
        }
        $denied = array_values(array_unique($denied));
        $context = context_system::instance();
        $before = $this->denied($userid);
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => self::ROLE_PREFIX . $userid]);
        if (!$roleid && !$denied) {
            return;
        }
        if (
            $roleid && $DB->record_exists_select(
                'role_assignments',
                'roleid = :roleid AND userid <> :userid',
                ['roleid' => $roleid, 'userid' => $userid]
            )
        ) {
            throw new \coding_exception('An individual restriction role cannot be shared.');
        }
        $transaction = $DB->start_delegated_transaction();
        if (!$roleid) {
            $roleid = create_role(
                get_string('permissions_individual_role', 'mod_satisfactionsurvey', $userid),
                self::ROLE_PREFIX . $userid,
                get_string('permissions_individual_roledesc', 'mod_satisfactionsurvey'),
                ''
            );
            if (!$roleid) {
                throw new \moodle_exception('error');
            }
            set_role_contextlevels($roleid, [CONTEXT_SYSTEM]);
        }
        foreach ($capabilities as $name => $capability) {
            if (in_array($name, $denied, true)) {
                assign_capability($name, CAP_PROHIBIT, $roleid, $context->id, true);
            } else {
                unassign_capability($name, $roleid, $context->id);
            }
        }
        if ($denied) {
            role_assign($roleid, $userid, $context->id, 'mod_satisfactionsurvey', $userid);
        } else {
            role_unassign($roleid, $userid, $context->id, 'mod_satisfactionsurvey', $userid);
        }
        $transaction->allow_commit();
        accesslib_clear_all_caches(false);
        \mod_satisfactionsurvey\cache\pending_cache_helper::invalidate($userid);
        (new audit_service())->log('permissions_user_restrictions', 'user', $userid, [
            'before' => $before, 'after' => $denied,
        ]);
    }
}
