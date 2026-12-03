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
 * Capability-protected diagnostics for messaging, schedules and access rules.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/locallib.php');

use mod_satisfactionsurvey\local\notification_helper;
use mod_satisfactionsurvey\service\diagnostics_service;

require_login(null, false);
$context = context_system::instance();
require_capability('mod/satisfactionsurvey:diagnose', $context);
$courseid = max(0, optional_param('courseid', 0, PARAM_INT));
$userid = max(0, optional_param('userid', 0, PARAM_INT));
$filters = array_filter(['courseid' => $courseid, 'userid' => $userid]);
$pageurl = new moodle_url('/mod/satisfactionsurvey/diagnose.php', $filters);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_title(get_string('diagnosetitle', 'mod_satisfactionsurvey'));
$PAGE->set_heading(get_string('diagnosetitle', 'mod_satisfactionsurvey'));
$PAGE->set_pagelayout('standard');
$PAGE->add_body_class('ss-diagnostics-page ss-wide-page');
if (has_capability('mod/satisfactionsurvey:viewdashboard', $context)) {
    $PAGE->navbar->add(
        get_string('dashboardtitle', 'mod_satisfactionsurvey'),
        new moodle_url('/mod/satisfactionsurvey/dashboard.php')
    );
}
$PAGE->navbar->add(get_string('diagnosetitle', 'mod_satisfactionsurvey'));

// Only an explicit, session-protected POST may send a test notification.
// Redirect afterwards so refreshing the results cannot repeat it.
$testpush = optional_param('testpush', 0, PARAM_BOOL);
if ($testpush) {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        throw new moodle_exception('invalidrequest');
    }
    require_sesskey();
    if ($userid <= 0) {
        throw new moodle_exception('invaliduser');
    }
    $DB->get_record('user', ['id' => $userid, 'deleted' => 0], 'id', MUST_EXIST);
    $notificationid = notification_helper::send_with_id(
        'pendingreminder',
        $userid,
        get_string('diagnose_pushtestsubject', 'mod_satisfactionsurvey'),
        get_string('diagnose_pushtestbody', 'mod_satisfactionsurvey')
    );
    $saved = $notificationid !== false && $DB->record_exists('notifications', [
        'id' => (int) $notificationid, 'useridto' => $userid, 'component' => 'mod_satisfactionsurvey',
    ]);
    $key = !$notificationid ? 'diagnose_pushtestfailed'
        : ($saved ? 'diagnose_pushtestsaved' : 'diagnose_pushtestqueued');
    redirect(
        $pageurl,
        get_string($key, 'mod_satisfactionsurvey', (object) ['id' => (int) $notificationid]),
        null,
        $saved ? \core\output\notification::NOTIFY_SUCCESS
        : ($notificationid ? \core\output\notification::NOTIFY_WARNING : \core\output\notification::NOTIFY_ERROR)
    );
}
$data = (new diagnostics_service())->report($courseid, $userid);
$data += [
    'courseid' => $courseid ?: '', 'userid' => $userid ?: '', 'sesskey' => sesskey(),
    'actionurl' => (new moodle_url('/mod/satisfactionsurvey/diagnose.php'))->out(false),
    'dashboardurl' => has_capability('mod/satisfactionsurvey:viewdashboard', $context)
        ? (new moodle_url('/mod/satisfactionsurvey/dashboard.php'))->out(false) : '',
    'notificationsurl' => has_capability('mod/satisfactionsurvey:managenotifications', $context)
        ? (new moodle_url('/mod/satisfactionsurvey/notification_settings.php'))->out(false) : '',
    'mobilesettingsurl' => has_capability('moodle/site:config', $context)
        ? (new moodle_url('/admin/settings.php', ['section' => 'messagesettingairnotifier']))->out(false) : '',
];
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_satisfactionsurvey/diagnostics', $data);
echo $OUTPUT->footer();
