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

defined('MOODLE_INTERNAL') || die();

require_once($GLOBALS['CFG']->libdir . '/formslib.php');

/**
 * Form for creating a real Likert matrix: one shared scale and several
 * statements. Internally each statement remains a normal question row, so
 * existing response, report, export and backup code stays compatible.
 *
 * Custom data: ['surveyid' => int, 'cmid' => int].
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class likert_matrix_form extends \core_form\dynamic_form {
    /**
     * Define the matrix form.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $mform->addElement('hidden', 'cmid', $this->optional_param('cmid', 0, PARAM_INT));
        $mform->setType('cmid', PARAM_INT);
        $mform->addElement(
            'hidden',
            'surveyid',
            $this->optional_param('surveyid', 0, PARAM_INT)
        );
        $mform->setType('surveyid', PARAM_INT);
        $mform->addElement('hidden', 'id', $this->optional_param('id', 0, PARAM_INT));
        $mform->setType('id', PARAM_INT);

        $mform->addElement(
            'static',
            'matrixintro',
            '',
            \html_writer::div(
                get_string('likertmatrix_intro', 'mod_satisfactionsurvey'),
                'alert alert-info mb-3'
            )
        );

        $mform->addElement(
            'text',
            'sectionname',
            get_string('likertmatrix_title', 'mod_satisfactionsurvey'),
            ['size' => 64]
        );
        $mform->setType('sectionname', PARAM_TEXT);
        $mform->addHelpButton('sectionname', 'likertmatrix_title', 'mod_satisfactionsurvey');

        $mform->addElement(
            'textarea',
            'statements',
            get_string('likertmatrix_statements', 'mod_satisfactionsurvey'),
            ['rows' => 7, 'cols' => 60]
        );
        $mform->setType('statements', PARAM_TEXT);
        $mform->addRule('statements', null, 'required', null, 'client');
        $mform->addHelpButton('statements', 'likertmatrix_statements', 'mod_satisfactionsurvey');

        $defaults = [];
        for ($value = 1; $value <= 5; $value++) {
            $defaults[] = $value . '|' . get_string('likert' . $value, 'mod_satisfactionsurvey');
        }
        $mform->addElement(
            'textarea',
            'optionslist',
            get_string('likertmatrix_scale', 'mod_satisfactionsurvey'),
            ['rows' => 6, 'cols' => 60]
        );
        $mform->setType('optionslist', PARAM_TEXT);
        $mform->setDefault('optionslist', implode("\n", $defaults));
        $mform->addRule('optionslist', null, 'required', null, 'client');
        $mform->addHelpButton('optionslist', 'likertmatrix_scale', 'mod_satisfactionsurvey');

        $mform->addElement(
            'select',
            'required',
            get_string('likertmatrix_required', 'mod_satisfactionsurvey'),
            [
                -1 => get_string('matrixrequired_keep', 'mod_satisfactionsurvey'),
                1 => get_string('yes'),
                0 => get_string('no'),
            ]
        );
        $mform->setType('required', PARAM_INT);
        $mform->setDefault('required', 1);

        // ModalForm supplies the Save and Cancel buttons in its footer.
    }

    /**
     * Validate that the matrix has at least two distinct statements and a
     * valid common scale with unique values.
     *
     * @param array $data Submitted data.
     * @param array $files Submitted files.
     * @return array
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $statements = $this->parse_statements((string) ($data['statements'] ?? ''));
        if (count($statements) < 2) {
            $errors['statements'] = get_string(
                'err_likertmatrixstatements',
                'mod_satisfactionsurvey'
            );
        } else if (max(array_map('strlen', $statements)) > 255) {
            $errors['statements'] = get_string(
                'err_likertmatrixmaxlength',
                'mod_satisfactionsurvey'
            );
        }

        $options = question_form::parse_options((string) ($data['optionslist'] ?? ''));
        $seen = [];
        if (count($options) < 2) {
            $errors['optionslist'] = get_string(
                'err_optionsrequired',
                'mod_satisfactionsurvey'
            );
        } else {
            foreach ($options as $option) {
                if (
                    $option->label === '' || $option->value === ''
                        || in_array($option->value, $seen, true)
                ) {
                    $errors['optionslist'] = get_string(
                        'err_optionsinvalid',
                        'mod_satisfactionsurvey'
                    );
                    break;
                }
                $seen[] = $option->value;
            }
        }
        $id = (int) ($data['id'] ?? 0);
        if ($id) {
            [, $cm] = get_course_and_cm_from_cmid((int) $data['cmid'], 'satisfactionsurvey');
            $builder = new question_builder();
            $rows = $builder->get_matrix($id, (int) $cm->instance);
            $errors += $builder->matrix_edit_errors($rows, $statements, $options);
        }
        return $errors;
    }

    /**
     * Save the entire matrix through the shared builder service.
     *
     * @return array Result payload for ModalForm.
     */
    public function process_dynamic_submission(): array {
        $data = $this->get_data();
        [, $cm] = get_course_and_cm_from_cmid(
            (int) $data->cmid,
            'satisfactionsurvey'
        );
        if ((int) $data->surveyid !== (int) $cm->instance) {
            throw new \coding_exception('Survey/module mismatch.');
        }

        $statements = $this->parse_statements((string) $data->statements);
        $options = question_form::parse_options((string) $data->optionslist);
        $sectionname = trim((string) ($data->sectionname ?? '')) ?: null;
        $required = (int) $data->required;
        if (!in_array($required, [-1, 0, 1], true)) {
            throw new \coding_exception('Invalid required setting.');
        }
        $saved = (new question_builder())->save_matrix(
            (int) $cm->instance,
            (int) $data->id,
            $statements,
            $options,
            $sectionname,
            $required
        );
        return ['questionids' => array_map(static fn($row) => $row->id, $saved), 'count' => 1];
    }

    /**
     * Matrix form runs at the owning module context.
     *
     * @return \context
     */
    protected function get_context_for_dynamic_submission(): \context {
        return \context_module::instance($this->optional_param('cmid', 0, PARAM_INT));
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
     * Seed the identifiers required by the fragment and submission calls.
     *
     * Dynamic forms require this method even when they do not edit an
     * existing record. Without it Moodle cannot instantiate the form and
     * the modal request fails before any field is rendered.
     */
    public function set_data_for_dynamic_submission(): void {
        $cmid = $this->optional_param('cmid', 0, PARAM_INT);
        [, $cm] = get_course_and_cm_from_cmid($cmid, 'satisfactionsurvey');
        $id = $this->optional_param('id', 0, PARAM_INT);
        $data = ['cmid' => $cmid, 'surveyid' => (int) $cm->instance, 'id' => $id, 'required' => 1];
        if ($id) {
            $rows = (new question_builder())->get_matrix($id, (int) $cm->instance);
            $data['sectionname'] = $rows[0]->sectionname;
            $data['statements'] = implode("\n", array_map(static fn($row) => $row->name, $rows));
            $data['optionslist'] = implode("\n", array_map(static fn($option) =>
                $option->value . '|' . $option->label, $rows[0]->options));
            $flags = array_unique(array_map(static fn($row) => (int) $row->required, $rows));
            $data['required'] = count($flags) === 1 ? reset($flags) : -1;
        }
        $this->set_data($data);
    }

    /**
     * Fallback URL when JavaScript is unavailable.
     *
     * @return \moodle_url
     */
    protected function get_page_url_for_dynamic_submission(): \moodle_url {
        return new \moodle_url('/mod/satisfactionsurvey/edit.php', [
            'id' => $this->optional_param('cmid', 0, PARAM_INT),
        ]);
    }

    /**
     * Parse non-empty statement lines, preserving the creator's wording.
     *
     * @param string $raw Raw textarea.
     * @return string[]
     */
    private function parse_statements(string $raw): array {
        $statements = [];
        foreach (preg_split('/\R/u', $raw) as $line) {
            $line = trim(clean_param($line, PARAM_TEXT));
            if ($line !== '' && !in_array($line, $statements, true)) {
                $statements[] = $line;
            }
        }
        return $statements;
    }
}
