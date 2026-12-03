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

/**
 * Contract for participation-record persistence.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface completion_repository_interface {
    /**
     * Record that a user completed a survey (idempotent).
     *
     * @param int $surveyid Survey id.
     * @param int $userid User id.
     */
    public function mark_completed(int $surveyid, int $userid): void;

    /**
     * Whether a user completed a survey.
     *
     * @param int $surveyid Survey id.
     * @param int $userid User id.
     * @return bool
     */
    public function is_completed(int $surveyid, int $userid): bool;

    /**
     * Survey ids completed by a user, out of a candidate set.
     *
     * @param int $userid User id.
     * @param int[] $surveyids Candidate survey ids (empty = all).
     * @return int[] Completed survey ids.
     */
    public function get_completed_surveyids(int $userid, array $surveyids = []): array;

    /**
     * Count completions of a survey.
     *
     * @param int $surveyid Survey id.
     * @return int
     */
    public function count_by_survey(int $surveyid): int;

    /**
     * Delete completion rows of a survey.
     *
     * @param int $surveyid Survey id.
     */
    public function delete_by_survey(int $surveyid): void;

    /**
     * Delete completion rows of a user (privacy / unenrolment).
     *
     * @param int $userid User id.
     * @param int[] $surveyids Restrict to these surveys (empty = all).
     */
    public function delete_by_user(int $userid, array $surveyids = []): void;
}
