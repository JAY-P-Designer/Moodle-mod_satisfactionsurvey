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

use mod_satisfactionsurvey\entity\question;

/**
 * Shared matrix boundaries for the editor and the response form.
 *
 * @package mod_satisfactionsurvey
 * @copyright 2026 Joaquim Pascoal Mulima Júnior
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class likert_matrix {
    /** Configuration key carried by every statement of a matrix. */
    public const KEY = 'matrixid';

    /**
     * Return an opaque identifier, also used when duplicating/importing.
     */
    public static function new_id(): string {
        return bin2hex(random_bytes(16));
    }

    /**
     * Compare display text without changing the stored wording.
     *
     * @param string $text Text.
     */
    private static function normalize(string $text): string {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text)));
    }

    /**
     * Ordered scale signature. Values are not normalized.
     *
     * @param question $question Question.
     */
    private static function scale(question $question): array {
        $menu = question_type_registry::get('likert')->get_options_menu($question);
        return array_map(static fn($label) => self::normalize((string) $label), $menu);
    }

    /**
     * Collect the consecutive matrix at an array position (zero-based input).
     *
     * @param array $questions Questions.
     * @param int $start Start.
     */
    public static function collect(array $questions, int $start): array {
        $first = $questions[$start];
        $group = [$first];
        if ($first->qtype !== 'likert' || count($first->options) < 2) {
            return $group;
        }
        $scale = self::scale($first);
        $section = self::normalize((string) $first->sectionname);
        $key = $first->config[self::KEY] ?? null;
        for ($i = $start + 1; $i < count($questions); $i++) {
            $next = $questions[$i];
            if (
                $next->qtype !== 'likert' || $next->surveyid !== $first->surveyid
                    || ($next->config[self::KEY] ?? null) !== $key
                    || self::normalize((string) $next->sectionname) !== $section
                    || self::scale($next) !== $scale
            ) {
                break;
            }
            $group[] = $next;
        }
        return $group;
    }

    /**
     * Each returned array represents one visible editor item. Accepts ID-keyed input.
     *
     * @param array $questions Questions.
     */
    public static function groups(array $questions): array {
        $questions = array_values($questions);
        $groups = [];
        for ($i = 0; $i < count($questions);) {
            $group = self::collect($questions, $i);
            $groups[] = $group;
            $i += count($group);
        }
        return $groups;
    }

    /**
     * Whether a visible item is a matrix, including a tagged single row.
     *
     * @param array $group Group.
     */
    public static function is_matrix(array $group): bool {
        return $group[0]->qtype === 'likert'
            && (count($group) > 1 || !empty($group[0]->config[self::KEY]));
    }
}
