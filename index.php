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
 * List of every Satisfaction Survey instance in a course.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/locallib.php');

$courseid = required_param('id', PARAM_INT);
$course = get_course($courseid);

require_login($course);
$context = context_course::instance($course->id);

$PAGE->set_url('/mod/satisfactionsurvey/index.php', ['id' => $course->id]);
$PAGE->set_title(format_string($course->fullname));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_pagelayout('incourse');

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('modulenameplural', 'mod_satisfactionsurvey'));

$modinfo = get_fast_modinfo($course);
$instances = $modinfo->get_instances_of('satisfactionsurvey');

if (!$instances) {
    notice(
        get_string('nosurveys', 'mod_satisfactionsurvey'),
        new moodle_url('/course/view.php', ['id' => $course->id])
    );
}

$table = new html_table();
$table->attributes['class'] = 'table table-striped generaltable';
$table->head = [
    get_string('name'),
    get_string('status', 'mod_satisfactionsurvey'),
    get_string('closedate', 'mod_satisfactionsurvey'),
];
$repository = new \mod_satisfactionsurvey\repository\survey_repository();
foreach ($instances as $cm) {
    if (!$cm->uservisible) {
        continue;
    }
    $survey = $repository->get_by_id((int) $cm->instance);
    $status = $survey->effective_status();
    $badge = html_writer::span(
        get_string($status->get_string_identifier(), 'mod_satisfactionsurvey'),
        'badge bg-' . $status->get_badge_class()
    );
    $link = html_writer::link($cm->url, format_string($survey->name));
    $close = $survey->closedate
        ? userdate($survey->closedate, get_string('strftimedatetimeshort', 'langconfig'))
        : get_string('never', 'mod_satisfactionsurvey');
    $table->data[] = [$link, $badge, $close];
}

echo html_writer::table($table);
echo $OUTPUT->footer();
