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
 * Participation record: WHO answered a survey, never linked to WHAT.
 *
 * This is the single source of truth for pending/blocking calculations and
 * the mechanism that preserves anonymity of anonymous surveys.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class completion_record {
    /** @var int Record id, 0 while unsaved. */
    public $id = 0;

    /** @var int Survey id. */
    public $surveyid = 0;

    /** @var int User id. */
    public $userid = 0;

    /** @var int Completion timestamp. */
    public $timecompleted = 0;

    /**
     * Hydrate from a database record.
     *
     * @param stdClass $record Row from satisfactionsurvey_completed.
     * @return self
     */
    public static function from_record(stdClass $record): self {
        $completion = new self();
        $completion->id = (int) $record->id;
        $completion->surveyid = (int) $record->surveyid;
        $completion->userid = (int) $record->userid;
        $completion->timecompleted = (int) $record->timecompleted;
        return $completion;
    }

    /**
     * Convert to a database record.
     *
     * @return stdClass
     */
    public function to_record(): stdClass {
        $record = new stdClass();
        $record->id = $this->id;
        $record->surveyid = $this->surveyid;
        $record->userid = $this->userid;
        $record->timecompleted = $this->timecompleted;
        return $record;
    }
}
