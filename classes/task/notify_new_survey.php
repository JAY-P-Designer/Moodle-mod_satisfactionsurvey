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

use core\task\adhoc_task;
use mod_satisfactionsurvey\local\notification_helper;
use mod_satisfactionsurvey\repository\survey_repository;
use mod_satisfactionsurvey\service\pending_service;
use mod_satisfactionsurvey\service\message_settings_service;

/**
 * Ad-hoc task: notify every eligible audience user, as soon as a new
 * mandatory survey is created, that it is now available to answer.
 *
 * Queued from lib.php's satisfactionsurvey_add_instance() so the
 * notification goes out promptly (next cron run, typically under a minute)
 * without slowing down the "add activity" page load itself. This is what
 * makes a newly created survey surface as a popup message even for
 * students who logged in earlier and are already mid-session - the
 * automatic modal on before_footer_html_generation only re-arms at login,
 * but a Moodle message-popup notification reaches an active session too.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notify_new_survey extends adhoc_task {
    /**
     * Send the "new survey available" notices.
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
        if ((int) $survey->availability !== 1 || !$survey->accepts_responses()) {
            return; // No longer open/available by the time the task ran.
        }

        try {
            $course = get_course($survey->course);
        } catch (\moodle_exception $exception) {
            mtrace("mod_satisfactionsurvey: new-survey notice skipped for survey {$surveyid}; "
                . 'its course no longer exists.');
            return;
        }
        $payload = (object) [
            'survey' => format_string($survey->name),
            'course' => format_string($course->fullname),
        ];
        $subject = message_settings_service::get('newsurveysubject', $payload);
        $body = message_settings_service::get('newsurveybody', $payload);

        $sent = 0;
        $failed = 0;
        $pending = new pending_service();
        foreach (notification_helper::get_uncompleted_recipients($survey) as $userid) {
            try {
                if (
                    notification_helper::send(
                        'newsurvey',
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
                // One broken destination must not prevent every remaining
                // student from receiving the notification.
                $failed++;
                debugging('mod_satisfactionsurvey new-survey message failed for user '
                    . $userid . ': ' . $exception->getMessage(), DEBUG_DEVELOPER);
                mtrace_exception($exception);
            }
            // Re-arm the automatic popup for this user's next page load too,
            // even within their current session.
            $pending->invalidate($userid);
        }
        mtrace("mod_satisfactionsurvey: new-survey notice for survey {$surveyid} sent to "
            . "{$sent} user(s); {$failed} delivery failure(s).");
    }
}
