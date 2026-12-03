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
 * Cross-course administrative dashboard: KPI cards, survey management table,
 * persistent filters and comparison charts.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_satisfactionsurvey\entity\value\survey_status;
use mod_satisfactionsurvey\form\filter_form;
use mod_satisfactionsurvey\output\dashboard_page;
use mod_satisfactionsurvey\output\filter_bar;
use mod_satisfactionsurvey\service\statistics_service;

require_login(null, false);
$context = context_system::instance();
require_capability('mod/satisfactionsurvey:viewdashboard', $context);

// Explicit filter reset: a plain link, handled unconditionally before
// anything else is built.
if (optional_param('resetfilters', 0, PARAM_BOOL)) {
    require_sesskey();
    unset_user_preference(filter_form::PREFERENCE);
    $resettab = optional_param('tab', 'painel', PARAM_ALPHA);
    if (!in_array($resettab, ['painel', 'inqueritos'], true)) {
        $resettab = 'painel';
    }
    redirect(new moodle_url('/mod/satisfactionsurvey/dashboard.php', ['tab' => $resettab]));
}
$actionpermissions = [
    'cancreate' => has_capability(
        'mod/satisfactionsurvey:createfromdashboard',
        $context
    ),
    'canquickedit' => has_capability(
        'mod/satisfactionsurvey:quickedit',
        $context
    ),
    'canduplicate' => has_capability(
        'mod/satisfactionsurvey:duplicatesurveys',
        $context
    ),
    'cansendreminders' => has_capability(
        'mod/satisfactionsurvey:sendreminders',
        $context
    ),
    'canmanageavailability' => has_capability(
        'mod/satisfactionsurvey:manageavailability',
        $context
    ),
    'canmanageblocking' => has_capability(
        'mod/satisfactionsurvey:manageblocking',
        $context
    ),
    'canmanagedates' => has_capability(
        'mod/satisfactionsurvey:managedates',
        $context
    ),
    'candelete' => has_capability(
        'mod/satisfactionsurvey:deletesurveys',
        $context
    ),
    'canmanagenotifications' => has_capability(
        'mod/satisfactionsurvey:managenotifications',
        $context
    ),
];
$canmanage = in_array(true, $actionpermissions, true);
$canbulkmanage = $actionpermissions['canmanagedates']
    || $actionpermissions['canmanageavailability']
    || $actionpermissions['canmanageblocking']
    || $actionpermissions['cansendreminders']
    || $actionpermissions['canquickedit']
    || $actionpermissions['candelete'];
$issiteadmin = is_siteadmin();
$canviewaudit = has_capability('mod/satisfactionsurvey:viewaudit', $context);

// AJAX partial reload: the filter bar submits here with ajax=1 (see
// amd/src/dashboard.js); when present, only the inner content markup is
// returned (no header/footer/navigation chrome), which the JS swaps into
// the page in place - this is what makes applying filters feel instant
// rather than a full page navigation.
$isajax = optional_param('ajax', 0, PARAM_BOOL);
$requestedtab = optional_param('tab', 'painel', PARAM_ALPHA);
$allowedtabs = ['painel', 'inqueritos'];
if ($canviewaudit) {
    $allowedtabs[] = 'auditoria';
}
$activetab = in_array($requestedtab, $allowedtabs, true) ? $requestedtab : 'painel';
$showpainel = $activetab === 'painel';
$showinqueritos = $activetab === 'inqueritos';

$PAGE->set_url('/mod/satisfactionsurvey/dashboard.php');
$PAGE->set_context($context);
$PAGE->set_title(get_string('dashboardtitle', 'mod_satisfactionsurvey'));
// Let the active Moodle theme own the page heading and layout. The
// dashboard template only renders content and local tabs, so the page no
// longer looks like a second application embedded inside Moodle.
$PAGE->set_heading(get_string('dashboardtitle', 'mod_satisfactionsurvey'));
$PAGE->set_pagelayout('standard');
$PAGE->add_body_class('ss-wide-page');
$PAGE->navbar->add(get_string('dashboardtitle', 'mod_satisfactionsurvey'));

$filterservice = new filter_form();
$filters = $filterservice->get_filters();
$dashboardreturnparams = [
    'tab' => 'inqueritos',
    'applyfilters' => 1,
    'periodid' => (int) ($filters->periodid ?? 0),
    'categoryid' => (int) ($filters->categoryid ?? 0),
    'courseid' => (int) ($filters->courseid ?? 0),
    'surveyid' => (int) ($filters->surveyid ?? 0),
    'courseunit' => (string) ($filters->courseunit ?? ''),
    'teacherid' => (int) ($filters->teacherid ?? 0),
    'year' => (int) ($filters->year ?? 0),
    'status' => (int) ($filters->status ?? -1),
    'datefrom' => !empty($filters->datefrom)
        ? date('Y-m-d', (int) $filters->datefrom) : '',
    'dateto' => !empty($filters->dateto)
        ? date('Y-m-d', (int) $filters->dateto) : '',
];
$dashboardreturnurl = (new moodle_url(
    '/mod/satisfactionsurvey/dashboard.php',
    $dashboardreturnparams
))->out(false);

$statistics = new statistics_service();
$kpis = [];
$charts = [];
$comparisondata = [];
$selectedsurveydata = [];
$analyticscharts = [];
$trendchart = null;
$surveyrows = [];
$attentionitems = [];
$coursebreakdown = [];
$executivesummary = '';
$filterhtml = '';
$overviewexcelurl = '';
$canexportoverview = false;
$overviewexportids = [];
$surveys = ($showpainel || $showinqueritos)
    ? $statistics->get_filtered_surveys($filters)
    : [];
$completedcounts = $surveys ? $statistics->get_completed_counts($surveys) : [];
$keepblock = (bool) get_config('mod_satisfactionsurvey', 'keepblockafterclose');
$renderer = $PAGE->get_renderer('mod_satisfactionsurvey');

// The same filter bar drives both analytical and management views. Keeping
// the active tab in the form means a filter change refreshes the current view
// in place instead of unexpectedly sending the user to Gestão de inquéritos.
if ($showpainel || $showinqueritos) {
    $filterbar = new filter_bar(
        $filterservice->get_options($filters),
        (new moodle_url('/mod/satisfactionsurvey/dashboard.php', ['tab' => $activetab]))->out(false),
        (new moodle_url('/mod/satisfactionsurvey/dashboard.php', [
            'tab' => $activetab,
            'resetfilters' => 1,
            'sesskey' => sesskey(),
        ]))->out(false),
        $activetab
    );
    $filterhtml = $renderer->render($filterbar);
}

if ($showpainel) {
    $kpis = $statistics->get_dashboard_kpis($filters);
    $coursebreakdown = $statistics->get_course_breakdown($filters);
    $analyticscharts = $statistics->get_analytics_charts($filters);
    $comparisondata = $statistics->get_comparison_explorer_payload($filters);
    foreach ($coursebreakdown as &$courserow) {
        $coursefilterparams = [
            'tab' => 'inqueritos',
            'applyfilters' => 1,
            'periodid' => (int) ($filters->periodid ?? 0),
            'categoryid' => (int) ($filters->categoryid ?? 0),
            'courseid' => (int) $courserow['courseid'],
            'surveyid' => 0,
            'courseunit' => '',
            'teacherid' => 0,
            'year' => (int) ($filters->year ?? 0),
            'status' => (int) ($filters->status ?? -1),
            'datefrom' => !empty($filters->datefrom)
                ? date('Y-m-d', (int) $filters->datefrom) : '',
            'dateto' => !empty($filters->dateto)
                ? date('Y-m-d', (int) $filters->dateto) : '',
        ];
        $courserow['surveylisturl'] = (new moodle_url(
            '/mod/satisfactionsurvey/dashboard.php',
            $coursefilterparams
        ))->out(false);
    }
    unset($courserow);

    // When a precise survey is selected, keep the user inside the SIGAQ
    // workflow: show a compact identity/coverage summary and direct access
    // to the complete online analysis, question catalogue and response
    // browser. Excel remains optional rather than the only way to inspect
    // detailed results.
    if (!empty($filters->surveyid) && isset($surveys[(int) $filters->surveyid])) {
        $selectedsurvey = $surveys[(int) $filters->surveyid];
        try {
            [, $selectedcm] = get_course_and_cm_from_instance(
                $selectedsurvey->id,
                'satisfactionsurvey',
                $selectedsurvey->course
            );
            $selectedcontext = context_module::instance($selectedcm->id);
            if (has_capability('mod/satisfactionsurvey:viewreports', $selectedcontext)) {
                $selectedstats = $statistics->get_survey_statistics($selectedsurvey);
                $selectedcourse = get_course($selectedsurvey->course);
                $reportbase = new moodle_url('/mod/satisfactionsurvey/reports.php', [
                    'id' => $selectedcm->id,
                    'returnurl' => $dashboardreturnurl,
                ]);
                $selectedsurveydata = [
                    'name' => format_string($selectedsurvey->name),
                    'coursename' => $selectedsurvey->is_sitewide()
                        ? get_string('sitewide_destination', 'mod_satisfactionsurvey')
                        : format_string($selectedcourse->fullname),
                    'responses' => (int) ($selectedstats['completedcount'] ?? 0),
                    'invited' => (int) ($selectedstats['invited'] ?? 0),
                    'participation' => $selectedstats['participationrate'] !== null
                        ? number_format((float) $selectedstats['participationrate'], 1) . '%'
                        : get_string('notavailable_short', 'mod_satisfactionsurvey'),
                    'questions' => count($selectedstats['questions'] ?? []),
                    'summaryurl' => (new moodle_url(
                        $reportbase,
                        ['view' => 'summary']
                    ))->out(false),
                    'questionsurl' => (new moodle_url(
                        $reportbase,
                        ['view' => 'questions']
                    ))->out(false),
                    'responsesurl' => (new moodle_url(
                        $reportbase,
                        ['view' => 'responses']
                    ))->out(false),
                ];
            }
        } catch (moodle_exception $e) {
            // Ignore orphaned module records; the dashboard still renders.
            debugging($e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    foreach ($analyticscharts as $index => $chartdef) {
        if (($chartdef['canvasid'] ?? '') === 'chart-analytics-timeline') {
            $trendchart = $chartdef;
            unset($analyticscharts[$index]);
            $analyticscharts = array_values($analyticscharts);
            break;
        }
    }

    $totalcompleted = 0;
    $totalinvited = 0;
    $distinctcourses = [];
    $now = time();
    foreach ($surveys as $survey) {
        $completed = $completedcounts[$survey->id] ?? 0;
        $invited = $statistics->count_invited($survey);
        $participation = $invited > 0 ? round(($completed / $invited) * 100, 1) : 0;
        $totalcompleted += $completed;
        $totalinvited += $invited;
        $distinctcourses[$survey->course] = true;
        $effectivestatus = $survey->effective_status()->code();
        $isblockingnow = $survey->is_blocking($keepblock);

        $attentionscore = 0;
        $attentionreason = '';
        $attentionicon = 'fa-triangle-exclamation';
        if ($isblockingnow) {
            $attentionscore = 1000 + (100 - $participation);
            $attentionicon = 'fa-lock';
            $attentionreason = get_string(
                'attention_blocking',
                'mod_satisfactionsurvey',
                (object) ['participation' => $participation]
            );
        } else if (
            $survey->mandatory && $survey->closedate > $now
                && ($survey->closedate - $now) <= 3 * DAYSECS
                && $participation < 100
        ) {
            $daysleft = (int) ceil(($survey->closedate - $now) / DAYSECS);
            $attentionscore = 500 + (100 - $participation);
            $attentionicon = 'fa-hourglass-half';
            $attentionreason = get_string(
                'attention_closingsoon',
                'mod_satisfactionsurvey',
                (object) ['days' => $daysleft, 'participation' => $participation]
            );
        } else if (
            $survey->mandatory && $invited > 0 && $participation < 50
                && $effectivestatus === survey_status::OPEN
        ) {
            $attentionscore = 100 + (50 - $participation);
            $attentionicon = 'fa-chart-line';
            $attentionreason = get_string(
                'attention_lowparticipation',
                'mod_satisfactionsurvey',
                (object) ['participation' => $participation]
            );
        }

        if ($attentionscore > 0) {
            $course = get_course($survey->course);
            $attentionitems[] = [
                'score' => $attentionscore,
                'name' => format_string($survey->name),
                'coursename' => $survey->is_sitewide()
                    ? get_string('sitewide_destination', 'mod_satisfactionsurvey')
                    : format_string($course->shortname),
                'reason' => $attentionreason,
                'reasonicon' => $attentionicon,
                'participation' => $participation,
                'urgent' => $isblockingnow,
                'viewurl' => (new moodle_url(
                    '/mod/satisfactionsurvey/dashboard.php',
                    ['tab' => 'inqueritos']
                ))->out(false),
            ];
        }

        // Dashboard export contains exactly the surveys represented by the
        // current filters, but only when the viewer may export that activity.
        try {
            [, $exportcm] = get_course_and_cm_from_instance(
                $survey->id,
                'satisfactionsurvey',
                $survey->course
            );
            if (
                has_capability(
                    'mod/satisfactionsurvey:export',
                    context_module::instance($exportcm->id)
                )
            ) {
                $overviewexportids[] = $survey->id;
            }
        } catch (moodle_exception $e) {
            // Ignore orphaned module records; the rest of the dashboard stays usable.
            debugging($e->getMessage(), DEBUG_DEVELOPER);
        }
    }
    usort($attentionitems, static fn($a, $b) => $b['score'] <=> $a['score']);
    $attentionitems = array_slice($attentionitems, 0, 3);
    $overallparticipation = $totalinvited > 0
        ? round(($totalcompleted / $totalinvited) * 100, 1) : 0;
    $executivesummary = get_string('executivesummary', 'mod_satisfactionsurvey', (object) [
        'surveycount' => count($surveys),
        'coursecount' => count($distinctcourses),
        'participation' => $overallparticipation,
        'pending' => max(0, $totalinvited - $totalcompleted),
    ]);

    if (!empty($overviewexportids)) {
        $canexportoverview = true;
        $overviewexcelurl = (new moodle_url('/mod/satisfactionsurvey/export_bulk.php', [
            'surveyids' => implode(',', $overviewexportids),
            'format' => 'excel',
            'sesskey' => sesskey(),
        ]))->out(false);
    }
}

if ($showinqueritos) {
    $statuslabels = [
        survey_status::DRAFT => get_string('status_draft', 'mod_satisfactionsurvey'),
        survey_status::OPEN => get_string('status_open', 'mod_satisfactionsurvey'),
        survey_status::BLOCKING => get_string('status_blocking', 'mod_satisfactionsurvey'),
        survey_status::CLOSED => get_string('status_closed', 'mod_satisfactionsurvey'),
    ];
    $statusclasses = [
        survey_status::DRAFT => 'secondary',
        survey_status::OPEN => 'success',
        survey_status::BLOCKING => 'danger',
        survey_status::CLOSED => 'dark',
    ];
    $teacherroles = [];
    foreach (['editingteacher', 'teacher'] as $roleshortname) {
        $role = $DB->get_record('role', ['shortname' => $roleshortname], 'id');
        if ($role) {
            $teacherroles[] = (int) $role->id;
        }
    }
    $teachersbycourse = [];

    foreach ($surveys as $survey) {
        try {
            [, $cm] = get_course_and_cm_from_instance(
                $survey->id,
                'satisfactionsurvey',
                $survey->course
            );
        } catch (moodle_exception $e) {
            continue;
        }
        $course = get_course($survey->course);
        $modulecontext = context_module::instance($cm->id);
        $canmanagevisibility = $actionpermissions['canmanageavailability']
            && has_capability('moodle/course:activityvisibility', $modulecontext);
        $rowcanviewactivity = has_capability('mod/satisfactionsurvey:view', $modulecontext);
        $rowcanpreview = has_capability('mod/satisfactionsurvey:preview', $modulecontext);
        $rowcanviewquestions = has_capability(
            'mod/satisfactionsurvey:viewquestions',
            $modulecontext
        );
        $rowcaneditquestions = has_capability(
            'mod/satisfactionsurvey:managequestions',
            $modulecontext
        );
        $rowcanviewreports = has_capability('mod/satisfactionsurvey:viewreports', $modulecontext);
        $rowcanexport = has_capability('mod/satisfactionsurvey:export', $modulecontext);
        $coursecontext = context_course::instance($survey->course);
        $rowcanadvancedsettings = has_capability(
            'mod/satisfactionsurvey:manage',
            $modulecontext
        )
            && has_capability('moodle/course:manageactivities', $coursecontext);
        if ($rowcaneditquestions || $rowcanadvancedsettings) {
            $canmanage = true;
        }
        $completed = $completedcounts[$survey->id] ?? 0;
        $invited = $statistics->count_invited($survey);
        $participation = $invited > 0 ? round(($completed / $invited) * 100, 1) : 0;

        $courseteachers = [];
        if (!$survey->is_sitewide()) {
            if (array_key_exists($survey->course, $teachersbycourse)) {
                $courseteachers = $teachersbycourse[$survey->course];
            } else {
                try {
                    $coursecontext = context_course::instance($survey->course);
                    foreach ($teacherroles as $teacherroleid) {
                        foreach (
                            get_role_users(
                                $teacherroleid,
                                $coursecontext,
                                false,
                                'u.id, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic, '
                                . 'u.middlename, u.alternatename'
                            ) as $roleuser
                        ) {
                            $courseteachers[$roleuser->id] = fullname($roleuser);
                        }
                    }
                } catch (moodle_exception $e) {
                    $courseteachers = [];
                }
                $teachersbycourse[$survey->course] = $courseteachers;
            }
        }
        $teachername = $courseteachers
            ? implode(' ' . get_string('and', 'mod_satisfactionsurvey') . ' ', $courseteachers)
            : '';
        $effectivestatus = $survey->effective_status()->code();
        $isblockingnow = $survey->is_blocking($keepblock);
        $sesskeyparam = ['sesskey' => sesskey(), 'surveyid' => $survey->id];
        $viewurl = (new moodle_url('/mod/satisfactionsurvey/view.php', [
            'id' => $cm->id,
            'returnurl' => $dashboardreturnurl,
        ]))->out(false);
        $previewurl = (new moodle_url('/mod/satisfactionsurvey/view.php', [
            'id' => $cm->id,
            'preview' => 1,
            'returnurl' => $dashboardreturnurl,
        ]))->out(false);
        $reportsurl = (new moodle_url('/mod/satisfactionsurvey/reports.php', [
            'id' => $cm->id,
            'returnurl' => $dashboardreturnurl,
        ]))->out(false);
        $surveyrows[] = [
            'surveyid' => $survey->id,
            'cmid' => $cm->id,
            'courseid' => $survey->course,
            'name' => format_string($survey->name),
            'coursename' => $survey->is_sitewide()
                ? get_string('sitewide_destination', 'mod_satisfactionsurvey')
                : format_string($course->shortname),
            'courseurl' => $survey->is_sitewide()
                ? (new moodle_url('/', [
                    'sigaqfromdashboard' => 1,
                    'returnurl' => $dashboardreturnurl,
                ]))->out(false)
                : (new moodle_url('/course/view.php', [
                    'id' => $course->id,
                    'sigaqfromdashboard' => 1,
                    'returnurl' => $dashboardreturnurl,
                ]))->out(false),
            'courseunit' => $survey->is_sitewide()
                ? get_string('sitewide_scope_label', 'mod_satisfactionsurvey')
                : ($survey->courseunit ? format_string($survey->courseunit) : ''),
            'teachername' => $teachername,
            'blockscopeall' => $survey->is_sitewide() || (int) $survey->blockscope === 1,
            'blockscopelabel' => $survey->is_sitewide()
                ? get_string('sitewide_badge', 'mod_satisfactionsurvey')
                : get_string('blockscope_all_badge', 'mod_satisfactionsurvey'),
            'statuslabel' => $statuslabels[$effectivestatus] ?? '?',
            'statusclass' => $statusclasses[$effectivestatus] ?? 'secondary',
            'responses' => $completed,
            'invited' => $invited,
            'participation' => $participation,
            'participationclass' => $participation >= 80 ? 'success' : ($participation >= 50 ? 'warning' : 'danger'),
            'isavailable' => (int) $survey->availability === 1,
            'ismandatory' => (int) $survey->mandatory === 1,
            'isvisible' => (bool) $cm->visible,
            'visibilitylabel' => get_string(
                $cm->visible ? 'manage_visible' : 'manage_hiddenlabel',
                'mod_satisfactionsurvey'
            ),
            'visibilityaction' => get_string(
                $cm->visible ? 'manage_hide' : 'manage_show',
                'mod_satisfactionsurvey'
            ),
            'canmanagevisibility' => $canmanagevisibility,
            'visibilityurl' => (new moodle_url(
                '/mod/satisfactionsurvey/manage_actions.php',
                ['action' => 'setvisibility', 'visible' => $cm->visible ? 0 : 1] + $sesskeyparam
            ))->out(false),
            'viewurl' => $viewurl,
            'previewurl' => $previewurl,
            'editurl' => (new moodle_url('/mod/satisfactionsurvey/edit.php', [
                'id' => $cm->id,
                'returnurl' => $dashboardreturnurl,
            ]))->out(false),
            'reportsurl' => $reportsurl,
            'primaryurl' => $rowcanviewreports ? $reportsurl
                : ($rowcanviewactivity ? $viewurl : ($rowcanpreview ? $previewurl : '')),
            'hasprimaryurl' => $rowcanviewreports || $rowcanviewactivity || $rowcanpreview,
            'canviewactivity' => $rowcanviewactivity,
            'canpreview' => $rowcanpreview,
            'canviewquestions' => $rowcanviewquestions,
            'caneditquestions' => $rowcaneditquestions,
            'canviewreports' => $rowcanviewreports,
            'canexport' => $rowcanexport,
            'canselect' => $canbulkmanage || $rowcanexport,
            'canviewaudit' => $canviewaudit,
            'canquickedit' => $actionpermissions['canquickedit'],
            'canadvancedsettings' => $rowcanadvancedsettings,
            'canduplicate' => $actionpermissions['canduplicate'],
            'cansendreminders' => $actionpermissions['cansendreminders'],
            'canmanageavailability' => $actionpermissions['canmanageavailability'],
            'canmanageblocking' => $actionpermissions['canmanageblocking'],
            'candelete' => $actionpermissions['candelete'],
            'hasmanageactions' => $actionpermissions['canquickedit']
                || $rowcanadvancedsettings
                || $actionpermissions['canduplicate']
                || $actionpermissions['cansendreminders'],
            'haslifecycleactions' => $actionpermissions['canmanageavailability']
                || $actionpermissions['canmanageblocking']
                || $actionpermissions['candelete'],
            'hasrowactions' => $rowcanviewactivity
                || $rowcanviewquestions
                || $rowcaneditquestions
                || $rowcanviewreports
                || $rowcanexport
                || $actionpermissions['canquickedit']
                || $rowcanadvancedsettings
                || $actionpermissions['canduplicate']
                || $actionpermissions['cansendreminders']
                || $actionpermissions['canmanageavailability']
                || $actionpermissions['canmanageblocking']
                || $actionpermissions['candelete']
                || $canviewaudit,
            'settingsurl' => (new moodle_url(
                '/course/modedit.php',
                ['update' => $cm->id, 'return' => 1]
            ))->out(false),
            'exportexcelurl' => (new moodle_url(
                '/mod/satisfactionsurvey/export.php',
                ['id' => $cm->id, 'format' => 'excel', 'sesskey' => sesskey()]
            ))->out(false),
            'exportcsvurl' => (new moodle_url(
                '/mod/satisfactionsurvey/export.php',
                ['id' => $cm->id, 'format' => 'csv', 'sesskey' => sesskey()]
            ))->out(false),
            'exportpdfurl' => (new moodle_url(
                '/mod/satisfactionsurvey/export.php',
                ['id' => $cm->id, 'format' => 'pdf', 'sesskey' => sesskey()]
            ))->out(false),
            'canmanage' => $canmanage,
            'isblockingnow' => $isblockingnow,
            'toggleblockingurl' => (new moodle_url(
                '/mod/satisfactionsurvey/manage_actions.php',
                ['action' => 'toggleblocking'] + $sesskeyparam
            ))->out(false),
            'toggleavailabilityurl' => (new moodle_url(
                '/mod/satisfactionsurvey/manage_actions.php',
                ['action' => 'toggleavailability'] + $sesskeyparam
            ))->out(false),
            'resendreminderurl' => (new moodle_url(
                '/mod/satisfactionsurvey/manage_actions.php',
                ['action' => 'resendreminder'] + $sesskeyparam
            ))->out(false),
            'auditurl' => (new moodle_url(
                '/mod/satisfactionsurvey/audit_log.php',
                ['surveyid' => $survey->id]
            ))->out(false),
            'deleteurl' => (new moodle_url(
                '/mod/satisfactionsurvey/manage_actions.php',
                ['action' => 'delete'] + $sesskeyparam
            ))->out(false),
        ];
    }
}

$page = new dashboard_page(
    $kpis,
    $filterhtml,
    $charts,
    $surveyrows,
    $canmanage,
    (new moodle_url('/mod/satisfactionsurvey/bulk_create.php'))->out(false),
    (new moodle_url('/mod/satisfactionsurvey/manage_actions.php'))->out(false),
    $coursebreakdown,
    $analyticscharts,
    (new moodle_url('/mod/satisfactionsurvey/audit_log.php'))->out(false),
    // Note - "Gerir permissões" - points at our OWN plugin-scoped permission
    // editor (permissions.php), not any Moodle core admin page. Both
    // admin/roles/permissions.php (an override editor that can hit
    // "Cannot override permissions of the base role" at CONTEXT_SYSTEM)
    // and report/capability (an optional report subplugin, not
    // guaranteed installed on every site - it 404'd here) proved
    // unreliable destinations. admin/roles/manage.php avoided both
    // problems but exposed every site-wide role/capability, far more than
    // this button should ever need to touch. Our own page only ever
    // reads/writes capabilities belonging to this plugin - it cannot
    // affect anything else on the site no matter what an admin does on it.
    (new moodle_url('/mod/satisfactionsurvey/permissions.php'))->out(false),
    $canviewaudit,
    $attentionitems,
    $executivesummary,
    $trendchart,
    (new moodle_url('/mod/satisfactionsurvey/notification_settings.php'))->out(false),
    (new moodle_url(
        '/mod/satisfactionsurvey/bulk_create.php',
        ['mode' => 'single']
    ))->out(false),
    $issiteadmin,
    $activetab,
    $canexportoverview,
    $overviewexcelurl,
    $comparisondata,
    $selectedsurveydata,
    $actionpermissions
);

if ($isajax) {
    // Partial reload: only the inner content, plus the chart definitions
    // as a JSON footer the caller can parse to (re)create the canvases -
    // no header/footer/navigation chrome, no full-page HTML document.
    //
    // Explicit no-cache headers: this response reflects the LATEST survey
    // state after a management action (block/unblock/activate/etc.) - any
    // caching here (browser, proxy, or CDN) would make an action's effect
    // invisible until an unrelated full page reload happened to bypass it.
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    echo $renderer->render_dashboard_content($page);
    echo '<script type="application/json" data-region="ajax-chart-data">'
        . json_encode(array_merge($analyticscharts, $charts, $trendchart ? [$trendchart] : []), JSON_HEX_TAG) . '</script>';
    die;
}

$PAGE->requires->strings_for_js(
    [
        'a11y_close', 'action_cancel', 'action_send', 'selectedsurveyscount',
        'reminder_modal_title', 'reminder_modal_subject', 'reminder_modal_body',
        'reminder_modal_hint', 'reminder_modal_pending',
    ],
    'mod_satisfactionsurvey'
);
// Chart definitions can be large, so they travel in a JSON script element
// rather than as js_call_amd() arguments (limited to 1024 characters).
$PAGE->requires->js_call_amd('mod_satisfactionsurvey/dashboard', 'init', [[
    'canmanage' => $canmanage,
    'bulkshifturl' => (new moodle_url('/mod/satisfactionsurvey/manage_actions.php'))->out(false),
    'sesskey' => sesskey(),
]]);

echo $OUTPUT->header();
echo html_writer::tag(
    'script',
    json_encode(
        array_merge($analyticscharts, $charts, $trendchart ? [$trendchart] : []),
        JSON_HEX_TAG | JSON_HEX_AMP
    ),
    ['type' => 'application/json', 'data-region' => 'initial-chart-data']
);
echo $renderer->render($page);
echo $OUTPUT->footer();
