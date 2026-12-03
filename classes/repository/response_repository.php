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

namespace mod_satisfactionsurvey\repository;

use mod_satisfactionsurvey\entity\answer;
use mod_satisfactionsurvey\entity\response;
use moodle_database;

/**
 * DML implementation of the response repository.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class response_repository implements response_repository_interface {
    /** @var string Response table. */
    public const TABLE = 'satisfactionsurvey_response';

    /** @var string Answer table. */
    public const TABLE_ANSWER = 'satisfactionsurvey_answer';

    /** @var moodle_database Database connection. */
    private moodle_database $db;

    /**
     * Constructor.
     *
     * @param moodle_database|null $db Injected connection (defaults to global $DB).
     */
    public function __construct(?moodle_database $db = null) {
        global $DB;
        $this->db = $db ?? $DB;
    }

    /**
     * Persist a response header and all its answers in one transaction.
     *
     * @param response $response Header entity.
     * @param answer[] $answers Answers.
     * @return response
     */
    public function create(response $response, array $answers): response {
        $transaction = $this->db->start_delegated_transaction();

        $record = $response->to_record();
        unset($record->id);
        $response->id = $this->db->insert_record(self::TABLE, $record);

        foreach ($answers as $answer) {
            $answer->responseid = $response->id;
            $answerrecord = $answer->to_record();
            unset($answerrecord->id);
            $answer->id = $this->db->insert_record(self::TABLE_ANSWER, $answerrecord);
        }
        $response->answers = $answers;

        $transaction->allow_commit();
        return $response;
    }

    /**
     * Whether an identified user already responded to a survey.
     *
     * @param int $surveyid Survey id.
     * @param int $userid User id.
     * @return bool
     */
    public function has_user_responded(int $surveyid, int $userid): bool {
        if ($userid <= 0) {
            return false;
        }
        return $this->db->record_exists(
            self::TABLE,
            ['surveyid' => $surveyid, 'userid' => $userid]
        );
    }

    /**
     * Count responses of a survey.
     *
     * @param int $surveyid Survey id.
     * @return int
     */
    public function count_by_survey(int $surveyid): int {
        return $this->db->count_records(self::TABLE, ['surveyid' => $surveyid]);
    }

    /**
     * Fetch all responses of a survey with their answers.
     *
     * @param int $surveyid Survey id.
     * @return response[]
     */
    public function get_by_survey(int $surveyid): array {
        $headers = $this->db->get_records(
            self::TABLE,
            ['surveyid' => $surveyid],
            'timecreated ASC, id ASC'
        );
        return $this->hydrate_answers($headers);
    }

    /**
     * Fetch one page of responses, newest first, with their answers.
     *
     * @param int $surveyid Survey id.
     * @param int $offset Zero-based row offset.
     * @param int $limit Maximum rows to return.
     * @return response[] Keyed by id.
     */
    public function get_by_survey_page(int $surveyid, int $offset, int $limit): array {
        $headers = $this->db->get_records(
            self::TABLE,
            ['surveyid' => $surveyid],
            'timecreated DESC, id DESC',
            '*',
            max(0, $offset),
            max(1, $limit)
        );
        return $this->hydrate_answers($headers);
    }

    /**
     * Attach all answers to an already selected response-header set.
     *
     * @param array $headers Database response records keyed by id.
     * @return response[] Keyed by id.
     */
    private function hydrate_answers(array $headers): array {
        if (!$headers) {
            return [];
        }
        [$insql, $params] = $this->db->get_in_or_equal(array_keys($headers), SQL_PARAMS_NAMED);
        $answerrows = $this->db->get_records_select(
            self::TABLE_ANSWER,
            "responseid $insql",
            $params,
            'responseid ASC, questionid ASC'
        );
        $answermap = [];
        foreach ($answerrows as $row) {
            $answermap[(int) $row->responseid][(int) $row->questionid] = answer::from_record($row);
        }
        $responses = [];
        foreach ($headers as $header) {
            $responses[(int) $header->id] = response::from_record(
                $header,
                $answermap[(int) $header->id] ?? []
            );
        }
        return $responses;
    }

    /**
     * Delete every response (and answers) of a survey, transactionally.
     *
     * @param int $surveyid Survey id.
     */
    public function delete_by_survey(int $surveyid): void {
        $transaction = $this->db->start_delegated_transaction();
        $this->db->delete_records_select(
            self::TABLE_ANSWER,
            'responseid IN (SELECT id FROM {' . self::TABLE . '} WHERE surveyid = :sid)',
            ['sid' => $surveyid]
        );
        $this->db->delete_records(self::TABLE, ['surveyid' => $surveyid]);
        $transaction->allow_commit();
    }
}
