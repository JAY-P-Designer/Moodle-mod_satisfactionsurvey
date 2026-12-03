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
 * Web service registrations for mod_satisfactionsurvey.
 *
 * Note: question create/edit and JSON import run through core_form's
 * dynamic_form endpoint (classes/form/question_form.php and import_form.php),
 * so no dedicated save_question function exists here by design.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [

    'mod_satisfactionsurvey_get_pending_surveys' => [
        'classname' => 'mod_satisfactionsurvey\external\get_pending_surveys',
        'description' => 'Pending satisfaction surveys of the current user.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],

    'mod_satisfactionsurvey_dismiss_popup' => [
        'classname' => 'mod_satisfactionsurvey\external\dismiss_popup',
        'description' => 'Register a remind-me-later dismissal of the pending popup.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],

    'mod_satisfactionsurvey_delete_question' => [
        'classname' => 'mod_satisfactionsurvey\external\delete_question',
        'description' => 'Delete a question (builder).',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'mod/satisfactionsurvey:managequestions',
    ],

    'mod_satisfactionsurvey_delete_questions' => [
        'classname' => 'mod_satisfactionsurvey\external\delete_questions',
        'description' => 'Atomically delete selected questions or complete Likert matrices (builder).',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'mod/satisfactionsurvey:managequestions',
    ],

    'mod_satisfactionsurvey_duplicate_question' => [
        'classname' => 'mod_satisfactionsurvey\external\duplicate_question',
        'description' => 'Duplicate a question (builder).',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'mod/satisfactionsurvey:managequestions',
    ],

    'mod_satisfactionsurvey_reorder_questions' => [
        'classname' => 'mod_satisfactionsurvey\external\reorder_questions',
        'description' => 'Persist the drag-and-drop question order (builder).',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'mod/satisfactionsurvey:managequestions',
    ],

    'mod_satisfactionsurvey_get_report_data' => [
        'classname' => 'mod_satisfactionsurvey\external\get_report_data',
        'description' => 'Aggregated Chart.js datasets of a survey.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'mod/satisfactionsurvey:viewreports',
    ],

    'mod_satisfactionsurvey_get_survey_questions' => [
        'classname' => 'mod_satisfactionsurvey\external\get_survey_questions',
        'description' => 'Quick question-list preview for the central management panel.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'mod/satisfactionsurvey:viewdashboard,mod/satisfactionsurvey:viewquestions',
    ],

    'mod_satisfactionsurvey_submit_response' => [
        'classname' => 'mod_satisfactionsurvey\external\submit_response',
        'description' => 'Submit a survey response (external integrations).',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
        // Course and institution-wide surveys use alternative capabilities;
        // execute() enforces the correct one in the activity/system context.
    ],

    'mod_satisfactionsurvey_manage_draft' => [
        'classname' => 'mod_satisfactionsurvey\external\manage_draft',
        'description' => 'Load, save or delete the current user survey draft.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        // Course and institution-wide surveys use alternative capabilities;
        // execute() enforces the correct one in the activity/system context.
    ],

    'mod_satisfactionsurvey_upload_chart_images' => [
        'classname' => 'mod_satisfactionsurvey\external\upload_chart_images',
        'description' => 'Store chart PNG snapshots for the PDF export.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'mod/satisfactionsurvey:export',
    ],
];

$services = [
    'Satisfaction Survey web services' => [
        'functions' => [
            'mod_satisfactionsurvey_get_pending_surveys',
            'mod_satisfactionsurvey_submit_response',
            'mod_satisfactionsurvey_get_report_data',
        ],
        'restrictedusers' => 1,
        'enabled' => 0,
        'shortname' => 'mod_satisfactionsurvey_ws',
        'downloadfiles' => 0,
        'uploadfiles' => 0,
    ],
];
