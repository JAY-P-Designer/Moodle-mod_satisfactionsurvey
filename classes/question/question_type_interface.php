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
use renderer_base;
use stdClass;

/**
 * Strategy contract implemented by every question type.
 *
 * Adding a new type to the plugin means: one class implementing this
 * interface, one Mustache template, registration in the registry and two
 * language strings. Nothing else changes.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface question_type_interface {
    /**
     * The unique type identifier (matches question_type::* constants).
     *
     * @return string
     */
    public function get_name(): string;

    /**
     * Add this question to a Moodle form (dynamic response form).
     *
     * @param MoodleQuickForm $mform The form.
     * @param question $question The question.
     */
    public function add_form_element(MoodleQuickForm $mform, question $question): void;

    /**
     * Validate a raw submitted value.
     *
     * @param mixed $value Raw value from form or web service.
     * @param question $question The question.
     * @return string[] List of error messages, empty when valid.
     */
    public function validate(mixed $value, question $question): array;

    /**
     * Whether a raw value counts as "not answered".
     *
     * @param mixed $value Raw value.
     * @return bool
     */
    public function is_empty_value(mixed $value): bool;

    /**
     * Normalise a raw value into the string stored in answer.value.
     *
     * @param mixed $value Raw value (already validated).
     * @param question $question The question.
     * @return string
     */
    public function normalise(mixed $value, question $question): string;

    /**
     * Numeric projection of the value for statistics, null when not numeric.
     *
     * @param mixed $value Raw value (already validated).
     * @param question $question The question.
     * @return float|null
     */
    public function numeric_value(mixed $value, question $question): ?float;

    /**
     * Export the question for its Mustache template (builder preview,
     * report rendering).
     *
     * @param question $question The question.
     * @param renderer_base $output The renderer.
     * @return stdClass
     */
    public function export_for_template(question $question, renderer_base $output): stdClass;

    /**
     * Mustache template name (component-relative).
     *
     * @return string e.g. 'mod_satisfactionsurvey/question/scale'.
     */
    public function get_template(): string;

    /**
     * Whether the type is configured through option rows.
     *
     * @return bool
     */
    public function supports_options(): bool;

    /**
     * Default per-type config merged under saved config.
     *
     * @return array
     */
    public function default_config(): array;

    /**
     * Default option set created for new questions of this type.
     *
     * @return \mod_satisfactionsurvey\entity\question_option[]
     */
    public function default_options(): array;

    /**
     * Aggregate a set of answers into per-type statistics.
     *
     * @param \mod_satisfactionsurvey\entity\answer[] $answers The answers.
     * @return array Statistics payload (keys depend on the type).
     */
    public function aggregate(array $answers): array;
}
