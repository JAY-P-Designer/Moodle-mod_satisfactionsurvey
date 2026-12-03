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

/**
 * Read-only inspection of a student's current mandatory survey journey.
 *
 * @package mod_satisfactionsurvey
 * @copyright 2026 Joaquim Pascoal Mulima Júnior
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class student_simulation_service {
    /** @var pending_service Fresh request-local state, without cache writes. */
    private pending_service $pending;

    /**
     * Construct.
     *
     * @param pending_service|null $pending Injectable pending rules for tests.
     */
    public function __construct(?pending_service $pending = null) {
        $this->pending = $pending ?? new class extends pending_service {
            /** @var array<int,array> Only this simulation request. */
            private array $states = [];

            /**
             * Get state.
             *
             * @param int $userid
             * @return array
             */
            public function get_state(int $userid): array {
                return $this->states[$userid] ??= $this->calculate($userid);
            }

            /**
             * Invalidate.
             *
             * @param int $userid
             */
            public function invalidate(int $userid): void {
                unset($this->states[$userid]);
            }
        };
    }

    /**
     * Search active accounts without exposing email or other profile fields.
     *
     * @param string $term Name, id number or numeric user id.
     * @param bool $forpermissions Internal use by the independently protected permissions page.
     * @return \stdClass[] At most twenty accounts.
     */
    public function find_users(string $term, bool $forpermissions = false): array {
        global $DB;
        require_capability($forpermissions ? 'mod/satisfactionsurvey:managepermissions'
            : 'mod/satisfactionsurvey:viewdashboard', \context_system::instance());
        $term = \core_text::substr(trim($term), 0, 100);
        if ($term === '' || (\core_text::strlen($term) < 2 && !ctype_digit($term))) {
            return [];
        }
        $pattern = '%' . $DB->sql_like_escape($term) . '%';
        $where = 'deleted = 0 AND suspended = 0 AND confirmed = 1 AND id <> :guest AND ('
            . $DB->sql_like($DB->sql_fullname('firstname', 'lastname'), ':fullname', false)
            . ' OR ' . $DB->sql_like('idnumber', ':idnumber', false);
        $params = ['guest' => (int) get_config('moodle', 'siteguest'),
            'fullname' => $pattern, 'idnumber' => $pattern];
        if (ctype_digit($term)) {
            $where .= ' OR id = :userid';
            $params['userid'] = (int) $term;
        }
        $where .= ')';
        return array_values($DB->get_records_select(
            'user',
            $where,
            $params,
            'lastname ASC, firstname ASC, id ASC',
            'id, ' . implode(', ', \core_user\fields::get_name_fields()) . ', idnumber',
            0,
            20
        ));
    }

    /**
     * Shared search widget and AJAX payload, with independently checked permissions.
     *
     * @param string $term Term.
     * @param bool $forpermissions Forpermissions.
     */
    public function search_context(string $term, bool $forpermissions = false): array {
        $term = \core_text::substr(trim($term), 0, 100);
        $path = $forpermissions ? '/mod/satisfactionsurvey/user_permissions.php'
            : '/mod/satisfactionsurvey/student_simulation.php';
        $users = [];
        foreach ($this->find_users($term, $forpermissions) as $user) {
            $users[] = [
                'name' => fullname($user),
                'idnumber' => $user->idnumber,
                'url' => (new \moodle_url($path, ['userid' => $user->id, 'q' => $term]))->out(false),
            ];
        }
        $valid = $term !== '' && (\core_text::strlen($term) >= 2 || ctype_digit($term));
        return [
            'query' => $term,
            'inputid' => $forpermissions ? 'ss-permission-query' : 'ss-simulation-query',
            'searchurl' => (new \moodle_url($path))->out(false),
            'ajaxurl' => (new \moodle_url('/mod/satisfactionsurvey/user_search.php'))->out(false),
            'purpose' => $forpermissions ? 'permissions' : 'simulation',
            'users' => $users,
            'searchstatus' => !$valid ? '' : get_string(
                $users ? 'usersearch_count' : 'simulation_no_users',
                'mod_satisfactionsurvey',
                count($users)
            ),
        ];
    }

    /**
     * List the user's relevant surveys that are not pending, with the reason.
     *
     * Covers surveys in every course where the account has an enrolment
     * record (active or not) plus institution-wide surveys, ignoring surveys
     * closed more than 90 days ago. Each row names the first rule that keeps
     * the survey out of the pending list, in the same order as the real
     * calculation in pending_service::calculate().
     *
     * @param int $userid Target account.
     * @param int[] $pendingids Surveys already pending for this account.
     * @return array[] Template rows.
     */
    public function explain_not_pending(int $userid, array $pendingids): array {
        global $DB;
        $now = time();
        $sql = "SELECT s.id
                  FROM {satisfactionsurvey} s
                 WHERE (s.course = :siteid OR s.course IN (
                           SELECT e.courseid
                             FROM {enrol} e
                             JOIN {user_enrolments} ue ON ue.enrolid = e.id
                            WHERE ue.userid = :userid
                       ))
                   AND (s.closedate = 0 OR s.closedate > :since)
              ORDER BY s.course, s.name";
        $ids = $DB->get_fieldset_sql($sql, ['siteid' => SITEID, 'userid' => $userid,
            'since' => $now - 90 * DAYSECS]);
        $pending = array_map('intval', $pendingids);
        $completed = array_map('intval', $DB->get_fieldset_select(
            'satisfactionsurvey_completed',
            'surveyid',
            'userid = :userid',
            ['userid' => $userid]
        ));
        $keepblock = (bool) get_config('mod_satisfactionsurvey', 'keepblockafterclose');
        $repository = new \mod_satisfactionsurvey\repository\survey_repository();
        $audiences = new audience_service();
        $rows = [];
        foreach (array_map('intval', $ids) as $surveyid) {
            if (in_array($surveyid, $pending, true)) {
                continue;
            }
            try {
                $survey = $repository->get_by_id($surveyid);
            } catch (\dml_missing_record_exception $exception) {
                continue;
            }
            $reason = null;
            $info = null;
            if ((int) $survey->mandatory !== 1) {
                $reason = 'reason_notmandatory';
            } else if ((int) $survey->availability !== 1) {
                $reason = 'reason_unavailable';
            } else if ((int) $survey->opendate === 0) {
                $reason = 'reason_noopendate';
            } else if ((int) $survey->opendate > $now) {
                $reason = 'reason_notopen';
                $info = userdate((int) $survey->opendate, get_string('strftimedatetimeshort', 'langconfig'));
            } else if ((int) $survey->closedate > 0 && (int) $survey->closedate <= $now) {
                $reason = 'reason_closed';
                $info = userdate((int) $survey->closedate, get_string('strftimedatetimeshort', 'langconfig'));
            } else if (in_array($surveyid, $completed, true)) {
                $reason = 'reason_completed';
            } else if (
                $survey->is_sitewide()
                && !$DB->record_exists('satisfactionsurvey_question', ['surveyid' => $surveyid])
            ) {
                $reason = 'reason_noquestions';
            } else {
                $reason = $audiences->explain_exclusion($survey, $userid) ?? 'reason_recalculating';
            }
            if ($survey->is_sitewide()) {
                $destination = get_string('sitewide_destination', 'mod_satisfactionsurvey');
            } else {
                $course = $DB->get_record('course', ['id' => $survey->course], 'id, fullname');
                $destination = $course ? format_string($course->fullname) : '-';
            }
            $rows[] = [
                'name' => format_string($survey->name),
                'destination' => $destination,
                'reason' => get_string($reason, 'mod_satisfactionsurvey', $info),
                'isok' => $reason === 'reason_completed',
            ];
        }
        return $rows;
    }

    /**
     * Inspect the selected account with the same pending rules used at login.
     * No messages, submissions, impersonation or dismissal writes occur here.
     *
     * @param int $userid Target account.
     * @return array Render context; contains no answer data.
     */
    public function report(int $userid): array {
        global $DB, $SITE;
        require_capability('mod/satisfactionsurvey:viewdashboard', \context_system::instance());
        $user = $DB->get_record(
            'user',
            ['id' => $userid],
            'id, ' . implode(', ', \core_user\fields::get_name_fields())
            . ', idnumber, deleted, suspended, confirmed',
            MUST_EXIST
        );
        if ($user->deleted || $user->suspended || !$user->confirmed || isguestuser($user)) {
            throw new \moodle_exception('invaliduser');
        }
        $state = $this->pending->get_state($userid);
        $details = $this->pending->get_pending_details($userid);
        $siteblocked = $this->pending->is_site_blocked($userid);
        $messages = message_settings_service::get_pending_messages(
            $details['rows'],
            $siteblocked,
            format_string($SITE->fullname)
        );
        $courses = [];
        foreach ($state['blockedcourses'] as $courseid) {
            try {
                $courses[] = ['name' => format_string(get_course($courseid)->fullname)];
            } catch (\moodle_exception $exception) {
                // A deleted course is not a destination the student can open.
                debugging($exception->getMessage(), DEBUG_DEVELOPER);
            }
        }
        $rows = [];
        foreach ($details['rows'] as $row) {
            $rows[] = [
                'name' => $row['surveyname'],
                'destination' => $row['coursename'],
                'deadline' => $row['deadline'],
                'blocking' => $row['blocking'],
            ];
        }
        $excluded = $this->explain_not_pending($userid, $state['pendingids']);
        return [
            'excluded' => $excluded,
            'hasexcluded' => !empty($excluded),
            'selected' => true,
            'studentname' => fullname($user),
            'idnumber' => $user->idnumber,
            'checkedat' => userdate(time()),
            'count' => count($rows),
            'done' => $details['done'],
            'total' => $details['total'],
            'haspending' => !empty($rows),
            'rows' => $rows,
            'showpopup' => $this->pending->should_show_popup($userid),
            'siteblocked' => $siteblocked,
            'hasblocking' => $siteblocked || !empty($courses),
            'hasblockedcourses' => !empty($courses),
            'courses' => $courses,
            'popuptitle' => $messages['popuptitle'],
            'popupbody' => $messages['popupbody'],
            'blockingtitle' => $messages['blockingtitle'],
            'blockingnotice' => $messages['blockingnotice'],
        ];
    }
}
