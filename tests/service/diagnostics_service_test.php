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

/**
 * Diagnostics service test.
 *
 * @package mod_satisfactionsurvey
 * @covers \mod_satisfactionsurvey\service\diagnostics_service
 *
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class diagnostics_service_test extends advanced_testcase {
    /**
     * Course filtering and hidden/optional survey states remain distinct.
     */
    public function test_current_rules_and_native_visibility(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/satisfactionsurvey/locallib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_satisfactionsurvey');
        $active = $generator->create_instance(['course' => $course->id, 'mandatory' => 1,
            'availability' => 1, 'opendate' => time() - HOURSECS, 'blockdate' => time() - MINSECS,
            'closedate' => time() + DAYSECS]);
        $hidden = $generator->create_instance(['course' => $course->id, 'mandatory' => 1,
            'availability' => 1, 'opendate' => time() - HOURSECS, 'blockdate' => time() - MINSECS,
            'closedate' => time() + DAYSECS]);
        $cm = get_coursemodule_from_instance('satisfactionsurvey', $hidden->id, $course->id);
        $DB->set_field('course_modules', 'visible', 0, ['id' => $cm->id]);
        $optional = $generator->create_instance(['course' => $course->id, 'mandatory' => 0,
            'availability' => 1, 'opendate' => time() - HOURSECS, 'blockdate' => time() - MINSECS,
            'closedate' => time() + DAYSECS]);
        $other = $this->getDataGenerator()->create_course();
        $generator->create_instance(['course' => $other->id]);
        $notifications = $DB->count_records('notifications');
        $data = (new diagnostics_service())->report((int) $course->id);
        $this->assertCount(3, $data['surveys']);
        $this->assertSame(1, $data['blockingcount']);
        $rows = array_column($data['surveys'], null, 'id');
        $this->assertTrue($rows[$active->id]['blocking']);
        $this->assertFalse($rows[$hidden->id]['blocking']);
        $this->assertFalse($rows[$optional->id]['blocking']);
        $this->assertSame($notifications, $DB->count_records('notifications'));
    }

    /**
     * The diagnostic service enforces its own capability.
     */
    public function test_unauthorised_account_is_rejected(): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\required_capability_exception::class);
        (new diagnostics_service())->report();
    }
}
