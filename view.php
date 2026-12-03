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
 * View a survey: teachers see a summary, students see the response form.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/locallib.php');

use mod_satisfactionsurvey\form\response_form;
use mod_satisfactionsurvey\output\view_page;
use mod_satisfactionsurvey\repository\completion_repository;
use mod_satisfactionsurvey\repository\question_repository;
use mod_satisfactionsurvey\service\audience_service;

$id = optional_param('id', 0, PARAM_INT);        // Course module id.
$s = optional_param('s', 0, PARAM_INT);          // Survey instance id.
// Manager/teacher preview: renders the exact same response form a
// student would see, bypassing every normal eligibility check (open/
// block/close dates, audience, already answered), and submitting it
// never saves a real answer (see submit.php's own preview handling).
// Gated by the independent preview capability, allowing a read-only role to
// inspect the form without also receiving question-management permission.
$preview = optional_param('preview', 0, PARAM_BOOL);
$returnurl = optional_param('returnurl', '', PARAM_LOCALURL);
$fromblocked = optional_param('fromblocked', 0, PARAM_BOOL);
$fromsiteblocked = optional_param('fromsiteblocked', 0, PARAM_BOOL);

if ($id) {
    [$course, $cm, $survey] = satisfactionsurvey_get_records_from_cmid($id);
} else {
    [$course, $cm, $survey] = satisfactionsurvey_get_records_from_surveyid($s);
}

$context = context_module::instance($cm->id);
$returnpath = $returnurl !== '' ? (string) parse_url($returnurl, PHP_URL_PATH) : '';
$hasdashboardorigin = str_ends_with(
    $returnpath,
    '/mod/satisfactionsurvey/dashboard.php'
);
$audienceservice = new audience_service();
if ($preview) {
    // Dashboard preview is a read-only management operation. Authenticate at
    // system level so an authorised Quality user does not need an artificial
    // course enrolment simply to inspect the form.
    require_login(null, false);
    $PAGE->set_cm($cm, $course);
    require_capability('mod/satisfactionsurvey:preview', $context);
} else if ($survey->is_sitewide()) {
    satisfactionsurvey_require_response_login($course, $cm, $survey);
    // The Site home visibility bypass is only for an eligible respondent's
    // dedicated form. Ineligible users (including teaching staff) still need
    // the normal management capability before any survey metadata is shown.
    if (!$audienceservice->includes($survey, (int) $USER->id)) {
        require_capability('mod/satisfactionsurvey:managequestions', $context);
    }
} else {
    satisfactionsurvey_require_response_login($course, $cm, $survey);
    require_capability('mod/satisfactionsurvey:view', $context);
}
$fromdashboard = $hasdashboardorigin
    && has_capability('mod/satisfactionsurvey:viewdashboard', context_system::instance());
$dashboardreturnurl = $fromdashboard ? $returnurl : '';

// A preview is not a real activity view: it must not create a learner event
// or complete the activity for the staff member inspecting it.
if (!$preview) {
    $event = \mod_satisfactionsurvey\event\course_module_viewed::create([
        'objectid' => $survey->id,
        'context' => $context,
    ]);
    $event->add_record_snapshot('course', $course);
    $event->trigger();
    $completion = new completion_info($course);
    $completion->set_module_viewed($cm);
}

$pageparams = ['id' => $cm->id];
if ($returnurl !== '') {
    $pageparams['returnurl'] = $returnurl;
}
if ($fromblocked) {
    $pageparams['fromblocked'] = 1;
}
if ($fromsiteblocked) {
    $pageparams['fromsiteblocked'] = 1;
}
if ($preview) {
    $pageparams['preview'] = 1;
}
$PAGE->set_url('/mod/satisfactionsurvey/view.php', $pageparams);
$PAGE->set_title(format_string($survey->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_pagelayout('incourse');
$PAGE->add_body_class('ss-wide-page');
$PAGE->add_body_class('ss-response-page');
$clearlocaldraft = !empty($SESSION->satisfactionsurvey_cleardrafts[$cm->id]);
if ($clearlocaldraft) {
    unset($SESSION->satisfactionsurvey_cleardrafts[$cm->id]);
}
$PAGE->requires->js_call_amd('mod_satisfactionsurvey/response_form', 'init', [[
    'cmid' => (int) $cm->id,
    'draftmode' => $preview ? 0 : (int) $survey->draftmode,
    'clearlocaldraft' => $clearlocaldraft,
]]);

$renderer = $PAGE->get_renderer('mod_satisfactionsurvey');
$canmanage = has_capability('mod/satisfactionsurvey:managequestions', $context);
$canpreview = has_capability('mod/satisfactionsurvey:preview', $context);
$cansubmit = $survey->is_sitewide()
    ? has_capability('mod/satisfactionsurvey:submitglobal', context_system::instance())
        && $audienceservice->includes($survey, (int) $USER->id)
    : has_capability('mod/satisfactionsurvey:submit', $context);
$completed = (new completion_repository())->is_completed($survey->id, (int) $USER->id);

$questions = (new question_repository())->get_by_survey($survey->id);
$hasrequired = false;
foreach ($questions as $requiredcheck) {
    if ($requiredcheck->required) {
        $hasrequired = true;
        break;
    }
}
// The response form is displayed for eligible students only - UNLESS
// this is a manager/teacher preview, in which case every normal
// eligibility check (open/block/close dates, audience, already
// answered) is deliberately bypassed: the whole point is to see the
// form exactly as a student WOULD see it, not to be blocked by the very
// conditions being previewed.
$showform = $preview
    ? count($questions) > 0
    : (!$canmanage && $cansubmit && !($completed && $survey->singleresponse)
        && $survey->accepts_responses()
        && $audienceservice->includes($survey, (int) $USER->id)
        && count($questions) > 0);

// Moodle renders the main page title. Render the formatted description inside
// our view instead: themes can place their native activity header in a different
// column from region-main, so equal widths alone cannot align the two areas.
$PAGE->activityheader->set_attrs([
    'hidecompletion' => true,
    'title' => '',
    'description' => '',
]);

echo $OUTPUT->header();

$page = new view_page(
    $survey,
    $cm,
    $canmanage,
    $cansubmit,
    $completed,
    count(\mod_satisfactionsurvey\local\likert_matrix::groups($questions)),
    $hasrequired,
    $canpreview,
    $dashboardreturnurl
);
echo $renderer->render($page);

if ($showform) {
    if ($preview) {
        echo html_writer::div(
            html_writer::tag(
                'span',
                html_writer::tag('i', '', ['class' => 'fa fa-eye', 'aria-hidden' => 'true']),
                ['class' => 'ss-preview-icon']
            )
            . html_writer::div(
                html_writer::div(get_string('previewbanner', 'mod_satisfactionsurvey'), 'ss-preview-title')
                . html_writer::div(get_string('previewbanner_sub', 'mod_satisfactionsurvey'), 'ss-preview-subtitle'),
                'ss-preview-text'
            ),
            'ss-preview-banner'
        );
    }

    $formaction = new moodle_url('/mod/satisfactionsurvey/submit.php');
    $formaction->param('returnurl', $returnurl);
    if ($fromblocked) {
        $formaction->param('fromblocked', 1);
    }
    if ($fromsiteblocked) {
        $formaction->param('fromsiteblocked', 1);
    }
    if ($preview) {
        $formaction->param('preview', 1);
    }
    $form = new response_form(
        $formaction,
        ['cm' => $cm, 'survey' => $survey, 'questions' => $questions]
    );

    // Wrap formslib's own markup in a styled card shell - the question
    // strategies and moodleform class themselves are left completely
    // untouched (reskinning a moodleform's auto-generated markup
    // directly has proven fragile elsewhere in this plugin - see
    // filter_form.php's docblock for why), all the visual polish below
    // comes from CSS in styles.css targeting Moodle's own standard
    // .mform/.fitem/.form-check selectors, scoped under this one wrapper
    // class so it can never leak out and affect any OTHER moodleform on
    // the site.
    echo html_writer::start_div('ss-response-card');
    $form->display();
    echo html_writer::end_div();

    // Real-time closing countdown, mirroring how mod_quiz locks an attempt
    // exactly at its time limit: if this survey has a closedate, the
    // remaining seconds (computed here, server-side, to avoid client clock
    // skew) are handed to a JS countdown that disables the submit button
    // and reloads the page the instant it reaches zero - a student who
    // already has the form open when closedate arrives never gets a
    // confusing "submission rejected" error, they simply see it close.
    if ($survey->closedate > 0) {
        $secondsremaining = $survey->closedate - time();
        if ($secondsremaining > 0) {
            $PAGE->requires->js_call_amd(
                'mod_satisfactionsurvey/closing_timer',
                'init',
                [$secondsremaining]
            );
        }
    }
}

echo $OUTPUT->footer();
