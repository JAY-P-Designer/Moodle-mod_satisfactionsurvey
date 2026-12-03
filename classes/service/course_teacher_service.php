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

/**
 * Resolves the active teachers enrolled in the course that owns a survey.
 *
 * Management views can request every enrolled teacher. Student-facing forms
 * use the group-aware methods to offer teachers from shared groups, or
 * teachers without a group when the student has no group in the course.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class course_teacher_service {
    /** @var array<int, array<int, string>> Per-request course menu cache. */
    private static array $coursecache = [];

    /** @var array<string, array<int, string>> Per-request group-filtered menu cache. */
    private static array $usercache = [];

    /**
     * Teacher menu for the course owning a survey.
     *
     * @param int $surveyid Survey instance id.
     * @return array<int, string> User id => display name.
     */
    public function get_for_survey(int $surveyid): array {
        global $DB;

        $courseid = (int) $DB->get_field(
            'satisfactionsurvey',
            'course',
            ['id' => $surveyid],
            MUST_EXIST
        );
        return $this->get_for_course($courseid);
    }

    /**
     * Teacher menu for one survey respondent, respecting course groups.
     *
     * @param int $surveyid Survey instance id.
     * @param int $userid Responding user id.
     * @return array<int, string> User id => display name.
     */
    public function get_for_survey_user(int $surveyid, int $userid): array {
        global $DB;

        $courseid = (int) $DB->get_field(
            'satisfactionsurvey',
            'course',
            ['id' => $surveyid],
            MUST_EXIST
        );
        return $this->get_for_course_user($courseid, $userid);
    }

    /**
     * Every active enrolled user carrying the reviewed-teacher capability.
     *
     * @param int $courseid Course id.
     * @return array<int, string> User id => display name.
     */
    public function get_for_course(int $courseid): array {
        if (isset(self::$coursecache[$courseid])) {
            return self::$coursecache[$courseid];
        }

        $context = context_course::instance($courseid);
        $users = get_enrolled_users(
            $context,
            'mod/satisfactionsurvey:bereviewed',
            0,
            'u.*',
            'u.lastname ASC, u.firstname ASC, u.id ASC',
            0,
            0,
            true
        );

        $available = array_filter($users, static fn($user): bool => empty($user->suspended));
        return self::$coursecache[$courseid] = $this->build_unique_labels($available);
    }

    /**
     * Active teachers eligible for the respondent's course and group situation.
     *
     * A teacher or student may belong to several groups. A teacher is included
     * once when any membership intersects with the respondent's memberships.
     * Without a course group, the respondent can select only teachers who
     * also have no group in this course. Groups in other courses do not count.
     *
     * @param int $courseid Course id.
     * @param int $userid Responding user id.
     * @return array<int, string> User id => display name.
     */
    public function get_for_course_user(int $courseid, int $userid): array {
        global $DB;

        if ($userid <= 0) {
            return [];
        }
        $cachekey = $courseid . ':' . $userid;
        if (isset(self::$usercache[$cachekey])) {
            return self::$usercache[$cachekey];
        }

        $teachers = $this->get_for_course($courseid);
        if (!$teachers) {
            return self::$usercache[$cachekey] = [];
        }

        $groupids = $DB->get_fieldset_sql(
            'SELECT g.id
               FROM {groups} g
               JOIN {groups_members} gm ON gm.groupid = g.id
              WHERE g.courseid = :courseid
                AND gm.userid = :userid',
            ['courseid' => $courseid, 'userid' => $userid]
        );
        $groupids = array_values(array_unique(array_map('intval', $groupids)));

        [$teachersql, $teacherparams] = $DB->get_in_or_equal(
            array_keys($teachers),
            SQL_PARAMS_NAMED,
            'eligibleteacher'
        );
        if (!$groupids) {
            // The site home context does not use normal course enrolments.
            if ($courseid === (int) SITEID) {
                return self::$usercache[$cachekey] = [];
            }
            $groupedteacherids = $DB->get_fieldset_sql(
                "SELECT DISTINCT gm.userid
                   FROM {groups_members} gm
                   JOIN {groups} g ON g.id = gm.groupid
                  WHERE g.courseid = :courseid
                    AND gm.userid $teachersql",
                ['courseid' => $courseid] + $teacherparams
            );
            $groupedteachers = array_fill_keys(array_map('intval', $groupedteacherids), true);
            return self::$usercache[$cachekey] = array_diff_key($teachers, $groupedteachers);
        }

        [$groupsql, $groupparams] = $DB->get_in_or_equal(
            $groupids,
            SQL_PARAMS_NAMED,
            'sharedgroup'
        );
        $sharedteacherids = $DB->get_fieldset_sql(
            "SELECT DISTINCT gm.userid
               FROM {groups_members} gm
              WHERE gm.groupid $groupsql
                AND gm.userid $teachersql",
            array_merge($groupparams, $teacherparams)
        );
        $sharedteachers = array_fill_keys(array_map('intval', $sharedteacherids), true);

        return self::$usercache[$cachekey] = array_intersect_key($teachers, $sharedteachers);
    }

    /**
     * Resolve stored teacher ids for reports and exports, even when a teacher
     * is no longer enrolled in the course.
     *
     * @param int[] $userids User ids.
     * @return array<int, string> User id => display name.
     */
    public function get_labels_for_userids(array $userids): array {
        global $DB;

        $userids = array_values(array_unique(array_filter(array_map('intval', $userids))));
        if (!$userids) {
            return [];
        }
        $users = $DB->get_records_list('user', 'id', $userids, 'lastname ASC, firstname ASC, id ASC');
        $labels = $this->build_unique_labels($users);
        foreach ($userids as $userid) {
            if (!isset($labels[$userid])) {
                $labels[$userid] = get_string('teacherunavailable', 'mod_satisfactionsurvey', $userid);
            }
        }
        return $labels;
    }

    /**
     * Build readable labels and disambiguate teachers with the same name.
     *
     * @param array $users User records keyed by id.
     * @return array<int, string>
     */
    private function build_unique_labels(array $users): array {
        $baselabels = [];
        $namecounts = [];
        foreach ($users as $user) {
            if (!empty($user->deleted)) {
                continue;
            }
            $label = fullname($user);
            $baselabels[(int) $user->id] = $label;
            $namecounts[$label] = ($namecounts[$label] ?? 0) + 1;
        }

        $labels = [];
        foreach ($baselabels as $userid => $label) {
            $labels[$userid] = $namecounts[$label] > 1
                ? get_string(
                    'teacherduplicatename',
                    'mod_satisfactionsurvey',
                    (object) ['name' => $label, 'id' => $userid]
                )
                : $label;
        }
        return $labels;
    }

    /**
     * Reset request cache (unit tests).
     */
    public static function reset_cache(): void {
        self::$coursecache = [];
        self::$usercache = [];
    }
}
