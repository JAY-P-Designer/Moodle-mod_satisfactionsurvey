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

/**
 * Central place resolving every student-facing message text this plugin
 * shows (the "Inquérito pendente" popup, the "novo inquérito disponível"
 * notification, and the "disciplina bloqueada" page) - each one is
 * admin-editable at runtime via notification_settings.php, stored as a
 * plugin config value, falling back to the plugin's own language string
 * whenever the admin has never customised it (empty config = "use the
 * default wording"). This is what lets an admin edit the wording without
 * needing to touch a language pack or redeploy the plugin.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class message_settings_service {
    /** @var string Config key prefix for every message text this service manages. */
    private const PREFIX = 'msg_';

    /** @var int Default snooze after "Answer later": four hours. */
    private const DEFAULT_POPUP_REMIND_INTERVAL = 14400;

    /**
     * Every editable message, grouped for display in the settings page.
     * Each group lists its heading string, its fields (config/lang key
     * => 'subject'|'body'|'text'), and which {$a->...} placeholders are
     * valid there. The settings form builds itself from this, so adding
     * a message here is all that is needed to make it editable.
     *
     * @return array<string, array>
     */
    public static function definitions(): array {
        return [
            'newsurvey' => [
                'label' => 'msgsection_newsurvey',
                'fields' => [
                    'newsurveysubject' => 'subject',
                    'newsurveybody' => 'body',
                ],
                'placeholders' => ['survey', 'course'],
            ],
            'reminder' => [
                'label' => 'msgsection_reminder',
                'fields' => [
                    'remindersubject' => 'subject',
                    'reminderbody' => 'body',
                ],
                'placeholders' => ['survey', 'course', 'deadline'],
            ],
            'blockednotify' => [
                'label' => 'msgsection_blockednotify',
                'fields' => [
                    'blockedsubject' => 'subject',
                    'blockedbody' => 'body',
                ],
                'placeholders' => ['survey', 'course'],
            ],
            'popup' => [
                'label' => 'msgsection_popup',
                'fields' => [
                    'popuptitle' => 'text',
                    'popupbody' => 'body',
                ],
                'placeholders' => [],
            ],
            'blockedpage' => [
                'label' => 'msgsection_blockedpage',
                'fields' => [
                    'blockedeyebrow' => 'text',
                    'blockedtitle' => 'text',
                    'blockedmessage' => 'body',
                    'blockedprimarybutton' => 'text',
                    'blockedsecondarybutton' => 'text',
                    'blockedfootnote' => 'text',
                ],
                'placeholders' => ['course', 'count'],
            ],
            'siteblockedpage' => [
                'label' => 'msgsection_siteblockedpage',
                'fields' => [
                    'siteblocked_eyebrow' => 'text',
                    'siteblocked_title' => 'text',
                    'siteblocked_message' => 'body',
                    'siteblocked_respond' => 'text',
                    'siteblocked_logout' => 'text',
                    'siteblocked_footnote' => 'text',
                ],
                'placeholders' => ['course', 'count'],
            ],
        ];
    }

    /**
     * Flat list of every editable message key.
     *
     * @return string[]
     */
    public static function all_keys(): array {
        $keys = [];
        foreach (self::definitions() as $group) {
            foreach (array_keys($group['fields']) as $key) {
                $keys[] = $key;
            }
        }
        return $keys;
    }

    /**
     * Safe, data-only context for the live preview of one settings group.
     *
     * @param string $groupkey Message group.
     * @return array Template context, with raw default tokens for substitution.
     */
    public static function preview_context(string $groupkey): array {
        $definition = self::definitions()[$groupkey] ?? null;
        if ($definition === null) {
            throw new \invalid_parameter_exception('Unknown message group');
        }
        $variables = [];
        foreach ($definition['placeholders'] as $key) {
            $variables[] = [
                'key' => $key,
                'id' => 'ss-preview-' . $groupkey . '-' . $key,
                'label' => get_string('preview_variable_' . $key, 'mod_satisfactionsurvey'),
                'value' => get_string('preview_example_' . $key, 'mod_satisfactionsurvey'),
            ];
        }
        $rows = [];
        foreach ($definition['fields'] as $key => $type) {
            $rows[] = [
                'key' => $key,
                'label' => get_string('msgfield_' . $key, 'mod_satisfactionsurvey'),
                'default' => get_string($key, 'mod_satisfactionsurvey'),
                'isbody' => $type === 'body',
            ];
        }
        return [
            'variables' => $variables,
            'rows' => $rows,
            'haspush' => in_array($groupkey, ['newsurvey', 'reminder', 'blockednotify'], true),
        ];
    }

    /**
     * Timing settings, one set per NOTIFICATION group (the on-screen
     * popup and blocked page are not sent, so they have none). Each
     * defines how far ahead of the survey's blocking deadline that
     * notification should go out, and how often it may repeat.
     *
     * @return array<string, array>
     */
    public static function timing_definitions(): array {
        return [
            'newsurvey' => [
                'lead' => ['default' => 0, 'label' => 'msgtiming_leadnewsurvey'],
                'repeat' => null, // Sent once, when the survey is created.
            ],
            'reminder' => [
                'lead' => ['default' => 3 * DAYSECS, 'label' => 'msgtiming_leadreminder'],
                'repeat' => ['default' => DAYSECS, 'label' => 'msgtiming_repeatreminder'],
            ],
            'blockednotify' => [
                'lead' => null, // Fires when blocking actually happens.
                'repeat' => null,
            ],
        ];
    }

    /**
     * A timing value in seconds, falling back to the definition's own
     * default when the admin has not set one.
     *
     * @param string $group One of timing_definitions()' keys.
     * @param string $which 'lead' or 'repeat'.
     * @return int Seconds.
     */
    public static function get_timing(string $group, string $which): int {
        $definitions = self::timing_definitions();
        if (empty($definitions[$group][$which])) {
            return 0;
        }
        $stored = get_config('mod_satisfactionsurvey', 'timing_' . $group . '_' . $which);
        if ($stored === false || $stored === '') {
            return (int) $definitions[$group][$which]['default'];
        }
        return (int) $stored;
    }

    /**
     * Whether a reminder should still be sent to a user who has already
     * SEEN one (opened/read it) but not yet answered. Off by default:
     * pestering someone who has demonstrably received the message is a
     * different, more intrusive decision than reminding someone who may
     * never have seen it at all, so it is opt-in.
     *
     * @return bool
     */
    public static function repeat_after_seen(): bool {
        return get_config('mod_satisfactionsurvey', 'timing_repeataftrseen') === '1';
    }

    /**
     * Get raw.
     *
     * @param string $key
     * @return string
     */
    public static function get_raw(string $key): string {
        return (string) get_config('mod_satisfactionsurvey', self::PREFIX . $key);
    }

    /**
     * Return the template currently used by the plugin, without resolving
     * runtime placeholders. The admin form uses this so fields show the
     * message students actually receive while tokens remain editable.
     *
     * @param string $key One of all_keys().
     * @return string
     */
    public static function get_form_value(string $key): string {
        $custom = trim(self::get_raw($key));
        return $custom !== '' ? $custom : get_string($key, 'mod_satisfactionsurvey');
    }

    /**
     * Legacy alias kept so existing callers (blocked_course_page.php,
     * get_pending_surveys.php, notify_new_survey.php) continue to work
     * unchanged - they only ever needed a flat key list.
     *
     * @return array<string,string>
     */
    public static function fields(): array {
        $flat = [];
        foreach (self::all_keys() as $key) {
            $flat[$key] = $key;
        }
        return $flat;
    }

    /**
     * Resolve one message text: the admin's own customised wording if
     * they have set one, otherwise this plugin's built-in default.
     *
     * @param string $field One of the keys from fields().
     * @param \stdClass|array|null $a Optional {$a->property} placeholder
     *        data (e.g. {$a->survey}, {$a->course}) - substituted into
     *        BOTH the custom text and the fallback string, so an admin
     *        customising the wording can still insert the actual survey
     *        or course name, exactly like the original built-in text
     *        does.
     * @return string
     */
    public static function get(string $field, $a = null): string {
        $custom = trim((string) get_config('mod_satisfactionsurvey', self::PREFIX . $field));
        if ($custom === '') {
            return get_string($field, 'mod_satisfactionsurvey', $a);
        }
        if (is_object($a) || is_array($a)) {
            $a = (object) $a;
            foreach (get_object_vars($a) as $key => $value) {
                $custom = str_replace('{$a->' . $key . '}', (string) $value, $custom);
            }
        }
        return $custom;
    }

    /**
     * Resolve the same blocked-access wording for web and native App views.
     *
     * @param bool $sitewide Whether the whole site is restricted.
     * @param string $coursename Formatted course/site name.
     * @param int $count Number of surveys causing the restriction.
     * @return array<string,string> Canonical blocked-page fields.
     */
    public static function get_blocked_messages(bool $sitewide, string $coursename, int $count): array {
        $variables = (object) ['course' => $coursename, 'count' => $count];
        $keys = [
            'blockedeyebrow' => 'siteblocked_eyebrow',
            'blockedtitle' => 'siteblocked_title',
            'blockedmessage' => 'siteblocked_message',
            'blockedprimarybutton' => 'siteblocked_respond',
            'blockedsecondarybutton' => 'siteblocked_logout',
            'blockedfootnote' => 'siteblocked_footnote',
        ];
        $messages = [];
        foreach ($keys as $coursekey => $sitekey) {
            $messages[$coursekey] = self::get($sitewide ? $sitekey : $coursekey, $variables);
        }
        return $messages;
    }

    /**
     * Current communication texts, shared by the popup WS and App pending page.
     * No text is cached in an App initialisation payload.
     *
     * @param array[] $surveys Pending rows, including blocking/sitewide/coursename.
     * @param bool $siteblocked Whether the whole site is restricted.
     * @param string $sitename Formatted site name.
     * @return array<string,string|int> Resolved messages and labels.
     */
    public static function get_pending_messages(array $surveys, bool $siteblocked, string $sitename): array {
        $blocking = array_values(array_filter($surveys, static fn(array $survey): bool =>
            !empty($survey['blocking']) && (!$siteblocked || !empty($survey['sitewide']))));
        $courses = array_values(array_unique(array_filter(array_map(
            static fn(array $survey): string => trim((string) $survey['coursename']),
            $blocking
        ))));
        $count = count($blocking);
        $messages = self::get_blocked_messages(
            $siteblocked,
            $siteblocked ? $sitename : implode(', ', $courses),
            $count
        );
        return [
            'popuptitle' => self::get('popuptitle'),
            'popupbody' => self::get('popupbody'),
            'blockingtitle' => $messages['blockedtitle'],
            'blockingnotice' => $messages['blockedmessage'],
            'blockingrespondlabel' => $messages['blockedprimarybutton'],
            'blockingcount' => $count,
            'blockingcountlabel' => get_string($count === 1
                ? 'mobile_blocking_count_one' : 'mobile_blocking_count_many', 'mod_satisfactionsurvey'),
            'respondlabel' => get_string('respondnow', 'mod_satisfactionsurvey'),
            'remindlaterlabel' => get_string('remindlater', 'mod_satisfactionsurvey'),
        ];
    }

    /**
     * Whether the pending-survey popup should only ever be shown once
     * per user (dismissed permanently after the very first time), or
     * keep reappearing every "remindinterval" while a survey is still
     * pending - the "modo de repetição" setting.
     *
     * @return bool True if "mostrar apenas uma vez".
     */
    public static function is_popup_showonce(): bool {
        return get_config('mod_satisfactionsurvey', 'msg_popup_showonce') === '1';
    }

    /**
     * Delay before a dismissed pending-survey popup may be displayed again.
     * A minimum of one minute prevents accidental rapid reopen loops.
     *
     * @return int Delay in seconds.
     */
    public static function get_popup_remind_interval(): int {
        $stored = get_config('mod_satisfactionsurvey', 'remindinterval');
        if ($stored === false || $stored === '') {
            return self::DEFAULT_POPUP_REMIND_INTERVAL;
        }
        return max(60, (int) $stored);
    }

    /**
     * Persist one message field's custom text (empty string reverts to
     * the built-in default, since get() treats an empty custom value as
     * "not customised").
     *
     * @param string $field One of the keys from fields().
     * @param string $value New text (blank to revert to default).
     */
    public static function set(string $field, string $value): void {
        set_config(self::PREFIX . $field, trim($value), 'mod_satisfactionsurvey');
    }
}
