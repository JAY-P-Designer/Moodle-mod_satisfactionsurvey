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

use moodle_database;

/**
 * DML implementation of the participation-record repository.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class completion_repository implements completion_repository_interface {
    /** @var string Completed table. */
    public const TABLE = 'satisfactionsurvey_completed';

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
     * Record that a user completed a survey (idempotent under the unique index).
     *
     * @param int $surveyid Survey id.
     * @param int $userid User id.
     */
    public function mark_completed(int $surveyid, int $userid): void {
        if ($this->is_completed($surveyid, $userid)) {
            return;
        }
        $this->db->insert_record(self::TABLE, (object) [
            'surveyid' => $surveyid,
            'userid' => $userid,
            'timecompleted' => time(),
        ]);
    }

    /**
     * Whether a user completed a survey.
     *
     * @param int $surveyid Survey id.
     * @param int $userid User id.
     * @return bool
     */
    public function is_completed(int $surveyid, int $userid): bool {
        return $this->db->record_exists(
            self::TABLE,
            ['surveyid' => $surveyid, 'userid' => $userid]
        );
    }

    /**
     * Survey ids completed by a user, out of a candidate set.
     *
     * @param int $userid User id.
     * @param int[] $surveyids Candidate survey ids (empty = all).
     * @return int[]
     */
    public function get_completed_surveyids(int $userid, array $surveyids = []): array {
        $params = ['userid' => $userid];
        $where = 'userid = :userid';
        if ($surveyids) {
            [$insql, $inparams] = $this->db->get_in_or_equal($surveyids, SQL_PARAMS_NAMED);
            $where .= " AND surveyid $insql";
            $params += $inparams;
        }
        return array_map(
            'intval',
            $this->db->get_fieldset_select(self::TABLE, 'surveyid', $where, $params)
        );
    }

    /**
     * Count completions of a survey.
     *
     * @param int $surveyid Survey id.
     * @return int
     */
    public function count_by_survey(int $surveyid): int {
        return $this->db->count_records(self::TABLE, ['surveyid' => $surveyid]);
    }

    /**
     * Delete completion rows of a survey.
     *
     * @param int $surveyid Survey id.
     */
    public function delete_by_survey(int $surveyid): void {
        $this->db->delete_records(self::TABLE, ['surveyid' => $surveyid]);
    }

    /**
     * Delete completion rows of a user (privacy / unenrolment).
     *
     * @param int $userid User id.
     * @param int[] $surveyids Restrict to these surveys (empty = all).
     */
    public function delete_by_user(int $userid, array $surveyids = []): void {
        if (!$surveyids) {
            $this->db->delete_records(self::TABLE, ['userid' => $userid]);
            return;
        }
        [$insql, $params] = $this->db->get_in_or_equal($surveyids, SQL_PARAMS_NAMED);
        $params['userid'] = $userid;
        $this->db->delete_records_select(
            self::TABLE,
            "userid = :userid AND surveyid $insql",
            $params
        );
    }
}
