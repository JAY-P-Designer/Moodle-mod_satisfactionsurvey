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

use mod_satisfactionsurvey\entity\answer;
use mod_satisfactionsurvey\entity\response;
use mod_satisfactionsurvey\entity\survey;
use mod_satisfactionsurvey\local\question_type_registry;
use mod_satisfactionsurvey\repository\completion_repository;
use mod_satisfactionsurvey\repository\completion_repository_interface;
use mod_satisfactionsurvey\repository\question_repository;
use mod_satisfactionsurvey\repository\question_repository_interface;
use mod_satisfactionsurvey\repository\response_repository;
use mod_satisfactionsurvey\repository\response_repository_interface;
use mod_satisfactionsurvey\question\teacher as teacher_question;
use moodle_exception;

/**
 * Response submission use case: validate, persist, record participation.
 *
 * Anonymity contract: when survey->anonymous, the response row is stored with
 * userid = 0 and a random anonhash; ONLY the completed table links the user
 * to the fact (not the content) of participation.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class submission_service {
    /** @var question_repository_interface Question repository. */
    private question_repository_interface $questions;

    /** @var response_repository_interface Response repository. */
    private response_repository_interface $responses;

    /** @var completion_repository_interface Completion repository. */
    private completion_repository_interface $completions;

    /** @var rate_limiter Rate limiter. */
    private rate_limiter $ratelimiter;

    /** @var audit_service Audit trail. */
    private audit_service $audit;

    /**
     * Constructor with optional injection for tests.
     *
     * @param question_repository_interface|null $questions Question repository.
     * @param response_repository_interface|null $responses Response repository.
     * @param completion_repository_interface|null $completions Completion repository.
     * @param rate_limiter|null $ratelimiter Rate limiter.
     * @param audit_service|null $audit Audit service.
     */
    public function __construct(
        ?question_repository_interface $questions = null,
        ?response_repository_interface $responses = null,
        ?completion_repository_interface $completions = null,
        ?rate_limiter $ratelimiter = null,
        ?audit_service $audit = null
    ) {
        $this->questions = $questions ?? new question_repository();
        $this->responses = $responses ?? new response_repository();
        $this->completions = $completions ?? new completion_repository();
        $this->ratelimiter = $ratelimiter ?? new rate_limiter();
        $this->audit = $audit ?? new audit_service();
    }

    /**
     * Validate raw answers against every question strategy.
     *
     * @param survey $survey The survey.
     * @param array $rawanswers questionid => raw submitted value.
     * @return array questionid => error message; empty when valid.
     */
    public function validate(survey $survey, array $rawanswers): array {
        $errors = [];
        foreach ($this->questions->get_by_survey($survey->id) as $question) {
            if (!question_type_registry::is_valid($question->qtype)) {
                continue;
            }
            $strategy = question_type_registry::get($question->qtype);
            $value = $rawanswers[$question->id] ?? null;
            foreach ($strategy->validate($value, $question) as $error) {
                $errors[$question->id] = $error;
                break;
            }
        }
        return $errors;
    }

    /**
     * Submit a response.
     *
     * @param survey $survey The survey (with effective status verified here).
     * @param int $userid Real acting user id (anonymisation happens here).
     * @param array $rawanswers questionid => raw value from the form/WS.
     * @return response The persisted response.
     * @throws moodle_exception On any business-rule violation.
     */
    public function submit(survey $survey, int $userid, array $rawanswers): response {
        global $DB;

        // 1. Business guards.
        if (!(new audience_service())->is_visible($survey) || !$survey->accepts_responses()) {
            throw new moodle_exception('err_notopen', 'mod_satisfactionsurvey');
        }
        $inaudience = $survey->is_sitewide()
            ? (new audience_service())->includes($survey, $userid)
            : $survey->get_audience()->includes($userid, $survey->course);
        if (!$inaudience) {
            throw new moodle_exception('err_notinaudience', 'mod_satisfactionsurvey');
        }
        if (
            $survey->singleresponse
                && $this->completions->is_completed($survey->id, $userid)
        ) {
            throw new moodle_exception('err_alreadyresponded', 'mod_satisfactionsurvey');
        }
        $this->ratelimiter->assert(rate_limiter::ACTION_SUBMIT, $userid);

        // 2. Validation via question strategies.
        $errors = $this->validate($survey, $rawanswers);
        if ($errors) {
            throw new moodle_exception(
                'err_invalidanswers',
                'mod_satisfactionsurvey',
                '',
                null,
                json_encode($errors)
            );
        }

        // 3. Build entities (anonymisation point).
        $header = new response();
        $header->surveyid = $survey->id;
        $header->timecreated = time();
        if ($survey->anonymous) {
            $header->userid = 0;
            $header->anonhash = random_string(64);
            $header->ip = null;
        } else {
            $header->userid = $userid;
            $header->ip = get_config('mod_satisfactionsurvey', 'storeip')
                ? getremoteaddr() : null;
        }

        $answers = [];
        foreach ($this->questions->get_by_survey($survey->id) as $question) {
            if (!question_type_registry::is_valid($question->qtype)) {
                continue;
            }
            $value = $rawanswers[$question->id] ?? null;
            $strategy = question_type_registry::get($question->qtype);
            if ($strategy instanceof teacher_question) {
                $value = $strategy->resolve_automatic_value($value, $question);
            }
            if ($strategy->is_empty_value($value)) {
                continue; // Optional question left blank.
            }
            $answer = new answer();
            $answer->questionid = $question->id;
            $answer->value = $strategy->normalise($value, $question);
            $answer->numericvalue = $strategy->numeric_value($value, $question);
            $answers[] = $answer;
        }

        // 4. Persist atomically: response + answers + participation record.
        $transaction = $DB->start_delegated_transaction();
        $header = $this->responses->create($header, $answers);
        $this->completions->mark_completed($survey->id, $userid);
        // A draft is provisional personal data, never a response. Removing
        // it in the same transaction guarantees that a successful final
        // submission cannot later repopulate the form with stale answers.
        $DB->delete_records('satisfactionsurvey_draft', [
            'surveyid' => $survey->id,
            'userid' => $userid,
        ]);
        $transaction->allow_commit();

        // Both Web and App submit here: the next report must include the committed response.
        \cache::make('mod_satisfactionsurvey', 'surveystats')->delete($survey->id);

        // 5. Audit (participation fact only - never anonymous content).
        $this->audit->log(
            'response_submit',
            'survey',
            $survey->id,
            ['anonymous' => $survey->anonymous],
            $userid
        );

        return $header;
    }
}
