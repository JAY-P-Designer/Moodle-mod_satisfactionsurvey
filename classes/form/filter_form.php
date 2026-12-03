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

namespace mod_satisfactionsurvey\form;

use core_course_category;
use mod_satisfactionsurvey\entity\value\survey_status;

/**
 * Dashboard filter reader and option-list provider.
 *
 * Deliberately NOT a moodleform: the dashboard's filter bar is rendered
 * from our own hand-built markup (see classes/output/filter_bar.php and
 * templates/filter_bar.mustache), read directly via optional_param() here,
 * rather than through formslib's rendering pipeline. Reskinning a
 * moodleform's auto-generated Bootstrap markup with custom CSS proved
 * fragile in practice - date_selector's internal day/month/year layout
 * broke repeatedly under attempts to compact the surrounding grid, because
 * that markup is Moodle's to change at any time, not ours to rely on. This
 * class instead owns every element it renders, so its styling can never
 * silently break the same way again. Uses GET so filtered views produce
 * shareable URLs, and persists the last selection as a user preference.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class filter_form {
    /** @var string User preference key for filter persistence. */
    public const PREFERENCE = 'mod_satisfactionsurvey_dashboardfilters';

    /**
     * Current filters: submitted values (when the filter bar was just
     * submitted), else the persisted preference, else defaults.
     *
     * @return \stdClass Normalised filter object.
     */
    public function get_filters(): \stdClass {
        $defaults = (object) [
            'periodid' => 0, 'categoryid' => 0, 'courseid' => 0,
            'surveyid' => 0, 'courseunit' => '', 'teacherid' => 0, 'year' => 0,
            'status' => -1, 'datefrom' => 0, 'dateto' => 0,
        ];

        if (optional_param('applyfilters', 0, PARAM_BOOL)) {
            $filters = (object) [
                'periodid' => optional_param('periodid', 0, PARAM_INT),
                'categoryid' => optional_param('categoryid', 0, PARAM_INT),
                'courseid' => optional_param('courseid', 0, PARAM_INT),
                'surveyid' => optional_param('surveyid', 0, PARAM_INT),
                'courseunit' => optional_param('courseunit', '', PARAM_TEXT),
                'teacherid' => optional_param('teacherid', 0, PARAM_INT),
                'year' => optional_param('year', 0, PARAM_INT),
                'status' => optional_param('status', -1, PARAM_INT),
                'datefrom' => $this->parse_date(optional_param('datefrom', '', PARAM_TEXT)),
                'dateto' => $this->parse_date(optional_param('dateto', '', PARAM_TEXT)),
            ];
            $filters = $this->normalise_cascade($filters);
            set_user_preference(self::PREFERENCE, json_encode($filters));
            return $filters;
        }

        $saved = json_decode((string) get_user_preferences(self::PREFERENCE, ''), false);
        if (is_object($saved)) {
            return $this->normalise_cascade(
                (object) array_merge((array) $defaults, (array) $saved)
            );
        }
        return $defaults;
    }

    /**
     * Remove stale child selections when an upstream category changed.
     *
     * AJAX resets these values in the browser, but this server-side guard is
     * also required for saved preferences, shared URLs and no-JavaScript
     * submissions. Without it, the selector can visibly show "All" while an
     * obsolete hidden value still filters the result set to nothing.
     *
     * @param \stdClass $filters Submitted or restored filters.
     * @return \stdClass Consistent cascading filters.
     */
    private function normalise_cascade(\stdClass $filters): \stdClass {
        global $DB;

        $scopeids = [];
        if (!empty($filters->periodid)) {
            $period = core_course_category::get((int) $filters->periodid, IGNORE_MISSING);
            if ($period) {
                $scopeids = array_map('intval', array_keys($period->get_all_children_ids()));
                $scopeids[] = (int) $filters->periodid;
                if (
                    !empty($filters->categoryid)
                        && !in_array((int) $filters->categoryid, $scopeids, true)
                ) {
                    $filters->categoryid = 0;
                }
            }
        }
        if (!empty($filters->categoryid)) {
            $category = core_course_category::get((int) $filters->categoryid, IGNORE_MISSING);
            if ($category) {
                $scopeids = array_map('intval', array_keys($category->get_all_children_ids()));
                $scopeids[] = (int) $filters->categoryid;
            }
        }

        if (!empty($filters->courseid)) {
            $course = $DB->get_record(
                'course',
                ['id' => (int) $filters->courseid],
                'id, category',
                IGNORE_MISSING
            );
            $validcourse = $course
                && (!$scopeids || ((int) $course->id !== (int) SITEID
                    && in_array((int) $course->category, $scopeids, true)))
                && $DB->record_exists('satisfactionsurvey', ['course' => (int) $filters->courseid]);
            if (!$validcourse) {
                $filters->courseid = 0;
                $filters->teacherid = 0;
                $filters->surveyid = 0;
            }
        }

        if (!empty($filters->teacherid)) {
            $teacherwhere = ['s.teacherid = :normaliseteacherid'];
            $teacherparams = ['normaliseteacherid' => (int) $filters->teacherid];
            if (!empty($filters->courseid)) {
                $teacherwhere[] = 's.course = :normalisecourseid';
                $teacherparams['normalisecourseid'] = (int) $filters->courseid;
            }
            if ($scopeids) {
                [$insql, $inparams] = $DB->get_in_or_equal(
                    $scopeids,
                    SQL_PARAMS_NAMED,
                    'normalisecategory'
                );
                $teacherwhere[] = "c.category $insql";
                $teacherparams += $inparams;
            }
            $teacherexists = $DB->record_exists_sql(
                "SELECT 1
                   FROM {satisfactionsurvey} s
                   JOIN {course} c ON c.id = s.course
                  WHERE " . implode(' AND ', $teacherwhere),
                $teacherparams
            );
            if (!$teacherexists) {
                $filters->teacherid = 0;
                $filters->surveyid = 0;
            }
        }

        if (!empty($filters->surveyid)) {
            $survey = $DB->get_record(
                'satisfactionsurvey',
                ['id' => (int) $filters->surveyid],
                'id, course, teacherid, status, opendate',
                IGNORE_MISSING
            );
            $validsurvey = $survey
                && (empty($filters->courseid)
                    || (int) $survey->course === (int) $filters->courseid)
                && (empty($filters->teacherid)
                    || (int) $survey->teacherid === (int) $filters->teacherid);
            if ($validsurvey && isset($filters->status) && (int) $filters->status >= 0) {
                $validsurvey = (int) $survey->status === (int) $filters->status;
            }
            if ($validsurvey && !empty($filters->datefrom)) {
                $validsurvey = (int) $survey->opendate >= (int) $filters->datefrom;
            }
            if ($validsurvey && !empty($filters->dateto)) {
                $validsurvey = (int) $survey->opendate <= (int) $filters->dateto;
            }
            if ($validsurvey && $scopeids) {
                $surveycourse = $DB->get_record(
                    'course',
                    ['id' => (int) $survey->course],
                    'id, category',
                    IGNORE_MISSING
                );
                $validsurvey = $surveycourse
                    && (int) $surveycourse->id !== (int) SITEID
                    && in_array((int) $surveycourse->category, $scopeids, true);
            }
            if (!$validsurvey) {
                $filters->surveyid = 0;
            }
        }
        return $filters;
    }

    /**
     * Parse an HTML5 date input value ("YYYY-MM-DD") into a Unix
     * timestamp at midnight, or 0 when empty/invalid.
     *
     * @param string $value Raw date input value.
     * @return int
     */
    private function parse_date(string $value): int {
        if ($value === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return 0;
        }
        $timestamp = strtotime($value . ' 00:00:00');
        return $timestamp !== false ? $timestamp : 0;
    }

    /**
     * Build every dropdown's option list plus the currently selected value,
     * ready for the filter_bar template - each option pre-marked with
     * "selected" so the template stays a dumb renderer.
     *
     * @param \stdClass $filters Current filters (from get_filters()).
     * @return array Template-ready context for filter_bar.mustache.
     */
    public function get_options(\stdClass $filters): array {
        global $DB;

        // Level 1: Período de execução - top-level categories only.
        // A "period" is a root category (parent = 0): typically one per
        // academic year/intake ("2025", "2026", ...). Selecting one scopes
        // every other filter below it to that period's subtree.
        $periods = [['value' => 0, 'label' => get_string('all'), 'selected' => $filters->periodid === 0]];
        $topcategories = \core_course_category::top()->get_children();
        foreach ($topcategories as $topcat) {
            if (
                !$topcat->visible && !has_capability(
                    'moodle/category:viewhiddencategories',
                    \context_system::instance()
                )
            ) {
                continue;
            }
            $periods[] = [
                'value' => $topcat->id,
                'label' => format_string($topcat->name),
                'selected' => $filters->periodid == $topcat->id,
            ];
        }

        // Level 2: Categoria - every descendant of the selected período,.
        // however many levels deep, each indented to reflect its actual
        // depth within that subtree so nested subcategories (a subcategory
        // that itself contains further subcategories) stay visually
        // distinguishable rather than collapsing into one flat list.
        $categories = [['value' => 0, 'label' => get_string('all'), 'selected' => $filters->categoryid === 0]];

        if ($filters->periodid > 0) {
            $period = \core_course_category::get($filters->periodid, IGNORE_MISSING);
            if ($period) {
                $categories = array_merge(
                    $categories,
                    $this->build_category_tree_options($period, $filters->categoryid, 0)
                );
            }
        } else {
            // No período selected: show every category from every root,
            // grouped visually root-by-root with indentation per depth.
            foreach ($topcategories as $topcat) {
                $categories = array_merge(
                    $categories,
                    $this->build_category_tree_options($topcat, $filters->categoryid, 0)
                );
            }
        }

        // Level 3: Disciplina - courses scoped to the selected período.
        // and/or categoria (cascades from whichever of the two is set),
        // falling back to every course when neither is selected.
        $courses = [['value' => 0, 'label' => get_string('all'), 'selected' => $filters->courseid === 0]];
        if (
            $filters->periodid === 0 && $filters->categoryid === 0
                && $DB->record_exists('satisfactionsurvey', ['course' => SITEID])
        ) {
            $courses[] = [
                'value' => SITEID,
                'label' => get_string('sitewide_destination', 'mod_satisfactionsurvey'),
                'selected' => $filters->courseid === (int) SITEID,
            ];
        }
        $coursewhere = 'c.id <> :siteid';
        $courseparams = ['siteid' => SITEID];

        if ($filters->categoryid > 0) {
            $scopecat = \core_course_category::get($filters->categoryid, IGNORE_MISSING);
            if ($scopecat) {
                $catids = array_keys($scopecat->get_all_children_ids());
                $catids[] = $filters->categoryid;
                [$cin, $cparams] = $DB->get_in_or_equal($catids, SQL_PARAMS_NAMED, 'coursecat');
                $coursewhere .= " AND c.category $cin";
                $courseparams += $cparams;
            }
        } else if ($filters->periodid > 0) {
            $period = \core_course_category::get($filters->periodid, IGNORE_MISSING);
            if ($period) {
                $catids = array_keys($period->get_all_children_ids());
                $catids[] = $filters->periodid;
                [$cin, $cparams] = $DB->get_in_or_equal($catids, SQL_PARAMS_NAMED, 'coursecat');
                $coursewhere .= " AND c.category $cin";
                $courseparams += $cparams;
            }
        }

        // Only destinations that actually contain at least one survey belong
        // in this dashboard filter. Listing every Moodle course made the
        // selector appear empty or irrelevant in large category trees and
        // allowed a user to select a course that could never return results.
        $courserecords = $DB->get_records_sql_menu(
            "SELECT DISTINCT c.id, c.fullname
               FROM {course} c
               JOIN {satisfactionsurvey} sf ON sf.course = c.id
              WHERE {$coursewhere}
           ORDER BY c.fullname ASC",
            $courseparams
        );
        foreach ($courserecords as $cid => $cname) {
            $courses[] = ['value' => $cid, 'label' => format_string($cname), 'selected' => $filters->courseid == $cid];
        }

        // Docente responsável: scoped to the same período/categoria as
        // "courses" above - only teachers actually assigned as the
        // responsible teacher on a survey WITHIN that scope appear here,
        // so this dropdown never lists people unrelated to what is
        // currently being filtered (matches the same coursewhere/params
        // already built for the Disciplina dropdown).
        $teachers = [['value' => 0, 'label' => get_string('all'), 'selected' => $filters->teacherid === 0]];
        $teacherwhere = $coursewhere;
        $teacherparams = $courseparams;
        if ($filters->courseid > 0) {
            $teacherwhere .= ' AND s.course = :teachercourseid';
            $teacherparams['teachercourseid'] = (int) $filters->courseid;
        }
        $teacherrecords = $DB->get_records_sql(
            "SELECT DISTINCT u.id, u.firstname, u.lastname, u.firstnamephonetic,
                    u.lastnamephonetic, u.middlename, u.alternatename
               FROM {user} u
               JOIN {satisfactionsurvey} s ON s.teacherid = u.id
               JOIN {course} c ON c.id = s.course AND {$teacherwhere}
              WHERE u.deleted = 0
           ORDER BY u.lastname ASC, u.firstname ASC",
            $teacherparams
        );
        foreach ($teacherrecords as $teacher) {
            $teachers[] = ['value' => $teacher->id, 'label' => fullname($teacher),
                'selected' => $filters->teacherid == $teacher->id];
        }

        // Inquérito: final cascade level. It is scoped by the selected
        // period/category, discipline and responsible teacher, and includes
        // the discipline in the label so surveys with the same name remain
        // unambiguous. Selecting one survey drives every KPI, graph and table
        // on the dashboard and exposes direct links to its complete report.
        $surveys = [['value' => 0, 'label' => get_string('all'),
            'selected' => (int) ($filters->surveyid ?? 0) === 0]];
        $surveywhere = ['1 = 1'];
        $surveyparams = [];
        if ($filters->periodid > 0) {
            $period = \core_course_category::get($filters->periodid, IGNORE_MISSING);
            if ($period) {
                $catids = array_keys($period->get_all_children_ids());
                $catids[] = (int) $filters->periodid;
                [$insql, $inparams] = $DB->get_in_or_equal(
                    $catids,
                    SQL_PARAMS_NAMED,
                    'surveyperiod'
                );
                $surveywhere[] = "c.category $insql";
                $surveyparams += $inparams;
            }
        }
        if ($filters->categoryid > 0) {
            $category = \core_course_category::get($filters->categoryid, IGNORE_MISSING);
            if ($category) {
                $catids = array_keys($category->get_all_children_ids());
                $catids[] = (int) $filters->categoryid;
                [$insql, $inparams] = $DB->get_in_or_equal(
                    $catids,
                    SQL_PARAMS_NAMED,
                    'surveycategory'
                );
                $surveywhere[] = "c.category $insql";
                $surveyparams += $inparams;
            }
        }
        if ($filters->courseid > 0) {
            $surveywhere[] = 's.course = :surveycourseid';
            $surveyparams['surveycourseid'] = (int) $filters->courseid;
        }
        if ($filters->teacherid > 0) {
            $surveywhere[] = 's.teacherid = :surveyteacherid';
            $surveyparams['surveyteacherid'] = (int) $filters->teacherid;
        }
        if (isset($filters->status) && (int) $filters->status >= 0) {
            $surveywhere[] = 's.status = :surveystatus';
            $surveyparams['surveystatus'] = (int) $filters->status;
        }
        if (!empty($filters->datefrom)) {
            $surveywhere[] = 's.opendate >= :surveydatefrom';
            $surveyparams['surveydatefrom'] = (int) $filters->datefrom;
        }
        if (!empty($filters->dateto)) {
            $surveywhere[] = 's.opendate <= :surveydateto';
            $surveyparams['surveydateto'] = (int) $filters->dateto;
        }
        $surveyrecords = $DB->get_records_sql(
            "SELECT s.id, s.name, s.course, c.fullname AS coursename
               FROM {satisfactionsurvey} s
               JOIN {course} c ON c.id = s.course
              WHERE " . implode(' AND ', $surveywhere) . "
           ORDER BY c.fullname ASC, s.name ASC, s.id DESC",
            $surveyparams
        );
        foreach ($surveyrecords as $surveyrecord) {
            $destination = (int) $surveyrecord->course === (int) SITEID
                ? get_string('sitewide_destination', 'mod_satisfactionsurvey')
                : format_string($surveyrecord->coursename);
            $surveys[] = [
                'value' => (int) $surveyrecord->id,
                'label' => format_string($surveyrecord->name) . ' (' . $destination . ')',
                'selected' => (int) ($filters->surveyid ?? 0) === (int) $surveyrecord->id,
            ];
        }

        $statusoptions = [
            -1 => get_string('all'),
            survey_status::DRAFT => get_string('status_draft', 'mod_satisfactionsurvey'),
            survey_status::OPEN => get_string('status_open', 'mod_satisfactionsurvey'),
            survey_status::BLOCKING => get_string('status_blocking', 'mod_satisfactionsurvey'),
            survey_status::CLOSED => get_string('status_closed', 'mod_satisfactionsurvey'),
        ];
        $statuses = [];
        foreach ($statusoptions as $value => $label) {
            $statuses[] = ['value' => $value, 'label' => $label, 'selected' => $filters->status == $value];
        }

        return [
            'periods' => $periods,
            'categories' => $categories,
            'courses' => $courses,
            'surveys' => $surveys,
            'teachers' => $teachers,
            'statuses' => $statuses,
            'datefrom' => $filters->datefrom ? date('Y-m-d', $filters->datefrom) : '',
            'dateto' => $filters->dateto ? date('Y-m-d', $filters->dateto) : '',
        ];
    }

    /**
     * Recursively build indented option entries for every descendant of a
     * category node, at whatever depth - a category can itself contain
     * subcategories which contain further subcategories, and every level
     * must stay visually distinguishable (indentation grows with depth)
     * so admins can tell "Faculty > Department > Course group" apart at a
     * glance instead of seeing a flat, ambiguous list.
     *
     * @param core_course_category $node Category whose CHILDREN are listed
     *        (the node itself is never included - it is represented by the
     *        período dropdown, or by the "all" option in this dropdown).
     * @param int $selectedid Currently selected categoryid, for marking.
     * @param int $depth Current indentation depth (0 = direct children).
     * @return array Flat list of ['value','label','selected'] entries,
     *               in display order (parent immediately followed by its
     *               own children before moving to the next sibling).
     */
    private function build_category_tree_options(
        core_course_category $node,
        int $selectedid,
        int $depth
    ): array {
        $options = [];
        $indent = str_repeat('› ', $depth);

        foreach ($node->get_children() as $child) {
            if (
                !$child->visible && !has_capability(
                    'moodle/category:viewhiddencategories',
                    \context_system::instance()
                )
            ) {
                continue;
            }
            $options[] = [
                'value' => $child->id,
                'label' => $indent . format_string($child->name),
                'selected' => $selectedid == $child->id,
            ];
            // Recurse into this child's own subcategories, one level deeper
            // - this is what correctly handles "várias categorias dentro de
            // uma subcategoria" (arbitrarily nested subcategory chains).
            $options = array_merge(
                $options,
                $this->build_category_tree_options($child, $selectedid, $depth + 1)
            );
        }

        return $options;
    }
}
