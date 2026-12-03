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
 * Tests for response_repository.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey\repository\response_repository
 */
final class response_repository_test extends advanced_testcase {
    /**
     * has_user_responded() is always false for anonymous surveys, where
     * responses are stored with userid = 0 and therefore never match a real
     * user id - this is the mechanism, not a side effect.
     */
    public function test_has_user_responded_false_for_anonymous_survey(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id, 'anonymous' => 1]);
        $generator->create_likert_question($survey->id);
        $generator->create_response($survey->id, (int) $user->id);

        $this->assertFalse((new response_repository())
            ->has_user_responded($survey->id, (int) $user->id));
    }

    /**
     * has_user_responded() is true for identified surveys once the user
     * has submitted.
     */
    public function test_has_user_responded_true_for_identified_survey(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id, 'anonymous' => 0]);
        $generator->create_likert_question($survey->id);
        $generator->create_response($survey->id, (int) $user->id);

        $this->assertTrue((new response_repository())
            ->has_user_responded($survey->id, (int) $user->id));
    }

    /**
     * An anonymous response is persisted with userid 0 and a populated
     * anonhash - never a stored link back to the submitting user.
     */
    public function test_anonymous_response_stores_no_user_link(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id, 'anonymous' => 1]);
        $generator->create_likert_question($survey->id);

        $response = $generator->create_response($survey->id, (int) $user->id);

        $this->assertEquals(0, $response->userid);
        $this->assertNotEmpty($response->anonhash);
        $this->assertNull($response->ip);
    }

    /**
     * get_by_survey() hydrates responses together with their answers in one
     * batch (no N+1).
     */
    public function test_get_by_survey_hydrates_answers(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user1 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $user2 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id, 'anonymous' => 0,
            'singleresponse' => 0]);
        $generator->create_likert_question($survey->id);
        $generator->create_response($survey->id, (int) $user1->id);
        $generator->create_response($survey->id, (int) $user2->id);

        $responses = (new response_repository())->get_by_survey($survey->id);

        $this->assertCount(2, $responses);
        foreach ($responses as $response) {
            $this->assertCount(1, $response->answers);
        }
    }

    /**
     * The report browser returns a bounded page in newest-first order and
     * still hydrates each response's answers without N+1 queries.
     */
    public function test_get_by_survey_page_is_paginated_and_newest_first(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user1 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $user2 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance([
            'course' => $course->id,
            'anonymous' => 0,
            'singleresponse' => 0,
        ]);
        $generator->create_likert_question($survey->id);
        $first = $generator->create_response($survey->id, (int) $user1->id);
        $second = $generator->create_response($survey->id, (int) $user2->id);
        $repository = new response_repository();

        $firstpage = $repository->get_by_survey_page($survey->id, 0, 1);
        $secondpage = $repository->get_by_survey_page($survey->id, 1, 1);

        $this->assertSame([$second->id], array_keys($firstpage));
        $this->assertSame([$first->id], array_keys($secondpage));
        $this->assertCount(1, reset($firstpage)->answers);
        $this->assertCount(1, reset($secondpage)->answers);
    }

    /**
     * count_by_survey() reflects the number of stored responses.
     */
    public function test_count_by_survey(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id]);
        $generator->create_likert_question($survey->id);
        $repository = new response_repository();

        $this->assertEquals(0, $repository->count_by_survey($survey->id));
        $generator->create_response($survey->id, (int) $user->id);
        $this->assertEquals(1, $repository->count_by_survey($survey->id));
    }
}
