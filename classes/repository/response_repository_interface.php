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

/**
 * Contract for response persistence.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface response_repository_interface {
    /**
     * Persist a response header and all its answers in one transaction.
     *
     * @param response $response Header entity.
     * @param answer[] $answers Answers (responseid is set internally).
     * @return response The persisted header with id populated.
     */
    public function create(response $response, array $answers): response;

    /**
     * Whether an identified user already responded to a survey.
     *
     * Always false for anonymous surveys (userid is stored as 0), where
     * the completion repository must be consulted instead.
     *
     * @param int $surveyid Survey id.
     * @param int $userid User id.
     * @return bool
     */
    public function has_user_responded(int $surveyid, int $userid): bool;

    /**
     * Count responses of a survey.
     *
     * @param int $surveyid Survey id.
     * @return int
     */
    public function count_by_survey(int $surveyid): int;

    /**
     * Fetch all responses of a survey with their answers.
     *
     * @param int $surveyid Survey id.
     * @return response[] Keyed by id.
     */
    public function get_by_survey(int $surveyid): array;

    /**
     * Fetch one page of responses, newest first, with their answers.
     *
     * @param int $surveyid Survey id.
     * @param int $offset Zero-based row offset.
     * @param int $limit Maximum rows to return.
     * @return response[] Keyed by id.
     */
    public function get_by_survey_page(int $surveyid, int $offset, int $limit): array;

    /**
     * Delete every response (and answers) of a survey, transactionally.
     *
     * @param int $surveyid Survey id.
     */
    public function delete_by_survey(int $surveyid): void;
}
