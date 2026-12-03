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

use mod_satisfactionsurvey\entity\value\question_type;
use stdClass;

/**
 * Question entity.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class question {
    /** @var int Record id, 0 while unsaved. */
    public $id = 0;

    /** @var int Owning survey id. */
    public $surveyid = 0;

    /** @var string Question type identifier (question_type::*). */
    public $qtype = question_type::SCALE5;

    /** @var string Question text. */
    public $name = '';

    /** @var string|null Longer description below the question. */
    public $description = null;

    /** @var int Description format. */
    public $descriptionformat = FORMAT_HTML;

    /** @var string|null Help tooltip content. */
    public $helptext = null;

    /** @var string|null Placeholder for text inputs. */
    public $placeholder = null;

    /** @var string|null Optional section/group heading shown above this
     *  question on the response form, when it differs from the previous
     *  question's section - null/empty means "no section". */
    public $sectionname = null;

    /** @var int Required flag. */
    public $required = 0;

    /** @var int Sort order within the survey. */
    public $sortorder = 0;

    /** @var array Per-type configuration (decoded JSON). */
    public $config = [];

    /** @var int Creation timestamp. */
    public $timecreated = 0;

    /** @var int Modification timestamp. */
    public $timemodified = 0;

    /** @var question_option[] Options for choice-based types, ordered. */
    public $options = [];

    /**
     * Hydrate from a database record.
     *
     * @param stdClass $record Row from satisfactionsurvey_question.
     * @param question_option[] $options Ordered options.
     * @return self
     */
    public static function from_record(stdClass $record, array $options = []): self {
        $question = new self();
        $question->id = (int) $record->id;
        $question->surveyid = (int) $record->surveyid;
        $question->qtype = (string) $record->qtype;
        $question->name = (string) $record->name;
        $question->description = $record->description ?? null;
        $question->descriptionformat = (int) ($record->descriptionformat ?? FORMAT_HTML);
        $question->helptext = $record->helptext ?? null;
        $question->placeholder = $record->placeholder ?? null;
        $question->sectionname = $record->sectionname ?? null;
        $question->required = (int) $record->required;
        $question->sortorder = (int) $record->sortorder;
        $decoded = json_decode($record->config ?? '', true);
        $question->config = is_array($decoded) ? $decoded : [];
        $question->timecreated = (int) $record->timecreated;
        $question->timemodified = (int) $record->timemodified;
        $question->options = $options;
        return $question;
    }

    /**
     * Convert to a database record (options persisted separately).
     *
     * @return stdClass
     */
    public function to_record(): stdClass {
        $record = new stdClass();
        $record->id = $this->id;
        $record->surveyid = $this->surveyid;
        $record->qtype = $this->qtype;
        $record->name = $this->name;
        $record->description = $this->description;
        $record->descriptionformat = $this->descriptionformat;
        $record->helptext = $this->helptext;
        $record->placeholder = $this->placeholder;
        $record->sectionname = $this->sectionname;
        $record->required = $this->required;
        $record->sortorder = $this->sortorder;
        $record->config = json_encode($this->config, JSON_UNESCAPED_UNICODE);
        $record->timecreated = $this->timecreated;
        $record->timemodified = $this->timemodified;
        return $record;
    }

    /**
     * The question type value object.
     *
     * @return question_type
     */
    public function type(): question_type {
        return new question_type($this->qtype);
    }

    /**
     * Read one configuration value with a default.
     *
     * @param string $key Configuration key.
     * @param mixed $default Returned when the key is missing.
     * @return mixed
     */
    public function get_config(string $key, mixed $default = null): mixed {
        return $this->config[$key] ?? $default;
    }
}
