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

use mod_satisfactionsurvey\service\pending_service;

/**
 * Event observers: pending-state refresh at login and cache invalidation when the
 * user's audience membership changes.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * Refresh pending state for the fresh session.
     *
     * @param \core\event\user_loggedin $event The event.
     */
    public static function user_loggedin(\core\event\user_loggedin $event): void {
        self::invalidate_user((int) $event->objectid);
    }

    /**
     * Group membership changed: the user's audience may have changed.
     *
     * @param \core\event\group_member_added $event The event.
     */
    public static function group_member_added(\core\event\group_member_added $event): void {
        self::invalidate_user((int) $event->relateduserid);
    }

    /**
     * Group membership changed: the user's audience may have changed.
     *
     * @param \core\event\group_member_removed $event The event.
     */
    public static function group_member_removed(\core\event\group_member_removed $event): void {
        self::invalidate_user((int) $event->relateduserid);
    }

    /**
     * Enrolment removed: the user's candidate set shrank.
     *
     * @param \core\event\user_enrolment_deleted $event The event.
     */
    public static function user_enrolment_deleted(\core\event\user_enrolment_deleted $event): void {
        self::invalidate_user((int) $event->relateduserid);
    }

    /**
     * Enrolment created: the user may have gained pending surveys.
     *
     * @param \core\event\user_enrolment_created $event The event.
     */
    public static function user_enrolment_created(\core\event\user_enrolment_created $event): void {
        self::invalidate_user((int) $event->relateduserid);
    }

    /**
     * Enrolment status changed: suspended and restored users have different
     * pending sets.
     *
     * @param \core\event\user_enrolment_updated $event The event.
     */
    public static function user_enrolment_updated(\core\event\user_enrolment_updated $event): void {
        self::invalidate_user((int) $event->relateduserid);
    }

    /**
     * Role assignment may grant submit/exempt capabilities.
     *
     * @param \core\event\role_assigned $event The event.
     */
    public static function role_assigned(\core\event\role_assigned $event): void {
        self::invalidate_user((int) $event->relateduserid);
    }

    /**
     * Role removal may revoke submit/exempt capabilities.
     *
     * @param \core\event\role_unassigned $event The event.
     */
    public static function role_unassigned(\core\event\role_unassigned $event): void {
        self::invalidate_user((int) $event->relateduserid);
    }

    /**
     * Invalidate one real user's pending state.
     *
     * Some site-wide role events do not identify a related user. Ignoring a
     * zero id prevents an unnecessary or misleading cache operation.
     *
     * @param int $userid User id.
     */
    private static function invalidate_user(int $userid): void {
        if ($userid > 0) {
            (new pending_service())->invalidate($userid);
        }
    }
}
