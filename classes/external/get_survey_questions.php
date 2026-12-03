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

use context_module;
use context_system;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_satisfactionsurvey\repository\question_repository;

/**
 * WS: quick question-list preview for a survey, used by the central
 * dashboard's "View questions" modal so an authorised read-only reviewer
 * never has to leave the dashboard just to see what a survey asks.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_survey_questions extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'surveyid' => new external_value(PARAM_INT, 'Survey id'),
        ]);
    }

    /**
     * Execute.
     *
     * @param int $surveyid Survey id.
     * @return array {count, questions}.
     */
    public static function execute(int $surveyid): array {
        global $DB;

        $params = self::validate_parameters(
            self::execute_parameters(),
            ['surveyid' => $surveyid]
        );
        require_capability('mod/satisfactionsurvey:viewdashboard', context_system::instance());

        $survey = $DB->get_record(
            'satisfactionsurvey',
            ['id' => $params['surveyid']],
            'id,course',
            MUST_EXIST
        );
        $cm = get_coursemodule_from_instance(
            'satisfactionsurvey',
            $survey->id,
            $survey->course,
            false,
            MUST_EXIST
        );
        // Quality reviewers hold a site-level role and are not enrolled in
        // every course, so the site context is validated (as the dashboard
        // does) and the question capability is then checked on the module.
        self::validate_context(context_system::instance());
        $modulecontext = context_module::instance($cm->id);
        require_capability('mod/satisfactionsurvey:viewquestions', $modulecontext);

        $questions = (new question_repository())->get_by_survey($params['surveyid']);
        $rows = [];
        foreach ($questions as $question) {
            $rows[] = [
                'name' => format_string($question->name),
                'qtype' => get_string('qtype_' . $question->qtype, 'mod_satisfactionsurvey'),
                'required' => (bool) $question->required,
            ];
        }
        return ['count' => count($rows), 'questions' => $rows];
    }

    /**
     * Return description.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'count' => new external_value(PARAM_INT, 'Number of questions'),
            'questions' => new external_multiple_structure(new external_single_structure([
                'name' => new external_value(PARAM_TEXT, 'Question text'),
                'qtype' => new external_value(PARAM_TEXT, 'Localised question type label'),
                'required' => new external_value(PARAM_BOOL, 'Whether the question is required'),
            ])),
        ]);
    }
}
