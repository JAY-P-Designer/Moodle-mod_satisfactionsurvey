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
 * "Access temporarily blocked" page shown instead of a blocked course.
 *
 * Uses site-level require_login() on purpose: course-level require_login()
 * would re-trigger the interception callback and loop.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_satisfactionsurvey\output\blocked_course_page;
use mod_satisfactionsurvey\service\pending_service;

$courseid = required_param('courseid', PARAM_INT);

require_login(null, false);
$course = get_course($courseid);
$context = context_course::instance($course->id);
// Set before any format_string() call so filters use the course context.
$PAGE->set_context($context);

$pending = new pending_service();
if (!$pending->is_course_blocked((int) $USER->id, $course->id)) {
    // Not (or no longer) blocked: return to the course.
    redirect(new moodle_url('/course/view.php', ['id' => $course->id]));
}
$coursename = format_string($course->fullname);
$pendingcount = $pending->count_pending_for_course((int) $USER->id, $course->id);
$coursereturnurl = new moodle_url('/course/view.php', ['id' => $course->id]);
$respondurl = null;
$surveyname = null;
foreach ($pending->get_pending_details((int) $USER->id)['rows'] as $pendingrow) {
    if (
        (int) ($pendingrow['courseid'] ?? 0) !== (int) $course->id
            || empty($pendingrow['respondurl'])
    ) {
        continue;
    }
    $respondurl = new moodle_url($pendingrow['respondurl']);
    $respondurl->params([
        'returnurl' => $coursereturnurl->out(false),
        'fromblocked' => 1,
    ]);
    $surveyname = (string) ($pendingrow['surveyname'] ?? '');
    break;
}

// Handle an exceptional race (for example, the survey was deleted after the
// block check) without falling back to the general pending-surveys list. That
// list is intentionally reserved for dashboard and My courses navigation.
if ($respondurl === null) {
    $pending->invalidate((int) $USER->id);
    if (!$pending->is_course_blocked((int) $USER->id, (int) $course->id)) {
        redirect($coursereturnurl);
    }
    throw new moodle_exception(
        'nopending',
        'mod_satisfactionsurvey',
        new moodle_url('/my/courses.php')
    );
}
$messagevariables = (object) [
    'course' => $coursename,
    'count' => $pendingcount,
];

$PAGE->set_url('/mod/satisfactionsurvey/blocked.php', ['courseid' => $course->id]);
$PAGE->set_title(\mod_satisfactionsurvey\service\message_settings_service::get(
    'blockedtitle',
    $messagevariables
));
$PAGE->set_heading('');
$PAGE->set_pagelayout('standard');
$PAGE->add_body_class('ss-blocked-page');

$renderer = $PAGE->get_renderer('mod_satisfactionsurvey');

echo $OUTPUT->header();
echo $renderer->render(new blocked_course_page(
    $coursename,
    $pendingcount,
    $respondurl->out(false),
    false,
    null,
    $surveyname
));
echo $OUTPUT->footer();
