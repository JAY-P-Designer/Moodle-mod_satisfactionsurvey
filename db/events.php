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

/**
 * Event observer registrations for mod_satisfactionsurvey.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    [
        'eventname' => '\core\event\course_module_created',
        'callback' => '\mod_satisfactionsurvey\calendar_observer::module_created',
    ],
    [
        'eventname' => '\core\event\course_module_updated',
        'callback' => '\mod_satisfactionsurvey\calendar_observer::module_updated',
    ],
    [
        'eventname' => '\core\event\user_loggedin',
        'callback' => '\mod_satisfactionsurvey\observer::user_loggedin',
    ],
    [
        'eventname' => '\core\event\group_member_added',
        'callback' => '\mod_satisfactionsurvey\observer::group_member_added',
    ],
    [
        'eventname' => '\core\event\group_member_removed',
        'callback' => '\mod_satisfactionsurvey\observer::group_member_removed',
    ],
    [
        'eventname' => '\core\event\user_enrolment_deleted',
        'callback' => '\mod_satisfactionsurvey\observer::user_enrolment_deleted',
    ],
    [
        'eventname' => '\core\event\user_enrolment_created',
        'callback' => '\mod_satisfactionsurvey\observer::user_enrolment_created',
    ],
    [
        'eventname' => '\core\event\user_enrolment_updated',
        'callback' => '\mod_satisfactionsurvey\observer::user_enrolment_updated',
    ],
    [
        'eventname' => '\core\event\role_assigned',
        'callback' => '\mod_satisfactionsurvey\observer::role_assigned',
    ],
    [
        'eventname' => '\core\event\role_unassigned',
        'callback' => '\mod_satisfactionsurvey\observer::role_unassigned',
    ],
];
