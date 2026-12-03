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

namespace mod_satisfactionsurvey\external;

use advanced_testcase;
use core_external\external_api;
use required_capability_exception;

/**
 * Tests for the submit_response web service.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey\external\submit_response
 */
final class submit_response_test extends advanced_testcase {
    /**
     * execute() submits a valid response and reports the remaining pending
     * count, reusing the exact same submission_service as the web form.
     */
    public function test_execute_submits_and_reports_remaining(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($user);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance(['course' => $course->id, 'anonymous' => 0]);
        $question = $generator->create_likert_question($cmrecord->id);
        [, $cm] = get_course_and_cm_from_instance($cmrecord->id, 'satisfactionsurvey');

        $result = submit_response::execute((int) $cm->id, [
            ['questionid' => $question->id, 'value' => $question->options[0]->value],
        ]);
        $result = external_api::clean_returnvalue(submit_response::execute_returns(), $result);

        $this->assertNotEmpty($result['responseid']);
        $this->assertEquals(0, $result['remaining']);
    }

    /**
     * The Moodle App JSON envelope is decoded before normal validation.
     */
    public function test_execute_accepts_mobile_answers_json(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($user);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $instance = $generator->create_instance(['course' => $course->id, 'anonymous' => 0]);
        $question = $generator->create_likert_question($instance->id);
        [, $cm] = get_course_and_cm_from_instance($instance->id, 'satisfactionsurvey');

        $answersjson = json_encode([[
            'questionid' => $question->id,
            'value' => $question->options[0]->value,
        ]]);
        $result = submit_response::execute((int) $cm->id, [], $answersjson);
        $result = external_api::clean_returnvalue(submit_response::execute_returns(), $result);

        $this->assertNotEmpty($result['responseid']);
        $this->assertSame(0, (int) $result['remaining']);
    }

    /**
     * Malformed mobile envelopes are rejected before any response is stored.
     */
    public function test_execute_rejects_invalid_mobile_answers_json(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($user);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $instance = $generator->create_instance(['course' => $course->id]);
        [, $cm] = get_course_and_cm_from_instance($instance->id, 'satisfactionsurvey');

        $this->expectException(\invalid_parameter_exception::class);
        submit_response::execute((int) $cm->id, [], '{"questionid":1}');
    }

    /**
     * execute() ignores answers referencing a foreign question id rather
     * than failing or leaking cross-survey data.
     */
    public function test_execute_ignores_foreign_question_ids(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($user);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance(['course' => $course->id, 'anonymous' => 0,
            'singleresponse' => 0]);
        $question = $generator->create_question(
            $cmrecord->id,
            ['required' => 0]
        );
        $othersurvey = $generator->create_instance(['course' => $course->id]);
        $foreignquestion = $generator->create_question($othersurvey->id);
        [, $cm] = get_course_and_cm_from_instance($cmrecord->id, 'satisfactionsurvey');

        $result = submit_response::execute((int) $cm->id, [
            ['questionid' => $foreignquestion->id, 'value' => '1'],
        ]);
        $result = external_api::clean_returnvalue(submit_response::execute_returns(), $result);

        global $DB;
        $this->assertEquals(0, $DB->count_records(
            'satisfactionsurvey_answer',
            ['questionid' => $foreignquestion->id, 'responseid' => $result['responseid']]
        ));
    }

    /**
     * execute() requires the submit capability.
     */
    public function test_execute_requires_capability(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance(['course' => $course->id]);
        $question = $generator->create_likert_question($cmrecord->id);
        [, $cm] = get_course_and_cm_from_instance($cmrecord->id, 'satisfactionsurvey');
        // Enrolled, but the student role is prohibited from submitting here.
        $studentroleid = (int) $GLOBALS['DB']->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability(
            'mod/satisfactionsurvey:submit',
            CAP_PROHIBIT,
            $studentroleid,
            \context_module::instance($cm->id)->id,
            true
        );
        $this->setUser($user);

        $this->expectException(required_capability_exception::class);
        submit_response::execute((int) $cm->id, [
            ['questionid' => $question->id, 'value' => '1'],
        ]);
    }

    /**
     * The web service accepts Site home surveys through submitglobal.
     */
    public function test_execute_submits_sitewide_survey_without_enrolment(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $instance = $generator->create_instance(['course' => SITEID, 'anonymous' => 0]);
        $question = $generator->create_likert_question($instance->id);
        [, $cm] = get_course_and_cm_from_instance($instance->id, 'satisfactionsurvey');

        $result = submit_response::execute((int) $cm->id, [
            ['questionid' => $question->id, 'value' => $question->options[0]->value],
        ]);
        $result = external_api::clean_returnvalue(submit_response::execute_returns(), $result);

        $this->assertNotEmpty($result['responseid']);
        $this->assertSame(0, (int) $result['remaining']);
    }

    /**
     * A hidden Site home module rejects submissions.
     */
    public function test_execute_rejects_hidden_sitewide_survey(): void {
        global $DB;

        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $instance = $generator->create_instance(['course' => SITEID, 'anonymous' => 0]);
        $question = $generator->create_likert_question($instance->id);
        [, $cm] = get_course_and_cm_from_instance($instance->id, 'satisfactionsurvey');

        $DB->set_field('course_modules', 'visible', 0, ['id' => $cm->id]);
        rebuild_course_cache((int) SITEID, true);

        // Hidden surveys no longer accept submissions, even through old links.
        $this->expectException(\moodle_exception::class);
        submit_response::execute((int) $cm->id, [
            ['questionid' => $question->id, 'value' => $question->options[0]->value],
        ]);
    }

    /**
     * A staff member cannot bypass the institution-wide audience through WS.
     */
    public function test_execute_rejects_teacher_for_sitewide_survey(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $instance = $generator->create_instance(['course' => SITEID, 'anonymous' => 0]);
        $question = $generator->create_likert_question($instance->id);
        [, $cm] = get_course_and_cm_from_instance($instance->id, 'satisfactionsurvey');

        $this->expectException(\moodle_exception::class);
        submit_response::execute((int) $cm->id, [
            ['questionid' => $question->id, 'value' => $question->options[0]->value],
        ]);
    }
}
