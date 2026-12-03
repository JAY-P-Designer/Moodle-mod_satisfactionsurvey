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

use mod_satisfactionsurvey\service\question_builder;

/**
 * Question import modal form (dynamic_form): upload a JSON, CSV or Moodle
 * Feedback XML file to reuse its questions.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_form extends \core_form\dynamic_form {
    /**
     * Define the form fields.
     */
    protected function definition(): void {
        $mform = $this->_form;

        $mform->addElement(
            'hidden',
            'cmid',
            $this->optional_param('cmid', 0, PARAM_INT)
        );
        $mform->setType('cmid', PARAM_INT);

        $mform->addElement(
            'filepicker',
            'importfile',
            get_string('importfile', 'mod_satisfactionsurvey'),
            null,
            [
                'maxbytes' => 1048576,
                'accepted_types' => ['.json', '.csv', '.xml'],
            ]
        );
        $mform->addRule('importfile', null, 'required');
        $mform->addHelpButton('importfile', 'importfile', 'mod_satisfactionsurvey');
    }

    /**
     * Context of the dynamic submission: the course module.
     *
     * @return \context
     */
    protected function get_context_for_dynamic_submission(): \context {
        return \context_module::instance(
            $this->optional_param('cmid', 0, PARAM_INT)
        );
    }

    /**
     * Access control for the dynamic submission.
     */
    protected function check_access_for_dynamic_submission(): void {
        require_capability(
            'mod/satisfactionsurvey:managequestions',
            $this->get_context_for_dynamic_submission()
        );
    }

    /**
     * Import the uploaded JSON, CSV or XML into this survey.
     *
     * @return array Result payload for the JS caller.
     */
    public function process_dynamic_submission(): array {
        $data = $this->get_data();
        [, $cm] = get_course_and_cm_from_cmid((int) $data->cmid, 'satisfactionsurvey');
        $content = $this->get_file_content('importfile');
        if ($content === false) {
            throw new \moodle_exception('err_importformat', 'mod_satisfactionsurvey');
        }
        $builder = new question_builder();
        $trimmed = ltrim($content, "\xEF\xBB\xBF \t\r\n");
        if (str_starts_with($trimmed, '{')) {
            $count = $builder->import_json((int) $cm->instance, $content);
        } else if (str_starts_with($trimmed, '<')) {
            $count = $builder->import_xml((int) $cm->instance, $content);
        } else {
            $count = $builder->import_csv((int) $cm->instance, $content);
        }
        return ['imported' => $count];
    }

    /**
     * Nothing to prefill for an import.
     */
    public function set_data_for_dynamic_submission(): void {
    }

    /**
     * Fallback page when JS is unavailable.
     *
     * @return \moodle_url
     */
    protected function get_page_url_for_dynamic_submission(): \moodle_url {
        return new \moodle_url(
            '/mod/satisfactionsurvey/edit.php',
            ['id' => $this->optional_param('cmid', 0, PARAM_INT)]
        );
    }
}
