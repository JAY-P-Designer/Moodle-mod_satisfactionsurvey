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
use dml_missing_record_exception;
use mod_satisfactionsurvey\entity\value\audience;

/**
 * Tests for survey_repository.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey\repository\survey_repository
 */
final class survey_repository_test extends advanced_testcase {
    /**
     * save() persists audience group ids alongside the survey row.
     */
    public function test_save_persists_groups(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $group1 = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $group2 = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance(['course' => $course->id]);

        $repository = new survey_repository();
        $survey = $repository->get_by_id($cmrecord->id);
        $survey->audience = audience::GROUPS;
        $survey->groupids = [$group1->id, $group2->id];
        $repository->save($survey);

        $reloaded = $repository->get_by_id($cmrecord->id);
        sort($reloaded->groupids);
        $expected = [(int) $group1->id, (int) $group2->id];
        sort($expected);
        $this->assertEquals($expected, $reloaded->groupids);
    }

    /**
     * get_by_id() throws for a non-existent id.
     */
    public function test_get_by_id_missing_throws(): void {
        $this->resetAfterTest();
        $this->expectException(dml_missing_record_exception::class);
        (new survey_repository())->get_by_id(999999);
    }

    /**
     * get_by_course() returns every survey of a course, ordered by name.
     */
    public function test_get_by_course_orders_by_name(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $generator->create_instance(['course' => $course->id, 'name' => 'Zebra survey']);
        $generator->create_instance(['course' => $course->id, 'name' => 'Alpha survey']);

        $surveys = array_values((new survey_repository())->get_by_course((int) $course->id));

        $this->assertCount(2, $surveys);
        $this->assertEquals('Alpha survey', $surveys[0]->name);
        $this->assertEquals('Zebra survey', $surveys[1]->name);
    }

    /**
     * update_status() materialises a new status and bumps timemodified.
     */
    public function test_update_status(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance(['course' => $course->id]);

        $repository = new survey_repository();
        $repository->update_status($cmrecord->id, \mod_satisfactionsurvey\entity\value\survey_status::CLOSED);

        $survey = $repository->get_by_id($cmrecord->id);
        $this->assertEquals(
            \mod_satisfactionsurvey\entity\value\survey_status::CLOSED,
            $survey->status
        );
    }

    /**
     * delete() removes the survey and every dependent row transactionally.
     */
    public function test_delete_cascades(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance(['course' => $course->id, 'anonymous' => 0]);
        $generator->create_likert_question($cmrecord->id);
        $generator->create_response($cmrecord->id, (int) $user->id);

        (new survey_repository())->delete($cmrecord->id);

        $this->assertFalse($DB->record_exists('satisfactionsurvey', ['id' => $cmrecord->id]));
        $this->assertEquals(0, $DB->count_records(
            'satisfactionsurvey_question',
            ['surveyid' => $cmrecord->id]
        ));
        $this->assertEquals(0, $DB->count_records(
            'satisfactionsurvey_response',
            ['surveyid' => $cmrecord->id]
        ));
        $this->assertEquals(0, $DB->count_records(
            'satisfactionsurvey_completed',
            ['surveyid' => $cmrecord->id]
        ));
    }

    /**
     * get_blocking_surveys() only returns mandatory, available surveys
     * currently in the blocking state, honouring keepblockafterclose.
     */
    public function test_get_blocking_surveys(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $now = time();

        $blocking = $generator->create_instance([
            'course' => $course->id, 'opendate' => $now - 100,
            'blockdate' => $now - 50, 'closedate' => $now + 1000,
        ]);
        $notyet = $generator->create_instance([
            'course' => $course->id, 'opendate' => $now - 100,
            'blockdate' => $now + 500, 'closedate' => $now + 1000,
        ]);

        $repository = new survey_repository();
        $found = $repository->get_blocking_surveys(false, $now);

        $this->assertArrayHasKey($blocking->id, $found);
        $this->assertArrayNotHasKey($notyet->id, $found);
    }
}
