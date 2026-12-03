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

use mod_satisfactionsurvey\repository\survey_repository;

/**
 * Change native Moodle activity visibility from the central dashboard.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class visibility_service {
    /**
     * Apply one explicit visibility state to selected activities and report partial failures.
     *
     * @param array $surveyids Surveyids.
     * @param bool $visible Visible.
     */
    public function set_many(array $surveyids, bool $visible): array {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $surveyids),
            static fn(int $id): bool => $id > 0
        )));
        if (!$ids) {
            throw new \invalid_parameter_exception('Select at least one survey.');
        }
        $result = ['updated' => 0, 'failed' => 0];
        foreach ($ids as $surveyid) {
            try {
                $this->set_visibility($surveyid, $visible);
                $result['updated']++;
            } catch (\moodle_exception $exception) {
                $result['failed']++;
            }
        }
        return $result;
    }

    /**
     * Set an explicit state so repeated clicks cannot accidentally reverse it.
     *
     * @param int $surveyid Surveyid.
     * @param bool $visible Visible.
     */
    public function set_visibility(int $surveyid, bool $visible): void {
        global $CFG;
        require_capability('mod/satisfactionsurvey:manageavailability', \context_system::instance());
        $survey = (new survey_repository())->get_by_id($surveyid);
        $cm = get_coursemodule_from_instance(
            'satisfactionsurvey',
            $surveyid,
            (int) $survey->course,
            false,
            MUST_EXIST
        );
        $context = \context_module::instance($cm->id);
        require_capability('moodle/course:activityvisibility', $context);
        require_once($CFG->dirroot . '/course/lib.php');
        if (!set_coursemodule_visible($cm->id, (int) $visible, 1)) {
            throw new \moodle_exception('invalidcoursemodule');
        }
        $updated = get_coursemodule_from_instance(
            'satisfactionsurvey',
            $surveyid,
            (int) $survey->course,
            false,
            MUST_EXIST
        );
        \core\event\course_module_updated::create_from_cm($updated, $context)->trigger();
        \cache_helper::purge_by_event('mod_satisfactionsurvey/surveyschanged');
        (new audit_service())->log(
            'survey_visibility',
            'survey',
            $surveyid,
            ['visible' => (int) $visible]
        );
    }
}
