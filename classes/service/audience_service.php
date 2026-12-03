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

use context_course;
use context_module;
use context_system;
use mod_satisfactionsurvey\entity\survey;

/**
 * One source of truth for course and institution-wide survey recipients.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class audience_service {
    /** @var int[]|null Site-wide audience cached for this request. */
    private ?array $siteuserids = null;

    /** @var array<int, bool> Per-user site eligibility cached for this request. */
    private array $siteeligibility = [];

    /** @var array<int, bool>|null Users assigned a teaching or management role. */
    private ?array $staffuserids = null;

    /** @var array<int, bool> Native activity visibility cached per request. */
    private array $visibility = [];

    /**
     * Whether the activity is explicitly visible to students in Moodle.
     *
     * @param survey $survey Survey.
     */
    public function is_visible(survey $survey): bool {
        if (!array_key_exists($survey->id, $this->visibility)) {
            $cm = get_coursemodule_from_instance('satisfactionsurvey', $survey->id, (int) $survey->course);
            $this->visibility[$survey->id] = $cm && !empty($cm->visible);
        }
        return $this->visibility[$survey->id];
    }

    /**
     * Whether one user belongs to the effective audience of a survey.
     *
     * Site administrators, managers and teaching staff are deliberately
     * excluded from institution-wide enforcement. They must never receive,
     * answer or be blocked by a student institutional survey. Every remaining
     * active authenticated user can still be included or excluded through
     * submitglobal.
     *
     * @param survey $survey Survey.
     * @param int $userid User id.
     * @param bool $checkvisibility Require the activity to be visible; false only for historical audience counts.
     * @return bool
     */
    public function includes(survey $survey, int $userid, bool $checkvisibility = true): bool {
        global $DB;

        if ($checkvisibility && !$this->is_visible($survey)) {
            return false;
        }

        if ($survey->is_sitewide()) {
            if (array_key_exists($userid, $this->siteeligibility)) {
                return $this->siteeligibility[$userid];
            }
            $user = $DB->get_record(
                'user',
                ['id' => $userid],
                'id, deleted, suspended, confirmed',
                IGNORE_MISSING
            );
            if (
                !$user || !empty($user->deleted) || !empty($user->suspended)
                    || empty($user->confirmed) || isguestuser($user)
                    || is_siteadmin($userid) || $this->is_staff_user($userid)
            ) {
                $this->siteeligibility[$userid] = false;
                return $this->siteeligibility[$userid];
            }
            $this->siteeligibility[$userid] = has_capability(
                'mod/satisfactionsurvey:submitglobal',
                context_system::instance(),
                $userid
            );
            return $this->siteeligibility[$userid];
        }

        try {
            [, $cm] = get_course_and_cm_from_instance(
                $survey->id,
                'satisfactionsurvey',
                $survey->course,
                $userid
            );
        } catch (\moodle_exception $exception) {
            return false;
        }
        $modulecontext = context_module::instance($cm->id);
        if (!is_enrolled($modulecontext, $userid, 'mod/satisfactionsurvey:submit', true)) {
            return false;
        }
        if (!$survey->get_audience()->includes($userid, $survey->course)) {
            return false;
        }
        return !has_capability(
            'mod/satisfactionsurvey:exempt',
            context_course::instance($survey->course),
            $userid
        );
    }

    /**
     * Explain why a user is not part of a survey's effective audience.
     *
     * Mirrors includes() step by step, so the student status page can show
     * administrators the exact rule that excludes an account.
     *
     * @param survey $survey Survey.
     * @param int $userid User id.
     * @return string|null Reason string identifier, or null when included.
     */
    public function explain_exclusion(survey $survey, int $userid): ?string {
        if (!$this->is_visible($survey)) {
            return 'reason_hidden';
        }

        if ($survey->is_sitewide()) {
            if (is_siteadmin($userid) || $this->is_staff_user($userid)) {
                return 'reason_staff';
            }
            if (!has_capability('mod/satisfactionsurvey:submitglobal', context_system::instance(), $userid)) {
                return 'reason_nosubmitglobal';
            }
            return null;
        }

        try {
            [, $cm] = get_course_and_cm_from_instance(
                $survey->id,
                'satisfactionsurvey',
                $survey->course,
                $userid
            );
        } catch (\moodle_exception $exception) {
            return 'reason_hidden';
        }
        $modulecontext = context_module::instance($cm->id);
        if (!is_enrolled($modulecontext, $userid, '', true)) {
            return $this->explain_enrolment($survey->course, $userid);
        }
        if (!has_capability('mod/satisfactionsurvey:submit', $modulecontext, $userid)) {
            return 'reason_nosubmit';
        }
        if (!$survey->get_audience()->includes($userid, $survey->course)) {
            return 'reason_notingroup';
        }
        if (has_capability('mod/satisfactionsurvey:exempt', context_course::instance($survey->course), $userid)) {
            return 'reason_exempt';
        }
        return null;
    }

    /**
     * Explain why a user's enrolment in a course is not active.
     *
     * @param int $courseid Course id.
     * @param int $userid User id.
     * @return string Reason string identifier.
     */
    private function explain_enrolment(int $courseid, int $userid): string {
        global $DB;
        $rows = $DB->get_records_sql(
            "SELECT ue.id, ue.status, ue.timestart, ue.timeend, e.status AS enrolstatus
               FROM {user_enrolments} ue
               JOIN {enrol} e ON e.id = ue.enrolid
              WHERE e.courseid = :courseid AND ue.userid = :userid",
            ['courseid' => $courseid, 'userid' => $userid]
        );
        if (!$rows) {
            return 'reason_notenrolled';
        }
        $now = time();
        $reasons = [];
        foreach ($rows as $row) {
            if ((int) $row->enrolstatus !== ENROL_INSTANCE_ENABLED) {
                $reasons[] = 'reason_enrolmethoddisabled';
            } else if ((int) $row->status !== ENROL_USER_ACTIVE) {
                $reasons[] = 'reason_enrolsuspended';
            } else if ((int) $row->timeend > 0 && (int) $row->timeend < $now) {
                $reasons[] = 'reason_enrolexpired';
            } else if ((int) $row->timestart > $now) {
                $reasons[] = 'reason_enrolnotstarted';
            }
        }
        $priority = ['reason_enrolexpired', 'reason_enrolsuspended', 'reason_enrolnotstarted', 'reason_enrolmethoddisabled'];
        foreach ($priority as $reason) {
            if (in_array($reason, $reasons, true)) {
                return $reason;
            }
        }
        return 'reason_notenrolled';
    }

    /**
     * Every active eligible user invited to a survey.
     *
     * @param survey $survey Survey.
     * @param bool $checkvisibility Require native visibility, except when counting historical participation.
     * @return int[] User ids.
     */
    public function get_userids(survey $survey, bool $checkvisibility = true): array {
        global $DB;

        if ($checkvisibility && !$this->is_visible($survey)) {
            return [];
        }

        if ($survey->is_sitewide()) {
            if ($this->siteuserids !== null) {
                return $this->siteuserids;
            }
            $users = $DB->get_records_select(
                'user',
                'deleted = 0 AND suspended = 0 AND confirmed = 1',
                [],
                'id ASC',
                'id'
            );
            $userids = [];
            foreach ($users as $user) {
                if ($this->includes($survey, (int) $user->id, $checkvisibility)) {
                    $userids[] = (int) $user->id;
                }
            }
            $this->siteuserids = $userids;
            return $this->siteuserids;
        }

        try {
            [, $cm] = get_course_and_cm_from_instance(
                $survey->id,
                'satisfactionsurvey',
                $survey->course
            );
        } catch (\moodle_exception $exception) {
            return [];
        }
        $users = get_enrolled_users(
            context_module::instance($cm->id),
            'mod/satisfactionsurvey:submit',
            0,
            'u.id',
            'u.id ASC',
            0,
            0,
            true
        );
        $userids = [];
        foreach ($users as $user) {
            if ($this->includes($survey, (int) $user->id, $checkvisibility)) {
                $userids[] = (int) $user->id;
            }
        }
        return $userids;
    }

    /**
     * Invited users who have not completed the survey.
     *
     * @param survey $survey Survey.
     * @return int[] User ids.
     */
    public function get_uncompleted_userids(survey $survey): array {
        global $DB;
        $completed = array_map('intval', $DB->get_fieldset_select(
            'satisfactionsurvey_completed',
            'userid',
            'surveyid = :surveyid',
            ['surveyid' => $survey->id]
        ));
        return array_values(array_diff($this->get_userids($survey), $completed));
    }

    /**
     * Number of invited users.
     *
     * @param survey $survey Survey.
     * @return int
     */
    public function count(survey $survey): int {
        // Hiding an activity must not change its historical participation figures.
        return count($this->get_userids($survey, false));
    }

    /**
     * Whether a user has a manager or teaching role anywhere in Moodle.
     *
     * Role archetypes are used instead of translated names or shortnames, so
     * renamed standard roles continue to be recognised. A person who teaches
     * in even one course is treated as staff for the institution-wide survey.
     *
     * @param int $userid User id.
     * @return bool
     */
    private function is_staff_user(int $userid): bool {
        global $DB;

        if ($this->staffuserids === null) {
            [$insql, $params] = $DB->get_in_or_equal(
                ['manager', 'editingteacher', 'teacher'],
                SQL_PARAMS_NAMED,
                'staffarchetype'
            );
            $ids = $DB->get_fieldset_sql(
                "SELECT DISTINCT ra.userid
                   FROM {role_assignments} ra
                   JOIN {role} r ON r.id = ra.roleid
                  WHERE r.archetype {$insql}",
                $params
            );
            $this->staffuserids = array_fill_keys(array_map('intval', $ids), true);
        }

        return isset($this->staffuserids[$userid]);
    }
}
