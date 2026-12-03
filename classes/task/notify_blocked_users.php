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

namespace mod_satisfactionsurvey\task;

use mod_satisfactionsurvey\service\message_settings_service;
use mod_satisfactionsurvey\service\pending_service;
use core\task\adhoc_task;
use mod_satisfactionsurvey\local\notification_helper;
use mod_satisfactionsurvey\repository\survey_repository;

/**
 * Ad-hoc task: notify every uncompleted audience user that a survey has just
 * entered the blocking state.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notify_blocked_users extends adhoc_task {
    /**
     * Send the block notices.
     */
    public function execute(): void {
        $data = (object) $this->get_custom_data();
        $surveyid = (int) ($data->surveyid ?? 0);
        if ($surveyid <= 0) {
            return;
        }
        try {
            $survey = (new survey_repository())->get_by_id($surveyid);
        } catch (\dml_missing_record_exception $exception) {
            return; // Deleted meanwhile.
        }
        $keepblock = (bool) get_config('mod_satisfactionsurvey', 'keepblockafterclose');
        if (!$survey->is_blocking($keepblock)) {
            return; // No longer blocking (dates changed meanwhile).
        }

        try {
            $course = get_course($survey->course);
        } catch (\moodle_exception $exception) {
            mtrace("mod_satisfactionsurvey: block notice skipped for survey {$surveyid}; "
                . 'its course no longer exists.');
            return;
        }
        $payload = (object) [
            'survey' => format_string($survey->name),
            'course' => format_string($course->fullname),
        ];
        $subject = message_settings_service::get('blockedsubject', $payload);
        $body = message_settings_service::get('blockedbody', $payload);

        $sent = 0;
        $failed = 0;
        $pending = new pending_service();
        foreach (notification_helper::get_uncompleted_recipients($survey) as $userid) {
            try {
                if (
                    notification_helper::send(
                        'blockednotice',
                        $userid,
                        $subject,
                        $body,
                        $survey->id
                    )
                ) {
                    // Re-arm the on-screen popup too, for the same reason as
                    // in send_reminders: a notification a user has already
                    // dismissed the popup for is easy to miss entirely.
                    $pending->rearm_popup($userid);
                    $sent++;
                } else {
                    $failed++;
                }
            } catch (\Throwable $exception) {
                $failed++;
                debugging('mod_satisfactionsurvey block-notice message failed for user '
                    . $userid . ': ' . $exception->getMessage(), DEBUG_DEVELOPER);
                mtrace_exception($exception);
            }
        }
        mtrace("mod_satisfactionsurvey: block notice for survey {$surveyid} sent to "
            . "{$sent} user(s); {$failed} delivery failure(s).");
    }
}
