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
 * Action dispatcher for the central management panel.
 *
 * Individual: delete, blocknow, unblocknow, toggleavailability, resendreminder.
 * Bulk:       bulkshift, bulkdelete, bulkactivate, bulkdeactivate,
 *             bulkblock, bulkunblock, bulkresendreminder, bulkexport,
 *             bulkmandatory, bulkoptional.
 * Preview:    previewreminder (single), previewbulkreminder (bulk) - both
 *             return the REAL pending-recipient count via the same
 *             recipient-resolution logic as the actual send
 *             (notification_helper::get_uncompleted_recipients).
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_satisfactionsurvey\service\survey_bulk_service;
use mod_satisfactionsurvey\service\message_settings_service;
use mod_satisfactionsurvey\repository\survey_repository;
use mod_satisfactionsurvey\local\notification_helper;

require_login(null, false);
$context = context_system::instance();
$action = required_param('action', PARAM_ALPHA);
require_capability('mod/satisfactionsurvey:viewdashboard', $context);
require_sesskey();

// Every mutation has its own capability. The endpoint enforces the same
// permission used to render its button, so hiding an action in the interface
// is never the only security control.
$actioncapabilities = [
    'setnavbar' => 'mod/satisfactionsurvey:configure',
    'delete' => 'mod/satisfactionsurvey:deletesurveys',
    'bulkdelete' => 'mod/satisfactionsurvey:deletesurveys',
    'blocknow' => 'mod/satisfactionsurvey:manageblocking',
    'unblocknow' => 'mod/satisfactionsurvey:manageblocking',
    'toggleblocking' => 'mod/satisfactionsurvey:manageblocking',
    'bulkblock' => 'mod/satisfactionsurvey:manageblocking',
    'bulkunblock' => 'mod/satisfactionsurvey:manageblocking',
    'toggleavailability' => 'mod/satisfactionsurvey:manageavailability',
    'setvisibility' => 'mod/satisfactionsurvey:manageavailability',
    'bulkshow' => 'mod/satisfactionsurvey:manageavailability',
    'bulkhide' => 'mod/satisfactionsurvey:manageavailability',
    'bulkactivate' => 'mod/satisfactionsurvey:manageavailability',
    'bulkdeactivate' => 'mod/satisfactionsurvey:manageavailability',
    'bulkmandatory' => 'mod/satisfactionsurvey:quickedit',
    'bulkoptional' => 'mod/satisfactionsurvey:quickedit',
    'resendreminder' => 'mod/satisfactionsurvey:sendreminders',
    'bulkresendreminder' => 'mod/satisfactionsurvey:sendreminders',
    'previewreminder' => 'mod/satisfactionsurvey:sendreminders',
    'previewbulkreminder' => 'mod/satisfactionsurvey:sendreminders',
    'bulkshift' => 'mod/satisfactionsurvey:managedates',
];
if (isset($actioncapabilities[$action])) {
    require_capability($actioncapabilities[$action], $context);
}
$isajax = optional_param('ajax', 0, PARAM_BOOL);
$returnurl = new moodle_url(
    '/mod/satisfactionsurvey/dashboard.php',
    array_filter([
        'categoryid' => optional_param('returncategoryid', 0, PARAM_INT),
        'courseid'   => optional_param('returncourseid', 0, PARAM_INT),
    ])
);

/**
 * Emit result as JSON (AJAX) or redirect with notification.
 *
 * @param string $messagekey Messagekey.
 * @param mixed $messagea Messagea.
 * @param bool $success Success.
 */
function satisfactionsurvey_emit_result(string $messagekey, $messagea, bool $success): void {
    global $isajax, $returnurl;
    $message = get_string($messagekey, 'mod_satisfactionsurvey', $messagea);
    if ($isajax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => $success, 'message' => $message]);
        die;
    }
    redirect($returnurl, $message, null, $success
        ? \core\output\notification::NOTIFY_SUCCESS
        : \core\output\notification::NOTIFY_ERROR);
}

/**
 * Parse a PARAM_SEQUENCE of survey ids into a clean int array.
 *
 * @param string $param Param.
 */
function parse_ids(string $param): array {
    return array_values(array_filter(array_map('intval', explode(',', $param))));
}

$service = new survey_bulk_service();

try {
    switch ($action) {
        case 'setnavbar':
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
                throw new moodle_exception('invalidrequest');
            }
            $enabled = (bool) required_param('enabled', PARAM_BOOL);
            \mod_satisfactionsurvey\service\navbar_visibility_service::set_enabled($enabled);
            satisfactionsurvey_emit_result($enabled ? 'navbar_enablednotice' : 'navbar_disablednotice', null, true);
            break;

        case 'bulkshow':
        case 'bulkhide':
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
                throw new moodle_exception('invalidrequest');
            }
            $ids = parse_ids(required_param('surveyids', PARAM_SEQUENCE));
            $visible = $action === 'bulkshow';
            $result = (new \mod_satisfactionsurvey\service\visibility_service())->set_many($ids, $visible);
            if ($result['failed'] > 0) {
                satisfactionsurvey_emit_result('manage_bulkvisibilitypartial', (object) $result, $result['updated'] > 0);
            } else {
                satisfactionsurvey_emit_result($visible ? 'manage_bulkshown' : 'manage_bulkhidden', $result['updated'], true);
            }
            break;

        case 'setvisibility':
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
                throw new moodle_exception('invalidrequest');
            }
            $surveyid = required_param('surveyid', PARAM_INT);
            $visible = required_param('visible', PARAM_BOOL);
            (new \mod_satisfactionsurvey\service\visibility_service())->set_visibility($surveyid, (bool) $visible);
            satisfactionsurvey_emit_result($visible ? 'manage_shown' : 'manage_hidden', null, true);
            break;

        // Individual actions.
        case 'delete':
            $surveyid = required_param('surveyid', PARAM_INT);
            $service->delete_many([$surveyid]);
            satisfactionsurvey_emit_result('manage_deleted', null, true);
            break;

        case 'blocknow':
            $surveyid = required_param('surveyid', PARAM_INT);
            $service->block_now($surveyid);
            satisfactionsurvey_emit_result('manage_blocked', null, true);
            break;

        case 'unblocknow':
            $surveyid = required_param('surveyid', PARAM_INT);
            $service->unblock_now($surveyid);
            satisfactionsurvey_emit_result('manage_unblocked', null, true);
            break;

        case 'toggleavailability':
            $surveyid = required_param('surveyid', PARAM_INT);
            $newstate = $service->toggle_availability($surveyid);
            satisfactionsurvey_emit_result(
                $newstate ? 'manage_activated' : 'manage_deactivated',
                null,
                true
            );
            break;

        case 'toggleblocking':
            // Single unified toggle - same pattern as toggleavailability
            // above: one action, does whichever of block/unblock is the
            // opposite of the survey's current state.
            $surveyid = required_param('surveyid', PARAM_INT);
            $newstate = $service->toggle_blocking($surveyid);
            satisfactionsurvey_emit_result(
                $newstate ? 'manage_blocked' : 'manage_unblocked',
                null,
                true
            );
            break;

        case 'resendreminder':
            $surveyid      = required_param('surveyid', PARAM_INT);
            $customsubject = optional_param('reminder_subject', null, PARAM_TEXT);
            $custombody    = optional_param('reminder_body', null, PARAM_CLEANHTML);
            $count         = $service->resend_reminder(
                $surveyid,
                $customsubject ?: null,
                $custombody ?: null
            );
            satisfactionsurvey_emit_result('manage_reminderresent', $count, true);
            break;

        // Bulk: date shift.
        case 'bulkshift':
            $ids       = parse_ids(required_param('surveyids', PARAM_SEQUENCE));
            $deltadays = required_param('deltadays', PARAM_INT);
            $count     = $service->shift_dates($ids, $deltadays);
            satisfactionsurvey_emit_result('manage_shifted', $count, true);
            break;

        // Bulk: delete.
        case 'bulkdelete':
            $ids   = parse_ids(required_param('surveyids', PARAM_SEQUENCE));
            $count = $service->delete_many($ids);
            satisfactionsurvey_emit_result('manage_bulkdeleted', $count, true);
            break;

        // Bulk: activate.
        case 'bulkactivate':
            $ids   = parse_ids(required_param('surveyids', PARAM_SEQUENCE));
            $count = $service->set_availability_many($ids, true);
            satisfactionsurvey_emit_result('manage_bulkactivated', $count, true);
            break;

        // Bulk: mandatory / optional.
        case 'bulkmandatory':
        case 'bulkoptional':
            $ids   = parse_ids(required_param('surveyids', PARAM_SEQUENCE));
            $count = $service->set_mandatory_many($ids, $action === 'bulkmandatory');
            satisfactionsurvey_emit_result($action === 'bulkmandatory'
                ? 'manage_bulkmandatoryset' : 'manage_bulkoptionalset', $count, true);
            break;

        // Bulk: deactivate.
        case 'bulkdeactivate':
            $ids   = parse_ids(required_param('surveyids', PARAM_SEQUENCE));
            $count = $service->set_availability_many($ids, false);
            satisfactionsurvey_emit_result('manage_bulkdeactivated', $count, true);
            break;

        // Bulk: block now.
        case 'bulkblock':
            $ids   = parse_ids(required_param('surveyids', PARAM_SEQUENCE));
            $count = 0;
            foreach ($ids as $id) {
                try {
                    $service->block_now($id);
                    $count++;
                } catch (\Throwable $e) {
                    // Skip this survey and continue with the rest of the selection.
                    debugging($e->getMessage(), DEBUG_DEVELOPER);
                }
            }
            satisfactionsurvey_emit_result('manage_bulkblocked', $count, true);
            break;

        // Bulk: unblock now.
        case 'bulkunblock':
            $ids   = parse_ids(required_param('surveyids', PARAM_SEQUENCE));
            $count = 0;
            foreach ($ids as $id) {
                try {
                    $service->unblock_now($id);
                    $count++;
                } catch (\Throwable $e) {
                    // Skip this survey and continue with the rest of the selection.
                    debugging($e->getMessage(), DEBUG_DEVELOPER);
                }
            }
            satisfactionsurvey_emit_result('manage_bulkunblocked', $count, true);
            break;

        // Bulk: resend reminder (with optional custom subject/body).
        case 'bulkresendreminder':
            $ids           = parse_ids(required_param('surveyids', PARAM_SEQUENCE));
            $customsubject = optional_param('reminder_subject', null, PARAM_TEXT);
            $custombody    = optional_param('reminder_body', null, PARAM_CLEANHTML);
            $total         = 0;
            foreach ($ids as $id) {
                try {
                    $total += $service->resend_reminder(
                        $id,
                        $customsubject ?: null,
                        $custombody ?: null
                    );
                } catch (\Throwable $e) {
                    // Skip this survey and continue with the rest of the selection.
                    debugging($e->getMessage(), DEBUG_DEVELOPER);
                }
            }
            satisfactionsurvey_emit_result('manage_bulkreminderresent', $total, true);
            break;

        // Bulk: export (redirect to export_bulk.php, not AJAX).
        case 'bulkexport':
            $ids    = parse_ids(required_param('surveyids', PARAM_SEQUENCE));
            $format = optional_param('format', 'csv', PARAM_ALPHA);
            $exporturl = new moodle_url('/mod/satisfactionsurvey/export_bulk.php', [
                'surveyids' => implode(',', $ids),
                'format'    => $format,
                'sesskey'   => sesskey(),
            ]);
            redirect($exporturl);
            break;

        // Preview: bulk reminder - REAL total pending count.
        case 'previewbulkreminder':
            // Uses the exact same recipient-resolution logic as the real
            // send (notification_helper), so the count shown in the modal
            // always matches what will actually happen when "Enviar" is
            // clicked - never assumes pending == number of surveys selected.
            $ids = parse_ids(required_param('surveyids', PARAM_SEQUENCE));
            try {
                $repo         = new survey_repository();
                $totalpending = 0;
                $surveynames  = [];
                $seenusers    = [];
                foreach ($ids as $sid) {
                    try {
                        $survey = $repo->get_by_id($sid);
                    } catch (\Throwable $e) {
                        continue;
                    }
                    $surveynames[] = format_string($survey->name);
                    $recipients = notification_helper::get_uncompleted_recipients($survey);
                    foreach ($recipients as $uid) {
                        $seenusers[$uid] = true;
                    }
                    $totalpending += count($recipients);
                }
                header('Content-Type: application/json');
                echo json_encode([
                    'success'        => true,
                    'pending'        => $totalpending,
                    'uniquestudents' => count($seenusers),
                    'surveys'        => $surveynames,
                    'surveycount'    => count($ids),
                    'subject'        => message_settings_service::get(
                        'remindersubject',
                        (object) ['survey' => '{survey}', 'course' => '{course}',
                        'deadline' => '{deadline}']
                    ),
                    'body'           => message_settings_service::get(
                        'reminderbody',
                        (object) ['survey' => '{survey}', 'course' => '{course}',
                        'deadline' => '{deadline}']
                    ),
                ]);
                die;
            } catch (\Throwable $e) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
                die;
            }

            // Preview: single-survey reminder - REAL pending count.
        case 'previewreminder':
            $surveyid = required_param('surveyid', PARAM_INT);
            try {
                $repo    = new survey_repository();
                $survey  = $repo->get_by_id($surveyid);
                $course  = get_course($survey->course);
                $payload = (object)[
                    'survey' => format_string($survey->name),
                    'course' => format_string($course->fullname),
                    'deadline' => $survey->blockdate || $survey->closedate
                        ? userdate(
                            $survey->blockdate ?: $survey->closedate,
                            get_string('strftimedatetimeshort', 'langconfig')
                        )
                        : '-',
                ];
                $subject = message_settings_service::get('remindersubject', $payload);
                $body = message_settings_service::get('reminderbody', $payload);
                $pending = count(notification_helper::get_uncompleted_recipients($survey));
                header('Content-Type: application/json');
                echo json_encode([
                    'success'  => true,
                    'subject'  => $subject,
                    'body'     => $body,
                    'pending'  => $pending,
                    'survey'   => format_string($survey->name),
                    'course'   => format_string($course->fullname),
                ]);
                die;
            } catch (\Throwable $e) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
                die;
            }

        default:
            satisfactionsurvey_emit_result('err_invalidaction', null, false);
    }
} catch (\Throwable $exception) {
    satisfactionsurvey_emit_result('err_invalidaction', null, false);
}
