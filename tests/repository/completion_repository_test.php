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

/**
 * Tests for completion_repository.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey\repository\completion_repository
 */
final class completion_repository_test extends advanced_testcase {
    /**
     * mark_completed() is idempotent under the unique (surveyid, userid) index.
     */
    public function test_mark_completed_is_idempotent(): void {
        global $DB;
        $this->resetAfterTest();
        $repository = new completion_repository();

        $repository->mark_completed(1, 42);
        $repository->mark_completed(1, 42);

        $this->assertEquals(1, $DB->count_records(
            'satisfactionsurvey_completed',
            ['surveyid' => 1, 'userid' => 42]
        ));
        $this->assertTrue($repository->is_completed(1, 42));
    }

    /**
     * This table, unlike responses, ALWAYS records a real userid even for
     * anonymous surveys - it is what makes the pending/blocking logic work
     * without ever exposing what an anonymous user answered.
     */
    public function test_completion_always_links_real_user_even_when_anonymous(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id, 'anonymous' => 1]);
        $generator->create_likert_question($survey->id);

        $generator->create_response($survey->id, (int) $user->id);

        $this->assertTrue((new completion_repository())
            ->is_completed($survey->id, (int) $user->id));
    }

    /**
     * get_completed_surveyids() filters by an optional candidate set.
     */
    public function test_get_completed_surveyids_filters_candidates(): void {
        $this->resetAfterTest();
        $repository = new completion_repository();
        $repository->mark_completed(10, 1);
        $repository->mark_completed(20, 1);

        $this->assertEqualsCanonicalizing(
            [10, 20],
            $repository->get_completed_surveyids(1)
        );
        $this->assertEquals([10], $repository->get_completed_surveyids(1, [10, 99]));
    }

    /**
     * delete_by_user() removes only the rows of that user, optionally
     * restricted to a survey subset.
     */
    public function test_delete_by_user_scoped(): void {
        $this->resetAfterTest();
        $repository = new completion_repository();
        $repository->mark_completed(10, 1);
        $repository->mark_completed(20, 1);
        $repository->mark_completed(10, 2);

        $repository->delete_by_user(1, [10]);

        $this->assertFalse($repository->is_completed(10, 1));
        $this->assertTrue($repository->is_completed(20, 1));
        $this->assertTrue($repository->is_completed(10, 2));
    }
}
