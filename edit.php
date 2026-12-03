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
 * Dynamic question builder page.
 *
 * All builder operations (create, edit, duplicate, delete, reorder,
 * import/export) run through web services from the AMD module; this page is
 * the shell that renders the current question list and boots the JS.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/locallib.php');

use mod_satisfactionsurvey\output\question_builder_page;
use mod_satisfactionsurvey\repository\question_repository;

$id = required_param('id', PARAM_INT); // Course module id.
$returnurl = optional_param('returnurl', '', PARAM_LOCALURL);

[$course, $cm, $survey] = satisfactionsurvey_get_records_from_cmid($id);

require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/satisfactionsurvey:managequestions', $context);
$returnpath = $returnurl !== '' ? (string) parse_url($returnurl, PHP_URL_PATH) : '';
$fromdashboard = str_ends_with($returnpath, '/mod/satisfactionsurvey/dashboard.php')
    && has_capability('mod/satisfactionsurvey:viewdashboard', context_system::instance());
$dashboardreturnurl = $fromdashboard ? $returnurl : '';

// JSON or CSV export of the question set (reuse in another survey).
if (optional_param('action', '', PARAM_ALPHA) === 'export') {
    require_sesskey();
    $format = optional_param('format', 'json', PARAM_ALPHA);
    if (!in_array($format, ['json', 'csv'], true)) {
        throw new moodle_exception('err_invalidexportformat', 'mod_satisfactionsurvey');
    }
    $builder = new \mod_satisfactionsurvey\service\question_builder();
    $content = $format === 'csv'
        ? $builder->export_csv($survey->id)
        : $builder->export_json($survey->id);
    $filename = clean_filename($survey->name . '-questions') . '.' . $format;
    header('Content-Type: ' . ($format === 'csv'
        ? 'text/csv; charset=utf-8' : 'application/json; charset=utf-8'));
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($content));
    echo $content;
    die;
}

$editpageparams = ['id' => $cm->id];
if ($dashboardreturnurl !== '') {
    $editpageparams['returnurl'] = $dashboardreturnurl;
}
$PAGE->set_url('/mod/satisfactionsurvey/edit.php', $editpageparams);
$PAGE->set_title(format_string($survey->name) . ': '
    . get_string('questionbuilder', 'mod_satisfactionsurvey'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_pagelayout('incourse');
$PAGE->add_body_class('ss-wide-page');
// The builder has its own header; submission requirements belong to the answering page.
$PAGE->activityheader->disable();
$PAGE->requires->js_call_amd('mod_satisfactionsurvey/question_builder', 'init', [[
    'cmid' => $cm->id,
    'surveyid' => $survey->id,
    'contextid' => $context->id,
]]);

$renderer = $PAGE->get_renderer('mod_satisfactionsurvey');
$questions = (new question_repository())->get_by_survey($survey->id);

echo $OUTPUT->header();
echo $renderer->render(new question_builder_page(
    $survey,
    $cm,
    $questions,
    $dashboardreturnurl
));
echo $OUTPUT->footer();
