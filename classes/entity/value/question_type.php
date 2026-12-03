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
 * Question type value object: validates and wraps a supported type.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class question_type {
    /** @var string Scale 1-5. */
    public const SCALE5 = 'scale5';
    /** @var string Scale 1-10. */
    public const SCALE10 = 'scale10';
    /** @var string Likert scale with labelled options. */
    public const LIKERT = 'likert';
    /** @var string Yes / No. */
    public const YESNO = 'yesno';
    /** @var string Single choice (radio). */
    public const SINGLECHOICE = 'singlechoice';
    /** @var string Multiple choice (checkboxes). */
    public const MULTICHOICE = 'multichoice';
    /** @var string Dropdown select. */
    public const DROPDOWN = 'dropdown';
    /** @var string Star rating. */
    public const STARS = 'stars';
    /** @var string Short free text. */
    public const SHORTTEXT = 'shorttext';
    /** @var string Long free text. */
    public const LONGTEXT = 'longtext';
    /** @var string Comments (long text, always optional semantics). */
    public const COMMENT = 'comment';
    /** @var string Numeric rating with min/max. */
    public const NUMERIC = 'numeric';
    /** @var string Teacher dynamically selected from the owning course. */
    public const TEACHER = 'teacher';

    /** @var string[] All supported type identifiers. */
    public const ALL = [
        self::SCALE5, self::SCALE10, self::LIKERT, self::YESNO,
        self::SINGLECHOICE, self::MULTICHOICE, self::DROPDOWN, self::STARS,
        self::SHORTTEXT, self::LONGTEXT, self::COMMENT, self::NUMERIC,
        self::TEACHER,
    ];

    /** @var string[] Types whose answers map to a numeric value for statistics. */
    public const NUMERIC_TYPES = [
        self::SCALE5, self::SCALE10, self::LIKERT, self::YESNO,
        self::STARS, self::NUMERIC,
    ];

    /** @var string[] Types backed by editable option rows. */
    public const OPTION_TYPES = [
        self::LIKERT, self::SINGLECHOICE, self::MULTICHOICE, self::DROPDOWN,
    ];

    /** @var string The wrapped type identifier. */
    private string $type;

    /**
     * Constructor.
     *
     * @param string $type One of the ALL constants.
     * @throws coding_exception If the type is unknown.
     */
    public function __construct(string $type) {
        if (!in_array($type, self::ALL, true)) {
            throw new coding_exception('Unknown question type: ' . $type);
        }
        $this->type = $type;
    }

    /**
     * Get the type identifier.
     *
     * @return string
     */
    public function value(): string {
        return $this->type;
    }

    /**
     * Whether the answer produces a numeric value for aggregation.
     *
     * @return bool
     */
    public function is_numeric(): bool {
        return in_array($this->type, self::NUMERIC_TYPES, true);
    }

    /**
     * Whether the type is configured through option rows.
     *
     * @return bool
     */
    public function has_options(): bool {
        return in_array($this->type, self::OPTION_TYPES, true);
    }
}
