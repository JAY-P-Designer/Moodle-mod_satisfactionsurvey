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
use mod_satisfactionsurvey\repository\survey_repository;

/**
 * Tests for pending_service, the hottest code path of the plugin.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey\service\pending_service
 */
final class pending_service_test extends advanced_testcase {
    /**
     * A mandatory, open, not-yet-completed survey is pending; completing it
     * removes it from the pending set and increments the done counter.
     */
    public function test_pending_and_completed_counts(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id, 'mandatory' => 1]);
        $generator->create_likert_question($survey->id);

        $service = new pending_service();
        $this->assertEquals(1, $service->count_pending((int) $user->id));

        $generator->create_response($survey->id, (int) $user->id);
        $service->invalidate((int) $user->id);

        $this->assertEquals(0, $service->count_pending((int) $user->id));
        $this->assertEquals(1, $service->get_state((int) $user->id)['done']);
    }

    /**
     * Non-mandatory surveys never appear in the pending set nor block a course.
     */
    public function test_non_mandatory_survey_is_never_pending(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $generator->create_instance(['course' => $course->id, 'mandatory' => 0]);

        $service = new pending_service();
        $this->assertEquals(0, $service->count_pending((int) $user->id));
        $this->assertFalse($service->is_course_blocked((int) $user->id, $course->id));
    }

    /**
     * A course becomes blocked once its mandatory survey passes the block
     * date, and unblocked once the user completes it.
     */
    public function test_course_blocking_lifecycle(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $now = time();
        $survey = $generator->create_instance([
            'course' => $course->id, 'mandatory' => 1,
            'opendate' => $now - 1000, 'blockdate' => $now - 10,
            'closedate' => $now + DAYSECS,
        ]);
        $generator->create_likert_question($survey->id);

        $service = new pending_service();
        $this->assertTrue($service->is_course_blocked((int) $user->id, $course->id));

        $generator->create_response($survey->id, (int) $user->id);
        $service->invalidate((int) $user->id);

        $this->assertFalse($service->is_course_blocked((int) $user->id, $course->id));
    }

    /**
     * A teacher (or anyone with the exempt capability) is never counted as
     * pending or blocked.
     */
    public function test_exempt_user_is_never_pending_or_blocked(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $now = time();
        $survey = $generator->create_instance([
            'course' => $course->id, 'mandatory' => 1,
            'opendate' => $now - 1000, 'blockdate' => $now - 10,
        ]);
        $generator->create_likert_question($survey->id);

        $service = new pending_service();
        $this->assertEquals(0, $service->count_pending((int) $teacher->id));
        $this->assertFalse($service->is_course_blocked((int) $teacher->id, $course->id));
    }

    /**
     * A survey targeting specific groups is pending only for members of
     * those groups.
     */
    public function test_group_audience_restricts_pending_set(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $member = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $outsider = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->getDataGenerator()->create_group_member(
            ['groupid' => $group->id, 'userid' => $member->id]
        );

        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance(['course' => $course->id, 'mandatory' => 1]);
        $generator->create_likert_question($cmrecord->id);

        $repository = new \mod_satisfactionsurvey\repository\survey_repository();
        $survey = $repository->get_by_id($cmrecord->id);
        $survey->audience = \mod_satisfactionsurvey\entity\value\audience::GROUPS;
        $survey->groupids = [$group->id];
        $repository->save($survey);

        $service = new pending_service();
        $this->assertEquals(1, $service->count_pending((int) $member->id));
        $this->assertEquals(0, $service->count_pending((int) $outsider->id));
    }

    /**
     * dismiss_popup() suppresses should_show_popup() until the configured
     * remind interval elapses.
     */
    public function test_dismiss_popup_suppresses_until_interval_elapses(): void {
        $this->resetAfterTest();
        set_config('remindinterval', HOURSECS, 'mod_satisfactionsurvey');
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $generator->create_instance(['course' => $course->id, 'mandatory' => 1]);

        $service = new pending_service();
        $this->assertTrue($service->should_show_popup((int) $user->id));

        $service->dismiss_popup((int) $user->id);
        $this->assertFalse($service->should_show_popup((int) $user->id));

        $service->rearm_popup((int) $user->id);
        $this->assertTrue($service->should_show_popup((int) $user->id));
    }

    /**
     * The cached state survives a repeated get_state() call without
     * recomputation (implicitly verified: mutating the DB directly must not
     * change the cached answer until invalidate() is called).
     */
    public function test_state_is_cached_until_invalidated(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance(['course' => $course->id, 'mandatory' => 1]);
        $generator->create_likert_question($survey->id);

        $service = new pending_service();
        $this->assertEquals(1, $service->count_pending((int) $user->id));

        // Insert completion directly, bypassing the service - the cache
        // must still report the stale value until invalidated.
        $DB->insert_record('satisfactionsurvey_completed', (object) [
            'surveyid' => $survey->id, 'userid' => $user->id, 'timecompleted' => time(),
        ]);
        $this->assertEquals(1, $service->count_pending((int) $user->id));

        $service->invalidate((int) $user->id);
        $this->assertEquals(0, $service->count_pending((int) $user->id));
    }

    /**
     * A Site home survey reaches active authenticated users without course
     * enrolment and blocks the whole site only after its own block date.
     */
    public function test_sitewide_survey_pending_and_blocking_lifecycle(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $user = $this->getDataGenerator()->create_user();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $now = time();
        $blocking = $generator->create_instance([
            'course' => SITEID,
            'mandatory' => 1,
            'opendate' => $now - HOURSECS,
            'blockdate' => $now - 60,
            'closedate' => $now + DAYSECS,
        ]);
        $future = $generator->create_instance([
            'course' => SITEID,
            'mandatory' => 1,
            'opendate' => $now - HOURSECS,
            'blockdate' => $now + HOURSECS,
            'closedate' => $now + DAYSECS,
        ]);
        $generator->create_likert_question($blocking->id);
        $generator->create_likert_question($future->id);

        $service = new pending_service();
        $this->assertSame(2, $service->count_pending((int) $user->id));
        $this->assertTrue($service->is_site_blocked((int) $user->id));
        $this->assertCount(1, $service->get_site_blocking_surveys((int) $user->id));

        $generator->create_response($blocking->id, (int) $user->id);
        $service->invalidate((int) $user->id);

        $this->assertFalse($service->is_site_blocked((int) $user->id));
        $this->assertSame(1, $service->count_pending_sitewide((int) $user->id));
        $this->assertCount(0, $service->get_site_blocking_surveys((int) $user->id));
    }

    /**
     * A stale cached flag can never block the site after the blocking date
     * has been moved back into the future.
     */
    public function test_sitewide_block_revalidates_current_blockdate(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $user = $this->getDataGenerator()->create_user();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $now = time();
        $instance = $generator->create_instance([
            'course' => SITEID,
            'mandatory' => 1,
            'opendate' => $now - HOURSECS,
            'blockdate' => $now - 60,
            'closedate' => $now + DAYSECS,
        ]);
        $generator->create_likert_question($instance->id);

        $service = new pending_service();
        $this->assertTrue($service->is_site_blocked((int) $user->id));

        // Simulate a date adjustment made outside the normal service. The
        // cached state still says siteblocked=true, but the access check must
        // honour the current database date rather than lock the user early.
        $DB->set_field(
            'satisfactionsurvey',
            'blockdate',
            $now + HOURSECS,
            ['id' => $instance->id]
        );

        $this->assertFalse($service->is_site_blocked((int) $user->id));
        $this->assertSame(1, $service->count_pending_sitewide((int) $user->id));
    }

    /**
     * Primary site administrators always retain a recovery path.
     */
    public function test_site_administrator_is_exempt_from_sitewide_block(): void {
        global $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $generator->create_instance([
            'course' => SITEID,
            'mandatory' => 1,
            'opendate' => time() - HOURSECS,
            'blockdate' => time() - 60,
        ]);

        $service = new pending_service();
        $this->assertSame(0, $service->count_pending((int) $USER->id));
        $this->assertFalse($service->is_site_blocked((int) $USER->id));
    }

    /**
     * Teachers and managers are outside every institution-wide student survey.
     */
    public function test_staff_are_excluded_from_sitewide_audience(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $editingteacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'teacher');
        $manager = $this->getDataGenerator()->create_user();
        $managerroleid = (int) $DB->get_field(
            'role',
            'id',
            ['archetype' => 'manager'],
            MUST_EXIST
        );
        role_assign($managerroleid, (int) $manager->id, \context_system::instance()->id);

        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $instance = $generator->create_instance([
            'course' => SITEID,
            'mandatory' => 1,
            'opendate' => time() - HOURSECS,
            'blockdate' => time() - 60,
            'closedate' => time() + DAYSECS,
        ]);
        $generator->create_likert_question($instance->id);

        $service = new pending_service();
        $survey = (new survey_repository())->get_by_id((int) $instance->id);
        $this->assertSame(1, (new audience_service())->count($survey));
        $this->assertSame(1, $service->count_pending((int) $student->id));
        $this->assertTrue($service->is_site_blocked((int) $student->id));

        foreach ([$editingteacher, $teacher, $manager] as $staffuser) {
            $this->assertSame(0, $service->count_pending((int) $staffuser->id));
            $this->assertFalse($service->is_site_blocked((int) $staffuser->id));
        }
    }

    /**
     * A closed site survey can never create an unrecoverable global lock.
     */
    public function test_closed_sitewide_survey_does_not_block_site(): void {
        $this->resetAfterTest();
        set_config('keepblockafterclose', 1, 'mod_satisfactionsurvey');
        $this->setAdminUser();
        $user = $this->getDataGenerator()->create_user();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $generator->create_instance([
            'course' => SITEID,
            'mandatory' => 1,
            'opendate' => time() - DAYSECS,
            'blockdate' => time() - HOURSECS,
            'closedate' => time() - 60,
        ]);

        $service = new pending_service();
        $this->assertFalse($service->is_site_blocked((int) $user->id));
        $this->assertSame(0, $service->count_pending_sitewide((int) $user->id));
    }

    /**
     * An unfinished Site home activity without questions cannot lock users.
     */
    public function test_empty_sitewide_survey_does_not_block_site(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $user = $this->getDataGenerator()->create_user();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $generator->create_instance([
            'course' => SITEID,
            'mandatory' => 1,
            'opendate' => time() - HOURSECS,
            'blockdate' => time() - 60,
        ]);

        $service = new pending_service();
        $this->assertFalse($service->is_site_blocked((int) $user->id));
        $this->assertSame(0, $service->count_pending_sitewide((int) $user->id));
    }
}
