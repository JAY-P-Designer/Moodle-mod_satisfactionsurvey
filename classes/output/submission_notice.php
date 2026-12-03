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

/**
 * Content for Moodle's native, dismissible post-submission notifications.
 *
 * @package mod_satisfactionsurvey
 * @copyright 2026 Joaquim Pascoal Mulima Júnior
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class submission_notice {
    /**
     * Render structured content while Moodle retains its native alert and dismiss behaviour.
     *
     * @param string $title Title.
     * @param string $message Message.
     * @param bool $preview Preview.
     */
    public static function render(string $title, string $message, bool $preview = false): string {
        $icon = \html_writer::tag('i', '', [
            'class' => $preview ? 'fa fa-eye' : 'fa fa-check',
            'aria-hidden' => 'true',
        ]);
        $icon = \html_writer::span($icon, 'ss-feedback-icon', ['aria-hidden' => 'true']);
        $content = \html_writer::tag('strong', s($title), ['class' => 'ss-feedback-title'])
            . \html_writer::span(s($message), 'ss-feedback-message');
        return \html_writer::span(
            $icon . \html_writer::span($content, 'ss-feedback-content'),
            'ss-feedback' . ($preview ? ' ss-feedback-info' : ' ss-feedback-success')
        );
    }
}
