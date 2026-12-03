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
 * Tests for the question builder web services: delete, duplicate, reorder.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey\external\delete_question
 * @covers     \mod_satisfactionsurvey\external\delete_questions
 * @covers     \mod_satisfactionsurvey\external\duplicate_question
 * @covers     \mod_satisfactionsurvey\external\reorder_questions
 * @covers     \mod_satisfactionsurvey\external\get_survey_questions
 */
final class question_ws_test extends advanced_testcase {
    /**
     * A dashboard-only quality reviewer can inspect questions without editing them.
     */
    public function test_dashboard_viewer_can_preview_questions(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance(['course' => $course->id]);
        $generator->create_question($cmrecord->id, ['name' => 'Read-only question']);

        $roleid = create_role('Quality reviewer', 'qualityreviewer', 'Read-only quality role');
        assign_capability(
            'mod/satisfactionsurvey:viewdashboard',
            CAP_ALLOW,
            $roleid,
            \context_system::instance()->id
        );
        assign_capability(
            'mod/satisfactionsurvey:viewquestions',
            CAP_ALLOW,
            $roleid,
            \context_system::instance()->id
        );
        $user = $this->getDataGenerator()->create_user();
        role_assign($roleid, $user->id, \context_system::instance()->id);
        $this->setUser($user);

        $result = get_survey_questions::execute((int) $cmrecord->id);
        $result = external_api::clean_returnvalue(
            get_survey_questions::execute_returns(),
            $result
        );

        $this->assertSame(1, $result['count']);
        $this->assertSame('Read-only question', $result['questions'][0]['name']);
        $this->assertFalse(has_capability(
            'mod/satisfactionsurvey:quickedit',
            \context_system::instance()
        ));
    }

    /**
     * delete_question::execute() removes the question when the caller has
     * the managequestions capability.
     */
    public function test_delete_question_removes_it(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance(['course' => $course->id]);
        $question = $generator->create_likert_question($cmrecord->id);
        [, $cm] = get_course_and_cm_from_instance($cmrecord->id, 'satisfactionsurvey');

        $result = delete_question::execute((int) $cm->id, $question->id);
        $result = external_api::clean_returnvalue(delete_question::execute_returns(), $result);

        $this->assertTrue($result['status']);
        $this->assertFalse($DB->record_exists(
            'satisfactionsurvey_question',
            ['id' => $question->id]
        ));
    }

    /**
     * delete_question::execute() requires the managequestions capability.
     */
    public function test_delete_question_requires_capability(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance(['course' => $course->id]);
        $question = $generator->create_likert_question($cmrecord->id);
        [, $cm] = get_course_and_cm_from_instance($cmrecord->id, 'satisfactionsurvey');

        $this->expectException(required_capability_exception::class);
        delete_question::execute((int) $cm->id, $question->id);
    }

    /**
     * Bulk deletion removes only the selected visible question items.
     */
    public function test_delete_questions_removes_selected_items(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance(['course' => $course->id]);
        $first = $generator->create_question($cmrecord->id, ['name' => 'Delete one', 'qtype' => 'shorttext']);
        $second = $generator->create_question($cmrecord->id, ['name' => 'Keep', 'qtype' => 'shorttext']);
        $third = $generator->create_question($cmrecord->id, ['name' => 'Delete two', 'qtype' => 'shorttext']);
        [, $cm] = get_course_and_cm_from_instance($cmrecord->id, 'satisfactionsurvey');

        $result = delete_questions::execute((int) $cm->id, [$first->id, $third->id]);
        $result = external_api::clean_returnvalue(delete_questions::execute_returns(), $result);

        $this->assertTrue($result['status']);
        $this->assertSame(2, $result['deleted']);
        $this->assertFalse($DB->record_exists('satisfactionsurvey_question', ['id' => $first->id]));
        $this->assertTrue($DB->record_exists('satisfactionsurvey_question', ['id' => $second->id]));
        $this->assertFalse($DB->record_exists('satisfactionsurvey_question', ['id' => $third->id]));
    }

    /**
     * duplicate_question::execute() returns the id of the new copy.
     */
    public function test_duplicate_question_returns_new_id(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance(['course' => $course->id]);
        $question = $generator->create_likert_question($cmrecord->id);
        [, $cm] = get_course_and_cm_from_instance($cmrecord->id, 'satisfactionsurvey');

        $result = duplicate_question::execute((int) $cm->id, $question->id);
        $result = external_api::clean_returnvalue(
            duplicate_question::execute_returns(),
            $result
        );

        $this->assertNotEquals($question->id, $result['questionid']);
    }

    /**
     * reorder_questions::execute() persists the new order.
     */
    public function test_reorder_questions_persists_order(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance(['course' => $course->id]);
        $first = $generator->create_question($cmrecord->id, ['name' => 'First']);
        $second = $generator->create_question($cmrecord->id, ['name' => 'Second']);
        [, $cm] = get_course_and_cm_from_instance($cmrecord->id, 'satisfactionsurvey');

        $result = reorder_questions::execute((int) $cm->id, [$second->id, $first->id]);
        $result = external_api::clean_returnvalue(
            reorder_questions::execute_returns(),
            $result
        );

        $this->assertTrue($result['status']);
        $questions = array_values(
            (new \mod_satisfactionsurvey\repository\question_repository())
                ->get_by_survey($cmrecord->id)
        );
        $this->assertEquals('Second', $questions[0]->name);
        $this->assertEquals('First', $questions[1]->name);
    }
}
