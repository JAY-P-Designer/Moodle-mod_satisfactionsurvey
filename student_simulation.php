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
 * Read-only simulation of current student notices and access restrictions.
 *
 * @package mod_satisfactionsurvey
 * @copyright 2026 Joaquim Pascoal Mulima Júnior
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_satisfactionsurvey\service\student_simulation_service;

require_login(null, false);
$context = context_system::instance();
require_capability('mod/satisfactionsurvey:viewdashboard', $context);
$query = core_text::substr(trim(optional_param('q', '', PARAM_TEXT)), 0, 100);
$userid = optional_param('userid', 0, PARAM_INT);
$PAGE->set_url('/mod/satisfactionsurvey/student_simulation.php', ['q' => $query, 'userid' => $userid]);
$PAGE->set_context($context);
$PAGE->set_title(get_string('simulation_title', 'mod_satisfactionsurvey'));
$PAGE->set_heading(get_string('simulation_title', 'mod_satisfactionsurvey'));
$PAGE->set_pagelayout('standard');
$PAGE->add_body_class('ss-wide-page');
$PAGE->navbar->add(
    get_string('dashboardtitle', 'mod_satisfactionsurvey'),
    new moodle_url('/mod/satisfactionsurvey/dashboard.php')
);
$PAGE->navbar->add(get_string('simulation_title', 'mod_satisfactionsurvey'));
$PAGE->requires->js_call_amd('mod_satisfactionsurvey/user_search', 'init');

$service = new student_simulation_service();
$data = [
    'dashboardurl' => (new moodle_url('/mod/satisfactionsurvey/dashboard.php'))->out(false),
    'usersearch' => $service->search_context($query),
];
if ($userid > 0) {
    $data += $service->report($userid);
}
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_satisfactionsurvey/student_simulation', $data);
echo $OUTPUT->footer();
