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
use context_course;
use moodle_exception;

/**
 * Tests for blocking_service.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey\service\blocking_service
 */
final class blocking_service_test extends advanced_testcase {
    /**
     * intercept() throws (rather than redirecting) when the caller passed
     * preventredirect, for a user whose course is blocked.
     */
    public function test_intercept_throws_when_blocked_and_redirect_prevented(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($user);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $now = time();
        $generator->create_instance([
            'course' => $course->id, 'mandatory' => 1,
            'opendate' => $now - 1000, 'blockdate' => $now - 10,
        ]);

        global $SCRIPT;
        $SCRIPT = '/course/view.php';

        $this->expectException(moodle_exception::class);
        blocking_service::intercept($course, null, true);
    }

    /**
     * intercept() never blocks the plugin's own allow-listed pages.
     */
    public function test_intercept_allowlists_plugin_pages(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($user);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $now = time();
        $generator->create_instance([
            'course' => $course->id, 'mandatory' => 1,
            'opendate' => $now - 1000, 'blockdate' => $now - 10,
        ]);

        global $SCRIPT;
        $SCRIPT = '/mod/satisfactionsurvey/pending.php';

        // Must return silently; any exception fails the test.
        blocking_service::intercept($course, null, true);
        $this->assertTrue(true);
    }

    /**
     * unblock_user() clears the cached pending state so the course is
     * immediately reported as unblocked.
     */
    public function test_unblock_user_clears_cached_state(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $now = time();
        $survey = $generator->create_instance([
            'course' => $course->id, 'mandatory' => 1,
            'opendate' => $now - 1000, 'blockdate' => $now - 10,
        ]);
        $generator->create_likert_question($survey->id);
        $pending = new pending_service();
        $this->assertTrue($pending->is_course_blocked((int) $user->id, $course->id));

        // Complete the survey directly then unblock.
        $generator->create_response($survey->id, (int) $user->id);
        blocking_service::unblock_user((int) $user->id, context_course::instance($course->id));

        $this->assertFalse((new pending_service())
            ->is_course_blocked((int) $user->id, $course->id));
    }

    /**
     * The site course (SITEID) is never subject to blocking.
     */
    public function test_site_course_is_never_blocked(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        global $SCRIPT;
        $SCRIPT = '/my/index.php';

        blocking_service::intercept(SITEID, null, true);
        $this->assertTrue(true); // No exception raised.
    }
}
