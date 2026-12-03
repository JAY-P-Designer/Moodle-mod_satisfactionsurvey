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
 * Response header entity (one submission).
 *
 * When the owning survey is anonymous, userid MUST be 0 and anonhash holds a
 * random token that groups this submission's answers without ever being
 * derivable from the user identity.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class response {
    /** @var int Record id, 0 while unsaved. */
    public $id = 0;

    /** @var int Owning survey id. */
    public $surveyid = 0;

    /** @var int Responding user id, 0 for anonymous submissions. */
    public $userid = 0;

    /** @var string|null Random anonymity token. */
    public $anonhash = null;

    /** @var string|null Client IP (identified responses + site setting only). */
    public $ip = null;

    /** @var int Submission timestamp. */
    public $timecreated = 0;

    /** @var answer[] Answers keyed by question id. */
    public $answers = [];

    /**
     * Hydrate from a database record.
     *
     * @param stdClass $record Row from satisfactionsurvey_response.
     * @param answer[] $answers Answers keyed by question id.
     * @return self
     */
    public static function from_record(stdClass $record, array $answers = []): self {
        $response = new self();
        $response->id = (int) $record->id;
        $response->surveyid = (int) $record->surveyid;
        $response->userid = (int) $record->userid;
        $response->anonhash = $record->anonhash ?? null;
        $response->ip = $record->ip ?? null;
        $response->timecreated = (int) $record->timecreated;
        $response->answers = $answers;
        return $response;
    }

    /**
     * Convert to a database record (answers persisted separately).
     *
     * @return stdClass
     */
    public function to_record(): stdClass {
        $record = new stdClass();
        $record->id = $this->id;
        $record->surveyid = $this->surveyid;
        $record->userid = $this->userid;
        $record->anonhash = $this->anonhash;
        $record->ip = $this->ip;
        $record->timecreated = $this->timecreated;
        return $record;
    }
}
