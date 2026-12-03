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

use mod_satisfactionsurvey\entity\question;
use mod_satisfactionsurvey\entity\question_option;
use mod_satisfactionsurvey\entity\survey;
use mod_satisfactionsurvey\entity\value\question_type;
use mod_satisfactionsurvey\repository\question_repository;
use mod_satisfactionsurvey\repository\survey_repository;
use mod_satisfactionsurvey\question\teacher as teacher_question;
use mod_satisfactionsurvey\service\question_builder;
use mod_satisfactionsurvey\service\course_teacher_service;
use mod_satisfactionsurvey\service\submission_service;

/**
 * Data generator for mod_satisfactionsurvey tests.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_satisfactionsurvey_generator extends testing_module_generator {
    /**
     * Create a complete activity instance through Moodle's module API.
     *
     * @param array|stdClass|null $record Overrides.
     * @param array|null $options Core generator options.
     * @return stdClass Stored survey record.
     */
    public function create_instance($record = null, ?array $options = null): stdClass {
        $record = (array) ($record ?? []);
        $defaults = [
            'name' => 'Ausculta test survey',
            'intro' => 'Test survey introduction',
            'introformat' => FORMAT_HTML,
            'opendate' => time() - HOURSECS,
            'blockdate' => 0,
            'closedate' => 0,
            'mandatory' => 1,
            'blockscope' => 0,
            'singleresponse' => 1,
            'anonymous' => 1,
            'draftmode' => survey::DRAFT_BROWSER,
            'audience' => 0,
            'completionsubmit' => 0,
        ];
        // The plugin's own "availability" column shares its name with the
        // core restrict-access field. An empty conditions JSON stops core
        // from reading the plugin flag as an access restriction tree.
        $record['availabilityconditionsjson'] = $record['availabilityconditionsjson'] ?? '';
        $created = parent::create_instance((object) array_merge($defaults, $record), $options);
        $stored = $GLOBALS['DB']->get_record(
            'satisfactionsurvey',
            ['id' => $created->id],
            '*',
            MUST_EXIST
        );
        // Database drivers return every column as a string. Tests declare
        // strict types, so integer columns are cast to int to match the
        // plugin's typed APIs on every supported database.
        foreach ($GLOBALS['DB']->get_columns('satisfactionsurvey') as $name => $column) {
            if ($column->meta_type === 'I' || $column->meta_type === 'R') {
                if (isset($stored->$name)) {
                    $stored->$name = (int) $stored->$name;
                }
            }
        }
        $stored->cmid = (int) $created->cmid;
        return $stored;
    }

    /**
     * Create a question and any supplied options.
     *
     * @param int $surveyid Survey id.
     * @param array $data Question overrides.
     * @return question
     */
    public function create_question(int $surveyid, array $data = []): question {
        $item = new question();
        $item->surveyid = $surveyid;
        $item->qtype = (string) ($data['qtype'] ?? question_type::LIKERT);
        $item->name = (string) ($data['name'] ?? 'Test question');
        $item->description = $data['description'] ?? null;
        $item->descriptionformat = (int) ($data['descriptionformat'] ?? FORMAT_HTML);
        $item->helptext = $data['helptext'] ?? null;
        $item->placeholder = $data['placeholder'] ?? null;
        $item->sectionname = $data['sectionname'] ?? null;
        $item->required = empty($data['required']) ? 0 : 1;
        $item->config = (array) ($data['config'] ?? []);
        $item->sortorder = array_key_exists('sortorder', $data)
            ? (int) $data['sortorder']
            : (new question_repository())->next_sortorder($surveyid);

        foreach ((array) ($data['options'] ?? []) as $index => $rawoption) {
            if ($rawoption instanceof question_option) {
                $option = clone $rawoption;
                $option->id = 0;
            } else {
                $rawoption = (array) $rawoption;
                $option = new question_option();
                $option->label = (string) ($rawoption['label'] ?? ($index + 1));
                $option->value = (string) ($rawoption['value'] ?? ($index + 1));
            }
            $option->sortorder = (int) $index;
            $item->options[] = $option;
        }
        return (new question_builder())->save($item);
    }

    /**
     * Create a standard five-point Likert question.
     *
     * @param int $surveyid Survey id.
     * @param string $name Question text.
     * @param bool $required Required flag.
     * @return question
     */
    public function create_likert_question(
        int $surveyid,
        string $name = 'Test Likert question',
        bool $required = true
    ): question {
        return $this->create_question($surveyid, [
            'qtype' => question_type::LIKERT,
            'name' => $name,
            'required' => $required,
        ]);
    }

    /**
     * Create a question from a Behat "the following ... exist" table row.
     *
     * @param array $record Row data with surveyid, name and optional qtype/required.
     * @return question The stored question.
     */
    public function create_behat_question(array $record): question {
        $surveyid = (int) $record['surveyid'];
        unset($record['surveyid']);
        $record['qtype'] = (string) ($record['qtype'] ?? question_type::LIKERT);
        if (isset($record['required'])) {
            $record['required'] = (int) $record['required'];
        }
        return $this->create_question($surveyid, $record);
    }

    /**
     * Create a valid final response, filling omitted answers automatically.
     *
     * @param int $surveyid Survey id.
     * @param int $userid Respondent.
     * @param array $answers Optional questionid => raw answer overrides.
     * @return \mod_satisfactionsurvey\entity\response
     */
    public function create_response(int $surveyid, int $userid, array $answers = []) {
        $questions = (new question_repository())->get_by_survey($surveyid);
        foreach ($questions as $item) {
            if (!array_key_exists($item->id, $answers)) {
                $answers[$item->id] = $this->default_answer($item);
            }
        }
        $survey = (new survey_repository())->get_by_id($surveyid);
        return (new submission_service())->submit($survey, $userid, $answers);
    }

    /**
     * Return one valid raw answer for a generated question.
     *
     * @param question $item Item.
     */
    private function default_answer(question $item): mixed {
        if ($item->options) {
            $value = $item->options[0]->value;
            return $item->qtype === question_type::MULTICHOICE ? [$value] : $value;
        }
        return match ($item->qtype) {
            question_type::SCALE5 => '3',
            question_type::SCALE10 => '5',
            question_type::YESNO => '1',
            question_type::STARS => '3',
            question_type::NUMERIC => (string) ($item->config['min'] ?? 0),
            question_type::TEACHER => $this->default_teacher_answer($item),
            default => 'Test answer',
        };
    }

    /**
     * Return one dynamic course-teacher answer when the course has a teacher.
     *
     * @param question $item Item.
     */
    private function default_teacher_answer(question $item): array {
        course_teacher_service::reset_cache();
        $teachers = (new course_teacher_service())->get_for_survey($item->surveyid);
        if (!$teachers) {
            return [];
        }
        return [[
            'teacherid' => (int) array_key_first($teachers),
            'mode' => teacher_question::MODE_BOTH,
        ]];
    }
}
