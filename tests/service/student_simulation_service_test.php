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
use mod_satisfactionsurvey\cache\pending_cache_helper;

/**
 * Student simulation service test.
 *
 * @package mod_satisfactionsurvey
 * @copyright 2026 Joaquim Pascoal Mulima Júnior
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_satisfactionsurvey\service\student_simulation_service
 */
final class student_simulation_service_test extends advanced_testcase {
    /**
     * Name lookup uses Moodle's current API and returns only active accounts.
     */
    public function test_search_and_selection_context(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $active = $this->getDataGenerator()->create_user([
            'firstname' => 'PesquisaMoodleCompat', 'lastname' => 'QuatroCinco', 'idnumber' => 'SS-COMPAT-45',
        ]);
        $this->getDataGenerator()->create_user([
            'firstname' => 'PesquisaMoodleCompat', 'lastname' => 'Suspenso', 'suspended' => 1,
        ]);
        $service = new student_simulation_service();
        $users = $service->find_users('PesquisaMoodleCompat');
        $this->assertCount(1, $users);
        $this->assertSame((int) $active->id, (int) $users[0]->id);
        $this->assertSame('PesquisaMoodleCompat', $users[0]->firstname);
        $this->assertFalse(property_exists($users[0], 'email'));
        $this->assertCount(1, $service->find_users('SS-COMPAT-45'));
        $this->assertCount(1, $service->find_users((string) $active->id));
        $context = $service->search_context('PesquisaMoodleCompat');
        $this->assertCount(1, $context['users']);
        $this->assertStringContainsString('student_simulation.php', $context['users'][0]['url']);
        $permissions = $service->search_context('PesquisaMoodleCompat', true);
        $this->assertStringContainsString('user_permissions.php', $permissions['users'][0]['url']);
    }

    /**
     * Simulation calculates current state and preserves the target account.
     */
    public function test_report_is_current_and_read_only(): void {
        global $DB, $USER;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $survey = $generator->create_instance([
            'course' => $course->id, 'mandatory' => 1,
            'opendate' => time() - HOURSECS,
            'blockdate' => time() - MINSECS,
            'closedate' => time() + DAYSECS,
        ]);
        $generator->create_likert_question($survey->id);
        $this->setAdminUser();
        $actorid = $USER->id;
        $stale = ['pendingids' => [], 'blockedcourses' => [], 'siteblocked' => false, 'done' => 0, 'total' => 0];
        pending_cache_helper::set((int) $student->id, $stale);
        $notifications = $DB->count_records('notifications');
        $report = (new student_simulation_service())->report((int) $student->id);
        $this->assertSame(1, $report['count']);
        $this->assertTrue($report['hasblockedcourses']);
        $this->assertSame($stale, pending_cache_helper::get((int) $student->id));
        $this->assertSame($actorid, $USER->id);
        $this->assertSame($notifications, $DB->count_records('notifications'));
        $this->assertFalse($DB->record_exists('satisfactionsurvey_dismissal', ['userid' => $student->id]));
        $this->assertFalse($DB->record_exists('satisfactionsurvey_completed', ['userid' => $student->id]));
    }

    /**
     * Surveys that are not pending are listed with the rule that excludes them.
     */
    public function test_report_explains_excluded_surveys(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $optional = $generator->create_instance([
            'course' => $course->id, 'mandatory' => 0, 'name' => 'Optional survey',
            'opendate' => time() - HOURSECS, 'closedate' => time() + DAYSECS,
        ]);
        $generator->create_likert_question($optional->id);
        $expired = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user($student->id, $expired->id, 'student');
        $DB->set_field_select(
            'user_enrolments',
            'timeend',
            time() - DAYSECS,
            'userid = :userid AND enrolid IN (SELECT id FROM {enrol} WHERE courseid = :courseid)',
            ['userid' => $student->id, 'courseid' => $expired->id]
        );
        $expiredsurvey = $generator->create_instance([
            'course' => $expired->id, 'mandatory' => 1, 'name' => 'Expired enrolment survey',
            'opendate' => time() - HOURSECS, 'closedate' => time() + DAYSECS,
        ]);
        $generator->create_likert_question($expiredsurvey->id);
        $this->setAdminUser();
        $report = (new student_simulation_service())->report((int) $student->id);
        $this->assertSame(0, $report['count']);
        $reasons = array_column($report['excluded'], 'reason', 'name');
        $this->assertSame(
            get_string('reason_notmandatory', 'mod_satisfactionsurvey'),
            $reasons['Optional survey']
        );
        $this->assertSame(
            get_string('reason_enrolexpired', 'mod_satisfactionsurvey'),
            $reasons['Expired enrolment survey']
        );
    }

    /**
     * Students cannot inspect the state or search other accounts.
     */
    public function test_student_cannot_search_accounts(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $this->expectException(\required_capability_exception::class);
        (new student_simulation_service())->find_users('Ana');
    }
}
