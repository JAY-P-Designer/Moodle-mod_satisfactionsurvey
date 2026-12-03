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

namespace mod_satisfactionsurvey\entity;

use advanced_testcase;
use coding_exception;
use mod_satisfactionsurvey\entity\value\audience;
use mod_satisfactionsurvey\entity\value\date_window;
use mod_satisfactionsurvey\entity\value\question_type;
use mod_satisfactionsurvey\entity\value\survey_status;

/**
 * Tests for the domain value objects.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey\entity\value\survey_status
 * @covers     \mod_satisfactionsurvey\entity\value\question_type
 * @covers     \mod_satisfactionsurvey\entity\value\date_window
 * @covers     \mod_satisfactionsurvey\entity\value\audience
 */
final class value_objects_test extends advanced_testcase {
    /**
     * survey_status::compute() derives DRAFT/OPEN/BLOCKING/CLOSED correctly
     * from a date window, which is the single source of truth for the
     * plugin's whole lifecycle.
     */
    public function test_survey_status_compute_transitions(): void {
        $now = 1000000;
        $this->assertEquals(
            survey_status::DRAFT,
            survey_status::compute(0, 0, 0, $now)->code()
        );
        $this->assertEquals(
            survey_status::DRAFT,
            survey_status::compute($now + 100, $now + 200, $now + 300, $now)->code()
        );
        $this->assertEquals(
            survey_status::OPEN,
            survey_status::compute($now - 100, $now + 200, $now + 300, $now)->code()
        );
        $this->assertEquals(
            survey_status::BLOCKING,
            survey_status::compute($now - 100, $now - 50, $now + 300, $now)->code()
        );
        $this->assertEquals(
            survey_status::CLOSED,
            survey_status::compute($now - 100, $now - 50, $now - 10, $now)->code()
        );
    }

    /**
     * A survey with no blockdate/closedate never transitions away from OPEN.
     */
    public function test_survey_status_open_ended(): void {
        $now = 1000000;
        $status = survey_status::compute($now - 100, 0, 0, $now);
        $this->assertEquals(survey_status::OPEN, $status->code());
        $this->assertTrue($status->accepts_responses());
        $this->assertFalse($status->is_blocking());
    }

    /**
     * is_blocking() only returns true for CLOSED when keepblockafterclose
     * is explicitly enabled - "closed does not punish" by default.
     */
    public function test_closed_status_blocking_flag(): void {
        $closed = new survey_status(survey_status::CLOSED);
        $this->assertFalse($closed->is_blocking(false));
        $this->assertTrue($closed->is_blocking(true));

        $blocking = new survey_status(survey_status::BLOCKING);
        $this->assertTrue($blocking->is_blocking(false));
        $this->assertTrue($blocking->is_blocking(true));
    }

    /**
     * An invalid status code is rejected at construction.
     */
    public function test_survey_status_rejects_invalid_code(): void {
        $this->expectException(coding_exception::class);
        new survey_status(99);
    }

    /**
     * question_type exposes the correct numeric/option-bearing classification
     * for every supported type.
     */
    public function test_question_type_classification(): void {
        $numeric = [question_type::SCALE5, question_type::SCALE10,
            question_type::LIKERT, question_type::YESNO,
            question_type::STARS, question_type::NUMERIC];
        $withoptions = [question_type::LIKERT, question_type::SINGLECHOICE,
            question_type::MULTICHOICE, question_type::DROPDOWN];

        foreach (question_type::ALL as $type) {
            $vo = new question_type($type);
            $this->assertEquals(
                in_array($type, $numeric, true),
                $vo->is_numeric(),
                "Numeric classification mismatch for {$type}"
            );
            $this->assertEquals(
                in_array($type, $withoptions, true),
                $vo->has_options(),
                "Options classification mismatch for {$type}"
            );
        }
        $this->assertCount(13, question_type::ALL);
    }

    /**
     * An unknown question type is rejected at construction.
     */
    public function test_question_type_rejects_unknown(): void {
        $this->expectException(coding_exception::class);
        new question_type('not_a_real_type');
    }

    /**
     * date_window enforces open <= block <= close.
     */
    public function test_date_window_invariants(): void {
        $window = new date_window(100, 200, 300);
        $this->assertEquals(survey_status::OPEN, $window->status_at(150)->code());

        $this->expectException(coding_exception::class);
        new date_window(300, 200, 100);
    }

    /**
     * date_window treats zero as "unset" and skips ordering checks for it.
     */
    public function test_date_window_allows_unset_zero_dates(): void {
        $window = new date_window(0, 0, 500);
        $this->assertEquals(survey_status::CLOSED, $window->status_at(600)->code());
    }

    /**
     * audience::ALL includes any user; audience::GROUPS only members of the
     * configured groups.
     */
    public function test_audience_all_includes_everyone(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();

        $all = new audience(audience::ALL, []);
        $this->assertTrue($all->includes((int) $user->id, (int) $course->id));
    }

    /**
     * audience::GROUPS excludes users outside the configured groups and
     * targets nobody when the group list is empty.
     */
    public function test_audience_groups_filters_membership(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        // Moodle only adds enrolled users to course groups.
        $member = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $outsider = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->getDataGenerator()->create_group_member(
            ['groupid' => $group->id, 'userid' => $member->id]
        );

        $audience = new audience(audience::GROUPS, [$group->id]);
        $this->assertTrue($audience->includes((int) $member->id, (int) $course->id));
        $this->assertFalse($audience->includes((int) $outsider->id, (int) $course->id));

        $empty = new audience(audience::GROUPS, []);
        $this->assertFalse($empty->includes((int) $member->id, (int) $course->id));
    }
}
