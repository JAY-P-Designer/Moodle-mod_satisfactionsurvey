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
 * Numeric rating question type with configurable min/max/step.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class numeric extends abstract_question_type {
    /**
     * Type identifier.
     *
     * @return string
     */
    public function get_name(): string {
        return 'numeric';
    }

    /**
     * Range configuration.
     *
     * @return array
     */
    public function default_config(): array {
        return ['min' => 0, 'max' => 100, 'step' => 1];
    }

    /**
     * Text input constrained by validation (portable across themes).
     *
     * @param MoodleQuickForm $mform The form.
     * @param question $question The question.
     */
    public function add_form_element(MoodleQuickForm $mform, question $question): void {
        $name = $this->element_name($question);
        $attributes = ['size' => 10,
            'inputmode' => 'decimal',
            'data-min' => $question->get_config('min', 0),
            'data-max' => $question->get_config('max', 100)];
        if ($question->placeholder !== null && $question->placeholder !== '') {
            $attributes['placeholder'] = format_string($question->placeholder);
        }
        $mform->addElement('text', $name, format_string($question->name), $attributes);
        $mform->setType($name, PARAM_RAW_TRIMMED);
        $this->decorate_element($mform, $question, $name);
    }

    /**
     * Numeric and range validation.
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
        $normalised = str_replace(',', '.', (string) $value);
        if (!is_numeric($normalised)) {
            return [get_string('err_notnumeric', 'mod_satisfactionsurvey')];
        }
        $number = (float) $normalised;
        $min = (float) $question->get_config('min', 0);
        $max = (float) $question->get_config('max', 100);
        if ($number < $min || $number > $max) {
            return [get_string(
                'err_outofrange',
                'mod_satisfactionsurvey',
                (object) ['min' => $min, 'max' => $max]
            )];
        }
        return [];
    }

    /**
     * Store the decimal-normalised number.
     *
     * @param mixed $value Raw value.
     * @param question $question The question.
     * @return string
     */
    public function normalise(mixed $value, question $question): string {
        return (string) (float) str_replace(',', '.', (string) $value);
    }

    /**
     * Numeric projection.
     *
     * @param mixed $value Raw value.
     * @param question $question The question.
     * @return float|null
     */
    public function numeric_value(mixed $value, question $question): ?float {
        return (float) str_replace(',', '.', (string) $value);
    }

    /**
     * Template context: range info.
     *
     * @param question $question The question.
     * @return array
     */
    protected function export_extra(question $question): array {
        return [
            'min' => $question->get_config('min', 0),
            'max' => $question->get_config('max', 100),
            'step' => $question->get_config('step', 1),
        ];
    }

    /**
     * Template name.
     *
     * @return string
     */
    public function get_template(): string {
        return 'mod_satisfactionsurvey/question/numeric';
    }

    /**
     * Numeric aggregation.
     *
     * @param \mod_satisfactionsurvey\entity\answer[] $answers The answers.
     * @return array
     */
    public function aggregate(array $answers): array {
        return $this->aggregate_numeric_values($this->numeric_values($answers));
    }
}
