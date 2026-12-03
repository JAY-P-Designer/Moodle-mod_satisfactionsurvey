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

use mod_satisfactionsurvey\entity\answer;
use mod_satisfactionsurvey\entity\question;
use MoodleQuickForm;
use renderer_base;
use stdClass;

/**
 * Shared behaviour for question type strategies.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class abstract_question_type implements question_type_interface {
    /**
     * Form element name for a question.
     *
     * @param question $question The question.
     * @return string
     */
    public function element_name(question $question): string {
        return 'q' . $question->id;
    }

    /**
     * Default: no option rows.
     *
     * @return bool
     */
    public function supports_options(): bool {
        return false;
    }

    /**
     * Default: no extra config.
     *
     * @return array
     */
    public function default_config(): array {
        return [];
    }

    /**
     * Default: no options.
     *
     * @return array
     */
    public function default_options(): array {
        return [];
    }

    /**
     * Default emptiness test.
     *
     * @param mixed $value Raw value.
     * @return bool
     */
    public function is_empty_value(mixed $value): bool {
        if (is_array($value)) {
            return count(array_filter($value, static fn($v) => $v !== '' && $v !== null && $v !== 0 && $v !== '0')) === 0
                && count(array_filter($value, static fn($v) => $v === '0' || $v === 0)) === 0;
        }
        return $value === null || $value === '';
    }

    /**
     * Default validation: required check only. Subclasses call parent first.
     *
     * @param mixed $value Raw value.
     * @param question $question The question.
     * @return string[]
     */
    public function validate(mixed $value, question $question): array {
        if ($question->required && $this->is_empty_value($value)) {
            return [get_string('err_required', 'mod_satisfactionsurvey')];
        }
        return [];
    }

    /**
     * Default: not numeric.
     *
     * @param mixed $value Raw value.
     * @param question $question The question.
     * @return float|null
     */
    public function numeric_value(mixed $value, question $question): ?float {
        return null;
    }

    /**
     * Common template context; subclasses extend via export_extra().
     *
     * @param question $question The question.
     * @param renderer_base $output The renderer.
     * @return stdClass
     */
    public function export_for_template(question $question, renderer_base $output): stdClass {
        $context = new stdClass();
        $context->id = $question->id;
        $context->qtype = $question->qtype;
        $context->elementname = $this->element_name($question);
        $context->name = format_string($question->name);
        $context->description = $question->description !== null && $question->description !== ''
            ? format_text($question->description, $question->descriptionformat) : null;
        $context->helptext = $question->helptext !== null && $question->helptext !== ''
            ? format_string($question->helptext) : null;
        $context->placeholder = $question->placeholder !== null
            ? format_string($question->placeholder) : null;
        $context->required = (bool) $question->required;
        foreach ($this->export_extra($question) as $key => $value) {
            $context->$key = $value;
        }
        return $context;
    }

    /**
     * Per-type template context additions.
     *
     * @param question $question The question.
     * @return array
     */
    protected function export_extra(question $question): array {
        return [];
    }

    /**
     * Default aggregation: response count only (free-text types).
     *
     * @param answer[] $answers The answers.
     * @return array
     */
    public function aggregate(array $answers): array {
        return ['count' => count($answers)];
    }

    /**
     * Welford single-pass numeric aggregation shared by numeric types.
     *
     * @param float[] $values Numeric values.
     * @return array count, mean, stddev (sample), min, max.
     */
    protected function aggregate_numeric_values(array $values): array {
        $count = count($values);
        if ($count === 0) {
            return ['count' => 0, 'mean' => null, 'stddev' => null,
                'min' => null, 'max' => null, 'mean_unrounded' => null, 'm2' => 0.0];
        }
        $mean = 0.0;
        $m2 = 0.0;
        $n = 0;
        foreach ($values as $value) {
            $n++;
            $delta = $value - $mean;
            $mean += $delta / $n;
            $m2 += $delta * ($value - $mean);
        }
        $stddev = $n > 1 ? sqrt($m2 / ($n - 1)) : 0.0;
        return [
            'count' => $count,
            'mean' => round($mean, 4),
            'mean_unrounded' => $mean,
            'm2' => $m2,
            'stddev' => round($stddev, 4),
            'min' => min($values),
            'max' => max($values),
        ];
    }

    /**
     * Extract numeric values from a set of answers.
     *
     * @param answer[] $answers The answers.
     * @return float[]
     */
    protected function numeric_values(array $answers): array {
        $values = [];
        foreach ($answers as $answer) {
            if ($answer->numericvalue !== null) {
                $values[] = (float) $answer->numericvalue;
            }
        }
        return $values;
    }

    /**
     * Attach description/help and the client-side required rule to the last
     * added form element.
     *
     * @param MoodleQuickForm $mform The form.
     * @param question $question The question.
     * @param string $elementname The element to decorate.
     */
    protected function decorate_element(
        MoodleQuickForm $mform,
        question $question,
        string $elementname
    ): void {
        if ($question->required) {
            $mform->addRule(
                $elementname,
                get_string('err_required', 'mod_satisfactionsurvey'),
                'required',
                null,
                'client'
            );
        }
    }

    /**
     * Public wrapper around options_menu() - used by response_form.php
     * to detect whether several consecutive questions share the exact
     * same set of options (needed to decide whether they can be merged
     * into one "Multiple choice grid" matrix, Google Forms-style).
     *
     * @param question $question The question.
     * @return array value => label
     */
    public function get_options_menu(question $question): array {
        return $this->options_menu($question);
    }

    /**
     * Options as a value => label menu.
     *
     * @param question $question The question.
     * @return array
     */
    protected function options_menu(question $question): array {
        $menu = [];
        foreach ($question->options as $option) {
            $menu[$option->value] = format_string($option->label);
        }
        return $menu;
    }
}
