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
 * Per-survey reports page: indicators, question ranking and Chart.js grid
 * (data delivered by the get_report_data web service).
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/locallib.php');

use mod_satisfactionsurvey\output\reports_page;
use mod_satisfactionsurvey\repository\question_repository;
use mod_satisfactionsurvey\repository\response_repository;
use mod_satisfactionsurvey\service\export_service;
use mod_satisfactionsurvey\service\statistics_service;

$id = required_param('id', PARAM_INT); // Course module id.
$view = optional_param('view', 'summary', PARAM_ALPHA);
$page = max(0, optional_param('page', 0, PARAM_INT));
$returnurl = optional_param('returnurl', '', PARAM_LOCALURL);
$views = ['summary', 'questions', 'responses'];
if (!in_array($view, $views, true)) {
    $view = 'summary';
}

[$course, $cm, $survey] = satisfactionsurvey_get_records_from_cmid($id);

// Report access is governed by the activity capability below. Using a plain
// authenticated login also supports institution-level Quality roles assigned
// at system context without enrolling those staff in every course.
require_login(null, false);
$context = context_module::instance($cm->id);
require_capability('mod/satisfactionsurvey:viewreports', $context);
// Set the activity on the page before format_string() and the activity header
// use it; require_login(null) above deliberately leaves it unset.
$PAGE->set_cm($cm, $course);
$returnpath = $returnurl !== '' ? (string) parse_url($returnurl, PHP_URL_PATH) : '';
$fromdashboard = str_ends_with($returnpath, '/mod/satisfactionsurvey/dashboard.php')
    && has_capability('mod/satisfactionsurvey:viewdashboard', context_system::instance());
$dashboardreturnurl = $fromdashboard ? $returnurl : '';

$pageurlparams = [
    'id' => $cm->id,
    'view' => $view,
    'page' => $page,
];
if ($dashboardreturnurl !== '') {
    $pageurlparams['returnurl'] = $dashboardreturnurl;
}
$PAGE->set_url('/mod/satisfactionsurvey/reports.php', $pageurlparams);
$PAGE->set_title(format_string($survey->name) . ': '
    . get_string('reports', 'mod_satisfactionsurvey'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_pagelayout('incourse');
$PAGE->add_body_class('ss-wide-page');
$PAGE->activityheader->set_attrs(['hidecompletion' => true]);
if ($view === 'summary') {
    $PAGE->requires->js_call_amd('mod_satisfactionsurvey/reports', 'init', [$cm->id]);
} else if ($view === 'responses') {
    $PAGE->requires->js_call_amd('mod_satisfactionsurvey/response_accordion', 'init');
}

$statistics = new statistics_service();
$canexport = has_capability('mod/satisfactionsurvey:export', $context);
$responserepository = new response_repository();
$responsecount = $responserepository->count_by_survey($survey->id);
$indicators = [];
$charts = [];
$ranking = [];
if ($view === 'summary') {
    $indicators = $statistics->get_indicators($survey);
    $charts = $statistics->get_chart_payload($survey);
    $ranking = $statistics->get_question_ranking($survey);
}
$questions = (new question_repository())->get_by_survey($survey->id);
$browserrows = [];
$pagination = '';
$responseoffset = 0;
if ($view === 'responses' && $responsecount > 0) {
    $perpage = 10;
    $page = min($page, max(0, (int) ceil($responsecount / $perpage) - 1));
    $responseoffset = $page * $perpage;
    $responsepageparams = [
        'id' => $cm->id,
        'view' => $view,
        'page' => $page,
    ];
    if ($dashboardreturnurl !== '') {
        $responsepageparams['returnurl'] = $dashboardreturnurl;
    }
    $PAGE->set_url('/mod/satisfactionsurvey/reports.php', $responsepageparams);
    $responses = $responserepository->get_by_survey_page(
        $survey->id,
        $responseoffset,
        $perpage
    );
    $browserrows = (new export_service())->build_table_rows(
        $survey,
        $questions,
        $responses
    );
    $paginationparams = [
        'id' => $cm->id,
        'view' => 'responses',
    ];
    if ($dashboardreturnurl !== '') {
        $paginationparams['returnurl'] = $dashboardreturnurl;
    }
    $paginationurl = new moodle_url('/mod/satisfactionsurvey/reports.php', $paginationparams);
    $pagination = $OUTPUT->paging_bar(
        $responsecount,
        $page,
        $perpage,
        $paginationurl
    );
}

$renderer = $PAGE->get_renderer('mod_satisfactionsurvey');

echo $OUTPUT->header();
echo $renderer->render(new reports_page(
    $survey,
    $cm,
    $indicators,
    $charts,
    $canexport,
    $ranking,
    $responsecount,
    $view,
    $questions,
    $browserrows,
    $responseoffset,
    $pagination,
    $dashboardreturnurl
));
echo $OUTPUT->footer();
