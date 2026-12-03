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

/**
 * Contract for survey persistence.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface survey_repository_interface {
    /**
     * Fetch one survey by id.
     *
     * @param int $id Survey id.
     * @return survey
     * @throws \dml_missing_record_exception If not found.
     */
    public function get_by_id(int $id): survey;

    /**
     * Fetch every survey of a course, ordered by name.
     *
     * @param int $courseid Course id.
     * @return survey[] Keyed by id.
     */
    public function get_by_course(int $courseid): array;

    /**
     * Fetch surveys whose stored status disagrees with their date window.
     *
     * @param int $now Reference time.
     * @return survey[] Keyed by id.
     */
    public function get_pending_transitions(int $now): array;

    /**
     * Fetch mandatory, available surveys currently in a blocking state.
     *
     * @param bool $keepblockafterclose Site setting.
     * @param int $now Reference time.
     * @return survey[] Keyed by id.
     */
    public function get_blocking_surveys(bool $keepblockafterclose, int $now): array;

    /**
     * Insert or update a survey together with its audience groups.
     *
     * @param survey $survey The entity to persist.
     * @return survey The persisted entity with id populated.
     */
    public function save(survey $survey): survey;

    /**
     * Materialise a new status value.
     *
     * @param int $surveyid Survey id.
     * @param int $status New status code.
     */
    public function update_status(int $surveyid, int $status): void;

    /**
     * Delete a survey and every dependent row, transactionally.
     *
     * @param int $surveyid Survey id.
     */
    public function delete(int $surveyid): void;
}
