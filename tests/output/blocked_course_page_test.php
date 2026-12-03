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

namespace mod_satisfactionsurvey\output;

use advanced_testcase;
use context_system;

/**
 * Tests for contextual actions on the blocked-access page.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey\output\blocked_course_page
 */
final class blocked_course_page_test extends advanced_testcase {
    /**
     * An institution-wide block offers logout rather than postponement.
     */
    public function test_sitewide_block_uses_logout_action(): void {
        global $PAGE;

        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_context(context_system::instance());

        $data = (new blocked_course_page(
            'Example campus',
            1,
            'https://example.test/mod/satisfactionsurvey/view.php?id=10',
            true,
            'https://example.test/login/logout.php?sesskey=test',
            'Institutional survey'
        ))->export_for_template($PAGE->get_renderer('core'));

        $this->assertTrue($data->sitewide);
        $this->assertSame(
            get_string('siteblocked_logout', 'mod_satisfactionsurvey'),
            $data->blockedsecondarybutton
        );
        $this->assertSame('fa-arrow-right-from-bracket', $data->secondaryicon);
        $this->assertStringContainsString('/login/logout.php', $data->homeurl);
    }

    /**
     * A course-only block retains the safe route back to the dashboard.
     */
    public function test_course_block_uses_dashboard_action(): void {
        global $PAGE;

        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_context(context_system::instance());

        $data = (new blocked_course_page(
            'Example course',
            1,
            'https://example.test/mod/satisfactionsurvey/view.php?id=20',
            false,
            null,
            'Course survey'
        ))->export_for_template($PAGE->get_renderer('core'));

        $this->assertFalse($data->sitewide);
        $this->assertSame(
            get_string('blockedsecondarybutton', 'mod_satisfactionsurvey'),
            $data->blockedsecondarybutton
        );
        $this->assertSame('fa-house', $data->secondaryicon);
        $this->assertStringContainsString('/my/', $data->homeurl);
    }
}
