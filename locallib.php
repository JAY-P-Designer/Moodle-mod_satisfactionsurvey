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

/**
 * Internal helpers for mod_satisfactionsurvey pages.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_satisfactionsurvey\entity\survey;
use mod_satisfactionsurvey\repository\survey_repository;

/**
 * Resolve course, cm and survey entity from a course module id.
 *
 * @param int $cmid Course module id.
 * @return array{0: stdClass, 1: cm_info, 2: survey} [course, cm, survey].
 */
function satisfactionsurvey_get_records_from_cmid(int $cmid): array {
    [$course, $cm] = get_course_and_cm_from_cmid($cmid, 'satisfactionsurvey');
    $survey = (new survey_repository())->get_by_id((int) $cm->instance);
    return [$course, $cm, $survey];
}

/**
 * Require login for a response page without exposing a hidden Site home activity.
 *
 * Institutional surveys can live in a hidden Site home section without
 * requiring enrolment in that special course. The dedicated response form
 * bypasses the section route, while explicitly hidden activities remain
 * restricted to users with Moodle's viewhiddenactivities capability.
 *
 * The caller must still enforce submitglobal, the institutional audience and
 * the survey response window. Course surveys retain Moodle's normal module
 * visibility check unchanged.
 *
 * @param stdClass $course Course record.
 * @param cm_info $cm Course-module information.
 * @param survey $survey Survey entity.
 */
function satisfactionsurvey_require_response_login(
    stdClass $course,
    cm_info $cm,
    survey $survey
): void {
    global $PAGE;

    if ($survey->is_sitewide()) {
        // Site home sections do not require course enrolment, but explicitly
        // hiding the activity must also protect previously shared direct links.
        require_login(null, false);
        if (empty($cm->visible)) {
            require_capability('moodle/course:viewhiddenactivities', context_module::instance($cm->id));
        }
        $PAGE->set_cm($cm, $course);
        return;
    }

    require_login($course, true, $cm);
}

/**
 * Format a timestamp using the plugin's configured fixed timezone
 * (mod_satisfactionsurvey/forcetimezone) when set, falling back to the
 * normal per-user Moodle timezone behaviour (core userdate()) otherwise.
 *
 * Use this instead of a bare userdate() call anywhere a survey's own
 * opendate/blockdate/closedate is displayed, so every viewer (teacher,
 * admin, student) sees the exact same wall-clock time for the exact same
 * moment - removing the ambiguity that arises when different accounts on
 * the same site have different personal timezone settings.
 *
 * @param int $timestamp Unix timestamp.
 * @param string $format strftime-style format string, or '' for the site default.
 * @return string
 */
function satisfactionsurvey_userdate(int $timestamp, string $format = ''): string {
    $forced = get_config('mod_satisfactionsurvey', 'forcetimezone');
    return userdate($timestamp, $format, $forced !== false && $forced !== '' ? $forced : 99);
}

/**
 * The timezone value to force onto this plugin's own date_time_selector
 * form elements (opendate/blockdate/closedate in mod_form.php), so that
 * every teacher's input on this site is interpreted the same way,
 * regardless of their individual Moodle profile timezone setting.
 *
 * @return string|int The configured timezone identifier, or 99 (meaning
 *                     "use the current user's own timezone", i.e. previous
 *                     behaviour) when no override is configured.
 */
function satisfactionsurvey_input_timezone(): string|int {
    $forced = get_config('mod_satisfactionsurvey', 'forcetimezone');
    return ($forced !== false && $forced !== '') ? $forced : 99;
}

/**
 * Resolve course, cm and survey entity from a survey instance id.
 *
 * @param int $surveyid Survey instance id.
 * @return array{0: stdClass, 1: cm_info, 2: survey} [course, cm, survey].
 */
function satisfactionsurvey_get_records_from_surveyid(int $surveyid): array {
    [$course, $cm] = get_course_and_cm_from_instance($surveyid, 'satisfactionsurvey');
    $survey = (new survey_repository())->get_by_id($surveyid);
    return [$course, $cm, $survey];
}
