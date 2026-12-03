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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/satisfactionsurvey/lib.php');

/**
 * Tests for mod/satisfactionsurvey/lib.php.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::satisfactionsurvey_supports
 * @covers     ::satisfactionsurvey_add_instance
 * @covers     ::satisfactionsurvey_update_instance
 * @covers     ::satisfactionsurvey_delete_instance
 */
final class lib_test extends advanced_testcase {
    /**
     * satisfactionsurvey_supports() declares the expected feature flags.
     */
    public function test_supports(): void {
        $this->assertTrue(satisfactionsurvey_supports(FEATURE_MOD_INTRO));
        $this->assertTrue(satisfactionsurvey_supports(FEATURE_BACKUP_MOODLE2));
        $this->assertTrue(satisfactionsurvey_supports(FEATURE_COMPLETION_HAS_RULES));
        $this->assertTrue(satisfactionsurvey_supports(FEATURE_GROUPS));
        $this->assertFalse(satisfactionsurvey_supports(FEATURE_GRADE_HAS_GRADE));
        $this->assertEquals(
            MOD_PURPOSE_ASSESSMENT,
            satisfactionsurvey_supports(FEATURE_MOD_PURPOSE)
        );
        $this->assertNull(satisfactionsurvey_supports('unknown_feature_xyz'));
    }

    /**
     * satisfactionsurvey_add_instance() persists via the Activity API and
     * satisfactionsurvey_delete_instance() removes it and its dependants.
     */
    public function test_add_update_delete_instance(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance(['course' => $course->id, 'name' => 'Original name']);

        $this->assertTrue($DB->record_exists('satisfactionsurvey', ['id' => $cmrecord->id]));

        $data = $DB->get_record('satisfactionsurvey', ['id' => $cmrecord->id]);
        $data->instance = $data->id;
        $data->coursemodule = get_coursemodule_from_instance(
            'satisfactionsurvey',
            $data->id
        )->id;
        $data->name = 'Updated name';
        $this->assertTrue(satisfactionsurvey_update_instance($data));
        $this->assertEquals(
            'Updated name',
            $DB->get_field('satisfactionsurvey', 'name', ['id' => $cmrecord->id])
        );

        $sink = $this->redirectEvents();
        $this->assertTrue(satisfactionsurvey_delete_instance($cmrecord->id));
        $this->assertFalse($DB->record_exists('satisfactionsurvey', ['id' => $cmrecord->id]));
        $deletedevents = array_filter($sink->get_events(), static fn($event) =>
            $event instanceof \mod_satisfactionsurvey\event\survey_deleted);
        $this->assertCount(1, $deletedevents);

        // Deleting an unknown id returns false rather than throwing.
        $this->assertFalse(satisfactionsurvey_delete_instance(999999));
    }

    /**
     * satisfactionsurvey_reset_userdata() clears responses but keeps the
     * survey and its question definitions.
     */
    public function test_reset_userdata_clears_responses_only(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id, 'anonymous' => 0]);
        $generator->create_likert_question($survey->id);
        $generator->create_response($survey->id, (int) $user->id);

        $this->assertGreaterThan(
            0,
            $DB->count_records('satisfactionsurvey_response', ['surveyid' => $survey->id])
        );

        satisfactionsurvey_reset_userdata((object) [
            'courseid' => $course->id,
            'reset_satisfactionsurvey_responses' => 1,
        ]);

        $this->assertEquals(
            0,
            $DB->count_records('satisfactionsurvey_response', ['surveyid' => $survey->id])
        );
        $this->assertEquals(
            0,
            $DB->count_records('satisfactionsurvey_completed', ['surveyid' => $survey->id])
        );
        $this->assertTrue($DB->record_exists('satisfactionsurvey', ['id' => $survey->id]));
        $this->assertGreaterThan(0, $DB->count_records(
            'satisfactionsurvey_question',
            ['surveyid' => $survey->id]
        ));
    }
}
