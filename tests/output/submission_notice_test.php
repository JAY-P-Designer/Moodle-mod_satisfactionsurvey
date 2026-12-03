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

/**
 * Tests for structured post-submission notices.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey\output\submission_notice
 */
final class submission_notice_test extends advanced_testcase {
    /**
     * Success content uses separate semantic title and message elements.
     */
    public function test_success_notice_has_structured_content(): void {
        $html = submission_notice::render('Thank you', 'Access restored.');

        $this->assertStringContainsString('ss-feedback-success', $html);
        $this->assertStringContainsString('ss-feedback-title', $html);
        $this->assertStringContainsString('ss-feedback-message', $html);
        $this->assertStringContainsString('fa-check', $html);
        $this->assertStringContainsString('Thank you', $html);
        $this->assertStringContainsString('Access restored.', $html);
    }

    /**
     * User-controlled content is escaped before entering the notification.
     */
    public function test_notice_escapes_text(): void {
        $html = submission_notice::render('<b>Title</b>', '<script>alert(1)</script>');

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<b>Title</b>', $html);
    }
}
