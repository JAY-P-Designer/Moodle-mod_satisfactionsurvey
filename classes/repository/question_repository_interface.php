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

use mod_satisfactionsurvey\entity\question;

/**
 * Contract for question persistence.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface question_repository_interface {
    /**
     * Fetch one question with its options.
     *
     * @param int $id Question id.
     * @return question
     * @throws \dml_missing_record_exception If not found.
     */
    public function get_by_id(int $id): question;

    /**
     * Fetch every question of a survey with options, ordered by sortorder.
     *
     * @param int $surveyid Survey id.
     * @return question[] Keyed by id, ordered.
     */
    public function get_by_survey(int $surveyid): array;

    /**
     * Insert or update a question together with its options.
     *
     * @param question $question The entity to persist.
     * @return question The persisted entity with ids populated.
     */
    public function save(question $question): question;

    /**
     * Persist a new ordering for the questions of a survey.
     *
     * @param int $surveyid Survey id (ownership guard).
     * @param int[] $orderedids Question ids in the new order.
     */
    public function reorder(int $surveyid, array $orderedids): void;

    /**
     * Next free sortorder value for a survey.
     *
     * @param int $surveyid Survey id.
     * @return int
     */
    public function next_sortorder(int $surveyid): int;

    /**
     * Delete a question, its options and its answers, transactionally.
     *
     * @param int $questionid Question id.
     */
    public function delete(int $questionid): void;
}
