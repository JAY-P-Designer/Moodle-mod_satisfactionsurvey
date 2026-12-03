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
 * Answer entity: one answered question inside a response.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class answer {
    /** @var int Record id, 0 while unsaved. */
    public $id = 0;

    /** @var int Owning response id. */
    public $responseid = 0;

    /** @var int Answered question id. */
    public $questionid = 0;

    /** @var string|null Normalised value; multichoice stores a JSON array. */
    public $value = null;

    /** @var float|null Denormalised numeric value for aggregation. */
    public $numericvalue = null;

    /**
     * Hydrate from a database record.
     *
     * @param stdClass $record Row from satisfactionsurvey_answer.
     * @return self
     */
    public static function from_record(stdClass $record): self {
        $answer = new self();
        $answer->id = (int) $record->id;
        $answer->responseid = (int) $record->responseid;
        $answer->questionid = (int) $record->questionid;
        $answer->value = $record->value ?? null;
        $answer->numericvalue = isset($record->numericvalue)
            ? (float) $record->numericvalue : null;
        return $answer;
    }

    /**
     * Convert to a database record.
     *
     * @return stdClass
     */
    public function to_record(): stdClass {
        $record = new stdClass();
        $record->id = $this->id;
        $record->responseid = $this->responseid;
        $record->questionid = $this->questionid;
        $record->value = $this->value;
        $record->numericvalue = $this->numericvalue;
        return $record;
    }
}
