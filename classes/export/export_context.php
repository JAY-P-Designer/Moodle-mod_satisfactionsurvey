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

namespace mod_satisfactionsurvey\export;

use mod_satisfactionsurvey\entity\question;
use mod_satisfactionsurvey\entity\survey;

/**
 * Immutable data package handed to every exporter, so all four formats
 * (Excel, CSV, PDF, print) render from exactly the same numbers.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class export_context {
    /**
     * Constructor.
     *
     * @param survey $survey The survey.
     * @param string $coursename Formatted course full name.
     * @param string|null $courseunit Formatted curricular unit, or null.
     * @param string|null $teachername Formatted teacher full name, or null.
     * @param question[] $questions Ordered questions.
     * @param array $statistics statistics_service::get_survey_statistics() payload.
     * @param array[] $indicators statistics_service::get_indicators() payload.
     * @param array[] $ranking statistics_service::get_question_ranking() payload.
     * @param array[] $tablerows One row per response: response number,
     *                respondent label, submitted date, selected teachers and
     *                question answers. Anonymous exports never expose the
     *                internal response database id.
     * @param string $institutionname Institutional name for the PDF header.
     * @param \stored_file[] $chartimages Uploaded chart PNGs, keyed by canvas id.
     */
    public function __construct(
        /** @var survey The survey. */
        public readonly survey $survey,
        /** @var string Course full name. */
        public readonly string $coursename,
        /** @var string|null Curricular unit. */
        public readonly ?string $courseunit,
        /** @var string|null Teacher full name. */
        public readonly ?string $teachername,
        /** @var question[] Ordered questions. */
        public readonly array $questions,
        /** @var array Aggregated statistics. */
        public readonly array $statistics,
        /** @var array[] Headline indicators. */
        public readonly array $indicators,
        /** @var array[] Question ranking. */
        public readonly array $ranking,
        /** @var array[] Full response table rows. */
        public readonly array $tablerows,
        /** @var string Institutional name. */
        public readonly string $institutionname,
        /** @var \stored_file[] Chart PNG snapshots keyed by canvas id. */
        public readonly array $chartimages = [],
    ) {
    }

    /**
     * Filesystem-safe base filename shared by every format: survey name
     * together with the course/discipline name, so files exported for
     * several surveys (e.g. same survey name reused across disciplines,
     * or several surveys downloaded into the same folder) never collide
     * or get confused with one another.
     *
     * @return string
     */
    public function base_filename(): string {
        return clean_filename(
            format_string($this->coursename, true) . ': ' . format_string($this->survey->name, true)
        );
    }
}
