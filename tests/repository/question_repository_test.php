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

namespace mod_satisfactionsurvey\repository;

use advanced_testcase;
use coding_exception;
use mod_satisfactionsurvey\entity\value\question_type;

/**
 * Tests for question_repository.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey\repository\question_repository
 */
final class question_repository_test extends advanced_testcase {
    /**
     * get_by_survey() returns questions with their options, ordered.
     */
    public function test_get_by_survey_orders_questions_and_options(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id]);
        $second = $generator->create_question($survey->id, ['name' => 'Second']);
        $first = $generator->create_question($survey->id, ['name' => 'First']);

        $repository = new question_repository();
        $repository->reorder($survey->id, [$first->id, $second->id]);

        $questions = array_values($repository->get_by_survey($survey->id));
        $this->assertCount(2, $questions);
        $this->assertEquals('First', $questions[0]->name);
        $this->assertEquals('Second', $questions[1]->name);
    }

    /**
     * reorder() rejects an order set that does not match survey ownership -
     * the guard that stops a manipulated drag-and-drop payload from moving
     * a question into or out of the wrong survey.
     */
    public function test_reorder_rejects_foreign_question_id(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $surveya = $generator->create_instance(['course' => $course->id]);
        $surveyb = $generator->create_instance(['course' => $course->id]);
        $questiona = $generator->create_question($surveya->id);
        $questionb = $generator->create_question($surveyb->id);

        $this->expectException(coding_exception::class);
        (new question_repository())->reorder($surveya->id, [$questiona->id, $questionb->id]);
    }

    /**
     * save() replaces the option set atomically (replace-all strategy).
     */
    public function test_save_replaces_options(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id]);
        $question = $generator->create_question($survey->id, [
            'qtype' => question_type::SINGLECHOICE,
            'options' => [['label' => 'A', 'value' => '1'], ['label' => 'B', 'value' => '2']],
        ]);
        $this->assertCount(2, $question->options);

        $question->options = [];
        $newoption = new \mod_satisfactionsurvey\entity\question_option();
        $newoption->label = 'Only option';
        $newoption->value = '1';
        $question->options[] = $newoption;
        $question = (new question_repository())->save($question);

        $this->assertCount(1, $question->options);
        $reloaded = (new question_repository())->get_by_id($question->id);
        $this->assertCount(1, $reloaded->options);
        $this->assertEquals('Only option', $reloaded->options[0]->label);
    }

    /**
     * next_sortorder() returns 0 for the first question and increments
     * thereafter.
     */
    public function test_next_sortorder(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id]);
        $repository = new question_repository();

        $this->assertEquals(0, $repository->next_sortorder($survey->id));
        $generator->create_question($survey->id);
        $this->assertEquals(1, $repository->next_sortorder($survey->id));
    }

    /**
     * delete() removes the question, its options and its answers, and strips
     * the obsolete key from provisional drafts.
     */
    public function test_delete_cascades_to_options_and_answers(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id, 'anonymous' => 0]);
        $question = $generator->create_likert_question($survey->id);
        $keptquestion = $generator->create_likert_question($survey->id, 'Keep me');
        $generator->create_response($survey->id, (int) $user->id);
        $draftid = $DB->insert_record('satisfactionsurvey_draft', (object) [
            'surveyid' => $survey->id,
            'userid' => $user->id,
            'data' => json_encode([
                'q' . $question->id => '1',
                'q' . $keptquestion->id => '2',
            ]),
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        (new question_repository())->delete($question->id);

        $this->assertFalse($DB->record_exists('satisfactionsurvey_question', ['id' => $question->id]));
        $this->assertEquals(0, $DB->count_records(
            'satisfactionsurvey_option',
            ['questionid' => $question->id]
        ));
        $this->assertEquals(0, $DB->count_records(
            'satisfactionsurvey_answer',
            ['questionid' => $question->id]
        ));
        $draft = json_decode((string) $DB->get_field(
            'satisfactionsurvey_draft',
            'data',
            ['id' => $draftid]
        ), true);
        $this->assertArrayNotHasKey('q' . $question->id, $draft);
        $this->assertSame('2', $draft['q' . $keptquestion->id]);
    }
}
