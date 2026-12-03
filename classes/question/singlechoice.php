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
 * Single choice (radio) question type.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class singlechoice extends abstract_question_type {
    /**
     * Type identifier.
     *
     * @return string
     */
    public function get_name(): string {
        return 'singlechoice';
    }

    /**
     * Options are the core of this type.
     *
     * @return bool
     */
    public function supports_options(): bool {
        return true;
    }

    /**
     * Vertical radio list from the option rows.
     *
     * @param MoodleQuickForm $mform The form.
     * @param question $question The question.
     */
    public function add_form_element(MoodleQuickForm $mform, question $question): void {
        $name = $this->element_name($question);
        $radios = [];
        foreach ($this->options_menu($question) as $value => $label) {
            $radios[] = $mform->createElement('radio', $name, '', $label, $value);
        }
        $mform->addGroup(
            $radios,
            $name . 'grp',
            format_string($question->name),
            '<br>',
            false
        );
        $this->decorate_element($mform, $question, $name . 'grp');
    }

    /**
     * The submitted value must be one of the option values.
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
        if (!array_key_exists((string) $value, $this->options_menu($question))) {
            return [get_string('err_invalidvalue', 'mod_satisfactionsurvey')];
        }
        return [];
    }

    /**
     * Emptiness: option value '0' is legitimate.
     *
     * @param mixed $value Raw value.
     * @return bool
     */
    public function is_empty_value(mixed $value): bool {
        return $value === null || $value === '';
    }

    /**
     * Store the selected option value.
     *
     * @param mixed $value Raw value.
     * @param question $question The question.
     * @return string
     */
    public function normalise(mixed $value, question $question): string {
        return (string) $value;
    }

    /**
     * Numeric projection from declared weights or recognised ordinal labels.
     *
     * @param mixed $value Raw value.
     * @param question $question The question.
     * @return float|null
     */
    public function numeric_value(mixed $value, question $question): ?float {
        return \mod_satisfactionsurvey\local\choice_scoring::numeric_value($value, $question);
    }

    /**
     * Template context: options list.
     *
     * @param question $question The question.
     * @return array
     */
    protected function export_extra(question $question): array {
        $options = [];
        foreach ($question->options as $option) {
            $options[] = ['value' => $option->value,
                'label' => format_string($option->label)];
        }
        return ['options' => $options];
    }

    /**
     * Template name.
     *
     * @return string
     */
    public function get_template(): string {
        return 'mod_satisfactionsurvey/question/singlechoice';
    }

    /**
     * Aggregation: distribution per option value + numeric stats when mappable.
     *
     * @param \mod_satisfactionsurvey\entity\answer[] $answers The answers.
     * @return array
     */
    public function aggregate(array $answers): array {
        $distribution = [];
        foreach ($answers as $answer) {
            $key = (string) $answer->value;
            $distribution[$key] = ($distribution[$key] ?? 0) + 1;
        }
        $stats = $this->aggregate_numeric_values($this->numeric_values($answers));
        $stats['distribution'] = $distribution;
        return $stats;
    }
}
