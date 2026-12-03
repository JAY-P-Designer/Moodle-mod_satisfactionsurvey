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

namespace mod_satisfactionsurvey\question;

use mod_satisfactionsurvey\entity\question;
use MoodleQuickForm;

/**
 * Short free-text question type.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class shorttext extends abstract_question_type {
    /**
     * Type identifier.
     *
     * @return string
     */
    public function get_name(): string {
        return 'shorttext';
    }

    /**
     * Max length and optional validation pattern.
     *
     * @return array
     */
    public function default_config(): array {
        return ['maxlength' => 255, 'pattern' => ''];
    }

    /**
     * Text input with placeholder and maxlength.
     *
     * @param MoodleQuickForm $mform The form.
     * @param question $question The question.
     */
    public function add_form_element(MoodleQuickForm $mform, question $question): void {
        $name = $this->element_name($question);
        $attributes = [
            'maxlength' => (int) $question->get_config('maxlength', 255),
            'size' => 60,
        ];
        if ($question->placeholder !== null && $question->placeholder !== '') {
            $attributes['placeholder'] = format_string($question->placeholder);
        }
        $mform->addElement('text', $name, format_string($question->name), $attributes);
        $mform->setType($name, PARAM_TEXT);
        $this->decorate_element($mform, $question, $name);
    }

    /**
     * Length and optional regex validation.
     *
     * @param mixed $value Raw value.
     * @param question $question The question.
     * @return string[]
     */
    public function validate(mixed $value, question $question): array {
        $errors = parent::validate($value, $question);
        if ($errors || $this->is_empty_value($value)) {
            return $errors;
        }
        $text = (string) $value;
        $maxlength = (int) $question->get_config('maxlength', 255);
        if ($maxlength > 0 && \core_text::strlen($text) > $maxlength) {
            return [get_string('err_toolong', 'mod_satisfactionsurvey', $maxlength)];
        }
        $pattern = (string) $question->get_config('pattern', '');
        if ($pattern !== '' && @preg_match('/' . str_replace('/', '\/', $pattern) . '/u', $text) !== 1) {
            return [get_string('err_pattern', 'mod_satisfactionsurvey')];
        }
        return [];
    }

    /**
     * Sanitise and store the text.
     *
     * @param mixed $value Raw value.
     * @param question $question The question.
     * @return string
     */
    public function normalise(mixed $value, question $question): string {
        return clean_param(trim((string) $value), PARAM_TEXT);
    }

    /**
     * Template name.
     *
     * @return string
     */
    public function get_template(): string {
        return 'mod_satisfactionsurvey/question/shorttext';
    }
}
