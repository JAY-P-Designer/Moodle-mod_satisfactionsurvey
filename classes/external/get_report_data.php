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

namespace mod_satisfactionsurvey\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_satisfactionsurvey\repository\survey_repository;
use mod_satisfactionsurvey\service\rate_limiter;
use mod_satisfactionsurvey\service\statistics_service;

/**
 * WS: aggregated Chart.js datasets for the reports page.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_report_data extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
        ]);
    }

    /**
     * Execute.
     *
     * @param int $cmid Course module id.
     * @return array {charts}.
     */
    public static function execute(int $cmid): array {
        global $USER;
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['cmid' => $cmid]
        );
        [, $cm] = get_course_and_cm_from_cmid($params['cmid'], 'satisfactionsurvey');
        $context = \context_module::instance($cm->id);

        // Quality staff can receive viewreports at system level without being
        // enrolled in every course. Validating the module context here makes
        // Moodle run a course-access check before the capability check and
        // rejects those legitimate cross-course reports with requireloginerror.
        // Authenticate the request globally, then authorise the exact activity
        // below using its module context.
        self::validate_context(\context_system::instance());
        require_capability('mod/satisfactionsurvey:viewreports', $context);
        (new rate_limiter())->assert(rate_limiter::ACTION_REPORT, (int) $USER->id);

        $survey = (new survey_repository())->get_by_id((int) $cm->instance);
        return ['charts' => (new statistics_service())->get_chart_payload($survey)];
    }

    /**
     * Return description.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'charts' => new external_multiple_structure(new external_single_structure([
                'canvasid' => new external_value(PARAM_ALPHANUMEXT, 'Canvas element id'),
                'title' => new external_value(PARAM_TEXT, 'Chart title'),
                'charttype' => new external_value(
                    PARAM_ALPHA,
                    'bar|pie|line|radar|area|doughnut'
                ),
                'labels' => new external_value(PARAM_RAW, 'JSON array of labels'),
                'datasets' => new external_value(
                    PARAM_RAW,
                    'JSON array of {label, values} series'
                ),
            ])),
        ]);
    }
}
