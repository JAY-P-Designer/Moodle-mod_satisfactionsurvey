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
use core_external\external_single_structure;
use core_external\external_value;
use mod_satisfactionsurvey\repository\survey_repository;
use mod_satisfactionsurvey\service\audience_service;
use mod_satisfactionsurvey\service\draft_service;

/**
 * AJAX endpoint for loading, saving and deleting server drafts.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class manage_draft extends external_api {
    /**
     * Execute parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'action' => new external_value(PARAM_ALPHA, 'load, save or delete'),
            'data' => new external_value(PARAM_RAW, 'Draft JSON', VALUE_DEFAULT, '{}'),
        ]);
    }

    /**
     * Execute.
     *
     * @param int $cmid Cmid.
     * @param string $action Action.
     * @param string $data Data.
     * @return array{data: string, timemodified: int}
     */
    public static function execute(int $cmid, string $action, string $data = '{}'): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'action' => $action,
            'data' => $data,
        ]);
        [, $cm] = get_course_and_cm_from_cmid($params['cmid'], 'satisfactionsurvey');
        $survey = (new survey_repository())->get_by_id((int) $cm->instance);
        $context = \context_module::instance($cm->id);
        // Module-context validation calls Moodle's normal hidden-activity
        // guard. For a Site home survey validate the authenticated system
        // context instead, then enforce the dedicated global capability and
        // audience below. This grants no access to the hidden activity page
        // or to any other Site home content.
        self::validate_context($survey->is_sitewide()
            ? \context_system::instance()
            : $context);
        if ($survey->is_sitewide()) {
            require_capability(
                'mod/satisfactionsurvey:submitglobal',
                \context_system::instance()
            );
            if (!(new audience_service())->includes($survey, (int) $USER->id)) {
                throw new \moodle_exception('err_notinaudience', 'mod_satisfactionsurvey');
            }
        } else {
            require_capability('mod/satisfactionsurvey:submit', $context);
        }
        $service = new draft_service();
        switch ($params['action']) {
            case 'load':
                return $service->get($survey, (int) $USER->id);
            case 'save':
                return $service->save($survey, (int) $USER->id, $params['data']);
            case 'delete':
                $service->delete($survey, (int) $USER->id);
                return ['data' => '{}', 'timemodified' => 0];
            default:
                throw new \invalid_parameter_exception('Unknown draft action');
        }
    }

    /**
     * Execute returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'data' => new external_value(PARAM_RAW, 'Draft JSON'),
            'timemodified' => new external_value(PARAM_INT, 'Last saved timestamp'),
        ]);
    }
}
