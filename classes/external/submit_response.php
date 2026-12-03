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
use mod_satisfactionsurvey\repository\question_repository;
use mod_satisfactionsurvey\repository\survey_repository;
use mod_satisfactionsurvey\service\audience_service;
use mod_satisfactionsurvey\service\pending_service;
use mod_satisfactionsurvey\service\submission_service;

/**
 * WS: submit a survey response (external integrations; the web form uses
 * submit.php + Forms API with the same submission_service underneath).
 *
 * Multichoice answers are provided as a JSON array in "value".
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class submit_response extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'answers' => new external_multiple_structure(new external_single_structure([
                'questionid' => new external_value(PARAM_INT, 'Question id'),
                'value' => new external_value(
                    PARAM_RAW,
                    'Raw answer value; JSON array for multichoice'
                ),
            ]), 'Structured answers', VALUE_DEFAULT, []),
            'answersjson' => new external_value(
                PARAM_RAW,
                'JSON encoded structured answers used by the Moodle App',
                VALUE_DEFAULT,
                ''
            ),
        ]);
    }

    /**
     * Execute.
     *
     * @param int $cmid Course module id.
     * @param array $answers Raw answers.
     * @param string $answersjson JSON encoded answers from the Moodle App.
     * @return array {responseid, remaining}.
     */
    public static function execute(int $cmid, array $answers = [], string $answersjson = ''): array {
        global $USER;
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['cmid' => $cmid, 'answers' => $answers, 'answersjson' => $answersjson]
        );
        if ($params['answersjson'] !== '') {
            $decodedanswers = json_decode($params['answersjson'], true);
            if (!is_array($decodedanswers) || !array_is_list($decodedanswers)) {
                throw new \invalid_parameter_exception('Invalid answers JSON payload.');
            }
            $params['answers'] = self::normalise_json_answers($decodedanswers);
        }
        [$course, $cm] = get_course_and_cm_from_cmid(
            $params['cmid'],
            'satisfactionsurvey'
        );
        $survey = (new survey_repository())->get_by_id((int) $cm->instance);
        $context = \context_module::instance($cm->id);
        // A hidden Site home activity is intentionally answerable through
        // this dedicated endpoint. Validate the authenticated system context
        // first; submitglobal, audience and submission_service still enforce
        // every institutional response rule below.
        self::validate_context($survey->is_sitewide()
            ? \context_system::instance()
            : $context);
        if ($survey->is_sitewide()) {
            require_capability(
                'mod/satisfactionsurvey:submitglobal',
                \context_system::instance()
            );
            if (!(new audience_service())->includes($survey, (int) $USER->id)) {
                throw new \moodle_exception('err_notinaudience', 'mod_satisfactionsurvey');
            }
        } else {
            require_capability('mod/satisfactionsurvey:submit', $context);
        }
        $questions = (new question_repository())->get_by_survey($survey->id);

        $raw = [];
        foreach ($params['answers'] as $answer) {
            $questionid = (int) $answer['questionid'];
            if (!isset($questions[$questionid])) {
                continue; // Foreign question ids are ignored.
            }
            $value = $answer['value'];
            $decoded = json_decode($value, true);
            $raw[$questionid] = is_array($decoded) ? $decoded : $value;
        }

        $response = (new submission_service())->submit(
            $survey,
            (int) $USER->id,
            $raw
        );

        \mod_satisfactionsurvey\event\response_submitted::create([
            'objectid' => $survey->id,
            'context' => $context,
        ])->trigger();
        $completion = new \completion_info($course);
        if ($completion->is_enabled($cm) && $survey->completionsubmit) {
            $completion->update_state($cm, COMPLETION_COMPLETE, (int) $USER->id);
        }

        $pending = new pending_service();
        $pending->invalidate((int) $USER->id);
        return [
            'responseid' => $response->id,
            'remaining' => $pending->count_pending((int) $USER->id),
        ];
    }

    /**
     * Validate the compact Moodle App JSON envelope before domain validation.
     *
     * @param array $answers Decoded list.
     * @return array<int, array{questionid: int, value: string}>
     */
    private static function normalise_json_answers(array $answers): array {
        $normalised = [];
        foreach ($answers as $answer) {
            if (
                !is_array($answer) || !array_key_exists('questionid', $answer)
                    || !array_key_exists('value', $answer)
            ) {
                throw new \invalid_parameter_exception('Invalid answer item.');
            }
            $value = $answer['value'];
            if (is_array($value) || is_object($value)) {
                $value = json_encode(
                    $value,
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                );
            } else if ($value === null) {
                $value = '';
            } else if (!is_scalar($value)) {
                throw new \invalid_parameter_exception('Invalid answer value.');
            } else {
                $value = (string) $value;
            }
            $normalised[] = [
                'questionid' => (int) $answer['questionid'],
                'value' => $value,
            ];
        }
        return $normalised;
    }

    /**
     * Return description.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'responseid' => new external_value(PARAM_INT, 'New response id'),
            'remaining' => new external_value(
                PARAM_INT,
                'Pending surveys remaining for the user'
            ),
        ]);
    }
}
