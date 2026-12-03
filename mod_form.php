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
 * Add/update form for the Satisfaction Survey activity.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_satisfactionsurvey\entity\value\audience;
use mod_satisfactionsurvey\entity\survey;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');
require_once($CFG->dirroot . '/mod/satisfactionsurvey/locallib.php');

/**
 * Activity instance settings form.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_satisfactionsurvey_mod_form extends moodleform_mod {
    /**
     * Define the form fields.
     */
    public function definition(): void {
        $mform = $this->_form;
        $courseid = (int) $this->get_course()->id;

        // General.
        $mform->addElement('header', 'general', get_string('general', 'form'));

        $mform->addElement('text', 'name', get_string('name'), ['size' => 64]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule(
            'name',
            get_string('maximumchars', '', 255),
            'maxlength',
            255,
            'client'
        );

        $this->standard_intro_elements(get_string('description'));

        $teachers = $this->get_potential_teachers($courseid);
        $mform->addElement(
            'select',
            'teacherid',
            get_string('teacherid', 'mod_satisfactionsurvey'),
            [0 => get_string('choosedots')] + $teachers
        );
        $mform->setDefault('teacherid', 0);

        // Dates.
        $mform->addElement(
            'header',
            'datesheader',
            get_string('dates', 'mod_satisfactionsurvey')
        );

        // When the site has a fixed plugin timezone configured
        // (Site administration -> Plugins -> Activity modules ->
        // Satisfaction Survey -> "Fixed timezone"), every teacher's input
        // here is interpreted using THAT timezone instead of their own
        // Moodle profile timezone - so two different accounts never end
        // up disagreeing, by an hour or more, about what moment a date
        // actually represents.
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
        $mform->addHelpButton('blockdate', 'blockdate', 'mod_satisfactionsurvey');
        $mform->addElement(
            'date_time_selector',
            'closedate',
            get_string('closedate', 'mod_satisfactionsurvey'),
            ['optional' => true, 'timezone' => $forcedtimezone]
        );

        // Response options.
        $mform->addElement(
            'header',
            'responseheader',
            get_string('responseoptions', 'mod_satisfactionsurvey')
        );

        $mform->addElement(
            'advcheckbox',
            'mandatory',
            get_string('mandatory', 'mod_satisfactionsurvey')
        );
        $mform->addHelpButton('mandatory', 'mandatory', 'mod_satisfactionsurvey');
        $mform->setDefault('mandatory', 1);

        $mform->addElement(
            'advcheckbox',
            'singleresponse',
            get_string('singleresponse', 'mod_satisfactionsurvey')
        );
        $mform->addHelpButton('singleresponse', 'singleresponse', 'mod_satisfactionsurvey');
        $mform->setDefault('singleresponse', 1);

        $mform->addElement(
            'selectyesno',
            'anonymous',
            get_string('anonymous', 'mod_satisfactionsurvey')
        );
        $mform->addHelpButton('anonymous', 'anonymous', 'mod_satisfactionsurvey');
        $mform->setDefault('anonymous', 1);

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
        $mform->setDefault('draftmode', survey::DRAFT_BROWSER);

        // Audience.
        $mform->addElement(
            'header',
            'audienceheader',
            get_string('audience', 'mod_satisfactionsurvey')
        );

        $mform->addElement(
            'select',
            'audience',
            get_string('audience', 'mod_satisfactionsurvey'),
            [
                audience::ALL => get_string('audience_all', 'mod_satisfactionsurvey'),
                audience::GROUPS => get_string('audience_groups', 'mod_satisfactionsurvey'),
            ]
        );
        $mform->setDefault('audience', audience::ALL);

        $groups = [];
        foreach (groups_get_all_groups($courseid) as $group) {
            $groups[$group->id] = format_string($group->name);
        }
        $groupselect = $mform->addElement(
            'select',
            'groupids',
            get_string('groups'),
            $groups
        );
        $groupselect->setMultiple(true);
        $mform->hideIf('groupids', 'audience', 'neq', (string) audience::GROUPS);

        $mform->addElement(
            'selectyesno',
            'availability',
            get_string('availability_field', 'mod_satisfactionsurvey')
        );
        $mform->setDefault('availability', 1);

        if ($courseid === (int) SITEID) {
            $mform->addElement(
                'advcheckbox',
                'showondashboard',
                get_string('showondashboard', 'mod_satisfactionsurvey')
            );
            $mform->setDefault('showondashboard', 0);
            $mform->addHelpButton('showondashboard', 'showondashboard', 'mod_satisfactionsurvey');
        }

        // Standard sections.
        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }

    /**
     * Load audience groups when editing an existing instance.
     *
     * @param array $defaultvalues Passed by reference by the Forms API.
     */
    public function data_preprocessing(&$defaultvalues): void {
        global $DB;
        parent::data_preprocessing($defaultvalues);
        if (!empty($defaultvalues['id'])) {
            $defaultvalues['groupids'] = $DB->get_fieldset_select(
                'satisfactionsurvey_group',
                'groupid',
                'surveyid = :sid',
                ['sid' => $defaultvalues['id']]
            );
        }
        $suffix = $this->get_suffix();
        if (
            !isset($defaultvalues['completionsubmit' . $suffix])
                && isset($defaultvalues['completionsubmit'])
        ) {
            $defaultvalues['completionsubmit' . $suffix] =
                $defaultvalues['completionsubmit'];
        }
    }

    /**
     * Server-side validation: date window ordering and audience coherence.
     *
     * @param array $data Submitted data.
     * @param array $files Submitted files.
     * @return array Errors keyed by element name.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);

        $open = (int) ($data['opendate'] ?? 0);
        $block = (int) ($data['blockdate'] ?? 0);
        $close = (int) ($data['closedate'] ?? 0);
        if ($open && $block && $block < $open) {
            $errors['blockdate'] = get_string('err_dateorder', 'mod_satisfactionsurvey');
        }
        if ($block && $close && $close < $block) {
            $errors['closedate'] = get_string('err_dateorder', 'mod_satisfactionsurvey');
        }
        if ($open && $close && $close < $open) {
            $errors['closedate'] = get_string('err_dateorder', 'mod_satisfactionsurvey');
        }
        if (
            (int) ($data['audience'] ?? 0) === audience::GROUPS
                && empty($data['groupids'])
        ) {
            $errors['groupids'] = get_string('err_groupsrequired', 'mod_satisfactionsurvey');
        }
        return $errors;
    }

    /**
     * Add the custom completion rule element.
     *
     * @return string[] Names of the added elements.
     */
    public function add_completion_rules(): array {
        $mform = $this->_form;
        $suffix = $this->get_suffix();
        $mform->addElement(
            'advcheckbox',
            'completionsubmit' . $suffix,
            get_string('completionsubmit', 'mod_satisfactionsurvey')
        );
        return ['completionsubmit' . $suffix];
    }

    /**
     * Whether the custom completion rule is enabled.
     *
     * @param array $data Form data.
     * @return bool
     */
    public function completion_rule_enabled($data): bool {
        return !empty($data['completionsubmit' . $this->get_suffix()]);
    }

    /**
     * Users who can be selected as the responsible teacher.
     *
     * @param int $courseid The course id.
     * @return array userid => full name.
     */
    private function get_potential_teachers(int $courseid): array {
        $context = context_course::instance($courseid);
        $users = get_enrolled_users(
            $context,
            'mod/satisfactionsurvey:manage',
            0,
            'u.*',
            'u.lastname ASC, u.firstname ASC'
        );
        $teachers = [];
        foreach ($users as $user) {
            $teachers[$user->id] = fullname($user);
        }
        return $teachers;
    }
}
