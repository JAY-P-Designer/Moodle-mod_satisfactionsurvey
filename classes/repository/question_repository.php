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

use coding_exception;
use mod_satisfactionsurvey\entity\question;
use mod_satisfactionsurvey\entity\question_option;
use moodle_database;

/**
 * DML implementation of the question repository.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class question_repository implements question_repository_interface {
    /** @var string Question table. */
    public const TABLE = 'satisfactionsurvey_question';

    /** @var string Option table. */
    public const TABLE_OPTION = 'satisfactionsurvey_option';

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
     * Fetch one question with its options.
     *
     * @param int $id Question id.
     * @return question
     */
    public function get_by_id(int $id): question {
        $record = $this->db->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
        return question::from_record($record, $this->get_options($id));
    }

    /**
     * Fetch every question of a survey with options, ordered.
     *
     * @param int $surveyid Survey id.
     * @return question[]
     */
    public function get_by_survey(int $surveyid): array {
        $records = $this->db->get_records(
            self::TABLE,
            ['surveyid' => $surveyid],
            'sortorder ASC, id ASC'
        );
        if (!$records) {
            return [];
        }
        [$insql, $params] = $this->db->get_in_or_equal(array_keys($records), SQL_PARAMS_NAMED);
        $optionrows = $this->db->get_records_select(
            self::TABLE_OPTION,
            "questionid $insql",
            $params,
            'questionid ASC, sortorder ASC, id ASC'
        );
        $optionmap = [];
        foreach ($optionrows as $row) {
            $optionmap[(int) $row->questionid][] = question_option::from_record($row);
        }
        $questions = [];
        foreach ($records as $record) {
            $questions[(int) $record->id] = question::from_record(
                $record,
                $optionmap[(int) $record->id] ?? []
            );
        }
        return $questions;
    }

    /**
     * Insert or update a question together with its options.
     *
     * @param question $question The entity to persist.
     * @return question
     */
    public function save(question $question): question {
        $transaction = $this->db->start_delegated_transaction();

        $now = time();
        $question->timemodified = $now;
        $record = $question->to_record();
        if ($question->id > 0) {
            $this->db->update_record(self::TABLE, $record);
        } else {
            unset($record->id);
            $record->timecreated = $now;
            $question->timecreated = $now;
            $question->id = $this->db->insert_record(self::TABLE, $record);
        }

        // Replace-all option strategy keeps ordering simple and atomic.
        $this->db->delete_records(self::TABLE_OPTION, ['questionid' => $question->id]);
        foreach (array_values($question->options) as $index => $option) {
            $option->questionid = $question->id;
            $option->sortorder = $index;
            $optionrecord = $option->to_record();
            unset($optionrecord->id);
            $option->id = $this->db->insert_record(self::TABLE_OPTION, $optionrecord);
        }

        $transaction->allow_commit();
        return $question;
    }

    /**
     * Persist a new ordering for the questions of a survey.
     *
     * @param int $surveyid Survey id (ownership guard).
     * @param int[] $orderedids Question ids in the new order.
     * @throws coding_exception If any id does not belong to the survey.
     */
    public function reorder(int $surveyid, array $orderedids): void {
        $owned = $this->db->get_fieldset_select(
            self::TABLE,
            'id',
            'surveyid = :sid',
            ['sid' => $surveyid]
        );
        $owned = array_map('intval', $owned);
        $orderedids = array_map('intval', $orderedids);
        if (
            array_diff($orderedids, $owned) || count($orderedids) !== count($owned)
                || count(array_unique($orderedids)) !== count($orderedids)
        ) {
            throw new coding_exception('Reorder set does not match the survey question set.');
        }
        $transaction = $this->db->start_delegated_transaction();
        foreach (array_values($orderedids) as $index => $questionid) {
            $this->db->set_field(self::TABLE, 'sortorder', $index, ['id' => $questionid]);
        }
        $transaction->allow_commit();
    }

    /**
     * Next free sortorder value for a survey.
     *
     * @param int $surveyid Survey id.
     * @return int
     */
    public function next_sortorder(int $surveyid): int {
        $max = $this->db->get_field_sql(
            'SELECT MAX(sortorder) FROM {' . self::TABLE . '} WHERE surveyid = :sid',
            ['sid' => $surveyid]
        );
        return $max === null ? 0 : ((int) $max) + 1;
    }

    /**
     * Delete a question, its options and its answers, transactionally.
     * The question key is also removed from provisional server drafts so
     * stale personal data cannot outlive the definition it belongs to.
     *
     * @param int $questionid Question id.
     */
    public function delete(int $questionid): void {
        $transaction = $this->db->start_delegated_transaction();
        $question = $this->db->get_record(
            self::TABLE,
            ['id' => $questionid],
            'id, surveyid',
            MUST_EXIST
        );
        $draftkey = 'q' . $questionid;
        $drafts = $this->db->get_records('satisfactionsurvey_draft', [
            'surveyid' => $question->surveyid,
        ], '', 'id, data');
        foreach ($drafts as $draft) {
            $payload = json_decode((string) $draft->data, true);
            if (!is_array($payload) || !array_key_exists($draftkey, $payload)) {
                continue;
            }
            unset($payload[$draftkey]);
            $this->db->update_record('satisfactionsurvey_draft', (object) [
                'id' => $draft->id,
                'data' => json_encode(
                    $payload,
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                ),
                'timemodified' => time(),
            ]);
        }
        $this->db->delete_records('satisfactionsurvey_answer', ['questionid' => $questionid]);
        $this->db->delete_records(self::TABLE_OPTION, ['questionid' => $questionid]);
        $this->db->delete_records(self::TABLE, ['id' => $questionid]);
        $transaction->allow_commit();
    }

    /**
     * Ordered options of one question.
     *
     * @param int $questionid Question id.
     * @return question_option[]
     */
    private function get_options(int $questionid): array {
        $rows = $this->db->get_records(
            self::TABLE_OPTION,
            ['questionid' => $questionid],
            'sortorder ASC, id ASC'
        );
        return array_values(array_map(
            static fn($row) => question_option::from_record($row),
            $rows
        ));
    }
}
