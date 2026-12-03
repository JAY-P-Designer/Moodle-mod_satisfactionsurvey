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
use mod_satisfactionsurvey\entity\value\survey_status;
use mod_satisfactionsurvey\repository\survey_repository;

/**
 * Tests for survey_manager.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey\service\survey_manager
 */
final class survey_manager_test extends advanced_testcase {
    /**
     * Course metadata is authoritative and new surveys are course-only.
     */
    public function test_from_form_derives_course_metadata_and_safe_scope(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $category = $this->getDataGenerator()->create_category(['name' => 'Semester A']);
        $course = $this->getDataGenerator()->create_course([
            'fullname' => 'Programming I',
            'category' => $category->id,
        ]);

        $data = (object) [
            'course' => $course->id,
            'name' => 'Student survey',
            'courseunit' => 'Spoofed unit',
            'categoryid' => 999999,
            'blockscope' => 1,
        ];

        $survey = (new survey_manager())->from_form($data);

        $this->assertSame('Programming I', $survey->courseunit);
        $this->assertSame((int) $category->id, $survey->categoryid);
        $this->assertSame(0, $survey->blockscope);

        $existing = $survey;
        $existing->blockscope = 1;
        $updated = (new survey_manager())->from_form($data, $existing);
        $this->assertSame(1, $updated->blockscope);
    }

    /**
     * Destination course names longer than the historical 255-character
     * limit are preserved in full.
     */
    public function test_create_preserves_long_course_fullname(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        // Use the longest course name this Moodle version accepts (254 in
        // Moodle 4.5, 1333 in later releases).
        $maxlength = (int) $DB->get_columns('course')['fullname']->max_length;
        $fullname = \core_text::substr(str_repeat('Advanced institutional course ', 50), 0, $maxlength);
        $course = $this->getDataGenerator()->create_course(['fullname' => $fullname]);
        $manager = new survey_manager();

        $created = $manager->create($manager->from_form((object) [
            'course' => $course->id,
            'name' => 'Student survey',
        ]));

        $stored = (new survey_repository())->get_by_id($created->id);
        $this->assertSame($fullname, $stored->courseunit);
    }

    /**
     * create() materialises the effective status immediately, without
     * waiting for the scheduled task.
     */
    public function test_create_materialises_status_immediately(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $now = time();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance([
            'course' => $course->id, 'opendate' => $now - 100, 'blockdate' => 0, 'closedate' => 0,
        ]);

        $survey = (new survey_repository())->get_by_id($cmrecord->id);
        $this->assertEquals(survey_status::OPEN, $survey->status);
    }

    /**
     * run_transitions() advances every survey whose stored status disagrees
     * with its date window, and is idempotent (a second run changes nothing).
     */
    public function test_run_transitions_advances_due_surveys(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $now = time();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        // Create while still draft (opendate in the future)...
        $cmrecord = $generator->create_instance([
            'course' => $course->id, 'opendate' => $now + 10,
            'blockdate' => 0, 'closedate' => 0,
        ]);
        $repository = new survey_repository();
        $this->assertEquals(survey_status::DRAFT, $repository->get_by_id($cmrecord->id)->status);

        // ...then simulate time passing past opendate.
        $manager = new survey_manager($repository);
        $future = $now + 20;
        $count = $manager->run_transitions($future);

        $this->assertEquals(1, $count);
        $this->assertEquals(survey_status::OPEN, $repository->get_by_id($cmrecord->id)->status);

        // Idempotent: running again changes nothing.
        $this->assertEquals(0, $manager->run_transitions($future));
    }

    /**
     * delete() removes the survey via the repository (cascade already
     * covered by survey_repository_test) and does not throw for a survey
     * with no dependants.
     */
    public function test_delete_removes_survey(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance(['course' => $course->id]);

        (new survey_manager())->delete($cmrecord->id);

        $this->assertFalse($DB->record_exists('satisfactionsurvey', ['id' => $cmrecord->id]));
    }
}
