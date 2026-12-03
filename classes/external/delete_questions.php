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

namespace mod_satisfactionsurvey\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_satisfactionsurvey\service\question_builder;

/**
 * WS: atomically delete several question-builder items.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class delete_questions extends external_api {
    /**
     * Describe parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'questionids' => new external_multiple_structure(
                new external_value(PARAM_INT, 'Question or matrix head id'),
                'Selected visible builder item ids'
            ),
        ]);
    }

    /**
     * Delete selected items.
     *
     * @param int $cmid Course module id.
     * @param int[] $questionids Question or matrix head ids.
     * @return array Status and number of database rows removed.
     */
    public static function execute(int $cmid, array $questionids): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'questionids' => $questionids,
        ]);
        [, $cm] = get_course_and_cm_from_cmid($params['cmid'], 'satisfactionsurvey');
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/satisfactionsurvey:managequestions', $context);

        $deleted = (new question_builder())->delete_many(
            (int) $cm->instance,
            $params['questionids']
        );
        \cache_helper::purge_by_event('mod_satisfactionsurvey/surveyschanged');
        return ['status' => true, 'deleted' => $deleted];
    }

    /**
     * Describe return values.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'status' => new external_value(PARAM_BOOL, 'Always true'),
            'deleted' => new external_value(PARAM_INT, 'Database question rows removed'),
        ]);
    }
}
