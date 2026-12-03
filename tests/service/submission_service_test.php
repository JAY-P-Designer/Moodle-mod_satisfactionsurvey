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

namespace mod_satisfactionsurvey\service;

use advanced_testcase;
use mod_satisfactionsurvey\entity\value\question_type;
use mod_satisfactionsurvey\question\teacher as teacher_question;
use mod_satisfactionsurvey\repository\survey_repository;
use moodle_exception;

/**
 * Tests for submission_service.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey\service\submission_service
 */
final class submission_service_test extends advanced_testcase {
    /**
     * submit() rejects a response when the survey is not currently open.
     */
    public function test_submit_rejects_when_not_accepting_responses(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $now = time();
        $cmrecord = $generator->create_instance([
            'course' => $course->id, 'opendate' => $now + DAYSECS,
            'blockdate' => 0, 'closedate' => 0,
        ]);
        $question = $generator->create_likert_question($cmrecord->id);
        $survey = (new survey_repository())->get_by_id($cmrecord->id);

        $this->expectException(moodle_exception::class);
        (new submission_service())->submit(
            $survey,
            (int) $user->id,
            [$question->id => $question->options[0]->value]
        );
    }

    /**
     * submit() rejects a second response when singleresponse is enabled.
     */
    public function test_submit_rejects_duplicate_when_single_response(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance(['course' => $course->id, 'singleresponse' => 1]);
        $question = $generator->create_likert_question($cmrecord->id);
        $survey = (new survey_repository())->get_by_id($cmrecord->id);
        $service = new submission_service();
        $answers = [$question->id => $question->options[0]->value];

        $service->submit($survey, (int) $user->id, $answers);

        $this->expectException(moodle_exception::class);
        $service->submit($survey, (int) $user->id, $answers);
    }

    /**
     * submit() rejects a user outside the survey's group audience.
     */
    public function test_submit_rejects_user_outside_audience(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $outsider = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance(['course' => $course->id]);
        $question = $generator->create_likert_question($cmrecord->id);

        $repository = new survey_repository();
        $survey = $repository->get_by_id($cmrecord->id);
        $survey->audience = \mod_satisfactionsurvey\entity\value\audience::GROUPS;
        $survey->groupids = [$group->id];
        $repository->save($survey);
        $survey = $repository->get_by_id($cmrecord->id);

        $this->expectException(moodle_exception::class);
        (new submission_service())->submit(
            $survey,
            (int) $outsider->id,
            [$question->id => $question->options[0]->value]
        );
    }

    /**
     * submit() rejects an invalid answer (out-of-range scale value) without
     * persisting anything.
     */
    public function test_submit_rejects_invalid_answer(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance(['course' => $course->id]);
        $question = $generator->create_question(
            $cmrecord->id,
            ['qtype' => question_type::SCALE5, 'required' => 1]
        );
        $survey = (new survey_repository())->get_by_id($cmrecord->id);

        try {
            (new submission_service())->submit(
                $survey,
                (int) $user->id,
                [$question->id => '99']
            );
            $this->fail('Expected moodle_exception was not thrown.');
        } catch (moodle_exception $exception) {
            $this->assertEquals(0, $DB->count_records(
                'satisfactionsurvey_response',
                ['surveyid' => $survey->id]
            ));
        }
    }

    /**
     * The anonymity contract: submitting to an anonymous survey stores
     * userid = 0 and a random anonhash, yet still records participation via
     * the completion repository so pending/blocking logic keeps working.
     */
    public function test_anonymous_submission_hides_identity_but_tracks_participation(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance(['course' => $course->id, 'anonymous' => 1]);
        $question = $generator->create_likert_question($cmrecord->id);
        $survey = (new survey_repository())->get_by_id($cmrecord->id);

        $response = (new submission_service())->submit(
            $survey,
            (int) $user->id,
            [$question->id => $question->options[0]->value]
        );

        $this->assertEquals(0, $response->userid);
        $this->assertNotEmpty($response->anonhash);
        $this->assertTrue((new \mod_satisfactionsurvey\repository\completion_repository())
            ->is_completed($survey->id, (int) $user->id));
    }

    /**
     * An identified survey stores the real userid on the response.
     */
    public function test_identified_submission_stores_userid(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance(['course' => $course->id, 'anonymous' => 0]);
        $question = $generator->create_likert_question($cmrecord->id);
        $survey = (new survey_repository())->get_by_id($cmrecord->id);

        $response = (new submission_service())->submit(
            $survey,
            (int) $user->id,
            [$question->id => $question->options[0]->value]
        );

        $this->assertEquals((int) $user->id, $response->userid);
    }

    /**
     * An optional question left blank is simply omitted from the stored
     * answers, without failing validation.
     */
    public function test_optional_question_left_blank_is_omitted(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance(['course' => $course->id, 'anonymous' => 0]);
        $required = $generator->create_likert_question($cmrecord->id, 'Required', true);
        $optional = $generator->create_question(
            $cmrecord->id,
            ['qtype' => question_type::COMMENT, 'required' => 0]
        );
        $survey = (new survey_repository())->get_by_id($cmrecord->id);

        $response = (new submission_service())->submit($survey, (int) $user->id, [
            $required->id => $required->options[0]->value,
            $optional->id => '',
        ]);

        $this->assertCount(1, $response->answers);
    }

    /**
     * A teacher answer is accepted only when it names an active teacher from
     * at least one internal course group shared with the respondent.
     */
    public function test_teacher_question_validates_course_enrolment(): void {
        global $DB;

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $practicalteacher = $this->getDataGenerator()->create_and_enrol($course, 'teacher');
        $otherclassteacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $otherstudent = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $studentgroup = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $othergroup = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        foreach ([$student, $teacher, $practicalteacher] as $member) {
            $this->getDataGenerator()->create_group_member([
                'groupid' => $studentgroup->id,
                'userid' => $member->id,
            ]);
        }
        $this->getDataGenerator()->create_group_member([
            'groupid' => $othergroup->id,
            'userid' => $otherclassteacher->id,
        ]);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance([
            'course' => $course->id,
            'anonymous' => 1,
        ]);
        $question = $generator->create_question($cmrecord->id, [
            'qtype' => question_type::TEACHER,
            'required' => 1,
        ]);
        $survey = (new survey_repository())->get_by_id($cmrecord->id);
        $service = new submission_service();

        $this->setUser($student);

        course_teacher_service::reset_cache();
        $this->assertEquals([
            ['teacherid' => (int) $teacher->id, 'mode' => teacher_question::MODE_BOTH],
        ], teacher_question::decode_value((string) $teacher->id));
        $this->assertArrayHasKey(
            $question->id,
            $service->validate($survey, [$question->id => [
                'teacher0' => (string) $otherstudent->id,
                'mode0' => 'theory',
            ]])
        );
        $this->assertArrayHasKey(
            $question->id,
            $service->validate($survey, [$question->id => [
                'teacher0' => (string) $otherclassteacher->id,
                'mode0' => 'theory',
            ]])
        );
        $selection = [
            'teacher0' => (string) $teacher->id,
            'mode0' => 'theory',
            'teacher1' => (string) $practicalteacher->id,
            'mode1' => 'practice',
            'teacher2' => '',
            'mode2' => '',
        ];
        $this->assertEmpty($service->validate($survey, [$question->id => $selection]));
        $duplicate = $selection;
        $duplicate['teacher1'] = (string) $teacher->id;
        $this->assertArrayHasKey(
            $question->id,
            $service->validate($survey, [$question->id => $duplicate])
        );

        $response = $service->submit(
            $survey,
            (int) $student->id,
            [$question->id => $selection]
        );

        $this->assertEquals(0, $response->userid);
        $this->assertCount(1, $response->answers);
        $answer = reset($response->answers);
        $this->assertEquals([
            ['teacherid' => (int) $teacher->id, 'mode' => 'theory'],
            ['teacherid' => (int) $practicalteacher->id, 'mode' => 'practice'],
        ], json_decode($answer->value, true));
        $this->assertNull($answer->numericvalue);
        $this->assertEquals(1, $DB->count_records(
            'satisfactionsurvey_response',
            ['surveyid' => $survey->id]
        ));
    }

    /**
     * A sole teacher in a course without groups is saved without manual input.
     */
    public function test_single_teacher_is_selected_automatically_without_groups(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance(['course' => $course->id]);
        $question = $generator->create_question($cmrecord->id, [
            'qtype' => question_type::TEACHER,
            'required' => 1,
        ]);
        $survey = (new survey_repository())->get_by_id($cmrecord->id);
        $this->setUser($student);
        course_teacher_service::reset_cache();

        $service = new submission_service();
        $this->assertEmpty($service->validate($survey, []));
        $response = $service->submit($survey, (int) $student->id, []);
        $this->assertCount(1, $response->answers);
        $answer = reset($response->answers);
        $this->assertSame((int) $question->id, (int) $answer->questionid);

        $this->assertEquals([[
            'teacherid' => (int) $teacher->id,
            'mode' => teacher_question::MODE_UNSPECIFIED,
        ]], teacher_question::decode_value($answer->value));
        $this->assertSame('', teacher_question::modality_label(
            teacher_question::MODE_UNSPECIFIED
        ));
    }
}
