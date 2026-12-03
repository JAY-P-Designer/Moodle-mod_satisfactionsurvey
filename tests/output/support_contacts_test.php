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
 * Tests for the student-facing support contact panel.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_satisfactionsurvey\output\support_contacts
 */
final class support_contacts_test extends advanced_testcase {
    /**
     * Valid channels are normalised into safe action URLs.
     */
    public function test_valid_contacts_are_normalised(): void {
        $this->resetAfterTest();
        set_config('supportphone', '+258 21 123 456', 'mod_satisfactionsurvey');
        set_config('supportemail', 'apoio@example.org', 'mod_satisfactionsurvey');
        set_config('supportwhatsapp', '+258 84 123 4567', 'mod_satisfactionsurvey');

        $contacts = support_contacts::get_contacts();

        $this->assertCount(3, $contacts);
        $this->assertSame('tel:+25821123456', $contacts[0]['url']);
        $this->assertSame('mailto:apoio@example.org', $contacts[1]['url']);
        $this->assertSame('https://wa.me/258841234567', $contacts[2]['url']);
    }

    /**
     * Empty and invalid channels never create broken actions.
     */
    public function test_invalid_contacts_are_omitted(): void {
        $this->resetAfterTest();
        set_config('supportphone', 'sem número', 'mod_satisfactionsurvey');
        set_config('supportemail', 'email inválido', 'mod_satisfactionsurvey');
        set_config('supportwhatsapp', '', 'mod_satisfactionsurvey');

        $this->assertSame([], support_contacts::get_contacts());
        $this->assertSame('', support_contacts::render());
    }

    /**
     * Configured values are escaped in the rendered panel.
     */
    public function test_render_escapes_display_values(): void {
        $this->resetAfterTest();
        set_config('supportphone', '+258 21 123 456 <script>', 'mod_satisfactionsurvey');

        $html = support_contacts::render();

        $this->assertStringContainsString('tel:+25821123456', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>', $html);
    }
}
