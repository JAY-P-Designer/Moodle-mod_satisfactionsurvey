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

namespace mod_satisfactionsurvey\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_satisfactionsurvey\service\pending_service;
use mod_satisfactionsurvey\service\message_settings_service;

/**
 * WS: pending surveys of the current user (feeds the automatic popup).
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_pending_surveys extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([]);
    }

    /**
     * Execute.
     *
     * @return array {count, surveys}.
     */
    public static function execute(): array {
        global $SITE, $USER;
        self::validate_parameters(self::execute_parameters(), []);
        self::validate_context(\context_system::instance());

        $pending = new pending_service();
        $details = $pending->get_pending_details((int) $USER->id);
        $now = time();
        $surveys = [];
        foreach ($details['rows'] as $row) {
            $timestamp = (int) ($row['deadlinetimestamp'] ?? 0);
            $urgencyclass = 'secondary';
            if ($timestamp > 0) {
                $remaining = $timestamp - $now;
                if ($remaining <= DAYSECS) {
                    $urgencyclass = 'danger';
                } else if ($remaining <= 3 * DAYSECS) {
                    $urgencyclass = 'warning';
                } else {
                    $urgencyclass = 'success';
                }
            }
            $surveys[] = [
                'name' => $row['surveyname'],
                'coursename' => $row['coursename'],
                'deadline' => $row['deadline'] ?? '',
                'urgencyclass' => $urgencyclass,
                'respondurl' => $row['respondurl'],
                'cmid' => (int) $row['cmid'],
                'courseid' => (int) $row['courseid'],
                'sitewide' => (bool) $row['sitewide'],
                'blocking' => (bool) $row['blocking'],
            ];
        }
        $count = count($surveys);
        $state = $pending->get_state((int) $USER->id);
        $blockedcourseids = array_values(array_map(
            'intval',
            $state['blockedcourses'] ?? []
        ));
        $total = max(0, (int) $details['total']);
        $done = min($total, max(0, (int) $details['done']));
        $progresspercentage = $total > 0
            ? (int) round(($done / $total) * 100) : 0;
        $siteblocked = $pending->is_site_blocked((int) $USER->id);
        $messages = message_settings_service::get_pending_messages(
            $surveys,
            $siteblocked,
            format_string($SITE->fullname)
        );

        return [
            'count' => $count,
            'showpopup' => $count > 0
                && $pending->should_show_popup((int) $USER->id),
            'done' => $done,
            'total' => $total,
            'progresspercentage' => $progresspercentage,
            'pendinglabel' => get_string(
                $count === 1 ? 'pending_one' : 'pending_many',
                'mod_satisfactionsurvey'
            ),
            'surveys' => $surveys,
            'siteblocked' => $siteblocked,
            'blockedcoursecount' => count($blockedcourseids),
            'blockedcourseids' => $blockedcourseids,
        ] + $messages;
    }

    /**
     * Return description.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'count' => new external_value(PARAM_INT, 'Number of pending surveys'),
            'showpopup' => new external_value(
                PARAM_BOOL,
                'Whether the popup is currently due for this user'
            ),
            'done' => new external_value(PARAM_INT, 'Completed in the current window'),
            'total' => new external_value(PARAM_INT, 'Total in the current window'),
            'progresspercentage' => new external_value(
                PARAM_INT,
                'Completion percentage in the current window'
            ),
            'pendinglabel' => new external_value(
                PARAM_TEXT,
                'Localised singular or plural pending-survey label'
            ),
            'popuptitle' => new external_value(PARAM_TEXT, 'Popup title, admin-editable'),
            'popupbody' => new external_value(PARAM_RAW, 'Popup intro text, admin-editable'),
            'blockingtitle' => new external_value(
                PARAM_TEXT,
                'Blocked-access title shared with the web page, admin-editable'
            ),
            'blockingnotice' => new external_value(
                PARAM_RAW,
                'Blocked-access message shared with the web page, admin-editable'
            ),
            'blockingcount' => new external_value(
                PARAM_INT,
                'Number of pending surveys currently restricting access'
            ),
            'blockingcountlabel' => new external_value(
                PARAM_TEXT,
                'Localised singular or plural label for the blocking survey count'
            ),
            'blockingrespondlabel' => new external_value(
                PARAM_TEXT,
                'Blocked-access primary action shared with the web page, admin-editable'
            ),
            'respondlabel' => new external_value(
                PARAM_TEXT,
                'Current primary popup action, shared by web and App'
            ),
            'remindlaterlabel' => new external_value(
                PARAM_TEXT,
                'Localised remind-later button label'
            ),
            'siteblocked' => new external_value(
                PARAM_BOOL,
                'Whether an institution-wide survey is actively blocking access'
            ),
            'blockedcoursecount' => new external_value(
                PARAM_INT,
                'Number of courses currently blocked by pending surveys'
            ),
            'blockedcourseids' => new external_multiple_structure(
                new external_value(PARAM_INT, 'Blocked course id')
            ),
            'surveys' => new external_multiple_structure(new external_single_structure([
                'name' => new external_value(PARAM_TEXT, 'Survey name'),
                'coursename' => new external_value(PARAM_TEXT, 'Course name'),
                'deadline' => new external_value(PARAM_TEXT, 'Formatted deadline, empty when none'),
                'urgencyclass' => new external_value(
                    PARAM_ALPHA,
                    'Bootstrap contextual colour: danger|warning|success|secondary'
                ),
                'respondurl' => new external_value(PARAM_URL, 'URL of the response page'),
                'cmid' => new external_value(PARAM_INT, 'Course module id'),
                'courseid' => new external_value(PARAM_INT, 'Course id'),
                'sitewide' => new external_value(
                    PARAM_BOOL,
                    'Whether this is an institution-wide survey'
                ),
                'blocking' => new external_value(
                    PARAM_BOOL,
                    'Whether this survey is currently in its blocking window'
                ),
            ])),
        ]);
    }
}
