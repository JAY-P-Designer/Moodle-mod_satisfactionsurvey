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

use mod_satisfactionsurvey\entity\survey;
use mod_satisfactionsurvey\local\notification_helper;
use mod_satisfactionsurvey\repository\survey_repository;
use mod_satisfactionsurvey\service\survey_manager;

defined('MOODLE_INTERNAL') || die();

require_once($GLOBALS['CFG']->dirroot . '/mod/satisfactionsurvey/locallib.php');

/**
 * Quick-edit form for the central management panel: lets an administrator
 * change a survey's core settings from a modal on dashboard.php, without
 * navigating into the owning course. Runs at CONTEXT_SYSTEM, gated by
 * mod/satisfactionsurvey:quickedit - deliberately separate from the
 * full course_modedit.php settings page, which remains the authoritative
 * place for anything this quick form does not expose (audience/groups,
 * completion rules, availability restrictions, etc.).
 *
 * Custom data: ['surveyid' => int].
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quick_edit_form extends \core_form\dynamic_form {
    /**
     * Define the form fields.
     */
    protected function definition(): void {
        global $DB;
        $mform = $this->_form;
        $surveyid = $this->optional_param('surveyid', 0, PARAM_INT);
        $survey = $surveyid > 0
            ? (new survey_repository())->get_by_id($surveyid) : null;

        $mform->addElement('hidden', 'surveyid', $surveyid);
        $mform->setType('surveyid', PARAM_INT);

        $mform->addElement('text', 'name', get_string('name'), ['size' => '50']);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');

        $teachers = $DB->get_records_sql(
            "SELECT DISTINCT u.id, u.firstname, u.lastname, u.firstnamephonetic,
                    u.lastnamephonetic, u.middlename, u.alternatename
               FROM {user} u
               JOIN {role_assignments} ra ON ra.userid = u.id
               JOIN {role} r ON r.id = ra.roleid AND r.shortname IN ('editingteacher', 'teacher', 'manager')
              WHERE u.deleted = 0
           ORDER BY u.lastname ASC, u.firstname ASC"
        );
        $teachermenu = [0 => get_string('none')];
        foreach ($teachers as $teacher) {
            $teachermenu[$teacher->id] = fullname($teacher);
        }
        $mform->addElement(
            'select',
            'teacherid',
            get_string('teacherid', 'mod_satisfactionsurvey'),
            $teachermenu
        );

        $forcedtimezone = satisfactionsurvey_input_timezone();
        $mform->addElement(
            'date_time_selector',
            'opendate',
            get_string('opendate', 'mod_satisfactionsurvey'),
            ['optional' => true, 'timezone' => $forcedtimezone]
        );
        $mform->addElement(
            'date_time_selector',
            'blockdate',
            get_string('blockdate', 'mod_satisfactionsurvey'),
            ['optional' => true, 'timezone' => $forcedtimezone]
        );
        $mform->addElement(
            'date_time_selector',
            'closedate',
            get_string('closedate', 'mod_satisfactionsurvey'),
            ['optional' => true, 'timezone' => $forcedtimezone]
        );

        $mform->addElement(
            'advcheckbox',
            'mandatory',
            get_string('mandatory', 'mod_satisfactionsurvey')
        );
        $mform->addElement(
            'advcheckbox',
            'singleresponse',
            get_string('singleresponse', 'mod_satisfactionsurvey')
        );
        $mform->addElement(
            'selectyesno',
            'anonymous',
            get_string('anonymous', 'mod_satisfactionsurvey')
        );
        $mform->addElement(
            'select',
            'draftmode',
            get_string('draftmode', 'mod_satisfactionsurvey'),
            [
                survey::DRAFT_NONE => get_string('draftmode_none', 'mod_satisfactionsurvey'),
                survey::DRAFT_BROWSER => get_string('draftmode_browser', 'mod_satisfactionsurvey'),
                survey::DRAFT_SERVER => get_string('draftmode_server', 'mod_satisfactionsurvey'),
            ]
        );
        $mform->addHelpButton('draftmode', 'draftmode', 'mod_satisfactionsurvey');
        if ($survey && $survey->is_sitewide()) {
            $mform->addElement(
                'advcheckbox',
                'showondashboard',
                get_string('showondashboard', 'mod_satisfactionsurvey')
            );
            $mform->addHelpButton('showondashboard', 'showondashboard', 'mod_satisfactionsurvey');
        }
        $mform->addElement(
            'advcheckbox',
            'availability',
            get_string('quickedit_availability', 'mod_satisfactionsurvey')
        );
        $mform->addHelpButton('availability', 'quickedit_availability', 'mod_satisfactionsurvey');

        $mform->addElement(
            'header',
            'blockingadminheader',
            get_string('blockscope_adminheader', 'mod_satisfactionsurvey')
        );
        $mform->addElement(
            'static',
            'blockscopewarning',
            '',
            \html_writer::div(
                get_string(
                    $survey && $survey->is_sitewide()
                    ? 'sitewide_quickedit_notice' : 'blockscope_adminwarning',
                    'mod_satisfactionsurvey'
                ),
                'alert alert-warning mb-3'
            )
        );
        if ($survey && $survey->is_sitewide()) {
            $mform->addElement(
                'static',
                'blockscopelabel',
                get_string('blockscope', 'mod_satisfactionsurvey'),
                get_string('sitewide_scope_label', 'mod_satisfactionsurvey')
            );
            $mform->addElement('hidden', 'blockscope', 1);
            $mform->setType('blockscope', PARAM_INT);
        } else {
            $mform->addElement(
                'select',
                'blockscope',
                get_string('blockscope', 'mod_satisfactionsurvey'),
                [
                    0 => get_string('blockscope_course', 'mod_satisfactionsurvey'),
                    1 => get_string('blockscope_all', 'mod_satisfactionsurvey'),
                ]
            );
            $mform->addHelpButton('blockscope', 'blockscope', 'mod_satisfactionsurvey');
        }
    }

    /**
     * Catch bad date ordering HERE, as a normal, friendly form validation
     * error - before it ever reaches entity\value\date_window's
     * constructor, which enforces the same ordering as a strict
     * programmer-facing invariant (coding_exception) rather than user
     * input validation. A survey with dates in the wrong order is an
     * everyday input mistake (picking a wrong day/month in three
     * separate date pickers), not a bug in the code, and should never
     * surface Moodle's raw "coding error" page to whoever is editing the
     * survey - previously, this exact input mistake did precisely that.
     *
     * @param array $data Submitted data.
     * @param array $files Uploaded files.
     * @return array Validation errors keyed by element name.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);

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

        return $errors;
    }

    /**
     * Context for the dynamic submission: this panel operates at system
     * level, gated by quickedit, regardless of which course the survey
     * being edited belongs to.
     *
     * @return \context
     */
    protected function get_context_for_dynamic_submission(): \context {
        return \context_system::instance();
    }

    /**
     * Access control for the dynamic submission.
     */
    protected function check_access_for_dynamic_submission(): void {
        require_capability(
            'mod/satisfactionsurvey:quickedit',
            $this->get_context_for_dynamic_submission()
        );
    }

    /**
     * Persist the quick-edit changes.
     *
     * @return array Result payload for the JS caller: updated summary
     *               fields, so the dashboard row can refresh without a
     *               full page reload.
     */
    public function process_dynamic_submission(): array {
        global $DB;
        $data = $this->get_data();
        $repository = new survey_repository();
        $survey = $repository->get_by_id((int) $data->surveyid);
        $wasnotifiable = (int) $survey->mandatory === 1
            && (int) $survey->availability === 1
            && $survey->accepts_responses();

        $survey->name = trim($data->name);
        $course = $DB->get_record(
            'course',
            ['id' => $survey->course],
            'id, fullname, category',
            MUST_EXIST
        );
        $survey->courseunit = trim((string) $course->fullname);
        $survey->categoryid = (int) $course->category;
        $survey->teacherid = !empty($data->teacherid) ? (int) $data->teacherid : null;
        $survey->opendate = (int) ($data->opendate ?? 0);
        $survey->blockdate = (int) ($data->blockdate ?? 0);
        $survey->closedate = (int) ($data->closedate ?? 0);
        $survey->mandatory = empty($data->mandatory) ? 0 : 1;
        $survey->singleresponse = empty($data->singleresponse) ? 0 : 1;
        $survey->anonymous = empty($data->anonymous) ? 0 : 1;
        $draftmode = (int) $data->draftmode;
        $survey->draftmode = in_array(
            $draftmode,
            [survey::DRAFT_NONE, survey::DRAFT_BROWSER, survey::DRAFT_SERVER],
            true
        )
            ? $draftmode : survey::DRAFT_BROWSER;
        $survey->showondashboard = $survey->is_sitewide() && !empty($data->showondashboard) ? 1 : 0;
        $survey->availability = empty($data->availability) ? 0 : 1;
        $survey->blockscope = $survey->is_sitewide()
            ? 1 : (empty($data->blockscope) ? 0 : 1);

        $survey = (new survey_manager($repository))->update($survey);
        if (
            !$wasnotifiable && (int) $survey->mandatory === 1
                && (int) $survey->availability === 1
                && $survey->accepts_responses()
        ) {
            notification_helper::queue_new_survey($survey->id);
        }

        return [
            'surveyid' => $survey->id,
            'name' => format_string($survey->name),
            'statuslabel' => get_string(
                $survey->effective_status()->get_string_identifier(),
                'mod_satisfactionsurvey'
            ),
        ];
    }

    /**
     * Prefill the form with the survey's current settings.
     */
    public function set_data_for_dynamic_submission(): void {
        $surveyid = $this->optional_param('surveyid', 0, PARAM_INT);
        $survey = (new survey_repository())->get_by_id($surveyid);
        $this->set_data([
            'surveyid' => $survey->id,
            'name' => $survey->name,
            'teacherid' => $survey->teacherid ?? 0,
            'opendate' => $survey->opendate,
            'blockdate' => $survey->blockdate,
            'closedate' => $survey->closedate,
            'mandatory' => $survey->mandatory,
            'singleresponse' => $survey->singleresponse,
            'anonymous' => $survey->anonymous,
            'draftmode' => $survey->draftmode,
            'availability' => $survey->availability,
            'showondashboard' => $survey->showondashboard,
            'blockscope' => $survey->blockscope,
        ]);
    }

    /**
     * Fallback page when JS is unavailable.
     *
     * @return \moodle_url
     */
    protected function get_page_url_for_dynamic_submission(): \moodle_url {
        return new \moodle_url('/mod/satisfactionsurvey/dashboard.php');
    }
}
