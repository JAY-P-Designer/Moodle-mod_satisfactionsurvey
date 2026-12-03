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

use mod_satisfactionsurvey\service\survey_bulk_service;

/**
 * Duplicate-to-targets modal form for the central management panel. It can
 * copy one survey to several courses and/or every course inside selected
 * parent, child or grandchild course categories. Responses are never copied.
 *
 * Custom data: ['surveyid' => int].
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class duplicate_form extends \core_form\dynamic_form {
    /**
     * Define the form fields.
     */
    protected function definition(): void {
        global $DB;
        $mform = $this->_form;
        $surveyid = $this->optional_param('surveyid', 0, PARAM_INT);

        $mform->addElement('hidden', 'surveyid', $surveyid);
        $mform->setType('surveyid', PARAM_INT);

        $courses = $DB->get_records_sql_menu(
            "SELECT c.id, c.fullname FROM {course} c
              WHERE c.id <> :siteid ORDER BY c.fullname ASC",
            ['siteid' => SITEID]
        );
        $courses = [SITEID => get_string(
            'sitewide_destination',
            'mod_satisfactionsurvey'
        )] + $courses;
        $mform->addElement(
            'autocomplete',
            'targetcourseids',
            get_string('duplicate_targetcourses', 'mod_satisfactionsurvey'),
            $courses,
            [
                'multiple' => true,
                'noselectionstring' => get_string('bulk_selectcourses', 'mod_satisfactionsurvey'),
            ]
        );
        $mform->addHelpButton('targetcourseids', 'duplicate_targetcourses', 'mod_satisfactionsurvey');

        $categoryrecords = $DB->get_records(
            'course_categories',
            null,
            'sortorder ASC',
            'id, name, path'
        );
        $categories = [];
        foreach ($categoryrecords as $category) {
            $pathlabels = [];
            $pathids = array_values(array_filter(array_map(
                'intval',
                explode('/', trim((string) $category->path, '/'))
            )));
            foreach ($pathids as $pathid) {
                if (!isset($categoryrecords[$pathid])) {
                    continue;
                }
                $pathcontext = \context_coursecat::instance($pathid);
                $pathlabels[] = format_string(
                    $categoryrecords[$pathid]->name,
                    true,
                    ['context' => $pathcontext]
                );
            }
            $categories[(int) $category->id] = implode(' / ', $pathlabels);
        }
        $mform->addElement(
            'autocomplete',
            'targetcategoryids',
            get_string('duplicate_targetcategories', 'mod_satisfactionsurvey'),
            $categories,
            [
                'multiple' => true,
                'noselectionstring' => get_string('duplicate_selectcategories', 'mod_satisfactionsurvey'),
            ]
        );
        $mform->addHelpButton(
            'targetcategoryids',
            'duplicate_targetcategories',
            'mod_satisfactionsurvey'
        );

        $mform->addElement(
            'static',
            'targetsummary',
            '',
            get_string('duplicate_targetsummary', 'mod_satisfactionsurvey')
        );
    }

    /**
     * Context: system-level, gated by duplicatesurveys.
     *
     * @return \context
     */
    protected function get_context_for_dynamic_submission(): \context {
        return \context_system::instance();
    }

    /**
     * Access control.
     */
    protected function check_access_for_dynamic_submission(): void {
        require_capability(
            'mod/satisfactionsurvey:duplicatesurveys',
            $this->get_context_for_dynamic_submission()
        );
    }

    /**
     * Perform the duplication.
     *
     * @return array {newsurveyids, createdcount}.
     */
    public function process_dynamic_submission(): array {
        $data = $this->get_data();
        $newids = (new survey_bulk_service())->duplicate_to_targets(
            (int) $data->surveyid,
            array_map('intval', (array) ($data->targetcourseids ?? [])),
            array_map('intval', (array) ($data->targetcategoryids ?? []))
        );
        return ['newsurveyids' => array_values($newids), 'createdcount' => count($newids)];
    }

    /**
     * At least one course or course category must be selected.
     *
     * @param mixed $data Data.
     * @param mixed $files Files.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (empty($data['targetcourseids']) && empty($data['targetcategoryids'])) {
            $errors['targetcourseids'] = get_string('duplicate_targetrequired', 'mod_satisfactionsurvey');
        }
        return $errors;
    }

    /**
     * No prefill needed - this is a one-shot action form.
     */
    public function set_data_for_dynamic_submission(): void {
        $surveyid = $this->optional_param('surveyid', 0, PARAM_INT);
        $this->set_data(['surveyid' => $surveyid]);
    }

    /**
     * Fallback page.
     *
     * @return \moodle_url
     */
    protected function get_page_url_for_dynamic_submission(): \moodle_url {
        return new \moodle_url('/mod/satisfactionsurvey/dashboard.php');
    }
}
