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

use mod_satisfactionsurvey\entity\question;
use mod_satisfactionsurvey\entity\question_option;
use mod_satisfactionsurvey\entity\value\question_type;
use mod_satisfactionsurvey\local\question_type_registry;
use mod_satisfactionsurvey\repository\question_repository;
use mod_satisfactionsurvey\service\question_builder;

/**
 * Create/edit form for a single question (used inside the builder modal via
 * the Fragment API, and as a standalone fallback).
 *
 * Custom data: ['surveyid' => int, 'cmid' => int, 'question' => ?question].
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class question_form extends \core_form\dynamic_form {
    /**
     * Define the form fields.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $questionid = $this->optional_param('id', 0, PARAM_INT);

        $mform->addElement('hidden', 'id', $questionid);
        $mform->setType('id', PARAM_INT);
        $mform->addElement(
            'hidden',
            'surveyid',
            $this->optional_param('surveyid', 0, PARAM_INT)
        );
        $mform->setType('surveyid', PARAM_INT);
        $mform->addElement(
            'hidden',
            'cmid',
            $this->optional_param('cmid', 0, PARAM_INT)
        );
        $mform->setType('cmid', PARAM_INT);

        $palette = question_type_registry::get_palette();
        // Retain legacy scale types in the edit form even though they are no
        // longer offered when creating new questions.
        if ($questionid > 0) {
            $existing = (new question_repository())->get_by_id($questionid);
            if (
                question_type_registry::is_valid($existing->qtype)
                    && !isset($palette[$existing->qtype])
            ) {
                $palette[$existing->qtype] = get_string(
                    'qtype_' . $existing->qtype,
                    'mod_satisfactionsurvey'
                );
            }
        }
        $mform->addElement(
            'select',
            'qtype',
            get_string('qtype', 'mod_satisfactionsurvey'),
            $palette
        );
        $mform->setDefault(
            'qtype',
            $this->optional_param('qtype', question_type::LIKERT, PARAM_ALPHANUM)
        );
        if ($questionid > 0) {
            $mform->freeze('qtype'); // Changing the type of answered data is unsafe.
        }

        $mform->addElement(
            'text',
            'name',
            get_string('questionname', 'mod_satisfactionsurvey'),
            ['size' => 64]
        );
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule(
            'name',
            get_string('maximumchars', '', 255),
            'maxlength',
            255,
            'client'
        );

        // Optional section heading: consecutive questions sharing the
        // same section name are grouped under one heading on the
        // student-facing response form (see response_form.php), the
        // same way Google Forms groups questions into sections. Leaving
        // this empty (the default for every question created before this
        // feature existed) keeps the question ungrouped, exactly as
        // before.
        $mform->addElement(
            'text',
            'sectionname',
            get_string('sectionname', 'mod_satisfactionsurvey'),
            ['size' => 64]
        );
        $mform->setType('sectionname', PARAM_TEXT);
        $mform->addHelpButton('sectionname', 'sectionname', 'mod_satisfactionsurvey');

        $mform->addElement(
            'textarea',
            'description',
            get_string('description'),
            ['rows' => 3, 'cols' => 60]
        );
        $mform->setType('description', PARAM_CLEANHTML);

        $mform->addElement(
            'text',
            'helptext',
            get_string('questionhelp', 'mod_satisfactionsurvey'),
            ['size' => 64]
        );
        $mform->setType('helptext', PARAM_TEXT);

        $mform->addElement(
            'text',
            'placeholder',
            get_string('questionplaceholder', 'mod_satisfactionsurvey'),
            ['size' => 64]
        );
        $mform->setType('placeholder', PARAM_TEXT);

        $mform->addElement(
            'advcheckbox',
            'required',
            get_string('questionrequired', 'mod_satisfactionsurvey')
        );

        // Options: one per line, "value|label" or just "label".
        $mform->addElement(
            'textarea',
            'optionslist',
            get_string('optionslist', 'mod_satisfactionsurvey'),
            ['rows' => 6, 'cols' => 60]
        );
        $mform->setType('optionslist', PARAM_TEXT);
        $mform->addHelpButton('optionslist', 'optionslist', 'mod_satisfactionsurvey');
        foreach (question_type::ALL as $type) {
            if (!in_array($type, question_type::OPTION_TYPES, true)) {
                $mform->hideIf('optionslist', 'qtype', 'eq', $type);
            }
        }

        // Per-type configuration.
        $mform->addElement(
            'text',
            'cfg_maxlength',
            get_string('cfg_maxlength', 'mod_satisfactionsurvey'),
            ['size' => 8]
        );
        $mform->setType('cfg_maxlength', PARAM_INT);
        $mform->setDefault('cfg_maxlength', 255);
        foreach (question_type::ALL as $type) {
            if (
                !in_array($type, [question_type::SHORTTEXT, question_type::LONGTEXT,
                    question_type::COMMENT], true)
            ) {
                $mform->hideIf('cfg_maxlength', 'qtype', 'eq', $type);
            }
        }

        $mform->addElement(
            'text',
            'cfg_min',
            get_string('cfg_min', 'mod_satisfactionsurvey'),
            ['size' => 8]
        );
        $mform->setType('cfg_min', PARAM_FLOAT);
        $mform->setDefault('cfg_min', 0);
        $mform->addElement(
            'text',
            'cfg_max',
            get_string('cfg_max', 'mod_satisfactionsurvey'),
            ['size' => 8]
        );
        $mform->setType('cfg_max', PARAM_FLOAT);
        $mform->setDefault('cfg_max', 100);
        foreach (question_type::ALL as $type) {
            if ($type !== question_type::NUMERIC) {
                $mform->hideIf('cfg_min', 'qtype', 'eq', $type);
                $mform->hideIf('cfg_max', 'qtype', 'eq', $type);
            }
        }

        foreach (['cfg_minlabel', 'cfg_maxlabel'] as $field) {
            $mform->addElement(
                'text',
                $field,
                get_string(
                    $field === 'cfg_minlabel' ? 'scaleminlabel' : 'scalemaxlabel',
                    'mod_satisfactionsurvey'
                ),
                ['size' => 40]
            );
            $mform->setType($field, PARAM_TEXT);
            $mform->setDefault($field, get_string(
                $field === 'cfg_minlabel' ? 'scaleminlabel' : 'scalemaxlabel',
                'mod_satisfactionsurvey'
            ));
            foreach (question_type::ALL as $type) {
                if (!in_array($type, [question_type::SCALE5, question_type::SCALE10], true)) {
                    $mform->hideIf($field, 'qtype', 'eq', $type);
                }
            }
        }

        $mform->addElement(
            'text',
            'cfg_stars',
            get_string('cfg_stars', 'mod_satisfactionsurvey'),
            ['size' => 4]
        );
        $mform->setType('cfg_stars', PARAM_INT);
        $mform->setDefault('cfg_stars', 5);
        foreach (question_type::ALL as $type) {
            if ($type !== question_type::STARS) {
                $mform->hideIf('cfg_stars', 'qtype', 'eq', $type);
            }
        }

        $mform->addElement(
            'text',
            'cfg_minselect',
            get_string('cfg_minselect', 'mod_satisfactionsurvey'),
            ['size' => 4]
        );
        $mform->setType('cfg_minselect', PARAM_INT);
        $mform->setDefault('cfg_minselect', 0);
        $mform->addElement(
            'text',
            'cfg_maxselect',
            get_string('cfg_maxselect', 'mod_satisfactionsurvey'),
            ['size' => 4]
        );
        $mform->setType('cfg_maxselect', PARAM_INT);
        $mform->setDefault('cfg_maxselect', 0);
        foreach (question_type::ALL as $type) {
            if ($type !== question_type::MULTICHOICE) {
                $mform->hideIf('cfg_minselect', 'qtype', 'eq', $type);
                $mform->hideIf('cfg_maxselect', 'qtype', 'eq', $type);
            }
        }

        // ModalForm owns the single Save/Cancel footer. Adding buttons here
        // creates a second submission path and may produce an undefined error.
    }

    /**
     * Options are mandatory for option-based types; numeric range coherence.
     *
     * @param array $data Submitted data.
     * @param array $files Submitted files.
     * @return array Errors keyed by element name.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (trim((string) ($data['name'] ?? '')) === '') {
            $errors['name'] = get_string('required');
        }

        $qtype = (string) ($data['qtype'] ?? '');
        if (!question_type_registry::is_valid($qtype)) {
            $errors['qtype'] = get_string(
                'err_invalidquestiontype',
                'mod_satisfactionsurvey'
            );
            return $errors;
        }

        $type = new question_type($qtype);
        if (
            $type->has_options()
                && count(self::parse_options((string) ($data['optionslist'] ?? ''))) < 2
        ) {
            $errors['optionslist'] = get_string(
                'err_optionsrequired',
                'mod_satisfactionsurvey'
            );
        }
        if ($type->has_options()) {
            $seen = [];
            foreach (self::parse_options((string) ($data['optionslist'] ?? '')) as $option) {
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
        if (
            $qtype === question_type::NUMERIC
                && (float) ($data['cfg_max'] ?? 0) <= (float) ($data['cfg_min'] ?? 0)
        ) {
            $errors['cfg_max'] = get_string('err_rangeorder', 'mod_satisfactionsurvey');
        }
        return $errors;
    }

    /**
     * Build a question entity from validated form data.
     *
     * @param \stdClass $data Validated data from get_data().
     * @return question
     */
    public static function to_entity(\stdClass $data): question {
        $question = new question();
        $question->id = (int) $data->id;
        $question->surveyid = (int) $data->surveyid;
        $question->qtype = (string) $data->qtype;
        $question->name = trim((string) $data->name);
        $question->description = trim((string) ($data->description ?? '')) ?: null;
        $question->helptext = trim((string) ($data->helptext ?? '')) ?: null;
        $question->placeholder = trim((string) ($data->placeholder ?? '')) ?: null;
        $question->sectionname = trim((string) ($data->sectionname ?? '')) ?: null;
        $question->required = empty($data->required) ? 0 : 1;
        $question->config = self::build_config($data);
        $question->options = self::parse_options((string) ($data->optionslist ?? ''));
        return $question;
    }

    /**
     * Map cfg_* fields into the per-type config array.
     *
     * @param \stdClass $data Validated data.
     * @return array
     */
    private static function build_config(\stdClass $data): array {
        return match ((string) $data->qtype) {
            question_type::SHORTTEXT, question_type::LONGTEXT, question_type::COMMENT =>
                ['maxlength' => (int) $data->cfg_maxlength],
            question_type::NUMERIC =>
                ['min' => (float) $data->cfg_min, 'max' => (float) $data->cfg_max, 'step' => 1],
            question_type::SCALE5, question_type::SCALE10 =>
                ['minlabel' => trim((string) ($data->cfg_minlabel ?? '')),
                 'maxlabel' => trim((string) ($data->cfg_maxlabel ?? ''))],
                question_type::STARS =>
                ['max' => max(2, min(10, (int) $data->cfg_stars))],
                question_type::MULTICHOICE =>
                ['minselect' => (int) $data->cfg_minselect,
                 'maxselect' => (int) $data->cfg_maxselect],
                default => [],
        };
    }

    /**
     * Parse the "one option per line" textarea into option entities.
     *
     * Each line is "value|label" or just "label" (value = 1-based position).
     *
     * @param string $raw Textarea content.
     * @return question_option[]
     */
    public static function parse_options(string $raw): array {
        $options = [];
        $index = 0;
        foreach (preg_split('/\R/u', $raw) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $option = new question_option();
            if (str_contains($line, '|')) {
                [$value, $label] = array_map('trim', explode('|', $line, 2));
                $option->value = clean_param($value, PARAM_TEXT);
                $option->label = clean_param($label, PARAM_TEXT);
            } else {
                $option->value = (string) ($index + 1);
                $option->label = clean_param($line, PARAM_TEXT);
            }
            $option->sortorder = $index++;
            $options[] = $option;
        }
        return $options;
    }

    /**
     * Context of the dynamic submission: the course module.
     *
     * @return \context
     */
    protected function get_context_for_dynamic_submission(): \context {
        $cmid = $this->optional_param('cmid', 0, PARAM_INT);
        return \context_module::instance($cmid);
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
     * Persist the question. Ownership is verified against the course module.
     *
     * @return array Result payload for the JS caller.
     */
    public function process_dynamic_submission(): array {
        $data = $this->get_data();
        if (!$data) {
            throw new \moodle_exception(
                'err_invalidanswers',
                'mod_satisfactionsurvey'
            );
        }
        [, $cm] = get_course_and_cm_from_cmid((int) $data->cmid, 'satisfactionsurvey');
        if ((int) $data->surveyid !== (int) $cm->instance) {
            throw new \coding_exception('Survey/module mismatch.');
        }
        $question = self::to_entity($data);
        if ($question->id > 0) {
            // Guard: the edited question must belong to this survey, and the
            // frozen qtype must be preserved from the stored record.
            $existing = (new question_repository())->get_by_id($question->id);
            if ($existing->surveyid !== $question->surveyid) {
                throw new \coding_exception('Question does not belong to this survey.');
            }
            $question->qtype = $existing->qtype;
            $question->sortorder = $existing->sortorder;
        }
        try {
            $question = (new question_builder())->save($question);
        } catch (\Throwable $exception) {
            throw new \moodle_exception(
                'err_questionsave',
                'mod_satisfactionsurvey',
                '',
                null,
                $exception->getMessage()
            );
        }
        return ['questionid' => $question->id];
    }

    /**
     * Prefill when editing an existing question.
     */
    public function set_data_for_dynamic_submission(): void {
        $questionid = $this->optional_param('id', 0, PARAM_INT);
        if ($questionid > 0) {
            $question = (new question_repository())->get_by_id($questionid);
            $this->set_data_from_question($question);
            $this->set_data([
                'id' => $question->id,
                'surveyid' => $question->surveyid,
                'cmid' => $this->optional_param('cmid', 0, PARAM_INT),
            ]);
        }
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

    /**
     * Prefill the form from an existing question entity.
     *
     * @param question $question The question.
     */
    public function set_data_from_question(question $question): void {
        $lines = array_map(
            static fn(question_option $option) => $option->value . '|' . $option->label,
            $question->options
        );
        $this->set_data([
            'id' => $question->id,
            'qtype' => $question->qtype,
            'name' => $question->name,
            'description' => $question->description,
            'helptext' => $question->helptext,
            'placeholder' => $question->placeholder,
            'sectionname' => $question->sectionname,
            'required' => $question->required,
            'optionslist' => implode("\n", $lines),
            'cfg_maxlength' => $question->get_config('maxlength', 255),
            'cfg_min' => $question->get_config('min', 0),
            'cfg_max' => $question->get_config('max', 100),
            'cfg_minlabel' => $question->get_config('minlabel', ''),
            'cfg_maxlabel' => $question->get_config('maxlabel', ''),
            'cfg_stars' => $question->get_config('max', 5),
            'cfg_minselect' => $question->get_config('minselect', 0),
            'cfg_maxselect' => $question->get_config('maxselect', 0),
        ]);
    }
}
