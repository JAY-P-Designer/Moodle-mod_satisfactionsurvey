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
use mod_satisfactionsurvey\entity\value\question_type;

/**
 * Recognise numeric Likert weights, visible numeric choices and established ordinal labels.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class choice_scoring {
    /** @var array Quality definition. */
    private const QUALITY = [
        'mau' => 1, 'ma' => 1, 'bad' => 1, 'poor' => 1,
        'razoavel' => 2, 'fair' => 2,
        'bom' => 3, 'boa' => 3, 'good' => 3,
        'muito bom' => 4, 'muito boa' => 4, 'very good' => 4,
        'excelente' => 5, 'excellent' => 5,
    ];
    /** @var array Satisfaction definition. */
    private const SATISFACTION = [
        'muito insatisfeito' => 1, 'muito insatisfeita' => 1, 'very dissatisfied' => 1,
        'insatisfeito' => 2, 'insatisfeita' => 2, 'dissatisfied' => 2,
        'nem satisfeito nem insatisfeito' => 3, 'nem satisfeita nem insatisfeita' => 3,
        'neutro' => 3, 'neutra' => 3, 'neutral' => 3,
        'satisfeito' => 4, 'satisfeita' => 4, 'satisfied' => 4,
        'muito satisfeito' => 5, 'muito satisfeita' => 5, 'very satisfied' => 5,
    ];
    /** @var array Agreement definition. */
    private const AGREEMENT = [
        'discordo totalmente' => 1, 'strongly disagree' => 1,
        'discordo' => 2, 'disagree' => 2,
        'nem concordo nem discordo' => 3, 'neutro' => 3, 'neutra' => 3, 'neutral' => 3,
        'concordo' => 4, 'agree' => 4,
        'concordo totalmente' => 5, 'strongly agree' => 5,
    ];
    /** @var array Unscored definition. */
    private const UNSCORED = [
        'nao se aplica', 'nao aplicavel', 'nao sei', 'sem opiniao', 'n/a', 'na',
        'not applicable', 'do not know', "don't know", 'no opinion',
    ];

    /**
     * Stored option value => score; null entries explicitly exclude nonresponses.
     * A null map means no safe numeric interpretation for this question.
     * Existing numeric Likert weights remain authoritative, including reverse scoring.
     *
     * @param question $question Question.
     * @return array<string, float|null>|null
     */
    public static function option_map(question $question): ?array {
        if (
            !in_array($question->qtype, [question_type::SINGLECHOICE, question_type::DROPDOWN,
                question_type::LIKERT], true) || !$question->options
        ) {
            return null;
        }
        $labels = [];
        $numeric = [];
        $allnumeric = true;
        $scoredcount = 0;
        foreach ($question->options as $option) {
            $key = (string) $option->value;
            if (array_key_exists($key, $labels)) {
                return null;
            }
            $label = self::label((string) $option->label);
            $labels[$key] = $label;
            if (in_array($label, self::UNSCORED, true)) {
                $numeric[$key] = null;
                continue;
            }
            $scoredcount++;
            if (is_numeric($key) && is_finite((float) $key)) {
                $numeric[$key] = (float) $key;
            } else {
                $allnumeric = false;
            }
        }
        if ($scoredcount < 2) {
            return null;
        }
        if ($allnumeric && $question->qtype === question_type::LIKERT) {
            return $numeric;
        }
        foreach ([self::QUALITY, self::SATISFACTION, self::AGREEMENT] as $scale) {
            $map = [];
            $scores = [];
            foreach ($labels as $key => $label) {
                if (in_array($label, self::UNSCORED, true)) {
                    $map[$key] = null;
                } else if (isset($scale[$label]) && !isset($scores[$scale[$label]])) {
                    $map[$key] = (float) $scale[$label];
                    $scores[$scale[$label]] = true;
                } else {
                    continue 2;
                }
            }
            if (count($scores) === 5) {
                return $map;
            }
        }
        // A numeric hidden option identifier is not evidence that a category is a rating.
        $visible = [];
        foreach ($labels as $key => $label) {
            if (in_array($label, self::UNSCORED, true)) {
                $visible[$key] = null;
            } else if (is_numeric($label) && is_finite((float) $label)) {
                $visible[$key] = (float) $label;
            } else {
                return null;
            }
        }
        return $visible;
    }

    /**
     * Numeric value.
     *
     * @param mixed $value
     * @param question $question
     * @return float|null
     */
    public static function numeric_value(mixed $value, question $question): ?float {
        if (!is_scalar($value)) {
            return null;
        }
        return self::option_map($question)[(string) $value] ?? null;
    }

    /**
     * Label.
     *
     * @param string $label
     * @return string
     */
    private static function label(string $label): string {
        $label = \core_text::strtolower(html_entity_decode(strip_tags($label), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $label = strtr($label, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a',
            'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o',
            'ú' => 'u', 'ü' => 'u', 'ç' => 'c']);
        return trim(preg_replace('/[\s\p{Z}]+/u', ' ', $label));
    }
}
