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
use mod_satisfactionsurvey\entity\question_option;
use MoodleQuickForm;

/**
 * Likert scale question type: labelled ordered agreement options.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class likert extends singlechoice {
    /**
     * Type identifier.
     *
     * @return string
     */
    public function get_name(): string {
        return 'likert';
    }

    /**
     * Default 5-point agreement scale, editable in the matrix builder.
     *
     * @return question_option[]
     */
    public function default_options(): array {
        $labels = [
            1 => get_string('likert1', 'mod_satisfactionsurvey'),
            2 => get_string('likert2', 'mod_satisfactionsurvey'),
            3 => get_string('likert3', 'mod_satisfactionsurvey'),
            4 => get_string('likert4', 'mod_satisfactionsurvey'),
            5 => get_string('likert5', 'mod_satisfactionsurvey'),
        ];
        $options = [];
        foreach ($labels as $value => $label) {
            $option = new question_option();
            $option->label = $label;
            $option->value = (string) $value;
            $option->sortorder = $value - 1;
            $options[] = $option;
        }
        return $options;
    }

    /**
     * Horizontal radio row (Likert presentation).
     *
     * @param MoodleQuickForm $mform The form.
     * @param question $question The question.
     */
    public function add_form_element(MoodleQuickForm $mform, question $question): void {
        $name = $this->element_name($question);
        $radios = [];
        foreach ($this->options_menu($question) as $value => $label) {
            $radios[] = $mform->createElement(
                'radio',
                $name,
                '',
                $label,
                $value,
                ['class' => 'satisfactionsurvey-likert-option']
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
     * Template name.
     *
     * @return string
     */
    public function get_template(): string {
        return 'mod_satisfactionsurvey/question/likert';
    }
}
