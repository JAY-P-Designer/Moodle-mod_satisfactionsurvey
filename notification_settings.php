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

/**
 * Admin page for managing every student-facing notification and message
 * this plugin sends or displays - the "novo inquérito", "lembrete" and
 * "disciplina bloqueada" notifications, plus the pending-surveys popup
 * and the blocked-course page.
 *
 * The whole form is generated from message_settings_service::
 * definitions(), so adding a new editable message needs only that one
 * definition - no changes here.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/formslib.php');

use mod_satisfactionsurvey\service\message_settings_service;

require_login(null, false);
$context = context_system::instance();
require_capability('mod/satisfactionsurvey:managenotifications', $context);

$allowedtabs = array_merge(array_keys(message_settings_service::definitions()), ['support']);
$activetab = optional_param('activetab', 'newsurvey', PARAM_ALPHANUMEXT);
if (!in_array($activetab, $allowedtabs, true)) {
    $activetab = 'newsurvey';
}

// Preserve the exact page (including dashboard tab and filters) from which
// the administrator opened these settings. The hidden returnurl field keeps
// it across save/send-now POST/redirect cycles; the dashboard is the safe
// fallback for direct visits and old bookmarks.
$dashboardurl = new moodle_url('/mod/satisfactionsurvey/dashboard.php');
$returnurlvalue = optional_param('returnurl', '', PARAM_LOCALURL);
if ($returnurlvalue === '') {
    $referer = get_local_referer(false);
    if ($referer && strpos($referer, '/mod/satisfactionsurvey/notification_settings.php') === false) {
        $returnurlvalue = clean_param($referer, PARAM_LOCALURL);
    }
}
$returnurl = $returnurlvalue !== '' ? new moodle_url($returnurlvalue) : $dashboardurl;
$settingsparams = [
    'returnurl' => $returnurl->out(false),
    'activetab' => $activetab,
];

$PAGE->set_url('/mod/satisfactionsurvey/notification_settings.php', $settingsparams);
$PAGE->set_context($context);
$PAGE->set_title(get_string('notificationsettings_title', 'mod_satisfactionsurvey'));
$PAGE->set_heading(get_string('notificationsettings_title', 'mod_satisfactionsurvey'));
$PAGE->set_pagelayout('standard');
$PAGE->add_body_class('ss-msgsettings-page ss-wide-page');
$PAGE->navbar->add(
    get_string('dashboardtitle', 'mod_satisfactionsurvey'),
    new moodle_url('/mod/satisfactionsurvey/dashboard.php')
);
$PAGE->navbar->add(get_string('notificationsettings_title', 'mod_satisfactionsurvey'));
$PAGE->requires->js_call_amd('mod_satisfactionsurvey/notification_settings', 'init', [$activetab]);

/**
 * Settings form, built entirely from the service's definitions.
 */
class notification_settings_form extends moodleform {
    /**
     * Definition.
     */
    protected function definition(): void {
        global $OUTPUT;
        $mform = $this->_form;

        $tabs = [
            'newsurvey' => ['label' => 'notificationsettings_tab_newsurvey', 'icon' => 'fa-bullhorn'],
            'reminder' => ['label' => 'notificationsettings_tab_reminder', 'icon' => 'fa-bell'],
            'blockednotify' => ['label' => 'notificationsettings_tab_blockednotify', 'icon' => 'fa-lock'],
            'popup' => ['label' => 'notificationsettings_tab_popup', 'icon' => 'fa-window-restore'],
            'blockedpage' => ['label' => 'notificationsettings_tab_blockedpage',
                'icon' => 'fa-triangle-exclamation'],
            'siteblockedpage' => ['label' => 'notificationsettings_tab_siteblockedpage',
                'icon' => 'fa-globe'],
            'support' => ['label' => 'notificationsettings_tab_support',
                'icon' => 'fa-headset'],
        ];
        $activetab = $this->_customdata['activetab'] ?? 'newsurvey';

        $mform->addElement('hidden', 'returnurl', $this->_customdata['returnurl'] ?? '');
        $mform->setType('returnurl', PARAM_LOCALURL);
        $mform->addElement('hidden', 'activetab', $activetab);
        $mform->setType('activetab', PARAM_ALPHANUMEXT);

        $tabhtml = '<div class="ss-msgsettings-workspace">'
            . '<nav class="ss-msgsettings-tabs" role="tablist" aria-label="'
            . s(get_string('notificationsettings_tabslabel', 'mod_satisfactionsurvey')) . '">';
        foreach ($tabs as $tabkey => $tab) {
            $isactive = $tabkey === $activetab;
            $tabhtml .= '<button type="button" class="ss-msgsettings-tab'
                . ($isactive ? ' active' : '') . '" role="tab" data-msg-tab="' . $tabkey . '"'
                . ' id="ss-msg-tab-' . $tabkey . '" aria-controls="ss-msg-panel-' . $tabkey . '"'
                . ' aria-selected="' . ($isactive ? 'true' : 'false') . '" tabindex="'
                . ($isactive ? '0' : '-1') . '">'
                . '<i class="fa ' . $tab['icon'] . '" aria-hidden="true"></i>'
                . '<span>' . s(get_string($tab['label'], 'mod_satisfactionsurvey')) . '</span></button>';
        }
        $tabhtml .= '</nav><div class="ss-msgsettings-panels">';
        $mform->addElement('html', $tabhtml);

        // Icon per group, so each block is recognisable at a glance
        // rather than reading as one long undifferentiated list.
        $icons = [
            'newsurvey' => 'fa-bullhorn',
            'reminder' => 'fa-bell',
            'blockednotify' => 'fa-lock',
            'popup' => 'fa-window-restore',
            'blockedpage' => 'fa-triangle-exclamation',
            'siteblockedpage' => 'fa-globe',
        ];

        foreach (message_settings_service::definitions() as $groupkey => $group) {
            $isactive = $groupkey === $activetab;
            $mform->addElement('html', '<section class="ss-msgsettings-panel'
                . ($isactive ? ' active' : '') . '" data-msg-panel="' . $groupkey . '"'
                . ' id="ss-msg-panel-' . $groupkey . '" role="tabpanel"'
                . ' aria-labelledby="ss-msg-tab-' . $groupkey . '"'
                . ($isactive ? '' : ' hidden') . '>');

            // A styled card wrapper per message, instead of mform's own
            // plain collapsible header - the page was otherwise a flat
            // stack of fields with nothing separating the five different
            // messages from one another.
            $mform->addElement(
                'html',
                '<div class="ss-msgcard"><div class="ss-msgcard-head">'
                . '<span class="ss-msgcard-icon"><i class="fa '
                . ($icons[$groupkey] ?? 'fa-envelope') . '" aria-hidden="true"></i></span>'
                . '<span class="ss-msgcard-title">'
                . s(get_string($group['label'], 'mod_satisfactionsurvey'))
                . '</span></div><div class="ss-msgcard-body">'
            );

            // Show which placeholders this particular message supports -
            // they differ per message (only the reminder has a deadline,
            // for instance), and an admin cannot be expected to guess.
            if (!empty($group['placeholders'])) {
                $tokens = array_map(
                    static fn($p) => '<code>{$a->' . $p . '}</code>',
                    $group['placeholders']
                );
                $mform->addElement(
                    'static',
                    'hint_' . $groupkey,
                    '',
                    html_writer::div(
                        get_string('msg_placeholderhint', 'mod_satisfactionsurvey')
                            . ' ' . implode(', ', $tokens),
                        'alert alert-info py-2 small mb-2'
                    )
                );
            }

            foreach ($group['fields'] as $key => $type) {
                $label = get_string('msgfield_' . $key, 'mod_satisfactionsurvey');
                if ($type === 'body') {
                    $mform->addElement(
                        'textarea',
                        $key,
                        $label,
                        ['rows' => 3, 'cols' => 70]
                    );
                } else {
                    $mform->addElement('text', $key, $label, ['size' => 70]);
                }
                $mform->setType($key, PARAM_TEXT);
                // Keep the built-in wording visible below the field as a
                // restore reference. The field itself is populated later
                // with the effective template (custom text or default).
                $mform->addElement(
                    'static',
                    'default_' . $key,
                    '',
                    html_writer::div(
                        get_string('msg_currentdefault', 'mod_satisfactionsurvey')
                            . ' ' . s(get_string(
                                $key,
                                'mod_satisfactionsurvey',
                                (object) [
                                    'survey' => '…', 'course' => '…',
                                    'deadline' => '…', 'count' => '…',
                                ]
                            )),
                        'text-muted small mb-3'
                    )
                );
            }

            $mform->addElement('html', $OUTPUT->render_from_template(
                'mod_satisfactionsurvey/message_preview',
                message_settings_service::preview_context($groupkey)
            ));

            // The popup's dismiss behaviour belongs beside its visible text,
            // not hidden in the plugin's generic site settings. Administrators
            // can choose periodic snoozing or a permanent one-time dismissal,
            // and define exactly what "Lembrar mais tarde" means.
            if ($groupkey === 'popup') {
                $mform->addElement(
                    'select',
                    'popup_repeatmode',
                    get_string('notificationsettings_repeatmode', 'mod_satisfactionsurvey'),
                    [
                        0 => get_string(
                            'notificationsettings_repeatinterval',
                            'mod_satisfactionsurvey'
                        ),
                        1 => get_string(
                            'notificationsettings_repeatonce',
                            'mod_satisfactionsurvey'
                        ),
                    ]
                );
                $mform->addHelpButton(
                    'popup_repeatmode',
                    'notificationsettings_repeatmode',
                    'mod_satisfactionsurvey'
                );

                $mform->addElement(
                    'duration',
                    'popup_remindinterval',
                    get_string('popup_snoozeinterval', 'mod_satisfactionsurvey'),
                    [
                        'optional' => false,
                        'defaultunit' => HOURSECS,
                    ]
                );
                $mform->addHelpButton(
                    'popup_remindinterval',
                    'popup_snoozeinterval',
                    'mod_satisfactionsurvey'
                );
                $mform->hideIf('popup_remindinterval', 'popup_repeatmode', 'eq', 1);
            }

            // Timing controls, only for groups that actually have any
            // (the on-screen popup and blocked page are not "sent", so
            // there is nothing to schedule for them).
            $timings = message_settings_service::timing_definitions();
            if (!empty($timings[$groupkey])) {
                $durationopts = ['optional' => false, 'defaultunit' => DAYSECS];
                if (!empty($timings[$groupkey]['lead'])) {
                    $mform->addElement(
                        'duration',
                        'timing_' . $groupkey . '_lead',
                        get_string($timings[$groupkey]['lead']['label'], 'mod_satisfactionsurvey'),
                        $durationopts
                    );
                    $mform->addHelpButton(
                        'timing_' . $groupkey . '_lead',
                        $timings[$groupkey]['lead']['label'],
                        'mod_satisfactionsurvey'
                    );
                }
                if (!empty($timings[$groupkey]['repeat'])) {
                    $mform->addElement(
                        'duration',
                        'timing_' . $groupkey . '_repeat',
                        get_string($timings[$groupkey]['repeat']['label'], 'mod_satisfactionsurvey'),
                        $durationopts
                    );
                    $mform->addHelpButton(
                        'timing_' . $groupkey . '_repeat',
                        $timings[$groupkey]['repeat']['label'],
                        'mod_satisfactionsurvey'
                    );
                }
                if ($groupkey === 'reminder') {
                    $mform->addElement(
                        'advcheckbox',
                        'timing_repeataftrseen',
                        get_string('msgtiming_repeataftrseen', 'mod_satisfactionsurvey')
                    );
                    $mform->addHelpButton(
                        'timing_repeataftrseen',
                        'msgtiming_repeataftrseen',
                        'mod_satisfactionsurvey'
                    );
                }
            }

            $mform->addElement('html', '</div></div>'); // Close ss-msgcard-body + ss-msgcard.

            if ($groupkey === 'reminder' && !empty($this->_customdata['sendnowurl'])) {
                $mform->addElement(
                    'html',
                    '<aside class="ss-msgsettings-sendnow" aria-labelledby="ss-sendnow-title">'
                    . '<span class="ss-msgsettings-sendnow-icon"><i class="fa fa-paper-plane"'
                    . ' aria-hidden="true"></i></span><div class="ss-msgsettings-sendnow-copy">'
                    . '<h3 id="ss-sendnow-title">'
                    . s(get_string('msgtiming_sendnowheading', 'mod_satisfactionsurvey')) . '</h3>'
                    . '<p>' . s(get_string('msgtiming_sendnowdesc', 'mod_satisfactionsurvey')) . '</p></div>'
                    . html_writer::link(
                        $this->_customdata['sendnowurl'],
                        html_writer::tag('i', '', ['class' => 'fa fa-paper-plane me-2',
                            'aria-hidden' => 'true'])
                        . get_string('msgtiming_sendnow', 'mod_satisfactionsurvey'),
                        ['class' => 'btn btn-primary text-nowrap']
                    )
                    . '</aside>'
                );
            }

            // Each tab has its own visible action area. The buttons still
            // submit this single Moodle form, while activetab identifies the
            // section the administrator is editing and is preserved by the
            // tab controller across the redirect after saving.
            $mform->addElement(
                'html',
                '<div class="ss-msgsettings-panelactions">'
                . '<div class="ss-msgsettings-blankhint">'
                . html_writer::tag('i', '', [
                    'class' => 'fa fa-circle-info me-2',
                    'aria-hidden' => 'true',
                ])
                . s(get_string('msg_blankhint', 'mod_satisfactionsurvey'))
                . '</div><div class="ss-msgsettings-actionbuttons">'
                . html_writer::tag('button', s(get_string('savechanges')), [
                    'type' => 'submit',
                    'name' => 'submitbutton',
                    'value' => '1',
                    'class' => 'btn btn-primary',
                ])
                . html_writer::tag('button', s(get_string('cancel')), [
                    'type' => 'submit',
                    'name' => 'cancel',
                    'value' => '1',
                    'class' => 'btn btn-secondary',
                ])
                . '</div></div>'
            );

            $mform->addElement('html', '</section>');
        }

        $supportactive = $activetab === 'support';
        $mform->addElement('html', '<section class="ss-msgsettings-panel'
            . ($supportactive ? ' active' : '') . '" data-msg-panel="support"'
            . ' id="ss-msg-panel-support" role="tabpanel"'
            . ' aria-labelledby="ss-msg-tab-support"'
            . ($supportactive ? '' : ' hidden') . '>');
        $mform->addElement(
            'html',
            '<div class="ss-msgcard"><div class="ss-msgcard-head">'
            . '<span class="ss-msgcard-icon"><i class="fa fa-headset" aria-hidden="true"></i></span>'
            . '<span class="ss-msgcard-title">'
            . s(get_string('supportheading', 'mod_satisfactionsurvey'))
            . '</span></div><div class="ss-msgcard-body">'
            . html_writer::div(
                get_string('supportsettingsintro', 'mod_satisfactionsurvey'),
                'alert alert-info mb-3'
            )
        );

        foreach (['supportphone', 'supportemail', 'supportwhatsapp'] as $field) {
            $mform->addElement(
                'text',
                $field,
                get_string($field, 'mod_satisfactionsurvey'),
                ['size' => 70]
            );
            $mform->setType($field, $field === 'supportemail' ? PARAM_EMAIL : PARAM_TEXT);
            $mform->addElement(
                'static',
                'description_' . $field,
                '',
                html_writer::div(
                    get_string($field . '_desc', 'mod_satisfactionsurvey'),
                    'text-muted small mb-3'
                )
            );
        }

        $mform->addElement('html', '</div></div>');
        $mform->addElement(
            'html',
            '<div class="ss-msgsettings-panelactions">'
            . '<div class="ss-msgsettings-blankhint">'
            . html_writer::tag('i', '', [
                'class' => 'fa fa-circle-info me-2',
                'aria-hidden' => 'true',
            ])
            . s(get_string('supportblankhint', 'mod_satisfactionsurvey'))
            . '</div><div class="ss-msgsettings-actionbuttons">'
            . html_writer::tag('button', s(get_string('savechanges')), [
                'type' => 'submit',
                'name' => 'submitbutton',
                'value' => '1',
                'class' => 'btn btn-primary',
            ])
            . html_writer::tag('button', s(get_string('cancel')), [
                'type' => 'submit',
                'name' => 'cancel',
                'value' => '1',
                'class' => 'btn btn-secondary',
            ])
            . '</div></div></section>'
        );

        $mform->addElement('html', '</div></div>'); // Close panels + workspace.
    }

    /**
     * Validate the optional support channels before storing them.
     *
     * @param array $data Submitted values.
     * @param array $files Submitted files.
     * @return array Field errors.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $phone = trim((string) ($data['supportphone'] ?? ''));
        if ($phone !== '' && (preg_replace('/\D+/', '', $phone) ?? '') === '') {
            $errors['supportphone'] = get_string('supportphoneinvalid', 'mod_satisfactionsurvey');
        }
        $email = trim((string) ($data['supportemail'] ?? ''));
        if ($email !== '' && !validate_email($email)) {
            $errors['supportemail'] = get_string('supportemailinvalid', 'mod_satisfactionsurvey');
        }
        $whatsapp = trim((string) ($data['supportwhatsapp'] ?? ''));
        if ($whatsapp !== '' && (preg_replace('/\D+/', '', $whatsapp) ?? '') === '') {
            $errors['supportwhatsapp'] = get_string('supportwhatsappinvalid', 'mod_satisfactionsurvey');
        }
        return $errors;
    }
}

$sendnowurl = new moodle_url('/mod/satisfactionsurvey/notification_settings.php', [
    'sendnow' => 1,
    'sesskey' => sesskey(),
    'returnurl' => $returnurl->out(false),
    'activetab' => 'reminder',
]);

// Note - "Enviar agora": runs the reminder task immediately instead of waiting
// for its next scheduled run - so an admin who has just reworded a
// message (or shortened its interval) can push it out at once rather
// than wondering whether the change took effect. Guarded by sesskey
// since it causes real messages to be sent.
if (optional_param('sendnow', 0, PARAM_BOOL) && confirm_sesskey()) {
    $task = new \mod_satisfactionsurvey\task\send_reminders();
    $sent = $task->send_now(true);
    redirect(
        new moodle_url('/mod/satisfactionsurvey/notification_settings.php', [
        'returnurl' => $returnurl->out(false),
        'activetab' => 'reminder',
        ]),
        get_string(
            $sent > 0 ? 'msgtiming_sentnow' : 'msgtiming_norecipients',
            'mod_satisfactionsurvey',
            $sent
        ),
        null,
        $sent > 0 ? \core\output\notification::NOTIFY_SUCCESS
        : \core\output\notification::NOTIFY_WARNING
    );
}

$form = new notification_settings_form(null, [
    'returnurl' => $returnurl->out(false),
    'activetab' => $activetab,
    'sendnowurl' => $sendnowurl->out(false),
]);

if ($form->is_cancelled()) {
    redirect($returnurl);
} else if ($data = $form->get_data()) {
    foreach (message_settings_service::all_keys() as $key) {
        $value = trim((string) ($data->$key ?? ''));
        // The form is intentionally prefilled with the effective default.
        // Do not turn an unchanged built-in translation into a needless
        // custom override; this keeps future language-pack updates flowing.
        if ($value === trim(get_string($key, 'mod_satisfactionsurvey'))) {
            $value = '';
        }
        message_settings_service::set($key, $value);
    }
    foreach (message_settings_service::timing_definitions() as $groupkey => $timing) {
        foreach (['lead', 'repeat'] as $which) {
            if (empty($timing[$which])) {
                continue;
            }
            $field = 'timing_' . $groupkey . '_' . $which;
            set_config($field, (int) ($data->$field ?? 0), 'mod_satisfactionsurvey');
        }
    }
    set_config(
        'timing_repeataftrseen',
        !empty($data->timing_repeataftrseen) ? '1' : '0',
        'mod_satisfactionsurvey'
    );
    set_config(
        'msg_popup_showonce',
        !empty($data->popup_repeatmode) ? '1' : '0',
        'mod_satisfactionsurvey'
    );
    set_config(
        'remindinterval',
        max(60, (int) ($data->popup_remindinterval ?? 4 * HOURSECS)),
        'mod_satisfactionsurvey'
    );
    set_config(
        'supportphone',
        trim((string) ($data->supportphone ?? '')),
        'mod_satisfactionsurvey'
    );
    set_config(
        'supportemail',
        trim((string) ($data->supportemail ?? '')),
        'mod_satisfactionsurvey'
    );
    set_config(
        'supportwhatsapp',
        trim((string) ($data->supportwhatsapp ?? '')),
        'mod_satisfactionsurvey'
    );
    $savedtab = in_array((string) ($data->activetab ?? ''), $allowedtabs, true)
        ? (string) $data->activetab : 'newsurvey';
    redirect(
        new moodle_url('/mod/satisfactionsurvey/notification_settings.php', [
        'returnurl' => $returnurl->out(false),
        'activetab' => $savedtab,
        ]),
        get_string('changessaved'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
} else {
    $current = [];
    foreach (message_settings_service::all_keys() as $key) {
        // Show the template currently in use. Administrators can still clear
        // a field before saving to restore the built-in wording.
        $current[$key] = message_settings_service::get_form_value($key);
    }
    foreach (message_settings_service::timing_definitions() as $groupkey => $timing) {
        foreach (['lead', 'repeat'] as $which) {
            if (empty($timing[$which])) {
                continue;
            }
            $current['timing_' . $groupkey . '_' . $which] =
                message_settings_service::get_timing($groupkey, $which);
        }
    }
    $current['timing_repeataftrseen'] = message_settings_service::repeat_after_seen() ? 1 : 0;
    $current['popup_repeatmode'] = message_settings_service::is_popup_showonce() ? 1 : 0;
    $current['popup_remindinterval'] = message_settings_service::get_popup_remind_interval();
    $current['supportphone'] = (string) get_config('mod_satisfactionsurvey', 'supportphone');
    $current['supportemail'] = (string) get_config('mod_satisfactionsurvey', 'supportemail');
    $current['supportwhatsapp'] = (string) get_config('mod_satisfactionsurvey', 'supportwhatsapp');
    $form->set_data($current);
}

echo $OUTPUT->header();
echo html_writer::start_div('ss-msgsettings-shell');
$toolbaractions = '';
if (has_capability('mod/satisfactionsurvey:viewdashboard', $context)) {
    $toolbaractions .= html_writer::link(
        new moodle_url('/mod/satisfactionsurvey/student_simulation.php'),
        html_writer::tag('i', '', ['class' => 'fa fa-user', 'aria-hidden' => 'true'])
            . html_writer::tag('span', get_string('simulation_title', 'mod_satisfactionsurvey')),
        ['class' => 'btn btn-outline-primary']
    );
}
if (has_capability('mod/satisfactionsurvey:diagnose', $context)) {
    $toolbaractions .= html_writer::link(
        new moodle_url('/mod/satisfactionsurvey/diagnose.php'),
        html_writer::tag('i', '', [
            'class' => 'fa fa-stethoscope', 'aria-hidden' => 'true',
        ]) . html_writer::tag('span', get_string('diagnose_pushbutton', 'mod_satisfactionsurvey')),
        ['class' => 'btn btn-outline-primary']
    );
}
$toolbaractions .= html_writer::link(
    $returnurl,
    html_writer::tag('i', '', ['class' => 'fa fa-arrow-left', 'aria-hidden' => 'true'])
        . html_writer::tag('span', get_string('notificationsettings_back', 'mod_satisfactionsurvey')),
    ['class' => 'btn btn-outline-secondary ss-msgsettings-back']
);
echo html_writer::div(
    html_writer::div(
        html_writer::tag(
            'span',
            html_writer::tag('i', '', [
            'class' => 'fa fa-sliders', 'aria-hidden' => 'true']),
            ['class' => 'ss-msgsettings-intro-icon']
        )
        . html_writer::div(
            html_writer::tag('strong', get_string(
                'notificationsettings_introtitle',
                'mod_satisfactionsurvey'
            ))
            . html_writer::tag('span', get_string(
                'notificationsettings_intro',
                'mod_satisfactionsurvey'
            )),
            'ss-msgsettings-intro-copy'
        ),
        'ss-msgsettings-intro'
    )
    . html_writer::div($toolbaractions, 'ss-msgsettings-toolbar-actions'),
    'ss-msgsettings-toolbar'
);
$form->display();
echo html_writer::end_div();
echo $OUTPUT->footer();
