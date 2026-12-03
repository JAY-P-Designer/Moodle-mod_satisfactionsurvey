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
 * Application-level audit trail viewer for the central management panel:
 * who blocked/unblocked/edited/deleted/duplicated which survey, and when.
 * Complements (never replaces) the standard Moodle logstore report.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/locallib.php');

require_login(null, false);
$context = context_system::instance();
require_capability('mod/satisfactionsurvey:viewaudit', $context);

$surveyid = optional_param('surveyid', 0, PARAM_INT);
$page = optional_param('page', 0, PARAM_INT);
$perpage = 30;

$PAGE->set_url('/mod/satisfactionsurvey/audit_log.php', array_filter(['surveyid' => $surveyid]));
$PAGE->set_context($context);
$PAGE->set_title(get_string('audit_title', 'mod_satisfactionsurvey'));
$PAGE->set_heading(get_string('audit_title', 'mod_satisfactionsurvey'));
$PAGE->set_pagelayout('standard');
$PAGE->navbar->add(
    get_string('dashboardtitle', 'mod_satisfactionsurvey'),
    new moodle_url('/mod/satisfactionsurvey/dashboard.php')
);
$PAGE->navbar->add(get_string('audit_title', 'mod_satisfactionsurvey'));

$where = ['1 = 1'];
$params = [];
if ($surveyid) {
    $where[] = 'objecttype = :objecttype';
    $params['objecttype'] = 'survey';
    $where[] = 'objectid = :objectid';
    $params['objectid'] = $surveyid;
}
$total = $DB->count_records_select(
    \mod_satisfactionsurvey\service\audit_service::TABLE,
    implode(' AND ', $where),
    $params
);
$entries = $DB->get_records_select(
    \mod_satisfactionsurvey\service\audit_service::TABLE,
    implode(' AND ', $where),
    $params,
    'timecreated DESC',
    '*',
    $page * $perpage,
    $perpage
);

$actionlabels = [
    'survey_update' => 'audit_action_update',
    'survey_delete' => 'audit_action_delete',
    'survey_force_block' => 'audit_action_forceblock',
    'survey_force_unblock' => 'audit_action_forceunblock',
    'survey_toggle_availability' => 'audit_action_toggleavailability',
    'survey_duplicate' => 'audit_action_duplicate',
    'survey_manual_reminder' => 'audit_action_manualreminder',
    'survey_create_single' => 'audit_action_singlecreate',
    'survey_bulk_create' => 'audit_action_bulkcreate',
    'survey_bulk_shiftdates' => 'audit_action_bulkshiftdates',
    'survey_bulk_openingdate' => 'audit_action_bulkopening',
    'survey_bulk_setdates' => 'audit_action_bulkdates',
    'question_bulk_delete' => 'audit_action_questionbulkdelete',
    'permissions_user_restrictions' => 'audit_action_userpermissions',
    'dashboard_navbar_visibility' => 'audit_action_navbarvisibility',
];

echo $OUTPUT->header();
echo html_writer::start_tag('div', ['class' => 'card shadow-sm']);
echo html_writer::start_tag('div', [
    'class' => 'card-header bg-secondary bg-opacity-10 border-0 d-flex justify-content-between align-items-center',
]);
echo html_writer::tag('h4', html_writer::tag(
    'i',
    '',
    ['class' => 'fa fa-clock-rotate-left me-2', 'aria-hidden' => 'true']
)
    . get_string('audit_title', 'mod_satisfactionsurvey'), ['class' => 'mb-0']);
if ($surveyid) {
    echo html_writer::link(
        new moodle_url('/mod/satisfactionsurvey/audit_log.php'),
        get_string('audit_showall', 'mod_satisfactionsurvey'),
        ['class' => 'btn btn-sm btn-outline-secondary']
    );
}
echo html_writer::end_tag('div');

if (!$entries) {
    echo html_writer::tag(
        'div',
        get_string('audit_none', 'mod_satisfactionsurvey'),
        ['class' => 'card-body text-center text-muted py-5']
    );
} else {
    echo html_writer::start_tag('div', ['class' => 'table-responsive']);
    $table = new html_table();
    $table->head = [
        get_string('audit_when', 'mod_satisfactionsurvey'),
        get_string('audit_who', 'mod_satisfactionsurvey'),
        get_string('audit_action', 'mod_satisfactionsurvey'),
        get_string('audit_target', 'mod_satisfactionsurvey'),
        get_string('audit_details', 'mod_satisfactionsurvey'),
    ];
    foreach ($entries as $entry) {
        $user = core_user::get_user((int) $entry->userid);
        $surveyname = '';
        if ($entry->objectid && $entry->objecttype === 'survey') {
            $name = $DB->get_field('satisfactionsurvey', 'name', ['id' => $entry->objectid]);
            $surveyname = $name ? format_string($name) : '#' . $entry->objectid;
        } else if ($entry->objectid && $entry->objecttype === 'user') {
            $target = core_user::get_user((int) $entry->objectid);
            $surveyname = $target ? s(fullname($target)) : '#' . $entry->objectid;
        } else {
            $surveyname = s($entry->objecttype . ' #' . $entry->objectid);
        }
        $actionlabel = isset($actionlabels[$entry->action])
            ? get_string($actionlabels[$entry->action], 'mod_satisfactionsurvey')
            : s($entry->action);
        $details = $entry->details ? json_decode($entry->details, true) : null;
        $detailstext = '';
        if (is_array($details)) {
            $parts = [];
            foreach ($details as $key => $value) {
                $parts[] = s($key) . '=' . s(is_scalar($value) ? (string) $value : json_encode($value));
            }
            $detailstext = implode(', ', $parts);
        }
        $table->data[] = [
            satisfactionsurvey_userdate((int) $entry->timecreated, '%d-%m-%Y %H:%M'),
            $user ? fullname($user) : '',
            $actionlabel,
            $surveyname,
            html_writer::tag('span', $detailstext, ['class' => 'text-muted small']),
        ];
    }
    echo html_writer::table($table);
    echo html_writer::end_tag('div');

    $baseurl = new moodle_url('/mod/satisfactionsurvey/audit_log.php', array_filter(['surveyid' => $surveyid]));
    echo html_writer::div($OUTPUT->paging_bar($total, $page, $perpage, $baseurl), 'card-body');
}
echo html_writer::end_tag('div');
echo $OUTPUT->footer();
