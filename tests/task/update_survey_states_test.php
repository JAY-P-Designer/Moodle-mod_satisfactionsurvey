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

namespace mod_satisfactionsurvey\task;

use advanced_testcase;
use core\task\manager;
use mod_satisfactionsurvey\entity\value\survey_status;
use mod_satisfactionsurvey\repository\survey_repository;

/**
 * Tests for the update_survey_states scheduled task.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey\task\update_survey_states
 */
final class update_survey_states_test extends advanced_testcase {
    /**
     * A future survey which reaches its opening date queues the same notice
     * as an immediately available newly-created survey.
     */
    public function test_execute_queues_notification_on_entering_open(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $now = time();
        $cmrecord = $generator->create_instance([
            'course' => $course->id,
            'mandatory' => 1,
            'opendate' => $now + 5,
            'blockdate' => $now + DAYSECS,
            'closedate' => $now + (2 * DAYSECS),
        ]);
        $this->assertEquals(
            survey_status::DRAFT,
            (new survey_repository())->get_by_id($cmrecord->id)->status
        );

        $DB->set_field(
            'satisfactionsurvey',
            'opendate',
            $now - 5,
            ['id' => $cmrecord->id]
        );

        $this->expectOutputRegex('/survey state transition/');
        (new update_survey_states())->execute();

        $this->assertEquals(
            survey_status::OPEN,
            (new survey_repository())->get_by_id($cmrecord->id)->status
        );
        $this->assertNotEmpty(manager::get_adhoc_tasks(notify_new_survey::class));
    }

    /**
     * execute() materialises a due transition and queues a
     * notify_blocked_users ad-hoc task exactly when a survey newly enters
     * the BLOCKING state.
     */
    public function test_execute_queues_notification_on_entering_blocking(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $now = time();
        // Created as OPEN (blockdate in the future)...
        $cmrecord = $generator->create_instance([
            'course' => $course->id, 'mandatory' => 1,
            'opendate' => $now - 1000, 'blockdate' => $now + 5, 'closedate' => $now + DAYSECS,
        ]);
        $this->assertEquals(
            survey_status::OPEN,
            (new survey_repository())->get_by_id($cmrecord->id)->status
        );

        // ...move the blockdate into the past directly (simulating time
        // passing) and run the task.
        $DB->set_field('satisfactionsurvey', 'blockdate', $now - 5, ['id' => $cmrecord->id]);

        $task = new update_survey_states();
        $this->expectOutputRegex('/survey state transition/');
        $task->execute();

        $this->assertEquals(
            survey_status::BLOCKING,
            (new survey_repository())->get_by_id($cmrecord->id)->status
        );

        $adhoctasks = manager::get_adhoc_tasks(notify_blocked_users::class);
        $this->assertNotEmpty($adhoctasks);
    }

    /**
     * execute() does not queue a notification when nothing transitions.
     */
    public function test_execute_no_op_when_nothing_due(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $now = time();
        $generator->create_instance([
            'course' => $course->id, 'opendate' => $now - 1000,
            'blockdate' => $now + DAYSECS, 'closedate' => $now + (2 * DAYSECS),
        ]);

        $task = new update_survey_states();
        $this->expectOutputRegex('/survey state transition/');
        $task->execute();

        $this->assertEmpty(manager::get_adhoc_tasks(notify_blocked_users::class));
    }
}
