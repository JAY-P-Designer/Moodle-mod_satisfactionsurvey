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
 * Individual restrictions on plugin capabilities, independent of shared roles.
 *
 * @package mod_satisfactionsurvey
 * @copyright 2026 Joaquim Pascoal Mulima Júnior
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/accesslib.php');

use mod_satisfactionsurvey\service\student_simulation_service;
use mod_satisfactionsurvey\service\user_permission_service;

require_login(null, false);
$context = context_system::instance();
require_capability('mod/satisfactionsurvey:managepermissions', $context);
$userid = optional_param('userid', 0, PARAM_INT);
$query = core_text::substr(trim(optional_param('q', '', PARAM_TEXT)), 0, 100);
$url = new moodle_url('/mod/satisfactionsurvey/user_permissions.php', ['userid' => $userid, 'q' => $query]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('permissions_individual', 'mod_satisfactionsurvey'));
$PAGE->set_heading(get_string('permissions_individual', 'mod_satisfactionsurvey'));
$PAGE->navbar->add(
    get_string('permissions_title', 'mod_satisfactionsurvey'),
    new moodle_url('/mod/satisfactionsurvey/permissions.php')
);
$PAGE->requires->js_call_amd('mod_satisfactionsurvey/user_search', 'init');

$service = new user_permission_service();
$capabilities = $service->capabilities();
$target = $userid > 0 ? $DB->get_record(
    'user',
    ['id' => $userid, 'deleted' => 0],
    'id, ' . implode(', ', \core_user\fields::get_name_fields()),
    MUST_EXIST
) : null;
$canrestrict = $target && !is_siteadmin($userid) && !isguestuser($target);
if (data_submitted() && optional_param('saveindividual', 0, PARAM_BOOL)) {
    require_sesskey();
    if (!$canrestrict) {
        throw new moodle_exception('permissions_individual_admin', 'mod_satisfactionsurvey');
    }
    $denied = optional_param_array('denied', [], PARAM_RAW);
    $service->set_denied($userid, $denied);
    redirect($url, get_string('changessaved'));
}
$usersearch = (new student_simulation_service())->search_context($query, true);
$denied = $target ? $service->denied($userid) : [];
$rows = [];
foreach ($capabilities as $capability) {
    $rows[] = [
        'name' => $capability->name,
        'label' => get_capability_string($capability->name),
        'denied' => in_array($capability->name, $denied, true),
        'effective' => $target && has_capability($capability->name, $context, $userid),
    ];
}
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_satisfactionsurvey/user_permissions', [
    'actionurl' => (new moodle_url('/mod/satisfactionsurvey/user_permissions.php'))->out(false),
    'backurl' => (new moodle_url('/mod/satisfactionsurvey/permissions.php'))->out(false),
    'query' => $query, 'usersearch' => $usersearch, 'userid' => $userid,
    'selected' => (bool) $target, 'studentname' => $target ? fullname($target) : '',
    'canrestrict' => $canrestrict, 'sesskey' => sesskey(), 'rows' => $rows,
]);
echo $OUTPUT->footer();
