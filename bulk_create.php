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
 * Central creation page: create one survey in a course or on Site home, or
 * apply one survey template to many destinations at once.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_satisfactionsurvey\form\bulk_create_form;
use mod_satisfactionsurvey\service\survey_bulk_service;

require_login(null, false);
$context = context_system::instance();
require_capability('mod/satisfactionsurvey:createfromdashboard', $context);

$requestedmode = optional_param('mode', '', PARAM_ALPHA);
$submittedmode = optional_param('creationmode', '', PARAM_ALPHA);
$singlemode = $requestedmode === 'single' || $submittedmode === 'single';
$pagetitlekey = $singlemode ? 'single_createtitle' : 'bulk_createtitle';
$pageparams = $singlemode ? ['mode' => 'single'] : [];

$PAGE->set_url('/mod/satisfactionsurvey/bulk_create.php', $pageparams);
$PAGE->set_context($context);
$PAGE->set_title(get_string($pagetitlekey, 'mod_satisfactionsurvey'));
$PAGE->set_heading(get_string($pagetitlekey, 'mod_satisfactionsurvey'));
$PAGE->set_pagelayout('admin');
$PAGE->navbar->add(
    get_string('dashboardtitle', 'mod_satisfactionsurvey'),
    new moodle_url('/mod/satisfactionsurvey/dashboard.php')
);
$PAGE->navbar->add(get_string($pagetitlekey, 'mod_satisfactionsurvey'));

$form = new bulk_create_form(null, ['singlemode' => $singlemode]);
$PAGE->requires->strings_for_js([
    'qtype_shorttext', 'qtype_longtext', 'qtype_comment', 'qtype_yesno',
    'qtype_singlechoice', 'qtype_multichoice', 'qtype_dropdown', 'qtype_scale5',
    'qtype_scale10', 'qtype_likert', 'qtype_stars', 'qtype_numeric', 'qtype_teacher',
    'bulk_questionsready', 'bulk_noquestions', 'bulk_startbuttons',
    'bulk_questionplaceholder', 'bulk_optionplaceholder', 'bulk_requiredlabel',
    'bulk_remove', 'bulk_addquestion', 'bulk_pasteplaceholder', 'bulk_addmany',
    'bulk_downloadtemplate', 'bulk_csvtemplate', 'bulk_gifttemplate',
    'bulk_uploadfile', 'bulk_csvfile', 'bulk_giftfile', 'bulk_xmlfile',
    'bulk_untitledquestion', 'bulk_needatleastonequestion', 'bulk_csvtemplatecontent',
    'bulk_gifttemplatecontent', 'bulk_csvfilename', 'bulk_giftfilename',
], 'mod_satisfactionsurvey');
// Category maps grow with the site, so they travel in a JSON script element
// rather than as js_call_amd() arguments (limited to 1024 characters).
$PAGE->requires->js_call_amd('mod_satisfactionsurvey/bulk_create', 'init');

echo $OUTPUT->header();
echo html_writer::tag(
    'script',
    json_encode([
        'semesterparents' => (object) $form->get_semester_parent_map(),
        'departmentparents' => (object) $form->get_department_parent_map(),
    ], JSON_HEX_TAG | JSON_HEX_AMP),
    ['type' => 'application/json', 'data-region' => 'bulk-create-maps']
);
echo html_writer::start_tag('div', ['class' => 'card shadow-sm mb-4']);
echo html_writer::start_tag('div', ['class' => 'card-header ' . ($singlemode
    ? 'bg-primary' : 'bg-success') . ' bg-opacity-10 border-0']);
echo html_writer::tag('h4', html_writer::tag(
    'i',
    '',
    ['class' => 'fa ' . ($singlemode ? 'fa-circle-plus text-primary' : 'fa-layer-group text-success')
    . ' me-2',
    'aria-hidden' => 'true']
)
    . get_string($pagetitlekey, 'mod_satisfactionsurvey'), ['class' => 'mb-0']);
echo html_writer::end_tag('div');
echo html_writer::start_tag('div', ['class' => 'card-body']);

if ($form->is_cancelled()) {
    redirect(new moodle_url('/mod/satisfactionsurvey/dashboard.php'));
} else if ($data = $form->get_data()) {
    $effectivedestination = ($data->destination ?? bulk_create_form::DESTINATION_COURSES)
        === bulk_create_form::DESTINATION_SITE
            ? bulk_create_form::DESTINATION_SITE
            : bulk_create_form::DESTINATION_COURSES;
    $template = (object) [
        'name' => trim($data->name),
        'creationmode' => $singlemode ? 'single' : 'bulk',
        // When set, survey_bulk_service::bulk_create() appends each
        // target course's shortname to this base name per course
        // ("Inquérito de Satisfação" becomes "Inquérito de Satisfação -
        // ALGA" in the ALGA course, "... - MAT101" in MAT101, etc.)
        // instead of every created survey sharing the exact same literal
        // name across every course.
        'includecoursename' => empty($data->includecoursename) ? 0 : 1,
        'sitewide' => $effectivedestination === bulk_create_form::DESTINATION_SITE ? 1 : 0,
        'showondashboard' => $effectivedestination === bulk_create_form::DESTINATION_SITE
            && !empty($data->showondashboard) ? 1 : 0,
        'intro' => $data->intro['text'] ?? '',
        'opendate' => (int) ($data->opendate ?? 0),
        'blockdate' => (int) ($data->blockdate ?? 0),
        'closedate' => (int) ($data->closedate ?? 0),
        'mandatory' => empty($data->mandatory) ? 0 : 1,
        // The Site home destination is institution-wide by definition.
        // Normal course surveys remain course-scoped by default and can be
        // widened later by an administrator when that is intentional.
        'blockscope' => $effectivedestination === bulk_create_form::DESTINATION_SITE ? 1 : 0,
        'singleresponse' => empty($data->singleresponse) ? 0 : 1,
        'anonymous' => empty($data->anonymous) ? 0 : 1,
        'draftmode' => (int) ($data->draftmode ?? 1),
        'availability' => 1,
        'completionsubmit' => 0,
    ];

    // Note - "Apply to the whole period/semester": resolve every course in the
    // chosen category (recursively through any of ITS subcategories too)
    // instead of relying on the manually picked course list.
    if ($effectivedestination === bulk_create_form::DESTINATION_SITE) {
        // Site home is one destination and therefore remains a genuinely
        // individual creation. It is also safe when no normal course was
        // submitted because the form hides and disables that selector.
        $courseids = [SITEID];
    } else if ($singlemode) {
        // A manipulated request must never turn the individual flow into a
        // hidden bulk operation. The form validation requires exactly one;
        // this final slice is a second server-side safety boundary.
        $courseids = array_slice(array_values(array_filter(array_map(
            'intval',
            (array) ($data->courseids ?? [])
        ), static fn(int $id): bool => $id > 0)), 0, 1);
    } else if (!empty($data->applytocategory)) {
        $targetcatid = !empty($data->semesterid) ? (int) $data->semesterid : (int) $data->periodid;
        $departmentids = array_values(array_unique(array_filter(array_map(
            'intval',
            (array) ($data->departmentids ?? [])
        ), static fn(int $id): bool => $id > 0)));
        $courseids = [];

        if ($departmentids) {
            // Resolve the union of all selected departments, but accept only
            // categories that genuinely belong to the chosen period or
            // semester. This server-side ancestry check prevents a crafted
            // request from silently creating surveys outside the scope shown
            // in the form.
            $departmentparents = $form->get_department_parent_map();
            $semesterparents = $form->get_semester_parent_map();
            foreach ($departmentids as $departmentid) {
                $parentsemester = (int) ($departmentparents[$departmentid] ?? 0);
                $parentperiod = (int) ($semesterparents[$parentsemester] ?? 0);
                $iswithinscope = $targetcatid > 0
                    && ($parentsemester === $targetcatid || $parentperiod === $targetcatid);
                if (!$iswithinscope) {
                    continue;
                }
                $department = core_course_category::get($departmentid, IGNORE_MISSING);
                if (!$department) {
                    continue;
                }
                $courseids = array_merge(
                    $courseids,
                    $department->get_courses(['recursive' => true, 'idonly' => true])
                );
            }
        } else {
            // No department selected means all departments and all courses
            // directly below the chosen period/semester.
            $category = core_course_category::get($targetcatid, IGNORE_MISSING);
            $courseids = $category
                ? $category->get_courses(['recursive' => true, 'idonly' => true])
                : [];
        }
    } else {
        // Defensive filter: strip any zero/blank entry before it ever
        // reaches survey_bulk_service::bulk_create() - a stray empty
        // value submitted alongside real selections (a known edge case
        // with multi-select autocomplete widgets) would otherwise
        // coerce to id 0 via intval() there and surface as a confusing
        // "ID de disciplina 0 não encontrada" error with no real cause
        // to investigate, since id 0 was never a genuine selection to
        // begin with.
        $courseids = array_filter(
            array_map('intval', (array) $data->courseids),
            static fn($id) => $id > 0
        );
    }

    // A course-targeted bulk operation can never create an institutional
    // survey. Site home is an explicit, separate destination handled only
    // by the first branch above.
    if ($effectivedestination !== bulk_create_form::DESTINATION_SITE) {
        $courseids = array_values(array_unique(array_filter(
            array_map('intval', $courseids),
            static fn(int $courseid): bool => $courseid > 0 && $courseid !== (int) SITEID
        )));
    }

    $result = (new survey_bulk_service())->bulk_create(
        $courseids,
        $template,
        $data->questionsjson ?? null
    );

    $hasresulterrors = count($result['errors']) > 0 || empty($result['created']);
    echo html_writer::start_tag('div', ['class' => 'text-center py-3']);
    echo html_writer::tag('i', '', ['class' => 'fa fa-3x mb-3 ' .
        ($hasresulterrors ? 'fa-triangle-exclamation text-warning' : 'fa-circle-check text-success')]);
    echo html_writer::tag('h5', get_string(
        $singlemode
        ? 'single_resultsummary' : 'bulk_resultsummary',
        'mod_satisfactionsurvey',
        (object) ['created' => count($result['created']), 'errors' => count($result['errors'])]
    ));
    echo html_writer::end_tag('div');

    if (empty($result['created'])) {
        echo $OUTPUT->notification(get_string('bulk_nothingcreated', 'mod_satisfactionsurvey'), 'warning');
    }
    if ($result['errors']) {
        echo html_writer::start_tag('div', ['class' => 'alert alert-warning']);
        echo html_writer::start_tag('ul', ['class' => 'mb-0 small']);
        foreach ($result['errors'] as $courseid => $message) {
            $coursename = $DB->get_field('course', 'fullname', ['id' => $courseid]);
            // The bare "#5" fallback previously used here looked like a
            // list position (e.g. "the 5th item"), not what it actually
            // is - the raw course id that no longer has a matching
            // record in the database (typically a deleted/never-existed
            // course id). Spelling this out explicitly avoids that
            // confusion, even though the course's original name genuinely
            // cannot be recovered once its record is gone.
            $label = $coursename
                ? format_string($coursename)
                : get_string('bulk_courseidnotfound', 'mod_satisfactionsurvey', $courseid);
            echo html_writer::tag('li', ((int) $courseid > 0 ? $label . ': ' : '') . s($message));
        }
        echo html_writer::end_tag('ul');
        echo html_writer::end_tag('div');
    }

    echo html_writer::start_tag('div', [
        'class' => 'd-flex justify-content-center align-items-center gap-2 flex-wrap',
    ]);
    if ($singlemode && $result['created']) {
        $createdsurveyid = (int) reset($result['created']);
        $createdcm = get_coursemodule_from_instance(
            'satisfactionsurvey',
            $createdsurveyid,
            0,
            false,
            IGNORE_MISSING
        );
        if ($createdcm) {
            echo html_writer::link(
                new moodle_url(
                    '/mod/satisfactionsurvey/view.php',
                    ['id' => $createdcm->id]
                ),
                html_writer::tag('i', '', [
                    'class' => 'fa fa-arrow-up-right-from-square me-1',
                    'aria-hidden' => 'true',
                ]) . get_string('single_opencreated', 'mod_satisfactionsurvey'),
                ['class' => 'btn btn-primary']
            );
        }
    }
    echo html_writer::link(
        new moodle_url('/mod/satisfactionsurvey/dashboard.php'),
        html_writer::tag('i', '', ['class' => 'fa fa-arrow-left me-1', 'aria-hidden' => 'true'])
            . get_string('back'),
        ['class' => $singlemode ? 'btn btn-outline-secondary' : 'btn btn-primary']
    );
    echo html_writer::end_tag('div');
    if (empty($result['created'])) {
        // Retain the posted settings and all questions so a retry does not
        // force the administrator to re-import or retype the survey.
        $form->display();
    }
} else {
    echo html_writer::start_tag('div', ['class' => 'alert alert-info d-flex align-items-start gap-2']);
    echo html_writer::tag('i', '', ['class' => 'fa fa-circle-info mt-1', 'aria-hidden' => 'true']);
    echo html_writer::tag('div', get_string($singlemode
        ? 'single_createintro' : 'bulk_createintro', 'mod_satisfactionsurvey'));
    echo html_writer::end_tag('div');
    $form->display();
}

echo html_writer::end_tag('div');
echo html_writer::end_tag('div');
echo $OUTPUT->footer();
