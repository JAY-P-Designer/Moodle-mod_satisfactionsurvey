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

use mod_satisfactionsurvey\cache\pending_cache_helper;
use mod_satisfactionsurvey\entity\survey;
use mod_satisfactionsurvey\entity\value\audience;
use mod_satisfactionsurvey\repository\completion_repository;
use mod_satisfactionsurvey\repository\completion_repository_interface;
use mod_satisfactionsurvey\repository\survey_repository;
use moodle_url;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/satisfactionsurvey/locallib.php');

/**
 * Per-user pending/blocked calculation - the hottest code path of the plugin.
 *
 * Definitions:
 * - CANDIDATE: mandatory + available survey already opened, whose effective
 *   audience includes the user. Course surveys require active enrolment and
 *   honour group/exemption rules; Site home surveys use the global audience
 *   capability. Closed surveys remain candidates only while the
 *   keepblockafterclose site setting is enabled.
 * - PENDING: candidate accepting responses (OPEN/BLOCKING) not yet completed.
 * - BLOCKED COURSE: course of an uncompleted candidate in blocking state.
 * - PROGRESS: done/total over candidates accepting responses.
 *
 * Results are cached per user in MUC (definition pendingblock) and
 * invalidated on submission, enrolment/group changes and survey changes.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pending_service {
    /** @var completion_repository_interface Completion repository. */
    private completion_repository_interface $completions;

    /**
     * Constructor.
     *
     * @param completion_repository_interface|null $completions Injected repository.
     */
    public function __construct(?completion_repository_interface $completions = null) {
        $this->completions = $completions ?? new completion_repository();
    }

    /**
     * Cached state of one user, computed on miss.
     *
     * @param int $userid User id.
     * @return array {pendingids: int[], blockedcourses: int[], siteblocked: bool,
     *                done: int, total: int}.
     */
    public function get_state(int $userid): array {
        $state = pending_cache_helper::get($userid);
        if ($state === null) {
            $state = $this->calculate($userid);
            pending_cache_helper::set($userid, $state);
        }
        return $state;
    }

    /**
     * Drop the cached state of one user (after submissions, group changes...).
     *
     * @param int $userid User id.
     */
    public function invalidate(int $userid): void {
        pending_cache_helper::invalidate($userid);
    }

    /**
     * Number of pending surveys of one user.
     *
     * @param int $userid User id.
     * @return int
     */
    public function count_pending(int $userid): int {
        return count($this->get_state($userid)['pendingids']);
    }

    /**
     * Whether a course is blocked for one user.
     *
     * @param int $userid User id.
     * @param int $courseid Course id.
     * @return bool
     */
    public function is_course_blocked(int $userid, $courseid): bool {
        $courseid = (int) $courseid;
        $state = $this->get_state($userid);
        if (empty($state['blockedcourses'])) {
            return false;
        }
        // NOTE: the blanket site-wide "block every course if ANY survey
        // anywhere is blocking" behaviour previously lived here, driven by
        // the mod_satisfactionsurvey/blockscope admin setting alone. That
        // has been superseded by a per-survey blockscope field (see
        // entity/survey.php, mod_form.php, bulk_create_form.php): each
        // survey now individually decides, when IT starts blocking,
        // whether that expands to every enrolled course or stays scoped
        // to its own course - calculate() below already builds
        // blockedcourses correctly for either case, per survey. The
        // site-wide admin setting still exists, but only as the DEFAULT
        // value offered when creating a new survey, not as a runtime
        // override here.
        return in_array($courseid, $state['blockedcourses'], true);
    }

    /**
     * Whether an unanswered institution-wide survey blocks this user's site.
     *
     * @param int $userid User id.
     * @return bool
     */
    public function is_site_blocked(int $userid): bool {
        $state = $this->get_state($userid);
        if (empty($state['siteblocked'])) {
            return false;
        }

        // The cached flag is only an optimisation. Never use it as the
        // final authority for a whole-site restriction: an administrator
        // may have moved the blocking date into the future, the cache may
        // have been restored from an older state, or a shared cache store
        // may briefly retain data written before a date change. Re-read the
        // pending survey entities and derive their effective state from the
        // current opendate/blockdate/closedate values at this exact moment.
        // This guarantees that an OPEN institution-wide survey can display
        // reminders but cannot block Moodle before its own blockdate.
        return !empty($this->get_site_blocking_surveys($userid));
    }

    /**
     * Pending institution-wide surveys for one user.
     *
     * @param int $userid User id.
     * @return survey[]
     */
    public function get_site_pending_surveys(int $userid): array {
        return array_filter(
            $this->get_pending_surveys($userid),
            static fn(survey $survey): bool => $survey->is_sitewide()
        );
    }

    /**
     * Institution-wide surveys that are actively enforcing a site block.
     *
     * A user may have another general survey which is merely open and not
     * blocking yet. It must remain visible in the pending list, but it must
     * not be forced into the current unblock journey ahead of its deadline.
     *
     * @param int $userid User id.
     * @return survey[]
     */
    public function get_site_blocking_surveys(int $userid): array {
        $keepblock = (bool) get_config('mod_satisfactionsurvey', 'keepblockafterclose');
        return array_filter(
            $this->get_site_pending_surveys($userid),
            static fn(survey $survey): bool => $survey->is_blocking($keepblock)
        );
    }

    /**
     * Number of pending institution-wide surveys.
     *
     * @param int $userid User id.
     * @return int
     */
    public function count_pending_sitewide(int $userid): int {
        return count($this->get_site_pending_surveys($userid));
    }

    /**
     * Number of pending surveys of one user in one course.
     *
     * @param int $userid User id.
     * @param int $courseid Course id.
     * @return int
     */
    public function count_pending_for_course(int $userid, int $courseid): int {
        $count = 0;
        foreach ($this->get_pending_surveys($userid) as $survey) {
            if ($survey->course === $courseid) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * Pending survey entities of one user, ordered by deadline.
     *
     * @param int $userid User id.
     * @return survey[] Keyed by id.
     */
    public function get_pending_surveys(int $userid): array {
        $pendingids = $this->get_state($userid)['pendingids'];
        if (!$pendingids) {
            return [];
        }
        $repository = new survey_repository();
        $surveys = [];
        foreach ($pendingids as $surveyid) {
            try {
                $surveys[$surveyid] = $repository->get_by_id($surveyid);
            } catch (\dml_missing_record_exception $exception) {
                // Deleted since the cache was built; recompute next time.
                $this->invalidate($userid);
            }
        }
        uasort($surveys, static function (survey $a, survey $b): int {
            $deadlinea = $a->blockdate ?: $a->closedate ?: PHP_INT_MAX;
            $deadlineb = $b->blockdate ?: $b->closedate ?: PHP_INT_MAX;
            return $deadlinea <=> $deadlineb;
        });
        return $surveys;
    }

    /**
     * Full pending page payload: table rows + progress counters.
     *
     * @param int $userid User id.
     * @return array {rows: array[], done: int, total: int}.
     */
    public function get_pending_details(int $userid): array {
        $state = $this->get_state($userid);
        $keepblock = (bool) get_config('mod_satisfactionsurvey', 'keepblockafterclose');
        $rows = [];
        foreach ($this->get_pending_surveys($userid) as $survey) {
            if ($survey->is_sitewide()) {
                try {
                    $course = get_course(SITEID);
                    $cm = get_coursemodule_from_instance(
                        'satisfactionsurvey',
                        $survey->id,
                        SITEID,
                        false,
                        MUST_EXIST
                    );
                } catch (\moodle_exception $exception) {
                    continue;
                }
            } else {
                try {
                    [$course, $cm] = get_course_and_cm_from_instance(
                        $survey->id,
                        'satisfactionsurvey',
                        $survey->course,
                        $userid
                    );
                } catch (\moodle_exception $exception) {
                    continue; // Module hidden or missing for this user.
                }
            }
            $teachername = null;
            if ($survey->teacherid && ($teacher = \core_user::get_user($survey->teacherid))) {
                $teachername = fullname($teacher);
            }
            $deadlinetimestamp = (int) ($survey->blockdate ?: $survey->closedate);
            $rows[] = [
                'coursename' => $survey->is_sitewide()
                    ? get_string('sitewide_destination', 'mod_satisfactionsurvey')
                    : format_string($course->fullname),
                'unitname' => $survey->courseunit !== null && $survey->courseunit !== ''
                    ? format_string($survey->courseunit) : null,
                'surveyname' => format_string($survey->name),
                'teachername' => $teachername,
                'respondurl' => (new moodle_url(
                    '/mod/satisfactionsurvey/view.php',
                    ['id' => $cm->id]
                ))->out(false),
                'cmid' => (int) $cm->id,
                'surveyid' => $survey->id,
                'courseid' => $survey->course,
                'sitewide' => $survey->is_sitewide(),
                'blocking' => $survey->is_blocking($keepblock),
                'deadlinetimestamp' => $deadlinetimestamp,
                'deadline' => $deadlinetimestamp > 0
                    ? userdate($deadlinetimestamp, get_string('strftimedatetimeshort', 'langconfig'))
                    : '',
            ];
        }
        return ['rows' => $rows, 'done' => $state['done'], 'total' => $state['total']];
    }

    /**
     * Whether the automatic popup should be shown right now: any pending
     * survey exists AND the last "remind me later" has expired.
     *
     * @param int $userid User id.
     * @return bool
     */
    public function should_show_popup(int $userid): bool {
        global $DB;
        if ($this->count_pending($userid) === 0) {
            return false;
        }
        $dismissed = (int) $DB->get_field(
            'satisfactionsurvey_dismissal',
            'timedismissed',
            ['userid' => $userid]
        );
        if (!$dismissed) {
            return true;
        }
        // Note - "Modo de repetição" (see message_settings_service and
        // notification_settings.php): once the admin has set this to
        // "mostrar apenas uma vez", ANY prior dismissal - however long
        // ago - permanently suppresses the popup for that user, ignoring
        // remindinterval entirely. Default behaviour (interval-based
        // reminders) is unchanged.
        if (\mod_satisfactionsurvey\service\message_settings_service::is_popup_showonce()) {
            return false;
        }
        $interval = \mod_satisfactionsurvey\service\message_settings_service::get_popup_remind_interval();
        return (time() - $dismissed) >= $interval;
    }

    /**
     * Clear a user's "remind me later" dismissal, so the pending-surveys
     * popup shows again on their next page load.
     *
     * Sending a reminder notification is meant to genuinely get someone's
     * attention - but a user who had previously dismissed the popup would
     * otherwise still not see it, making the reminder easy to miss among
     * other notifications. Re-arming the popup alongside the notification
     * makes a reminder do what an admin actually expects it to do.
     *
     * @param int $userid User id.
     */
    public function rearm_popup(int $userid): void {
        global $DB;
        $DB->delete_records('satisfactionsurvey_dismissal', ['userid' => $userid]);
        // Clear the legacy passive-throttle preference too. Current
        // versions use active-page polling, but removing this value keeps
        // upgrades from inheriting a stale suppression timestamp.
        unset_user_preference('mod_satisfactionsurvey_pending_lastcheck', $userid);
        // Invalidate only this student's cached state. A global event
        // purge per recipient makes a large manual reminder unnecessarily
        // expensive and does not improve delivery correctness.
        pending_cache_helper::invalidate($userid);
    }

    /**
     * Register a "remind me later" dismissal for one user.
     *
     * @param int $userid User id.
     */
    public function dismiss_popup(int $userid): void {
        global $DB;
        $record = $DB->get_record('satisfactionsurvey_dismissal', ['userid' => $userid]);
        if ($record) {
            $record->timedismissed = time();
            $DB->update_record('satisfactionsurvey_dismissal', $record);
        } else {
            $DB->insert_record(
                'satisfactionsurvey_dismissal',
                (object) ['userid' => $userid, 'timedismissed' => time()]
            );
        }
    }

    /**
     * Compute the full state of one user (cache miss path).
     *
     * @param int $userid User id.
     * @return array {pendingids, blockedcourses, siteblocked, done, total}.
     */
    public function calculate(int $userid): array {
        global $DB;
        $now = time();
        $keepblock = (bool) get_config('mod_satisfactionsurvey', 'keepblockafterclose');

        $closeclause = $keepblock ? ''
            : ' AND (s.closedate = 0 OR s.closedate > :now2)';
        $params = ['userid' => $userid, 'siteid' => SITEID, 'now1' => $now];
        if (!$keepblock) {
            $params['now2'] = $now;
        }
        $sql = "SELECT DISTINCT s.*
                  FROM {satisfactionsurvey} s
                 WHERE (s.course = :siteid OR EXISTS (
                           SELECT 1
                             FROM {enrol} e
                             JOIN {user_enrolments} ue ON ue.enrolid = e.id
                              AND ue.userid = :userid AND ue.status = 0
                            WHERE e.courseid = s.course AND e.status = 0
                       ))
                   AND s.mandatory = 1
                   AND s.availability = 1
                   AND s.opendate > 0 AND s.opendate <= :now1" . $closeclause;
        $records = $DB->get_records_sql($sql, $params);

        if (!$records) {
            return ['pendingids' => [], 'blockedcourses' => [],
                'siteblocked' => false, 'done' => 0, 'total' => 0];
        }

        $entities = $this->hydrate($records);
        $completedids = $this->completions->get_completed_surveyids(
            $userid,
            array_keys($entities)
        );

        $pendingids = [];
        $blockedcourses = [];
        $siteblocked = false;
        $done = 0;
        $total = 0;
        $audiences = new audience_service();

        foreach ($entities as $entity) {
            // A Site home activity may briefly exist before its question
            // builder is completed. It must never become a global lock with
            // no answerable form. Bulk creation imports its questions in the
            // same transaction/request, so the normal institutional flow is
            // unaffected.
            if (
                $entity->is_sitewide() && !$DB->record_exists(
                    'satisfactionsurvey_question',
                    ['surveyid' => $entity->id]
                )
            ) {
                continue;
            }
            // Audience and capability filter. Site-wide surveys use active
            // eligible users with submitglobal, excluding teaching and
            // management staff; course surveys retain enrolment/group rules.
            if (!$audiences->includes($entity, $userid)) {
                continue;
            }

            $completed = in_array((int) $entity->id, $completedids, true);
            if ($entity->accepts_responses($now)) {
                $total++;
                if ($completed) {
                    $done++;
                } else {
                    $pendingids[] = $entity->id;
                }
            }
            if (!$completed && $entity->is_blocking($keepblock, $now)) {
                if ($entity->is_sitewide()) {
                    // Never lock the entire Moodle behind a survey which no
                    // longer accepts a response. The optional
                    // keepblockafterclose policy remains available for
                    // course blocks, but applying it globally would leave no
                    // self-service recovery path for the user.
                    if ($entity->accepts_responses($now)) {
                        $siteblocked = true;
                    }
                } else if ((int) $entity->blockscope === 1) {
                    // All-courses scope (admin-only setting): block EVERY
                    // course the student is currently enrolled in, not
                    // just the course this survey lives in.
                    foreach (array_keys(enrol_get_users_courses($userid, true)) as $enrolledcourseid) {
                        $blockedcourses[] = (int) $enrolledcourseid;
                    }
                } else {
                    $blockedcourses[] = (int) $entity->course;
                }
            }
        }

        return [
            'pendingids' => array_values($pendingids),
            'blockedcourses' => array_values(array_unique($blockedcourses)),
            'siteblocked' => $siteblocked,
            'done' => $done,
            'total' => $total,
        ];
    }

    /**
     * Hydrate raw survey rows into entities, batch-loading audience groups
     * only for surveys that actually target groups.
     *
     * @param \stdClass[] $records Raw rows keyed by id.
     * @return survey[] Keyed by id.
     */
    private function hydrate(array $records): array {
        global $DB;
        $needgroups = [];
        foreach ($records as $record) {
            if ((int) $record->audience === audience::GROUPS) {
                $needgroups[] = (int) $record->id;
            }
        }
        $groupmap = [];
        if ($needgroups) {
            [$insql, $params] = $DB->get_in_or_equal($needgroups, SQL_PARAMS_NAMED);
            foreach (
                $DB->get_records_select(
                    'satisfactionsurvey_group',
                    "surveyid $insql",
                    $params
                ) as $row
            ) {
                $groupmap[(int) $row->surveyid][] = (int) $row->groupid;
            }
        }
        $entities = [];
        foreach ($records as $record) {
            $entities[(int) $record->id] = survey::from_record(
                $record,
                $groupmap[(int) $record->id] ?? []
            );
        }
        return $entities;
    }
}
