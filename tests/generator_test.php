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

namespace mod_satisfactionsurvey;

use advanced_testcase;
use mod_satisfactionsurvey\entity\value\question_type;

/**
 * Tests for the mod_satisfactionsurvey test data generator.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey_generator
 */
final class generator_test extends advanced_testcase {
    /**
     * The generator creates a fully wired activity instance.
     */
    public function test_create_instance(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');

        $survey = $generator->create_instance(['course' => $course->id]);

        $this->assertNotEmpty($survey->id);
        $this->assertEquals($course->id, $survey->course);
        [$fetchedcourse, $cm] = get_course_and_cm_from_instance(
            $survey->id,
            'satisfactionsurvey'
        );
        $this->assertEquals($course->id, $fetchedcourse->id);
        $this->assertEquals('satisfactionsurvey', $cm->modname);
    }

    /**
     * create_question() persists a question with options when applicable.
     */
    public function test_create_question(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id]);

        $question = $generator->create_question($survey->id, [
            'qtype' => question_type::SINGLECHOICE,
            'name' => 'Preferred format',
            'options' => [
                ['label' => 'In person', 'value' => 'a'],
                ['label' => 'Online', 'value' => 'b'],
            ],
        ]);

        $this->assertNotEmpty($question->id);
        $this->assertCount(2, $question->options);
        $this->assertEquals('a', $question->options[0]->value);
    }

    /**
     * create_response() auto-fills every question and records participation.
     */
    public function test_create_response_autofills_answers(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id, 'anonymous' => 0]);
        $generator->create_likert_question($survey->id);
        $generator->create_question($survey->id, ['qtype' => question_type::SHORTTEXT]);

        $response = $generator->create_response($survey->id, (int) $user->id);

        $this->assertNotEmpty($response->id);
        $this->assertCount(2, $response->answers);
        $completion = new \mod_satisfactionsurvey\repository\completion_repository();
        $this->assertTrue($completion->is_completed($survey->id, (int) $user->id));
    }
}
