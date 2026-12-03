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
 * Scale 1-5 question type.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scale5 extends abstract_question_type {
    /** @var int Scale maximum. */
    protected int $max = 5;

    /**
     * Type identifier.
     *
     * @return string
     */
    public function get_name(): string {
        return 'scale5';
    }

    /**
     * Default labels for the scale extremes.
     *
     * @return array
     */
    public function default_config(): array {
        return [
            'minlabel' => get_string('scaleminlabel', 'mod_satisfactionsurvey'),
            'maxlabel' => get_string('scalemaxlabel', 'mod_satisfactionsurvey'),
        ];
    }

    /**
     * Add a horizontal radio scale to the form.
     *
     * @param MoodleQuickForm $mform The form.
     * @param question $question The question.
     */
    public function add_form_element(MoodleQuickForm $mform, question $question): void {
        $name = $this->element_name($question);
        $minlabel = format_string((string) $question->get_config('minlabel', ''));
        $maxlabel = format_string((string) $question->get_config('maxlabel', ''));

        $radios = [];
        // The min/max end labels (e.g. "Insuficiente" / "Suficiente")
        // were previously only ever computed for reports/analysis - a
        // student answering the actual survey never saw them at all,
        // just bare numbers. Added here as plain 'static' elements
        // WITHIN the same group as the radios (not as separate form
        // elements of their own), so they render inline right next to
        // the 1 and the max number, Google Forms "linear scale"-style,
        // and stay part of the exact same fitem/card as the question
        // itself - no separate/orphaned row.
        if ($minlabel !== '') {
            $radios[] = $mform->createElement(
                'static',
                '',
                '',
                '<span class="satisfactionsurvey-scale-label satisfactionsurvey-scale-label-min">'
                . s($minlabel) . '</span>'
            );
        }
        for ($i = 1; $i <= $this->max; $i++) {
            $radios[] = $mform->createElement(
                'radio',
                $name,
                '',
                (string) $i,
                $i,
                ['class' => 'satisfactionsurvey-scale-option']
            );
        }
        if ($maxlabel !== '') {
            $radios[] = $mform->createElement(
                'static',
                '',
                '',
                '<span class="satisfactionsurvey-scale-label satisfactionsurvey-scale-label-max">'
                . s($maxlabel) . '</span>'
            );
        }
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
     * Range validation on top of the required check.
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
        $intvalue = (int) $value;
        if ((string) $intvalue !== (string) $value || $intvalue < 1 || $intvalue > $this->max) {
            return [get_string(
                'err_outofrange',
                'mod_satisfactionsurvey',
                (object) ['min' => 1, 'max' => $this->max]
            )];
        }
        return [];
    }

    /**
     * Store the integer as string.
     *
     * @param mixed $value Raw value.
     * @param question $question The question.
     * @return string
     */
    public function normalise(mixed $value, question $question): string {
        return (string) (int) $value;
    }

    /**
     * Numeric projection.
     *
     * @param mixed $value Raw value.
     * @param question $question The question.
     * @return float|null
     */
    public function numeric_value(mixed $value, question $question): ?float {
        return (float) (int) $value;
    }

    /**
     * Template context: the point list and extreme labels.
     *
     * @param question $question The question.
     * @return array
     */
    protected function export_extra(question $question): array {
        $points = [];
        for ($i = 1; $i <= $this->max; $i++) {
            $points[] = ['value' => $i, 'label' => (string) $i];
        }
        return [
            'points' => $points,
            'max' => $this->max,
            'minlabel' => format_string((string) $question->get_config('minlabel', '')),
            'maxlabel' => format_string((string) $question->get_config('maxlabel', '')),
        ];
    }

    /**
     * Template name (shared by both scales).
     *
     * @return string
     */
    public function get_template(): string {
        return 'mod_satisfactionsurvey/question/scale';
    }

    /**
     * Numeric aggregation plus per-point distribution.
     *
     * @param \mod_satisfactionsurvey\entity\answer[] $answers The answers.
     * @return array
     */
    public function aggregate(array $answers): array {
        $values = $this->numeric_values($answers);
        $stats = $this->aggregate_numeric_values($values);
        $distribution = array_fill(1, $this->max, 0);
        foreach ($values as $value) {
            $key = (int) $value;
            if (isset($distribution[$key])) {
                $distribution[$key]++;
            }
        }
        $stats['distribution'] = $distribution;
        return $stats;
    }
}
