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
 * Survey lifecycle status value object.
 *
 * DRAFT -> OPEN -> BLOCKING -> CLOSED, driven by the survey date window.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class survey_status {
    /** @var int Survey not yet open (before opendate). */
    public const DRAFT = 0;

    /** @var int Survey accepting responses, no course blocking yet. */
    public const OPEN = 1;

    /** @var int Survey accepting responses AND blocking related courses. */
    public const BLOCKING = 2;

    /** @var int Survey closed, no responses accepted. */
    public const CLOSED = 3;

    /** @var int[] All valid status codes. */
    public const ALL = [self::DRAFT, self::OPEN, self::BLOCKING, self::CLOSED];

    /** @var int The wrapped status code. */
    private int $code;

    /**
     * Constructor.
     *
     * @param int $code One of the status constants.
     * @throws coding_exception If the code is invalid.
     */
    public function __construct(int $code) {
        if (!in_array($code, self::ALL, true)) {
            throw new coding_exception('Invalid survey status code: ' . $code);
        }
        $this->code = $code;
    }

    /**
     * Compute the effective status from the date window at a given moment.
     *
     * This is the single source of truth for status transitions. The stored
     * status column is a materialisation maintained by the scheduled task and
     * must never disagree with this computation for longer than one cron run.
     *
     * @param int $opendate Open timestamp.
     * @param int $blockdate Block timestamp.
     * @param int $closedate Close timestamp.
     * @param int|null $now Reference time, defaults to time().
     * @return self
     */
    public static function compute($opendate, $blockdate, $closedate, $now = null): self {
        $opendate = (int) $opendate;
        $blockdate = (int) $blockdate;
        $closedate = (int) $closedate;
        $now = (int) ($now ?? time());
        if ($closedate > 0 && $now >= $closedate) {
            return new self(self::CLOSED);
        }
        if ($blockdate > 0 && $now >= $blockdate) {
            return new self(self::BLOCKING);
        }
        if ($opendate > 0 && $now >= $opendate) {
            return new self(self::OPEN);
        }
        return new self(self::DRAFT);
    }

    /**
     * Get the raw status code.
     *
     * @return int
     */
    public function code(): int {
        return $this->code;
    }

    /**
     * Whether the survey currently accepts responses.
     *
     * @return bool
     */
    public function accepts_responses(): bool {
        return $this->code === self::OPEN || $this->code === self::BLOCKING;
    }

    /**
     * Whether the survey participates in course blocking.
     *
     * @param bool $keepblockafterclose Site setting: closed surveys keep blocking.
     * @return bool
     */
    public function is_blocking(bool $keepblockafterclose = false): bool {
        if ($this->code === self::BLOCKING) {
            return true;
        }
        return $keepblockafterclose && $this->code === self::CLOSED;
    }

    /**
     * Language string identifier for this status.
     *
     * @return string e.g. 'status_open' resolved in the plugin lang file.
     */
    public function get_string_identifier(): string {
        return match ($this->code) {
            self::DRAFT => 'status_draft',
            self::OPEN => 'status_open',
            self::BLOCKING => 'status_blocking',
            self::CLOSED => 'status_closed',
        };
    }

    /**
     * Bootstrap contextual colour for badges.
     *
     * @return string
     */
    public function get_badge_class(): string {
        return match ($this->code) {
            self::DRAFT => 'secondary',
            self::OPEN => 'success',
            self::BLOCKING => 'warning',
            self::CLOSED => 'dark',
        };
    }
}
