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

/**
 * Refresh calendar dates after Moodle binds an activity or changes its visibility.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class calendar_observer {
    /**
     * Handle creation, including bulk creation and duplication through add_moduleinfo.
     *
     * @param \core\event\course_module_created $event Event.
     */
    public static function module_created(\core\event\course_module_created $event): void {
        self::refresh($event);
    }

    /**
     * Handle normal activity settings and visibility changes.
     *
     * @param \core\event\course_module_updated $event Event.
     */
    public static function module_updated(\core\event\course_module_updated $event): void {
        self::refresh($event);
    }

    /**
     * Ignore events belonging to other activity modules.
     *
     * @param \core\event\base $event Event.
     */
    private static function refresh(\core\event\base $event): void {
        if (($event->other['modulename'] ?? '') === 'satisfactionsurvey') {
            // Native course editing can hide/show surveys outside the SIGAQ dashboard.
            \cache_helper::purge_by_event('mod_satisfactionsurvey/surveyschanged');
            (new \mod_satisfactionsurvey\service\calendar_service())->sync((int) $event->other['instanceid']);
        }
    }
}
