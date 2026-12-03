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
use core\task\scheduled_task;
use mod_satisfactionsurvey\local\notification_helper;
use mod_satisfactionsurvey\repository\survey_repository;
use mod_satisfactionsurvey\service\pending_service;

/**
 * Reminder task: users with an uncompleted mandatory survey that is already
 * blocking, or whose blocking date arrives within the configured lead time,
 * receive notifications according to the administrator's repeat interval.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class send_reminders extends scheduled_task {
    /**
     * Localised task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_sendreminders', 'mod_satisfactionsurvey');
    }

    /**
     * Send the reminders.
     */
    public function execute(): void {
        $sent = $this->send_now(false);
        mtrace("mod_satisfactionsurvey: {$sent} reminder(s) sent.");
    }

    /**
     * Send reminders synchronously and return the real delivery count.
     *
     * Scheduled execution respects the configured repeat/read rules. A
     * deliberate admin click may force delivery because its purpose is to
     * send the reminder now, not merely simulate the next cron run.
     *
     * @param bool $force Ignore repeat and already-read suppression.
     * @return int Number of notifications sent, or popups rearmed for a
     *             forced manual execution.
     */
    public function send_now(bool $force = false): int {
        global $DB;
        $now = time();
        $keepblock = (bool) get_config('mod_satisfactionsurvey', 'keepblockafterclose');
        $repository = new survey_repository();

        // Surveys blocking now, or blocking within the look-ahead window.
        $blocking = $repository->get_blocking_surveys($keepblock, $now);
        // Get_timing() already supplies the three-day default when unset.
        // An explicit zero is meaningful: do not send before blocking.
        $lookahead = max(
            0,
            message_settings_service::get_timing('reminder', 'lead')
        );
        $params = ['now1' => $now, 'until' => $now + $lookahead, 'now2' => $now];
        $upcoming = $DB->get_records_sql(
            "SELECT s.* FROM {satisfactionsurvey} s
              WHERE s.mandatory = 1 AND s.availability = 1
                AND s.blockdate > :now1 AND s.blockdate <= :until
                AND (s.closedate = 0 OR s.closedate > :now2)",
            $params
        );
        $surveys = $blocking;
        foreach ($upcoming as $record) {
            if (!isset($surveys[(int) $record->id])) {
                $surveys[(int) $record->id] = $repository->get_by_id((int) $record->id);
            }
        }

        $sent = 0;
        $rearmed = 0;
        $pendingservice = new pending_service();
        $dateformat = get_string('strftimedatetimeshort', 'langconfig');

        foreach ($surveys as $survey) {
            $course = get_course($survey->course);
            $deadline = $survey->blockdate ?: $survey->closedate;
            $payload = (object) [
                'survey' => format_string($survey->name),
                'course' => format_string($course->fullname),
                'deadline' => $deadline ? userdate($deadline, $dateformat)
                    : get_string('notavailable_short', 'mod_satisfactionsurvey'),
            ];
            $subject = message_settings_service::get('remindersubject', $payload);
            $body = message_settings_service::get('reminderbody', $payload);

            foreach (notification_helper::get_uncompleted_recipients($survey) as $userid) {
                // Repeat frequency is now admin-configurable rather than
                // hardcoded to once per day. The stored preference is a
                // TIMESTAMP now (not a Ymd date string), so any interval
                // can be honoured - a legacy Ymd value simply reads as a
                // very old timestamp and correctly allows a send.
                // Scheduled tasks have one-minute resolution. Protect a
                // zero/sub-minute value from turning into one message on
                // every cron pass while retaining the configured duration.
                $repeatevery = max(
                    MINSECS,
                    message_settings_service::get_timing('reminder', 'repeat')
                );
                $lastsent = (int) get_user_preferences(
                    'mod_satisfactionsurvey_lastreminder',
                    0,
                    $userid
                );
                if (!$force && $lastsent > 0 && ($now - $lastsent) < $repeatevery) {
                    continue;
                }
                // Optionally skip users who have already SEEN (read) a
                // reminder but not answered - off by default, since
                // repeatedly nudging someone who demonstrably received
                // the message is a more intrusive choice than reminding
                // someone who may never have seen it.
                if (
                    !$force && !message_settings_service::repeat_after_seen() && $lastsent > 0
                        && notification_helper::has_read_reminder($userid, $lastsent)
                ) {
                    continue;
                }
                // A deliberate admin send always reactivates the visual
                // popup before attempting Moodle message delivery. This
                // guarantees that "Answer later" is overridden even if
                // the user's notification channel rejects the message.
                if ($force) {
                    $pendingservice->rearm_popup($userid);
                    $rearmed++;
                }
                $delivered = false;
                try {
                    $delivered = notification_helper::send(
                        'pendingreminder',
                        $userid,
                        $subject,
                        $body,
                        $survey->id
                    );
                } catch (\Throwable $exception) {
                    debugging('mod_satisfactionsurvey reminder message failed: '
                        . $exception->getMessage(), DEBUG_DEVELOPER);
                    mtrace_exception($exception);
                }
                if ($delivered) {
                    if (!$force) {
                        // Automatic reminders rearm only after successful
                        // message delivery; the force path already did it.
                        $pendingservice->rearm_popup($userid);
                    }
                    // Stored as a timestamp (was a Ymd date string), so
                    // the configurable repeat interval above can be
                    // honoured at any granularity, not just per-day.
                    set_user_preference(
                        'mod_satisfactionsurvey_lastreminder',
                        $now,
                        $userid
                    );
                    $sent++;
                }
            }
        }
        return $force ? $rearmed : $sent;
    }
}
