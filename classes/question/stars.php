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
 * Star rating question type (radio scale progressively enhanced to stars).
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class stars extends scale5 {
    /**
     * Type identifier.
     *
     * @return string
     */
    public function get_name(): string {
        return 'stars';
    }

    /**
     * Stars have a configurable maximum (default 5) and no extreme labels.
     *
     * @return array
     */
    public function default_config(): array {
        return ['max' => 5];
    }

    /**
     * Radio group with the stars CSS hook for the AMD enhancement.
     *
     * @param MoodleQuickForm $mform The form.
     * @param question $question The question.
     */
    public function add_form_element(MoodleQuickForm $mform, question $question): void {
        $this->max = max(2, min(10, (int) $question->get_config('max', 5)));
        $name = $this->element_name($question);
        $radios = [];
        for ($i = 1; $i <= $this->max; $i++) {
            $radios[] = $mform->createElement(
                'radio',
                $name,
                '',
                (string) $i,
                $i,
                ['class' => 'satisfactionsurvey-star-option', 'data-star' => $i]
            );
        }
        $mform->addGroup(
            $radios,
            $name . 'grp',
            format_string($question->name),
            ' ',
            false
        );
        $mform->setAttributes($mform->getAttributes()); // No-op keeps API explicit.
        $this->decorate_element($mform, $question, $name . 'grp');
    }

    /**
     * Validate against the configured maximum.
     *
     * @param mixed $value Raw value.
     * @param question $question The question.
     * @return string[]
     */
    public function validate(mixed $value, question $question): array {
        $this->max = max(2, min(10, (int) $question->get_config('max', 5)));
        return parent::validate($value, $question);
    }

    /**
     * Template context.
     *
     * @param question $question The question.
     * @return array
     */
    protected function export_extra(question $question): array {
        $this->max = max(2, min(10, (int) $question->get_config('max', 5)));
        return parent::export_extra($question) + ['stars' => true];
    }

    /**
     * Template name.
     *
     * @return string
     */
    public function get_template(): string {
        return 'mod_satisfactionsurvey/question/stars';
    }
}
