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

declare(strict_types=1);

namespace mod_satisfactionsurvey\form;

use moodleform;

defined('MOODLE_INTERNAL') || die();

require_once($GLOBALS['CFG']->libdir . '/formslib.php');

/**
 * Central creation form: one destination (course or Site home), or one
 * shared survey template applied to many destinations from the panel.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class bulk_create_form extends moodleform {
    /** Destination: one or more normal courses. */
    public const DESTINATION_COURSES = 'courses';

    /** Destination: Moodle Site home, with institution-wide audience. */
    public const DESTINATION_SITE = 'site';

    /**
     * Define the form fields.
     */
    protected function definition(): void {
        global $DB;
        $mform = $this->_form;
        $singlemode = !empty($this->_customdata['singlemode']);

        $mform->addElement('hidden', 'creationmode', $singlemode ? 'single' : 'bulk');
        $mform->setType('creationmode', PARAM_ALPHA);

        $mform->addElement(
            'header',
            'targetheader',
            get_string('bulk_destination_section', 'mod_satisfactionsurvey')
        );

        // Both creation flows can target Site home. In individual mode the
        // normal-course option is deliberately singular and still accepts
        // exactly one course; choosing Site home creates exactly one global
        // activity instead. This keeps "individual" about the number of
        // activities created, not about forcing a normal course destination.
        $mform->addElement(
            'select',
            'destination',
            get_string('bulk_destination', 'mod_satisfactionsurvey'),
            [
                self::DESTINATION_COURSES => get_string(
                    $singlemode
                    ? 'single_destination_course' : 'bulk_destination_courses',
                    'mod_satisfactionsurvey'
                ),
                self::DESTINATION_SITE => get_string(
                    'bulk_destination_site',
                    'mod_satisfactionsurvey'
                ),
            ]
        );
        $mform->setType('destination', PARAM_ALPHA);
        $mform->setDefault('destination', self::DESTINATION_COURSES);
        $mform->addHelpButton('destination', $singlemode
            ? 'single_destination' : 'bulk_destination', 'mod_satisfactionsurvey');

        if (!$singlemode) {
            // Período Lectivo (top-level category).
            $periodmenu = [0 => get_string('bulk_selectperiod', 'mod_satisfactionsurvey')];
            foreach (\core_course_category::get(0)->get_children() as $topcat) {
                $periodmenu[$topcat->id] = format_string($topcat->name);
            }
            $mform->addElement(
                'select',
                'periodid',
                get_string('bulk_period', 'mod_satisfactionsurvey'),
                $periodmenu
            );
            $mform->addHelpButton('periodid', 'bulk_period', 'mod_satisfactionsurvey');
            $mform->hideIf('periodid', 'destination', 'eq', self::DESTINATION_SITE);
            $mform->disabledIf('periodid', 'destination', 'eq', self::DESTINATION_SITE);

            // Semestre (direct child categories of any period).
            // Every non-top-level category is listed; JS filters this list
            // down to only the children of whichever period is currently
            // selected, using the parent-id map exposed via
            // get_semester_parent_map() below - entirely client-side, no AJAX
            // round-trip needed since the full category tree is already small
            // enough to send once.
            $semestermenu = ['0' => get_string('bulk_selectsemester', 'mod_satisfactionsurvey')];
            foreach (\core_course_category::get(0)->get_children() as $topcat) {
                foreach ($topcat->get_children() as $childcat) {
                    $semestermenu[$childcat->id] = format_string($childcat->name);
                }
            }
            $mform->addElement(
                'select',
                'semesterid',
                get_string('bulk_semester', 'mod_satisfactionsurvey'),
                $semestermenu
            );
            $mform->addHelpButton('semesterid', 'bulk_semester', 'mod_satisfactionsurvey');
            $mform->hideIf('semesterid', 'destination', 'eq', self::DESTINATION_SITE);
            $mform->disabledIf('semesterid', 'destination', 'eq', self::DESTINATION_SITE);

            // Departamento (direct children of each semester).
            // An empty selection deliberately means "all applicable
            // departments". This makes the broad period/semester operation
            // the safe default while still allowing the administrator to
            // restrict one creation run to several specific departments.
            $departmentmenu = [];
            foreach (\core_course_category::get(0)->get_children() as $topcat) {
                foreach ($topcat->get_children() as $semestercat) {
                    foreach ($semestercat->get_children() as $departmentcat) {
                        $departmentmenu[$departmentcat->id] = format_string($departmentcat->name);
                    }
                }
            }
            $mform->addElement(
                'autocomplete',
                'departmentids',
                get_string('bulk_departments', 'mod_satisfactionsurvey'),
                $departmentmenu,
                [
                    'multiple' => true,
                    'noselectionstring' => get_string(
                        'bulk_alldepartments',
                        'mod_satisfactionsurvey'
                    ),
                ]
            );
            $mform->addHelpButton(
                'departmentids',
                'bulk_departments',
                'mod_satisfactionsurvey'
            );
            $mform->hideIf('departmentids', 'destination', 'eq', self::DESTINATION_SITE);
            $mform->disabledIf('departmentids', 'destination', 'eq', self::DESTINATION_SITE);

            // Apply to every course in the selected period/semester.
            $mform->addElement(
                'advcheckbox',
                'applytocategory',
                get_string('bulk_applytocategory', 'mod_satisfactionsurvey')
            );
            $mform->addHelpButton('applytocategory', 'bulk_applytocategory', 'mod_satisfactionsurvey');
            $mform->hideIf('applytocategory', 'destination', 'eq', self::DESTINATION_SITE);
            $mform->disabledIf('applytocategory', 'destination', 'eq', self::DESTINATION_SITE);
        }

        // Or: pick specific courses (hidden by JS when the checkbox
        // above is ticked, and not required in that case - see
        // validation() below).
        $courses = $DB->get_records_sql_menu(
            "SELECT c.id, c.fullname FROM {course} c
              WHERE c.id <> :siteid ORDER BY c.fullname ASC",
            ['siteid' => SITEID]
        );
        $mform->addElement(
            'autocomplete',
            'courseids',
            get_string(
                $singlemode ? 'single_courseid' : 'bulk_courseids',
                'mod_satisfactionsurvey'
            ),
            $courses,
            [
                'multiple' => !$singlemode,
                'noselectionstring' => get_string($singlemode
                    ? 'single_selectcourse' : 'bulk_selectcourses', 'mod_satisfactionsurvey'),
            ]
        );
        $mform->setType('courseids', PARAM_INT);
        $mform->addHelpButton(
            'courseids',
            $singlemode ? 'single_courseid' : 'bulk_courseids',
            'mod_satisfactionsurvey'
        );
        if (!$singlemode) {
            $mform->disabledIf('courseids', 'applytocategory', 'checked');
        }
        $mform->hideIf('courseids', 'destination', 'eq', self::DESTINATION_SITE);
        $mform->disabledIf('courseids', 'destination', 'eq', self::DESTINATION_SITE);

        $mform->addElement(
            'static',
            'sitewidenotice',
            '',
            \html_writer::div(
                \html_writer::tag('i', '', [
                    'class' => 'fa fa-globe me-2', 'aria-hidden' => 'true',
                ]) . get_string('bulk_destination_site_notice', 'mod_satisfactionsurvey'),
                'alert alert-primary mb-0'
            )
        );
        $mform->hideIf('sitewidenotice', 'destination', 'neq', self::DESTINATION_SITE);

        $mform->addElement(
            'advcheckbox',
            'showondashboard',
            get_string('showondashboard', 'mod_satisfactionsurvey')
        );
        $mform->setDefault('showondashboard', 0);
        $mform->addHelpButton('showondashboard', 'showondashboard', 'mod_satisfactionsurvey');
        $mform->hideIf('showondashboard', 'destination', 'neq', self::DESTINATION_SITE);
        $mform->disabledIf('showondashboard', 'destination', 'neq', self::DESTINATION_SITE);

        $mform->addElement(
            'header',
            'templateheader',
            get_string(
                $singlemode ? 'single_settings' : 'bulk_template',
                'mod_satisfactionsurvey'
            )
        );

        $mform->addElement(
            'text',
            'name',
            get_string('name'),
            ['size' => '50']
        );
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addHelpButton(
            'name',
            $singlemode ? 'single_name' : 'bulk_name',
            'mod_satisfactionsurvey'
        );

        // Optional suffix: "Inquérito de Satisfação" becomes
        // "Inquérito de Satisfação - ALGA" (course shortname) in each
        // created course, instead of the exact same literal name
        // everywhere - makes each survey immediately identifiable by
        // discipline in listings, exports and notifications, without the
        // admin having to type it manually for every single course.
        if (!$singlemode) {
            $mform->addElement(
                'advcheckbox',
                'includecoursename',
                get_string('bulk_includecoursename', 'mod_satisfactionsurvey')
            );
            $mform->setDefault('includecoursename', 0);
            $mform->addHelpButton(
                'includecoursename',
                'bulk_includecoursename',
                'mod_satisfactionsurvey'
            );
            $mform->hideIf('includecoursename', 'destination', 'eq', self::DESTINATION_SITE);
            $mform->disabledIf('includecoursename', 'destination', 'eq', self::DESTINATION_SITE);
        }

        $mform->addElement('editor', 'intro', get_string('description'));
        $mform->setType('intro', PARAM_RAW);

        // Note - "Unidade Curricular" removed on request - not needed for
        // bulk-created surveys.

        $mform->addElement(
            'date_time_selector',
            'opendate',
            get_string('opendate', 'mod_satisfactionsurvey'),
            ['optional' => true]
        );
        $mform->addElement(
            'date_time_selector',
            'blockdate',
            get_string('blockdate', 'mod_satisfactionsurvey'),
            ['optional' => true]
        );
        $mform->addElement(
            'date_time_selector',
            'closedate',
            get_string('closedate', 'mod_satisfactionsurvey'),
            ['optional' => true]
        );

        $mform->addElement(
            'advcheckbox',
            'mandatory',
            get_string('mandatory', 'mod_satisfactionsurvey')
        );
        $mform->setDefault('mandatory', 1);

        $mform->addElement(
            'advcheckbox',
            'singleresponse',
            get_string('singleresponse', 'mod_satisfactionsurvey')
        );
        $mform->setDefault('singleresponse', 1);
        $mform->addElement(
            'selectyesno',
            'anonymous',
            get_string('anonymous', 'mod_satisfactionsurvey')
        );
        $mform->setDefault('anonymous', 1);
        $mform->addElement(
            'select',
            'draftmode',
            get_string('draftmode', 'mod_satisfactionsurvey'),
            [
                \mod_satisfactionsurvey\entity\survey::DRAFT_NONE =>
                    get_string('draftmode_none', 'mod_satisfactionsurvey'),
                \mod_satisfactionsurvey\entity\survey::DRAFT_BROWSER =>
                    get_string('draftmode_browser', 'mod_satisfactionsurvey'),
                \mod_satisfactionsurvey\entity\survey::DRAFT_SERVER =>
                    get_string('draftmode_server', 'mod_satisfactionsurvey'),
            ]
        );
        $mform->addHelpButton('draftmode', 'draftmode', 'mod_satisfactionsurvey');
        $mform->setDefault('draftmode', \mod_satisfactionsurvey\entity\survey::DRAFT_BROWSER);

        $mform->addElement(
            'header',
            'questionsheader',
            get_string('bulk_questions', 'mod_satisfactionsurvey')
        );

        // Visual question builder - one-by-one, or all at once (a table
        // where every row is a question, add/remove rows freely). Its JS
        // (amd/src/bulk_create.js) keeps the hidden "questionsjson" field
        // below in sync on every change/submit, so the server-side
        // handling in bulk_create.php and survey_bulk_service::bulk_create()
        // never needs to change - it still just reads questionsjson,
        // exactly as before.
        $mform->addElement('html', \html_writer::div(
            get_string('bulk_questionsbuilderintro', 'mod_satisfactionsurvey'),
            'form-text text-muted mb-2'
        ));
        $mform->addElement('html', \html_writer::div('', '', [
            'id' => 'ss_question_builder', 'data-region' => 'question-builder',
            'data-load-error' => get_string('bulk_builderloaderror', 'mod_satisfactionsurvey'),
        ]));

        // Raw JSON stays available as an "advanced" fallback (paste an
        // export from another survey, or hand-craft one) - collapsed by
        // default, kept in sync with the visual builder above by the
        // same JS module.
        $mform->addElement(
            'advcheckbox',
            'showrawjson',
            get_string('bulk_showrawjson', 'mod_satisfactionsurvey')
        );
        $mform->setDefault('showrawjson', 0);

        $mform->addElement(
            'textarea',
            'questionsjson',
            get_string('bulk_questionsjson', 'mod_satisfactionsurvey'),
            ['rows' => 6, 'cols' => 60, 'id' => 'id_questionsjson']
        );
        $mform->setType('questionsjson', PARAM_RAW);
        $mform->addHelpButton('questionsjson', 'bulk_questionsjson', 'mod_satisfactionsurvey');
        // NOTE: deliberately NOT using $mform->hideIf() here. Moodle's
        // hideIf does not just hide the field visually - it also
        // excludes the field's value from ever reaching the server when
        // the condition is met (treated as "not applicable"). Since
        // "showrawjson" defaults to unchecked, this meant the
        // questionsjson field - which the visual question builder's JS
        // keeps correctly populated regardless of whether this raw-JSON
        // fallback is shown - never actually submitted at all, so
        // clicking "Criar em massa" silently did nothing whenever this
        // box was left unchecked (the default state). Visibility is
        // toggled independently, purely in JS (see amd/src/bulk_create.js),
        // which never disables or excludes the field from submission.

        $this->add_action_buttons(true, get_string(
            $singlemode ? 'single_createbutton' : 'bulk_createbutton',
            'mod_satisfactionsurvey'
        ));
    }

    /**
     * Child category id => top-level parent category id, for every
     * "Semestre" option - lets the JS side filter the semester dropdown
     * down to only the children of whichever period is selected, entirely
     * client-side.
     *
     * @return array<int, int>
     */
    public function get_semester_parent_map(): array {
        $map = [];
        foreach (\core_course_category::get(0)->get_children() as $topcat) {
            foreach ($topcat->get_children() as $childcat) {
                $map[(int) $childcat->id] = (int) $topcat->id;
            }
        }
        return $map;
    }

    /**
     * Department category id => semester category id.
     *
     * @return array<int, int>
     */
    public function get_department_parent_map(): array {
        $map = [];
        foreach (\core_course_category::get(0)->get_children() as $topcat) {
            foreach ($topcat->get_children() as $semestercat) {
                foreach ($semestercat->get_children() as $departmentcat) {
                    $map[(int) $departmentcat->id] = (int) $semestercat->id;
                }
            }
        }
        return $map;
    }

    /**
     * Extra server-side validation: either at least one specific course is
     * selected, or "apply to the whole period/semester" is ticked - never
     * neither; and the pasted JSON, if any, must be syntactically valid.
     *
     * @param array $data Submitted data.
     * @param array $files Submitted files.
     * @return array Validation errors keyed by field name.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $singlemode = !empty($this->_customdata['singlemode']);

        // Same fix as quick_edit_form.php: catch bad date ordering here,
        // as a normal form validation error, before it can ever reach
        // entity\value\date_window's constructor (which enforces the
        // same ordering as a strict programmer-facing invariant) once
        // bulk creation actually builds each survey - a bad date
        // combination here is an everyday input mistake, not a bug, and
        // must never surface Moodle's raw "coding error" page.
        $opendate = (int) ($data['opendate'] ?? 0);
        $blockdate = (int) ($data['blockdate'] ?? 0);
        $closedate = (int) ($data['closedate'] ?? 0);
        if ($opendate && $blockdate && $blockdate < $opendate) {
            $errors['blockdate'] = get_string('err_dateorder', 'mod_satisfactionsurvey');
        }
        if ($blockdate && $closedate && $closedate < $blockdate) {
            $errors['closedate'] = get_string('err_dateorder', 'mod_satisfactionsurvey');
        } else if ($opendate && $closedate && $closedate < $opendate) {
            $errors['closedate'] = get_string('err_dateorder', 'mod_satisfactionsurvey');
        }

        $sitewide = ($data['destination'] ?? self::DESTINATION_COURSES)
            === self::DESTINATION_SITE;
        $selectedcourses = array_values(array_filter(array_map(
            'intval',
            (array) ($data['courseids'] ?? [])
        ), static fn(int $id): bool => $id > 0));
        if ($singlemode && !$sitewide && count($selectedcourses) !== 1) {
            $errors['courseids'] = get_string('single_needcourse', 'mod_satisfactionsurvey');
        } else if (
            !$singlemode && !$sitewide && empty($data['applytocategory'])
                && empty($selectedcourses)
        ) {
            $errors['courseids'] = get_string('bulk_needcoursesorcategory', 'mod_satisfactionsurvey');
        }
        if (
            !$singlemode && !$sitewide && !empty($data['applytocategory'])
                && empty($data['semesterid']) && empty($data['periodid'])
        ) {
            $errors['periodid'] = get_string('bulk_needperiodforcategory', 'mod_satisfactionsurvey');
        }
        if (!$singlemode && !$sitewide && !empty($data['applytocategory'])) {
            $departmentids = array_values(array_filter(array_map(
                'intval',
                (array) ($data['departmentids'] ?? [])
            ), static fn(int $id): bool => $id > 0));
            $departmentparents = $this->get_department_parent_map();
            $semesterparents = $this->get_semester_parent_map();
            $selectedsemester = (int) ($data['semesterid'] ?? 0);
            $selectedperiod = (int) ($data['periodid'] ?? 0);
            foreach ($departmentids as $departmentid) {
                $parentsemester = (int) ($departmentparents[$departmentid] ?? 0);
                $parentperiod = (int) ($semesterparents[$parentsemester] ?? 0);
                if (
                    $parentsemester === 0
                        || ($selectedsemester > 0 && $parentsemester !== $selectedsemester)
                        || ($selectedperiod > 0 && $parentperiod !== $selectedperiod)
                ) {
                    $errors['departmentids'] = get_string(
                        'bulk_invaliddepartments',
                        'mod_satisfactionsurvey'
                    );
                    break;
                }
            }
        }
        if (!empty($data['questionsjson']) && json_decode($data['questionsjson']) === null) {
            $errors['questionsjson'] = get_string('err_invalidjson', 'mod_satisfactionsurvey');
        }

        // A survey with zero questions provides nothing to answer or
        // measure - block publishing before at least one question has
        // been added, whether via the visual builder (one-by-one or in
        // bulk) or the raw JSON fallback. The visual builder's JS always
        // keeps questionsjson populated with whatever rows currently
        // exist, so checking it here covers both input paths uniformly.
        $decoded = !empty($data['questionsjson']) ? json_decode($data['questionsjson'], true) : null;
        $questioncount = is_array($decoded['questions'] ?? null) ? count($decoded['questions']) : 0;
        if ($questioncount === 0) {
            $errors['questionsjson'] = get_string('bulk_needatleastonequestion', 'mod_satisfactionsurvey');
        }

        return $errors;
    }
}
