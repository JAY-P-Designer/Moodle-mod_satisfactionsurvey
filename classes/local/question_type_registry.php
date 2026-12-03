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

namespace mod_satisfactionsurvey\local;

use coding_exception;
use mod_satisfactionsurvey\entity\value\question_type;
use mod_satisfactionsurvey\question as qtypes;
use mod_satisfactionsurvey\question\question_type_interface;

/**
 * Registry/factory mapping type identifiers to strategy instances.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class question_type_registry {
    /** @var array<string, class-string<question_type_interface>> Type map. */
    private const MAP = [
        question_type::SCALE5 => qtypes\scale5::class,
        question_type::SCALE10 => qtypes\scale10::class,
        question_type::LIKERT => qtypes\likert::class,
        question_type::YESNO => qtypes\yesno::class,
        question_type::SINGLECHOICE => qtypes\singlechoice::class,
        question_type::MULTICHOICE => qtypes\multichoice::class,
        question_type::DROPDOWN => qtypes\dropdown::class,
        question_type::STARS => qtypes\stars::class,
        question_type::SHORTTEXT => qtypes\shorttext::class,
        question_type::LONGTEXT => qtypes\longtext::class,
        question_type::COMMENT => qtypes\comment::class,
        question_type::NUMERIC => qtypes\numeric::class,
        question_type::TEACHER => qtypes\teacher::class,
    ];

    /** @var array<string, question_type_interface> Instance cache. */
    private static array $instances = [];

    /**
     * Whether a type identifier is recognised - use this to safely check
     * BEFORE calling get(), for any input that might not be a known type
     * (e.g. a legacy/malformed question row whose qtype is NULL or
     * blank), since get() itself throws for anything unrecognised.
     *
     * @param mixed $qtype Type identifier, or anything else entirely.
     * @return bool
     */
    public static function is_valid($qtype): bool {
        return is_string($qtype) && isset(self::MAP[$qtype]);
    }

    /**
     * Resolve the strategy for a type identifier.
     *
     * @param string $qtype Type identifier.
     * @return question_type_interface
     * @throws coding_exception For unknown types.
     */
    public static function get(string $qtype): question_type_interface {
        if (!isset(self::MAP[$qtype])) {
            throw new coding_exception('Unknown question type: ' . $qtype);
        }
        if (!isset(self::$instances[$qtype])) {
            $class = self::MAP[$qtype];
            self::$instances[$qtype] = new $class();
        }
        return self::$instances[$qtype];
    }

    /**
     * Every registered type, for the builder palette.
     *
     * @return array<string, string> type => localised name.
     */
    /**
     * Types no longer offered when ADDING a new question - kept fully
     * functional in MAP above (existing questions of these types still
     * render, validate, aggregate and export exactly as before), just
     * no longer shown in the palette going forward. "Escala 1-5" and
     * "Escala 1-10" were felt to be redundant next to "Escala Likert",
     * which now ships with a sensible 5-point default rating scale of
     * its own (see likert::default_config()) that a question creator
     * can still freely edit afterward - covering the same practical
     * need with one type instead of three.
     */
    private const HIDDEN_FROM_PALETTE = [
        question_type::SCALE5,
        question_type::SCALE10,
    ];

    /**
     * Get palette.
     *
     * @return array
     */
    public static function get_palette(): array {
        $palette = [];
        foreach (array_keys(self::MAP) as $qtype) {
            if (in_array($qtype, self::HIDDEN_FROM_PALETTE, true)) {
                continue;
            }
            $palette[$qtype] = get_string('qtype_' . $qtype, 'mod_satisfactionsurvey');
        }
        return $palette;
    }

    /**
     * Reset the instance cache (unit tests).
     */
    public static function reset(): void {
        self::$instances = [];
    }
}
