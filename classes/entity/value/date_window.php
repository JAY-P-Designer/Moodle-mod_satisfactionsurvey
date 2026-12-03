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

namespace mod_satisfactionsurvey\entity\value;

use coding_exception;

/**
 * Immutable open/block/close date window with ordering invariants.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class date_window {
    /**
     * Constructor enforcing the invariant open <= block <= close.
     *
     * A value of 0 means "not set" and is excluded from ordering checks.
     *
     * @param int $opendate Open timestamp (0 = immediately open once created).
     * @param int $blockdate Block timestamp (0 = never blocks).
     * @param int $closedate Close timestamp (0 = never closes).
     * @throws coding_exception On invariant violation.
     */
    public function __construct(
        /** @var int Open timestamp. */
        public $opendate,
        /** @var int Block timestamp. */
        public $blockdate,
        /** @var int Close timestamp. */
        public $closedate,
    ) {
        if ($opendate < 0 || $blockdate < 0 || $closedate < 0) {
            throw new coding_exception('Dates must be non-negative timestamps.');
        }
        if ($opendate && $blockdate && $blockdate < $opendate) {
            throw new coding_exception('Block date must not precede open date.');
        }
        if ($blockdate && $closedate && $closedate < $blockdate) {
            throw new coding_exception('Close date must not precede block date.');
        }
        if ($opendate && $closedate && $closedate < $opendate) {
            throw new coding_exception('Close date must not precede open date.');
        }
    }

    /**
     * Effective status of this window at a given time.
     *
     * @param int|null $now Reference time, defaults to time().
     * @return survey_status
     */
    public function status_at(?int $now = null): survey_status {
        return survey_status::compute($this->opendate, $this->blockdate, $this->closedate, $now);
    }
}
