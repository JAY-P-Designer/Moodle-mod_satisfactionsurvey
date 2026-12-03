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
 * Safe, reusable presentation of the support channels configured by the site.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class support_contacts {
    /**
     * Return the configured and validated support channels.
     *
     * Empty or invalid values are omitted. Phone links retain one optional
     * leading plus sign, while WhatsApp links contain digits only as required
     * by wa.me.
     *
     * @return array<int, array{type: string, label: string, value: string, url: string, icon: string}>
     */
    public static function get_contacts(): array {
        $contacts = [];

        $phone = trim((string) get_config('mod_satisfactionsurvey', 'supportphone'));
        $phonehref = self::normalise_phone_href($phone);
        if ($phone !== '' && $phonehref !== '') {
            $contacts[] = [
                'type' => 'phone',
                'label' => get_string('supportcallaction', 'mod_satisfactionsurvey'),
                'value' => $phone,
                'url' => $phonehref,
                'icon' => 'fa fa-phone',
            ];
        }

        $email = trim((string) get_config('mod_satisfactionsurvey', 'supportemail'));
        if ($email !== '' && validate_email($email)) {
            $contacts[] = [
                'type' => 'email',
                'label' => get_string('supportemailaction', 'mod_satisfactionsurvey'),
                'value' => $email,
                'url' => 'mailto:' . $email,
                'icon' => 'fa fa-envelope',
            ];
        }

        $whatsapp = trim((string) get_config('mod_satisfactionsurvey', 'supportwhatsapp'));
        $whatsappdigits = preg_replace('/\D+/', '', $whatsapp) ?? '';
        if ($whatsapp !== '' && $whatsappdigits !== '') {
            $contacts[] = [
                'type' => 'whatsapp',
                'label' => get_string('supportwhatsappaction', 'mod_satisfactionsurvey'),
                'value' => $whatsapp,
                'url' => 'https://wa.me/' . $whatsappdigits,
                'icon' => 'fa fa-comment',
            ];
        }

        return $contacts;
    }

    /**
     * Render the configured support channels as an accessible contact panel.
     *
     * @return string Empty when no valid channel is configured.
     */
    public static function render(): string {
        $contacts = self::get_contacts();
        if (!$contacts) {
            return '';
        }

        $links = '';
        foreach ($contacts as $contact) {
            $icon = \html_writer::tag('i', '', [
                'class' => $contact['icon'],
                'aria-hidden' => 'true',
            ]);
            $copy = \html_writer::span($contact['label'], 'ss-support-contact-label')
                . \html_writer::span(s($contact['value']), 'ss-support-contact-value');
            $attributes = [
                'class' => 'ss-support-contact-action ss-support-contact-' . $contact['type'],
                'aria-label' => $contact['label'] . ': ' . $contact['value'],
            ];
            if ($contact['type'] === 'whatsapp') {
                $attributes['target'] = '_blank';
                $attributes['rel'] = 'noopener noreferrer';
            }
            $links .= \html_writer::link(
                $contact['url'],
                \html_writer::span($icon, 'ss-support-contact-icon')
                    . \html_writer::span($copy, 'ss-support-contact-copy'),
                $attributes
            );
        }

        $heading = \html_writer::tag(
            'strong',
            get_string('supportcontacttitle', 'mod_satisfactionsurvey'),
            ['class' => 'ss-support-contact-title']
        )
            . \html_writer::div(
                get_string('supportcontactintro', 'mod_satisfactionsurvey'),
                'ss-support-contact-intro'
            );

        return \html_writer::div(
            $heading . \html_writer::div($links, 'ss-support-contact-actions'),
            'ss-support-contact-panel'
        );
    }

    /**
     * Build a dialable telephone URI from a human-readable number.
     *
     * @param string $phone Configured phone number.
     * @return string Telephone URI or an empty string when no digits exist.
     */
    private static function normalise_phone_href(string $phone): string {
        $phone = trim($phone);
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if ($digits === '') {
            return '';
        }
        $prefix = str_starts_with($phone, '+') ? '+' : '';
        return 'tel:' . $prefix . $digits;
    }
}
