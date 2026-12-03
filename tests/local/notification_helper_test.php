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

namespace mod_satisfactionsurvey\local;

use advanced_testcase;

/**
 * Tests for the Moodle Message API integration and recipient selection.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey\local\notification_helper
 */
final class notification_helper_test extends advanced_testcase {
    /**
     * A survey notification carries a direct activity URL for the App.
     */
    public function test_survey_notification_uses_direct_activity_url(): void {
        global $DB;

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $instance = $generator->create_instance(['course' => $course->id]);
        [, $cm] = get_course_and_cm_from_instance($instance->id, 'satisfactionsurvey');

        $this->assertTrue(notification_helper::send(
            'newsurvey',
            (int) $user->id,
            'New survey',
            'Body',
            (int) $instance->id
        ));

        $notification = $DB->get_record('notifications', [
            'useridto' => $user->id,
            'component' => 'mod_satisfactionsurvey',
            'eventtype' => 'newsurvey',
        ], '*', MUST_EXIST);
        $this->assertStringContainsString(
            '/mod/satisfactionsurvey/view.php?id=' . $cm->id,
            (string) $notification->contexturl
        );
        $customdata = json_decode((string) $notification->customdata, true);
        $this->assertIsArray($customdata);
        $this->assertStringContainsString(
            '/mod/satisfactionsurvey/view.php?id=' . $cm->id,
            (string) $customdata['appurl']
        );
        $this->assertSame('in-app', $customdata['appurlopenin']);
        $this->assertSame('Body', (string) $notification->smallmessage);
    }

    /**
     * Reading another provider must not suppress pending reminders.
     */
    public function test_has_read_reminder_filters_the_message_provider(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $since = time() - 5;

        $this->assertTrue(notification_helper::send(
            'newsurvey',
            (int) $user->id,
            'New survey',
            'Body'
        ));
        $DB->set_field('notifications', 'timeread', time(), [
            'useridto' => $user->id,
            'component' => 'mod_satisfactionsurvey',
            'eventtype' => 'newsurvey',
        ]);
        $this->assertFalse(notification_helper::has_read_reminder(
            (int) $user->id,
            $since
        ));

        $this->assertTrue(notification_helper::send(
            'pendingreminder',
            (int) $user->id,
            'Reminder',
            'Body'
        ));
        $DB->set_field('notifications', 'timeread', time(), [
            'useridto' => $user->id,
            'component' => 'mod_satisfactionsurvey',
            'eventtype' => 'pendingreminder',
        ]);
        $this->assertTrue(notification_helper::has_read_reminder(
            (int) $user->id,
            $since
        ));
    }

    /**
     * Suspended course enrolments are not notification destinations.
     */
    public function test_recipients_require_an_active_enrolment(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $active = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $suspended = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $cmrecord = $generator->create_instance(['course' => $course->id]);

        $manual = enrol_get_plugin('manual');
        $this->assertNotNull($manual);
        $instance = null;
        foreach (enrol_get_instances((int) $course->id, true) as $candidate) {
            if ($candidate->enrol === 'manual') {
                $instance = $candidate;
                break;
            }
        }
        $this->assertNotNull($instance);
        $manual->update_user_enrol(
            $instance,
            (int) $suspended->id,
            ENROL_USER_SUSPENDED
        );

        $survey = (new \mod_satisfactionsurvey\repository\survey_repository())
            ->get_by_id((int) $cmrecord->id);
        $recipients = notification_helper::get_uncompleted_recipients($survey);

        $this->assertContains((int) $active->id, $recipients);
        $this->assertNotContains((int) $suspended->id, $recipients);
    }
}
