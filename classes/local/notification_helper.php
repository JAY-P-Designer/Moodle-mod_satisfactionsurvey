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

namespace mod_satisfactionsurvey\local;

use core\message\message;
use core\task\manager;
use core_user;
use mod_satisfactionsurvey\task\notify_new_survey;
use mod_satisfactionsurvey\service\audience_service;
use moodle_url;

/**
 * Message API helper shared by the notification tasks.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notification_helper {
    /**
     * Queue one deduplicated new-survey notification task.
     *
     * The same survey can become available through creation, an edited date,
     * scheduled opening, or an administrator activation. Keeping the queueing
     * rule here prevents those entry points from drifting apart.
     *
     * @param int $surveyid Survey id.
     */
    public static function queue_new_survey(int $surveyid): void {
        if ($surveyid <= 0) {
            return;
        }
        $task = new notify_new_survey();
        $task->set_custom_data(['surveyid' => $surveyid]);
        manager::queue_adhoc_task($task, true);
    }

    /**
     * Whether this user has already READ a plugin notification sent at
     * or after the given time - used to optionally skip re-reminding
     * someone who demonstrably received the last one.
     *
     * Reads Moodle's own message tables directly: a message moves from
     * {notifications}.timeread being null to holding a timestamp once
     * the user opens it.
     *
     * @param int $userid User id.
     * @param int $sincetime Only consider notifications sent at/after this.
     * @return bool
     */
    public static function has_read_reminder(int $userid, int $sincetime): bool {
        global $DB;
        try {
            return $DB->record_exists_select(
                'notifications',
                'useridto = :userid AND component = :component
                 AND eventtype = :eventtype
                 AND timecreated >= :since AND timeread IS NOT NULL',
                ['userid' => $userid, 'component' => 'mod_satisfactionsurvey',
                'eventtype' => 'pendingreminder',
                'since' => $sincetime]
            );
        } catch (\Throwable $e) {
            // Never let a read-state lookup stop reminders going out -
            // failing open (send anyway) is the safer behaviour here.
            debugging('mod_satisfactionsurvey: has_read_reminder failed: '
                . $e->getMessage(), DEBUG_DEVELOPER);
            return false;
        }
    }

    /**
     * Send one plugin notification.
     *
     * @param string $provider Message provider name (db/messages.php).
     * @param int $userid Recipient user id.
     * @param string $subject Localised subject.
     * @param string $body Localised plain-text body.
     * @param int|null $surveyid Survey to open directly in web or Moodle App.
     * @return bool Whether the message was accepted for delivery.
     */
    public static function send(
        string $provider,
        int $userid,
        string $subject,
        string $body,
        ?int $surveyid = null
    ): bool {
        return self::send_with_id($provider, $userid, $subject, $body, $surveyid) !== false;
    }

    /**
     * Send one plugin notification and return Moodle's notification id.
     *
     * The public boolean send() method remains convenient for tasks. This
     * detailed variant lets the administrator diagnostic prove that a row
     * was created in Moodle's notification centre, independently of the
     * later email or Airnotifier delivery step.
     *
     * @param string $provider Message provider name (db/messages.php).
     * @param int $userid Recipient user id.
     * @param string $subject Localised subject.
     * @param string $body Localised plain-text body.
     * @param int|null $surveyid Survey to open directly.
     * @return int|false Notification id, or false when rejected.
     */
    public static function send_with_id(
        string $provider,
        int $userid,
        string $subject,
        string $body,
        ?int $surveyid = null
    ) {
        $message = new message();
        $message->component = 'mod_satisfactionsurvey';
        $message->name = $provider;
        $message->userfrom = core_user::get_noreply_user();
        $message->userto = $userid;
        $message->subject = $subject;
        $message->fullmessage = $body;
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = text_to_html($body, false, false, true);
        // Airnotifier uses smallmessage as the body displayed by Android/iOS.
        // Using the subject here made a push look like a duplicated title and
        // hid the useful reminder text.
        $message->smallmessage = shorten_text(trim(strip_tags($body)), 240);
        $message->notification = 1;
        $contexturl = new moodle_url('/mod/satisfactionsurvey/pending.php');
        $contexturlname = get_string('pendingtitle', 'mod_satisfactionsurvey');
        if ($surveyid !== null && $surveyid > 0) {
            try {
                $cm = get_coursemodule_from_instance(
                    'satisfactionsurvey',
                    $surveyid,
                    0,
                    false,
                    MUST_EXIST
                );
                $contexturl = new moodle_url(
                    '/mod/satisfactionsurvey/view.php',
                    ['id' => $cm->id]
                );
                $contexturlname = get_string('respond', 'mod_satisfactionsurvey');
            } catch (\moodle_exception $exception) {
                // Keep the pending-list fallback if the activity was deleted
                // between scheduling and delivery.
                debugging($exception->getMessage(), DEBUG_DEVELOPER);
            }
        }
        $message->contexturl = $contexturl->out(false);
        $message->contexturlname = $contexturlname;
        // The official Moodle App gives appurl precedence over contexturl.
        // Keep contexturl for web/email clients and provide an explicit deep
        // link for Airnotifier so tapping the push opens the native activity.
        // Pass an array: core_message encodes customdata itself, and a
        // pre-encoded string would reach the app double-encoded.
        $message->customdata = [
            'appurl' => $contexturl->out(false),
            'appurlopenin' => 'in-app',
        ];
        return message_send($message);
    }

    /**
     * Recipients of a survey notification: audience users with the submit
     * capability who have not completed it and are not exempt.
     *
     * @param \mod_satisfactionsurvey\entity\survey $survey The survey.
     * @return int[] User ids.
     */
    public static function get_uncompleted_recipients(
        \mod_satisfactionsurvey\entity\survey $survey
    ): array {
        global $DB;
        // A reminder must lead somewhere the student can actually answer.
        // This also keeps the manual dashboard action aligned with the
        // plugin's definition of a pending survey.
        if ((int) $survey->mandatory !== 1 || !$survey->accepts_responses()) {
            return [];
        }
        if (
            $survey->is_sitewide() && !$DB->record_exists(
                'satisfactionsurvey_question',
                ['surveyid' => $survey->id]
            )
        ) {
            return [];
        }
        return (new audience_service())->get_uncompleted_userids($survey);
    }
}
