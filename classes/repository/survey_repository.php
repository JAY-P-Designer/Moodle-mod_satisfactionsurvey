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

use mod_satisfactionsurvey\entity\survey;
use mod_satisfactionsurvey\entity\value\survey_status;
use moodle_database;

/**
 * DML implementation of the survey repository.
 *
 * All queries use placeholders exclusively (prepared statements). Referential
 * integrity is enforced here transactionally because Moodle does not create
 * physical foreign keys.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class survey_repository implements survey_repository_interface {
    /** @var string Main table. */
    public const TABLE = 'satisfactionsurvey';

    /** @var string Audience group table. */
    public const TABLE_GROUP = 'satisfactionsurvey_group';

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
     * Fetch one survey by id.
     *
     * @param int $id Survey id.
     * @return survey
     */
    public function get_by_id(int $id): survey {
        $record = $this->db->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
        return survey::from_record($record, $this->get_groupids($id));
    }

    /**
     * Fetch every survey of a course, ordered by name.
     *
     * @param int $courseid Course id.
     * @return survey[]
     */
    public function get_by_course(int $courseid): array {
        $records = $this->db->get_records(self::TABLE, ['course' => $courseid], 'name ASC');
        return $this->hydrate_many($records);
    }

    /**
     * Fetch surveys whose stored status disagrees with their date window.
     *
     * Uses the composite statusdates index; four small, index-covered scans.
     *
     * @param int $now Reference time.
     * @return survey[]
     */
    public function get_pending_transitions(int $now): array {
        $sql = "SELECT s.*
                  FROM {" . self::TABLE . "} s
                 WHERE (s.status = :draft    AND s.opendate  > 0 AND s.opendate  <= :now1
                                             AND (s.blockdate = 0 OR s.blockdate > :now2)
                                             AND (s.closedate = 0 OR s.closedate > :now3))
                    OR (s.status IN (:draft2, :open) AND s.blockdate > 0 AND s.blockdate <= :now4
                                             AND (s.closedate = 0 OR s.closedate > :now5))
                    OR (s.status <> :closed  AND s.closedate > 0 AND s.closedate <= :now6)";
        $params = [
            'draft' => survey_status::DRAFT, 'draft2' => survey_status::DRAFT,
            'open' => survey_status::OPEN, 'closed' => survey_status::CLOSED,
            'now1' => $now, 'now2' => $now, 'now3' => $now,
            'now4' => $now, 'now5' => $now, 'now6' => $now,
        ];
        return $this->hydrate_many($this->db->get_records_sql($sql, $params));
    }

    /**
     * Fetch mandatory, available surveys currently in a blocking state.
     *
     * @param bool $keepblockafterclose Site setting.
     * @param int $now Reference time.
     * @return survey[]
     */
    public function get_blocking_surveys(bool $keepblockafterclose, int $now): array {
        $closeclause = $keepblockafterclose ? '' : ' AND (s.closedate = 0 OR s.closedate > :now2)';
        $params = ['now1' => $now];
        if (!$keepblockafterclose) {
            $params['now2'] = $now;
        }
        $sql = "SELECT s.*
                  FROM {" . self::TABLE . "} s
                 WHERE s.mandatory = 1
                   AND s.availability = 1
                   AND s.blockdate > 0 AND s.blockdate <= :now1" . $closeclause;
        return $this->hydrate_many($this->db->get_records_sql($sql, $params));
    }

    /**
     * Insert or update a survey together with its audience groups.
     *
     * @param survey $survey The entity to persist.
     * @return survey
     */
    public function save(survey $survey): survey {
        $transaction = $this->db->start_delegated_transaction();

        $record = $survey->to_record();
        if ($survey->id > 0) {
            $this->db->update_record(self::TABLE, $record);
        } else {
            unset($record->id);
            $survey->id = $this->db->insert_record(self::TABLE, $record);
        }
        $this->save_groupids($survey->id, $survey->groupids);

        $transaction->allow_commit();
        // Dashboard quick edits and bulk actions bypass the normal Activity API.
        // Keep their dates, visibility and cached course activity dates in sync too.
        (new \mod_satisfactionsurvey\service\calendar_service())->sync((int) $survey->id);
        rebuild_course_cache((int) $survey->course, true);
        return $survey;
    }

    /**
     * Materialise a new status value.
     *
     * @param int $surveyid Survey id.
     * @param int $status New status code.
     */
    public function update_status(int $surveyid, int $status): void {
        $this->db->set_field(self::TABLE, 'status', $status, ['id' => $surveyid]);
        $this->db->set_field(self::TABLE, 'timemodified', time(), ['id' => $surveyid]);
    }

    /**
     * Delete a survey and every dependent row, transactionally.
     *
     * Order: answers -> responses -> options -> questions -> groups
     * -> completed -> survey.
     *
     * @param int $surveyid Survey id.
     */
    public function delete(int $surveyid): void {
        (new \mod_satisfactionsurvey\service\calendar_service())->delete($surveyid);
        $transaction = $this->db->start_delegated_transaction();

        $this->db->delete_records_select(
            'satisfactionsurvey_answer',
            'responseid IN (SELECT id FROM {satisfactionsurvey_response} WHERE surveyid = :sid)',
            ['sid' => $surveyid]
        );
        $this->db->delete_records('satisfactionsurvey_response', ['surveyid' => $surveyid]);
        $this->db->delete_records_select(
            'satisfactionsurvey_option',
            'questionid IN (SELECT id FROM {satisfactionsurvey_question} WHERE surveyid = :sid)',
            ['sid' => $surveyid]
        );
        $this->db->delete_records('satisfactionsurvey_question', ['surveyid' => $surveyid]);
        $this->db->delete_records(self::TABLE_GROUP, ['surveyid' => $surveyid]);
        $this->db->delete_records('satisfactionsurvey_completed', ['surveyid' => $surveyid]);
        $this->db->delete_records('satisfactionsurvey_draft', ['surveyid' => $surveyid]);
        $this->db->delete_records(self::TABLE, ['id' => $surveyid]);

        $transaction->allow_commit();
    }

    /**
     * Target group ids of a survey.
     *
     * @param int $surveyid Survey id.
     * @return int[]
     */
    private function get_groupids(int $surveyid): array {
        return array_map('intval', array_keys(
            $this->db->get_records_menu(
                self::TABLE_GROUP,
                ['surveyid' => $surveyid],
                '',
                'groupid, id'
            )
        ));
    }

    /**
     * Replace the audience group set of a survey.
     *
     * @param int $surveyid Survey id.
     * @param int[] $groupids New group ids.
     */
    private function save_groupids(int $surveyid, array $groupids): void {
        $this->db->delete_records(self::TABLE_GROUP, ['surveyid' => $surveyid]);
        foreach (array_unique(array_map('intval', $groupids)) as $groupid) {
            if ($groupid > 0) {
                $this->db->insert_record(
                    self::TABLE_GROUP,
                    (object) ['surveyid' => $surveyid, 'groupid' => $groupid]
                );
            }
        }
    }

    /**
     * Hydrate a set of records including their group ids (single extra query).
     *
     * @param \stdClass[] $records Survey rows keyed by id.
     * @return survey[]
     */
    private function hydrate_many(array $records): array {
        if (!$records) {
            return [];
        }
        [$insql, $params] = $this->db->get_in_or_equal(array_keys($records), SQL_PARAMS_NAMED);
        $grouprows = $this->db->get_records_select(self::TABLE_GROUP, "surveyid $insql", $params);
        $groupmap = [];
        foreach ($grouprows as $row) {
            $groupmap[(int) $row->surveyid][] = (int) $row->groupid;
        }
        $surveys = [];
        foreach ($records as $record) {
            $surveys[(int) $record->id] = survey::from_record(
                $record,
                $groupmap[(int) $record->id] ?? []
            );
        }
        return $surveys;
    }
}
