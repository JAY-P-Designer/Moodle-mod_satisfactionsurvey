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
 * Yes/No question type. Yes maps to 1, No to 0.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class yesno extends abstract_question_type {
    /**
     * Type identifier.
     *
     * @return string
     */
    public function get_name(): string {
        return 'yesno';
    }

    /**
     * Two radios: yes (1) and no (0).
     *
     * @param MoodleQuickForm $mform The form.
     * @param question $question The question.
     */
    public function add_form_element(MoodleQuickForm $mform, question $question): void {
        $name = $this->element_name($question);
        $radios = [
            $mform->createElement('radio', $name, '', get_string('yes'), 1),
            $mform->createElement('radio', $name, '', get_string('no'), 0),
        ];
        $mform->addGroup(
            $radios,
            $name . 'grp',
            format_string($question->name),
            ' ',
            false
        );
        $this->decorate_element($mform, $question, $name . 'grp');
    }

    /**
     * Only 0 or 1 are acceptable.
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
        if (!in_array((string) $value, ['0', '1'], true)) {
            return [get_string('err_invalidvalue', 'mod_satisfactionsurvey')];
        }
        return [];
    }

    /**
     * Emptiness: '0' is a valid answer (No), so only null/'' are empty.
     *
     * @param mixed $value Raw value.
     * @return bool
     */
    public function is_empty_value(mixed $value): bool {
        return $value === null || $value === '';
    }

    /**
     * Store '0' or '1'.
     *
     * @param mixed $value Raw value.
     * @param question $question The question.
     * @return string
     */
    public function normalise(mixed $value, question $question): string {
        return (string) (int) $value;
    }

    /**
     * Numeric projection: share of "yes" is then the mean.
     *
     * @param mixed $value Raw value.
     * @param question $question The question.
     * @return float|null
     */
    public function numeric_value(mixed $value, question $question): ?float {
        return (float) (int) $value;
    }

    /**
     * Template name.
     *
     * @return string
     */
    public function get_template(): string {
        return 'mod_satisfactionsurvey/question/yesno';
    }

    /**
     * Aggregation: yes/no counts and yes-rate.
     *
     * @param \mod_satisfactionsurvey\entity\answer[] $answers The answers.
     * @return array
     */
    public function aggregate(array $answers): array {
        $values = $this->numeric_values($answers);
        $stats = $this->aggregate_numeric_values($values);
        $yes = count(array_filter($values, static fn($v) => $v >= 1.0));
        $stats['yes'] = $yes;
        $stats['no'] = count($values) - $yes;
        return $stats;
    }
}
