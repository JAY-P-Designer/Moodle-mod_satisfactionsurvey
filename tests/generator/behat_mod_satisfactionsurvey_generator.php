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

/**
 * Behat data generator for mod_satisfactionsurvey.
 *
 * @package    mod_satisfactionsurvey
 * @category   test
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_satisfactionsurvey_generator extends behat_generator_base {
    /**
     * Entities that can be created with "the following ... exist".
     *
     * @return array
     */
    protected function get_creatable_entities(): array {
        return [
            'questions' => [
                'singular' => 'question',
                'datagenerator' => 'behat_question',
                'required' => ['survey', 'name'],
                'switchids' => ['survey' => 'surveyid'],
            ],
        ];
    }

    /**
     * Resolve a survey activity name to its instance id.
     *
     * @param string $name Survey activity name.
     * @return int Survey instance id.
     */
    protected function get_survey_id(string $name): int {
        global $DB;
        return (int) $DB->get_field('satisfactionsurvey', 'id', ['name' => $name], MUST_EXIST);
    }
}
