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
 * Long free-text question type.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class longtext extends shorttext {
    /**
     * Type identifier.
     *
     * @return string
     */
    public function get_name(): string {
        return 'longtext';
    }

    /**
     * Larger default limit.
     *
     * @return array
     */
    public function default_config(): array {
        return ['maxlength' => 5000, 'pattern' => ''];
    }

    /**
     * Textarea element.
     *
     * @param MoodleQuickForm $mform The form.
     * @param question $question The question.
     */
    public function add_form_element(MoodleQuickForm $mform, question $question): void {
        $name = $this->element_name($question);
        $attributes = ['rows' => 6, 'cols' => 60,
            'maxlength' => (int) $question->get_config('maxlength', 5000)];
        if ($question->placeholder !== null && $question->placeholder !== '') {
            $attributes['placeholder'] = format_string($question->placeholder);
        }
        $mform->addElement('textarea', $name, format_string($question->name), $attributes);
        $mform->setType($name, PARAM_TEXT);
        $this->decorate_element($mform, $question, $name);
    }

    /**
     * Template name.
     *
     * @return string
     */
    public function get_template(): string {
        return 'mod_satisfactionsurvey/question/longtext';
    }
}
