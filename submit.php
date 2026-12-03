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
 * Process a survey submission and run the post-submission flow.
 *
 * Flow (specification): submissions started from the blocked-course page stay
 * within that course, opening its next pending survey directly or returning
 * to the course when complete. Dashboard/My courses flows continue through
 * the general pending list. Blocks are lifted immediately without logout or
 * manual intervention.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/locallib.php');

use mod_satisfactionsurvey\form\response_form;
use mod_satisfactionsurvey\output\submission_notice;
use mod_satisfactionsurvey\entity\survey as survey_entity;
use mod_satisfactionsurvey\repository\question_repository;
use mod_satisfactionsurvey\service\audience_service;
use mod_satisfactionsurvey\service\blocking_service;
use mod_satisfactionsurvey\service\pending_service;
use mod_satisfactionsurvey\service\submission_service;

$cmid = required_param('cmid', PARAM_INT);
$returnurl = optional_param('returnurl', '', PARAM_LOCALURL);
$fromblocked = optional_param('fromblocked', 0, PARAM_BOOL);
$fromsiteblocked = optional_param('fromsiteblocked', 0, PARAM_BOOL);
// Mirrors view.php's own preview flag - the previewed form posts back
// to this exact script, so the same mode must be recognised here.
$preview = optional_param('preview', 0, PARAM_BOOL);

[$course, $cm, $survey] = satisfactionsurvey_get_records_from_cmid($cmid);

$context = context_module::instance($cm->id);
if ($preview) {
    // Match view.php: preview is independently permissioned and must work for
    // authorised system-level Quality users without course enrolment.
    require_login(null, false);
    $PAGE->set_cm($cm, $course);
    require_capability('mod/satisfactionsurvey:preview', $context);
} else {
    satisfactionsurvey_require_response_login($course, $cm, $survey);
    if ($survey->is_sitewide()) {
        require_capability(
            'mod/satisfactionsurvey:submitglobal',
            context_system::instance()
        );
        if (!(new audience_service())->includes($survey, (int) $USER->id)) {
            throw new moodle_exception('err_notinaudience', 'mod_satisfactionsurvey');
        }
    } else {
        require_capability('mod/satisfactionsurvey:submit', $context);
    }
}

$PAGE->set_url('/mod/satisfactionsurvey/submit.php', ['cmid' => $cm->id]);
$PAGE->set_title(format_string($survey->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_pagelayout('incourse');
$PAGE->add_body_class('ss-wide-page');
$PAGE->add_body_class('ss-response-page');
if ($preview) {
    $PAGE->activityheader->set_attrs(['hidecompletion' => true]);
}
$PAGE->requires->js_call_amd('mod_satisfactionsurvey/response_form', 'init', [[
    'cmid' => (int) $cm->id,
    'draftmode' => $preview ? 0 : (int) $survey->draftmode,
]]);

$viewurl = new moodle_url('/mod/satisfactionsurvey/view.php', ['id' => $cm->id]);
if ($preview) {
    $viewurl->param('preview', 1);
    if ($returnurl !== '') {
        $viewurl->param('returnurl', $returnurl);
    }
}
$questions = (new question_repository())->get_by_survey($survey->id);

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

if ($form->is_cancelled()) {
    // A student cancelling an answer leaves the activity completely and
    // returns to Moodle's canonical "My courses" page. This is clearer than
    // redisplaying the same unanswered survey and works with any dashboard
    // or course theme because Moodle owns the destination. A manager leaving
    // preview mode still returns to the survey's normal page, where the
    // management actions remain available.
    if ($fromsiteblocked && !$preview) {
        $canceltarget = new moodle_url('/login/logout.php', ['sesskey' => sesskey()]);
    } else if (
        !$preview && $survey->is_sitewide()
            && preg_match('~/my(?:/index\.php)?/?$~', (string) parse_url($returnurl, PHP_URL_PATH))
    ) {
        $canceltarget = new moodle_url('/my/');
    } else {
        $canceltarget = $preview
            ? ($returnurl !== ''
                ? new moodle_url($returnurl)
                : new moodle_url('/mod/satisfactionsurvey/dashboard.php', ['tab' => 'inqueritos']))
            : new moodle_url('/my/courses.php');
    }
    redirect($canceltarget);
}

if ($data = $form->get_data()) {
    if ($preview) {
        // Deliberately never touches submission_service, never fires the
        // response_submitted event, never updates completion - a manager
        // previewing must be free to click through and submit without
        // creating a single real answer or affecting anyone's
        // completion/blocking state. Validation itself still ran above
        // (get_data() returns null on error), so a manager also sees
        // exactly what a student would if a required question is left
        // blank.
        redirect(
            $viewurl,
            submission_notice::render(
                get_string('feedback_preview_title', 'mod_satisfactionsurvey'),
                get_string('previewsubmitted', 'mod_satisfactionsurvey'),
                true
            ),
            null,
            \core\output\notification::NOTIFY_INFO
        );
    }

    // Sesskey is enforced by the Forms API; collect the raw answers.
    $rawanswers = [];
    foreach ($questions as $question) {
        $element = 'q' . $question->id;
        if (property_exists($data, $element)) {
            $rawanswers[$question->id] = $data->$element;
        }
    }

    $service = new submission_service();
    $response = $service->submit($survey, (int) $USER->id, $rawanswers);
    if ($survey->draftmode === survey_entity::DRAFT_BROWSER) {
        // Tell response_form.js to clear this browser-only draft on the
        // next survey page. We only set this after a successful database
        // commit, so a network or validation failure never loses a draft.
        $SESSION->satisfactionsurvey_cleardrafts[$cm->id] = true;
    }

    // Events API + Completion API.
    \mod_satisfactionsurvey\event\response_submitted::create([
        'objectid' => $survey->id,
        'context' => $context,
    ])->trigger();
    $completion = new completion_info($course);
    if ($completion->is_enabled($cm) && $survey->completionsubmit) {
        $completion->update_state($cm, COMPLETION_COMPLETE);
    }

    // Post-submission flow.
    $pending = new pending_service();
    $pending->invalidate((int) $USER->id);
    $remaining = $pending->count_pending((int) $USER->id);

    if ($fromsiteblocked) {
        // A full-site block can only be released by completing all currently
        // blocking institution-wide surveys. Keep this flow direct: open the
        // next Site home survey without detouring through the mixed pending
        // list. Once none remain, normal Moodle access is restored.
        foreach ($pending->get_site_blocking_surveys((int) $USER->id) as $nextsurvey) {
            $nextcm = get_coursemodule_from_instance(
                'satisfactionsurvey',
                $nextsurvey->id,
                SITEID,
                false,
                MUST_EXIST
            );
            $nexturl = new moodle_url('/mod/satisfactionsurvey/view.php', [
                'id' => $nextcm->id,
                'fromsiteblocked' => 1,
            ]);
            redirect(
                $nexturl,
                submission_notice::render(
                    get_string('feedback_received_title', 'mod_satisfactionsurvey'),
                    get_string(
                        'submitted_remaining_sitewide',
                        'mod_satisfactionsurvey',
                        count($pending->get_site_blocking_surveys((int) $USER->id))
                    )
                ),
                null,
                \core\output\notification::NOTIFY_SUCCESS
            );
        }

        blocking_service::unblock_user((int) $USER->id, $context);
        redirect(
            new moodle_url('/my/'),
            submission_notice::render(
                get_string('feedback_thanks_title', 'mod_satisfactionsurvey'),
                get_string('submitted_site_unblocked', 'mod_satisfactionsurvey')
            ),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }

    if ($fromblocked) {
        // A response started on the blocked-course screen must stay in that
        // course's workflow. Open its next pending survey directly, or return
        // to the course once its own blocking surveys are complete. Pending
        // surveys from unrelated courses remain available from the dashboard
        // and My courses flows instead of hijacking this navigation.
        $nextcourseurl = null;
        foreach ($pending->get_pending_details((int) $USER->id)['rows'] as $pendingrow) {
            if (
                (int) ($pendingrow['courseid'] ?? 0) !== (int) $course->id
                    || empty($pendingrow['respondurl'])
            ) {
                continue;
            }
            $nextcourseurl = new moodle_url($pendingrow['respondurl']);
            $nextcourseurl->params([
                'returnurl' => $returnurl !== ''
                    ? $returnurl
                    : (new moodle_url('/course/view.php', ['id' => $course->id]))->out(false),
                'fromblocked' => 1,
            ]);
            break;
        }

        if ($nextcourseurl !== null) {
            redirect(
                $nextcourseurl,
                submission_notice::render(
                    get_string('feedback_received_title', 'mod_satisfactionsurvey'),
                    get_string(
                        'submitted_remaining',
                        'mod_satisfactionsurvey',
                        $pending->count_pending_for_course((int) $USER->id, (int) $course->id)
                    )
                ),
                null,
                \core\output\notification::NOTIFY_SUCCESS
            );
        }

        blocking_service::unblock_user((int) $USER->id, $context);
        $coursetarget = $returnurl !== ''
            ? new moodle_url($returnurl)
            : new moodle_url('/course/view.php', ['id' => $course->id]);
        redirect(
            $coursetarget,
            submission_notice::render(
                get_string('feedback_thanks_title', 'mod_satisfactionsurvey'),
                get_string('submitted_unblocked', 'mod_satisfactionsurvey')
            ),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }

    if ($remaining > 0) {
        $pendingurl = new moodle_url('/mod/satisfactionsurvey/pending.php');
        if ($returnurl !== '') {
            $pendingurl->param('returnurl', $returnurl);
        }
        redirect(
            $pendingurl,
            submission_notice::render(
                get_string('feedback_received_title', 'mod_satisfactionsurvey'),
                get_string('submitted_remaining', 'mod_satisfactionsurvey', $remaining)
            ),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }

    // Nothing pending: lift the block immediately and return to this survey's
    // origin course instead of sending the user to a generic dashboard.
    blocking_service::unblock_user((int) $USER->id, $context);
    $finaltarget = $survey->is_sitewide()
        ? new moodle_url('/my/')
        : new moodle_url('/course/view.php', ['id' => $course->id]);
    redirect(
        $finaltarget,
        submission_notice::render(
            get_string('feedback_thanks_title', 'mod_satisfactionsurvey'),
            get_string('submitted_unblocked', 'mod_satisfactionsurvey')
        ),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

// Validation failed (or direct GET): re-display the form with errors.
// IMPORTANT: this must mirror view.php's own rendering exactly - the
// same "ss-response-card" wrapper and the same response_form JS module.
// Without them, a student who submits with a required question left
// blank lands on a completely unstyled version of the very same form
// (no cards, no stacked layout, no bold questions, no character
// counters), which looks like the site broke at the worst possible
// moment - right when they are being told to correct something.
echo $OUTPUT->header();
echo $OUTPUT->heading(format_string($survey->name));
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
echo html_writer::start_div('ss-response-card');
$form->display();
echo html_writer::end_div();
echo $OUTPUT->footer();
