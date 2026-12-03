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

namespace mod_satisfactionsurvey\entity;

use stdClass;

/**
 * Option entity for choice-based question types.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class question_option {
    /** @var int Record id, 0 while unsaved. */
    public $id = 0;

    /** @var int Owning question id. */
    public $questionid = 0;

    /** @var string Visible label. */
    public $label = '';

    /** @var string Stored value (numeric string for Likert mapping). */
    public $value = '';

    /** @var int Sort order. */
    public $sortorder = 0;

    /**
     * Hydrate from a database record.
     *
     * @param stdClass $record Row from satisfactionsurvey_option.
     * @return self
     */
    public static function from_record(stdClass $record): self {
        $option = new self();
        $option->id = (int) $record->id;
        $option->questionid = (int) $record->questionid;
        $option->label = (string) $record->label;
        $option->value = (string) $record->value;
        $option->sortorder = (int) $record->sortorder;
        return $option;
    }

    /**
     * Convert to a database record.
     *
     * @return stdClass
     */
    public function to_record(): stdClass {
        $record = new stdClass();
        $record->id = $this->id;
        $record->questionid = $this->questionid;
        $record->label = $this->label;
        $record->value = $this->value;
        $record->sortorder = $this->sortorder;
        return $record;
    }
}
