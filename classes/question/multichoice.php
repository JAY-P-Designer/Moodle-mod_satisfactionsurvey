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
 * Multiple choice (checkboxes) question type. Stores a JSON array of values.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class multichoice extends abstract_question_type {
    /**
     * Type identifier.
     *
     * @return string
     */
    public function get_name(): string {
        return 'multichoice';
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
     * Optional min/max selection constraints.
     *
     * @return array
     */
    public function default_config(): array {
        return ['minselect' => 0, 'maxselect' => 0];
    }

    /**
     * Checkbox group; data arrives as elementname[value] => 0|1.
     *
     * @param MoodleQuickForm $mform The form.
     * @param question $question The question.
     */
    public function add_form_element(MoodleQuickForm $mform, question $question): void {
        $name = $this->element_name($question);
        $checkboxes = [];
        foreach ($this->options_menu($question) as $value => $label) {
            $checkboxes[] = $mform->createElement(
                'advcheckbox',
                $name . '[' . $value . ']',
                '',
                $label
            );
        }
        $mform->addGroup(
            $checkboxes,
            $name . 'grp',
            format_string($question->name),
            '<br>',
            false
        );
        $this->decorate_element($mform, $question, $name . 'grp');
    }

    /**
     * Selected values from the raw checkbox array.
     *
     * @param mixed $value Raw value (array value => 0|1, or a plain list).
     * @param question $question The question.
     * @return string[]
     */
    private function selected(mixed $value, question $question): array {
        if (!is_array($value)) {
            return [];
        }
        $valid = array_keys($this->options_menu($question));
        $valid = array_map('strval', $valid);
        $islist = array_is_list($value);
        $selected = [];
        foreach ($value as $key => $item) {
            $candidate = $islist ? (string) $item : (string) $key;
            $checked = $islist ? true : !empty($item);
            if ($checked && in_array($candidate, $valid, true)) {
                $selected[] = $candidate;
            }
        }
        return array_values(array_unique($selected));
    }

    /**
     * Emptiness: no boxes ticked.
     *
     * @param mixed $value Raw value.
     * @return bool
     */
    public function is_empty_value(mixed $value): bool {
        if (!is_array($value)) {
            return $value === null || $value === '';
        }
        foreach ($value as $item) {
            if (!empty($item) || (is_string($item) && $item !== '')) {
                if ($item !== '0' && $item !== 0) {
                    return false;
                }
            }
        }
        return true;
    }

    /**
     * Required + min/max selection validation.
     *
     * @param mixed $value Raw value.
     * @param question $question The question.
     * @return string[]
     */
    public function validate(mixed $value, question $question): array {
        $selected = $this->selected($value, $question);
        if ($question->required && count($selected) === 0) {
            return [get_string('err_required', 'mod_satisfactionsurvey')];
        }
        if (count($selected) === 0) {
            return [];
        }
        $min = (int) $question->get_config('minselect', 0);
        $max = (int) $question->get_config('maxselect', 0);
        if ($min > 0 && count($selected) < $min) {
            return [get_string('err_minselect', 'mod_satisfactionsurvey', $min)];
        }
        if ($max > 0 && count($selected) > $max) {
            return [get_string('err_maxselect', 'mod_satisfactionsurvey', $max)];
        }
        return [];
    }

    /**
     * Store the selection as a JSON array.
     *
     * @param mixed $value Raw value.
     * @param question $question The question.
     * @return string
     */
    public function normalise(mixed $value, question $question): string {
        return json_encode($this->selected($value, $question), JSON_UNESCAPED_UNICODE);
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
        return 'mod_satisfactionsurvey/question/multichoice';
    }

    /**
     * Aggregation: how many respondents ticked each option.
     *
     * @param \mod_satisfactionsurvey\entity\answer[] $answers The answers.
     * @return array
     */
    public function aggregate(array $answers): array {
        $distribution = [];
        foreach ($answers as $answer) {
            $selected = json_decode((string) $answer->value, true);
            foreach ((array) $selected as $value) {
                $key = (string) $value;
                $distribution[$key] = ($distribution[$key] ?? 0) + 1;
            }
        }
        return ['count' => count($answers), 'distribution' => $distribution];
    }
}
