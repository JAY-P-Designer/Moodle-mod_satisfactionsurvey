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

use mod_satisfactionsurvey\entity\survey;

/**
 * Read-only presentation data for the notifications and blocking diagnostic.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class diagnostics_service {
    /**
     * Describe a check without relying on colour or icons alone.
     *
     * @param string $title Title.
     * @param string $detail Detail.
     * @param string $tone Tone.
     */
    private static function check(string $title, string $detail, string $tone): array {
        return ['title' => get_string($title, 'mod_satisfactionsurvey'), 'detail' => $detail,
            'tone' => $tone, 'state' => get_string('diag_state_' . $tone, 'mod_satisfactionsurvey')];
    }

    /**
     * Inspect configuration and current rules without sending messages or changing user state.
     *
     * @param int $courseid Courseid.
     * @param int $userid Userid.
     */
    public function report(int $courseid = 0, int $userid = 0): array {
        global $DB, $CFG, $USER, $SCRIPT;
        require_capability('mod/satisfactionsurvey:diagnose', \context_system::instance());
        $now = time();
        $str = static fn(string $key, $a = null): string => get_string($key, 'mod_satisfactionsurvey', $a);
        $date = static fn(int $time): string => $time > 0
            ? \satisfactionsurvey_userdate($time, '%d-%m-%Y %H:%M') : get_string('diag_notset', 'mod_satisfactionsurvey');

        $registered = $DB->get_records_menu('message_providers', ['component' => 'mod_satisfactionsurvey'], '', 'name,id');
        $missing = array_values(array_diff(['newsurvey', 'pendingreminder', 'blockednotice'], array_keys($registered)));
        $checks = [self::check('diag_providers', $str($missing ? 'diagnose_messageprovidersmissing'
            : 'diagnose_messageprovidersok', $missing ? implode(', ', $missing) : 3), $missing ? 'danger' : 'success')];

        $taskrows = $DB->get_records_select(
            'task_scheduled',
            $DB->sql_like('classname', ':component'),
            ['component' => '%mod_satisfactionsurvey%']
        );
        $tasks = [];
        $taskhealthy = true;
        foreach (['update_survey_states', 'send_reminders'] as $taskname) {
            $task = null;
            foreach ($taskrows as $candidate) {
                if (ltrim($candidate->classname, '\\') === 'mod_satisfactionsurvey\\task\\' . $taskname) {
                    $task = $candidate;
                    break;
                }
            }
            $healthy = $task && empty($task->disabled) && (int) $task->lastruntime > 0
                && $now - (int) $task->lastruntime <= 10 * MINSECS;
            $taskhealthy = $taskhealthy && $healthy;
            $tasks[] = ['name' => $str('diag_task_' . $taskname), 'classname' => $taskname,
                'lastrun' => $task && $task->lastruntime ? $date((int) $task->lastruntime) : get_string('never'),
                'tone' => $healthy ? 'success' : 'warning',
                'state' => !$task ? $str('diagnose_taskmissing')
                    : (!empty($task->disabled) ? $str('diagnose_taskdisabled')
                        : $str($healthy ? 'diag_state_success' : 'diag_state_warning'))];
        }
        $queued = $DB->count_records_select(
            'task_adhoc',
            $DB->sql_like('classname', ':component'),
            ['component' => '%mod_satisfactionsurvey%']
        );
        $checks[] = self::check(
            'diag_cron',
            $str($taskhealthy ? 'diagnose_cronok' : 'diagnose_cronwarning', $queued),
            $taskhealthy ? 'success' : 'warning'
        );

        $airfile = $CFG->dirroot . '/message/output/airnotifier/message_output_airnotifier.php';
        $installed = is_readable($airfile);
        $configured = false;
        if ($installed) {
            require_once($airfile);
            try {
                $configured = class_exists('message_output_airnotifier')
                    && (new \message_output_airnotifier())->is_system_configured();
            } catch (\Throwable $exception) {
                debugging('Airnotifier diagnostic failed: ' . $exception->getMessage(), DEBUG_DEVELOPER);
            }
        }
        $processor = $DB->get_record('message_processors', ['name' => 'airnotifier']);
        $enabled = $processor && !empty($processor->enabled);
        $checks[] = self::check(
            'diag_airnotifier',
            $str($installed ? 'diag_airinstalled' : 'diag_airmissing'),
            $installed ? 'success' : 'danger'
        );
        $checks[] = self::check(
            'diag_airconfiguration',
            $str($configured ? 'diag_airconfigured' : 'diag_airunconfigured'),
            $configured ? 'success' : 'warning'
        );
        $checks[] = self::check(
            'diag_mobilechannel',
            $str($enabled ? 'diag_channelenabled' : 'diag_channeldisabled'),
            $enabled ? 'success' : 'warning'
        );
        $okcount = count(array_filter($checks, static fn(array $check): bool => $check['tone'] === 'success'));

        $sql = "SELECT s.*, c.fullname AS diagnosticcoursename, cm.id AS diagnosticcmid,
                       cm.visible AS diagnosticvisible
                  FROM {satisfactionsurvey} s
                  JOIN {course} c ON c.id = s.course
             LEFT JOIN {modules} m ON m.name = :modulename
             LEFT JOIN {course_modules} cm ON cm.module = m.id AND cm.instance = s.id AND cm.course = s.course";
        $params = ['modulename' => 'satisfactionsurvey'];
        if ($courseid > 0) {
            $sql .= ' WHERE s.course = :courseid';
            $params['courseid'] = $courseid;
        }
        $sql .= ' ORDER BY s.id DESC';
        $surveys = [];
        $blockingcount = 0;
        $keepblock = (bool) get_config('mod_satisfactionsurvey', 'keepblockafterclose');
        foreach ($DB->get_records_sql($sql, $params) as $record) {
            $survey = survey::from_record($record);
            $status = $survey->effective_status($now);
            $visible = !empty($record->diagnosticvisible);
            $blocking = $visible && $survey->is_blocking($keepblock, $now);
            $blockingcount += (int) $blocking;
            if (empty($record->diagnosticcmid)) {
                $reason = $str('diag_reason_missing');
            } else if (!$visible) {
                $reason = $str('diag_reason_hidden');
            } else if (!$survey->availability) {
                $reason = $str('diag_reason_inactive');
            } else if (!$survey->mandatory) {
                $reason = $str('diag_reason_optional');
            } else if ($survey->closedate && $now >= $survey->closedate) {
                $reason = $str($keepblock ? 'diag_reason_keepclosed' : 'diag_reason_closed');
            } else if (!$survey->blockdate) {
                $reason = $str('diag_reason_nodate');
            } else if ($now < $survey->blockdate) {
                $reason = $str('diagnose_timing_beforeblock', format_time($survey->blockdate - $now));
            } else {
                $reason = $str('diag_reason_blocking');
            }
            $surveys[] = [
                'id' => $survey->id, 'name' => format_string($survey->name),
                'courseid' => $survey->course,
                'coursename' => $survey->is_sitewide() ? $str('sitewide_destination')
                    : format_string($record->diagnosticcoursename),
                'viewurl' => !empty($record->diagnosticcmid)
                    ? (new \moodle_url('/mod/satisfactionsurvey/view.php', ['id' => $record->diagnosticcmid]))->out(false) : '',
                'opendate' => $date((int) $survey->opendate), 'blockdate' => $date((int) $survey->blockdate),
                'closedate' => $date((int) $survey->closedate),
                'status' => $str($status->get_string_identifier()),
                'statustone' => $status->code() === 2 ? 'warning' : ($status->code() === 1 ? 'success' : 'neutral'),
                'conditions' => [
                    ['label' => $str($survey->mandatory ? 'diag_required' : 'diag_optional'), 'tone' => 'neutral'],
                    ['label' => $str($survey->availability ? 'diag_active' : 'diag_inactive'),
                        'tone' => $survey->availability ? 'success' : 'neutral'],
                    ['label' => $str($visible ? 'diag_visible' : 'diag_hidden'), 'tone' => $visible ? 'success' : 'neutral'],
                ],
                'blocking' => $blocking, 'blockingtone' => $blocking ? 'warning' : 'neutral',
                'blockinglabel' => $str($blocking ? 'diag_ruleactive' : 'diag_rulenotactive'),
                'reason' => $reason,
                'scope' => $survey->is_sitewide() ? $str('diag_scope_site')
                    : $str($survey->blockscope ? 'blockscope_all' : 'blockscope_course'),
            ];
        }

        $callbacks = [];
        foreach (['after_require_login', 'get_fontawesome_icon_map'] as $callback) {
            $found = false;
            foreach (get_plugins_with_function($callback, 'lib.php') as $functions) {
                foreach ($functions as $component => $function) {
                    if (
                        str_contains((string) $component, 'satisfactionsurvey')
                            || str_contains((string) $function, 'satisfactionsurvey')
                    ) {
                        $found = true;
                    }
                }
            }
            $callbacks[] = self::check(
                $callback === 'after_require_login' ? 'diag_callbackblocking' : 'diag_callbackicons',
                $str($found ? 'diag_callbackok' : 'diag_callbackmissing'),
                $found ? 'success' : 'warning'
            );
        }
        $opcache = function_exists('opcache_get_status') ? opcache_get_status(false) : false;
        $validate = ini_get('opcache.validate_timestamps');
        $opcachecheck = self::check(
            'diag_opcache',
            $str(!$opcache ? 'diag_opcachedisabled'
            : ($validate === '0' || $validate === false ? 'diag_opcachemanual' : 'diag_opcacheautomatic')),
            !$opcache ? 'neutral' : ($validate === '0' || $validate === false ? 'warning' : 'success')
        );
        $forcedtz = (string) get_config('mod_satisfactionsurvey', 'forcetimezone');
        $sitetz = (string) ($CFG->timezone ?? '99');
        $usertz = \core_date::get_user_timezone($USER);
        $technical = [
            [
                'label' => $str('diag_sitezone'),
                'value' => $sitetz === '' || $sitetz === '99' ? date_default_timezone_get() : $sitetz,
            ],
            ['label' => $str('diag_userzone'), 'value' => $usertz],
            ['label' => $str('diag_pluginzone'), 'value' => $forcedtz !== '' ? $forcedtz : $str('diag_zoneinherited')],
            ['label' => $str('diag_nowutc'), 'value' => gmdate('d-m-Y H:i:s', $now) . ' UTC'],
            ['label' => $str('diag_nowplugin'), 'value' => \satisfactionsurvey_userdate($now, '%d-%m-%Y %H:%M:%S')],
            ['label' => $str('diag_phpzone'), 'value' => date_default_timezone_get()],
            ['label' => $str('diag_cachehits'), 'value' => (string) ($opcache['opcache_statistics']['hits'] ?? '—')],
            ['label' => 'opcache.validate_timestamps', 'value' => $validate === false ? '—' : (string) $validate],
            ['label' => $str('diag_scriptpath'), 'value' => (string) ($SCRIPT ?? '')],
            ['label' => $str('diag_resolvedpath'), 'value' => blocking_service::current_script_path()],
        ];

        $selected = [];
        if ($userid > 0) {
            $user = $DB->get_record(
                'user',
                ['id' => $userid, 'deleted' => 0],
                'id, ' . implode(', ', \core_user\fields::get_name_fields()) . ', idnumber',
                MUST_EXIST
            );
            $state = (new pending_service())->calculate($userid);
            $manager = $DB->get_manager();
            $registereddevices = 0;
            $enableddevices = 0;
            if ($manager->table_exists(new \xmldb_table('user_devices'))) {
                $registereddevices = $DB->count_records_select(
                    'user_devices',
                    'userid = :userid AND pushid IS NOT NULL AND pushid <> :empty',
                    ['userid' => $userid, 'empty' => '']
                );
                if ($manager->table_exists(new \xmldb_table('message_airnotifier_devices'))) {
                    $enableddevices = $DB->count_records_sql(
                        "SELECT COUNT(1) FROM {user_devices} ud
                        JOIN {message_airnotifier_devices} mad ON mad.userdeviceid = ud.id
                        WHERE ud.userid = :userid AND ud.pushid IS NOT NULL AND ud.pushid <> :empty AND mad.enable = 1",
                        ['userid' => $userid, 'empty' => '']
                    );
                }
            }
            $messages = [];
            foreach (
                $DB->get_records(
                    'notifications',
                    ['useridto' => $userid, 'component' => 'mod_satisfactionsurvey'],
                    'timecreated DESC',
                    'id,eventtype,subject,timecreated,timeread',
                    0,
                    10
                ) as $message
            ) {
                $type = in_array($message->eventtype, ['newsurvey', 'pendingreminder', 'blockednotice'], true)
                    ? $str('messageprovider:' . $message->eventtype) : $message->eventtype;
                $messages[] = ['id' => $message->id, 'type' => $type, 'subject' => $message->subject,
                    'date' => $date((int) $message->timecreated), 'read' => $message->timeread !== null];
            }
            $studentchecks = [self::check('diag_student_site', $str(!empty($state['siteblocked'])
                ? 'diag_student_siteblocked' : 'diag_student_siteopen'), !empty($state['siteblocked']) ? 'warning' : 'success')];
            $studentchecks[] = self::check(
                'diag_devices',
                $str(
                    'diagnose_pushdevices',
                    (object) ['registered' => $registereddevices, 'enabled' => $enableddevices]
                ),
                $enableddevices > 0 ? 'success' : 'warning'
            );
            if ($courseid > 0) {
                $blocked = in_array($courseid, array_map('intval', $state['blockedcourses']), true);
                $studentchecks[] = self::check('diag_student_course', $str($blocked ? 'diag_student_courseblocked'
                    : 'diag_student_courseopen'), $blocked ? 'warning' : 'success');
                $enrolled = $DB->record_exists_sql("SELECT 1 FROM {user_enrolments} ue
                    JOIN {enrol} e ON e.id = ue.enrolid WHERE e.courseid = :courseid AND ue.userid = :userid
                    AND ue.status = 0 AND e.status = 0", ['courseid' => $courseid, 'userid' => $userid]);
                $studentchecks[] = self::check(
                    'diag_student_enrolment',
                    $str($enrolled ? 'diag_enrolled' : 'diag_notenrolled'),
                    $enrolled ? 'success' : 'warning'
                );
                $exempt = has_capability('mod/satisfactionsurvey:exempt', \context_course::instance($courseid), $userid);
                $studentchecks[] = self::check(
                    'diag_student_exempt',
                    $str($exempt ? 'diag_exempt' : 'diag_notexempt'),
                    $exempt ? 'neutral' : 'success'
                );
            }
            $selected = ['name' => fullname($user), 'idnumber' => $user->idnumber,
                'pending' => count($state['pendingids']), 'done' => $state['done'], 'total' => $state['total'],
                'blockedcourses' => count($state['blockedcourses']), 'checks' => $studentchecks,
                'devices' => $registereddevices, 'enableddevices' => $enableddevices,
                'devicestone' => $enableddevices > 0 ? 'success' : 'warning',
                'messages' => $messages, 'hasmessages' => !empty($messages)];
        }
        return ['checks' => $checks, 'tasks' => $tasks, 'okcount' => $okcount, 'checkcount' => count($checks),
            'checktone' => $okcount === count($checks) ? 'success' : 'warning', 'queued' => $queued,
            'surveys' => $surveys, 'hassurveys' => !empty($surveys), 'surveycount' => count($surveys),
            'blockingcount' => $blockingcount, 'updatedat' => $date($now),
            'technical' => $technical, 'callbacks' => $callbacks, 'opcachecheck' => $opcachecheck,
            'hasopcache' => (bool) $opcache, 'selected' => $selected];
    }
}
