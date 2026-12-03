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
 * Automatic popup listing pending surveys, shown after login and while any
 * pending survey exists (respecting the "answer later" interval).
 *
 * @module     mod_satisfactionsurvey/pending_modal
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define([
    'mod_satisfactionsurvey/repository',
    'core/modal_save_cancel',
    'core/modal_events',
    'core/templates',
    'core/str',
    'core/notification',
], function(Repository, ModalSaveCancel, ModalEvents, Templates, Str, Notification) {
    'use strict';

    let modalOpen = false;
    let requestInFlight = false;

    /**
     * Fetch pending surveys and open the modal when needed.
     *
     * @param {Object} config Injected by the hook callback.
     * @param {String} config.pendingurl URL of the pending surveys page.
     */
    const init = (config) => {
        const check = () => {
            if (modalOpen || requestInFlight || document.hidden) {
                return;
            }
            requestInFlight = true;
            // Moodle web service calls return jQuery promises, which have no
            // finally(). Wrapping in a native Promise keeps the poller alive.
            Promise.resolve(Repository.getPendingSurveys())
                .then((result) => {
                    if (!result.count || !result.showpopup) {
                        return null;
                    }
                    modalOpen = true;
                    return show(result, config.pendingurl);
                })
                .catch((error) => {
                    modalOpen = false;
                    Notification.exception(error);
                })
                .finally(() => {
                    requestInFlight = false;
                });
        };

        check();
        // Only users who already have a server-confirmed pending survey
        // receive this poller. Enforce a safe lower bound to protect busy
        // Moodle sites from accidental high-frequency configuration.
        const seconds = Math.max(15, Number(config.pollinterval) || 15);
        window.setInterval(check, seconds * 1000);
    };

    /**
     * Build and display the modal.
     *
     * @param {Object} result WS payload {count, surveys}.
     * @param {String} pendingurl URL of the pending surveys page.
     * @returns {Promise}
     */
    const show = (result, pendingurl) => Promise.all([
        Promise.resolve(result.popuptitle),
        result.respondlabel
            ? Promise.resolve(result.respondlabel)
            : Str.get_string('respondnow', 'mod_satisfactionsurvey'),
        result.remindlaterlabel
            ? Promise.resolve(result.remindlaterlabel)
            : Str.get_string('remindlater', 'mod_satisfactionsurvey'),
        Templates.render('mod_satisfactionsurvey/pending_modal', result),
    ]).then(([title, respondNow, remindLater, body]) => {
        return ModalSaveCancel.create({
            title: title,
            body: body,
            buttons: {save: respondNow, cancel: remindLater},
            removeOnClose: true,
            show: true,
        }).then((modal) => {
            let leaving = false;
            let dismissed = false;
            const root = modal.getRoot();
            root.addClass('mod-satisfactionsurvey-pending-modal');
            root.find('[data-action="save"]')
                .addClass('ss-popup-primary-action')
                .prepend('<i class="fa fa-list-check me-2" aria-hidden="true"></i>');
            root.find('[data-action="cancel"]')
                .addClass('ss-popup-secondary-action')
                .prepend('<i class="fa fa-clock me-2" aria-hidden="true"></i>');
            root.on('click', '.ss-popup-survey-card', () => {
                leaving = true;
            });
            const dismiss = () => {
                if (dismissed) {
                    return;
                }
                dismissed = true;
                Repository.dismissPopup().catch(Notification.exception);
            };
            root.on(ModalEvents.save, () => {
                leaving = true;
                window.location.assign(pendingurl);
            });
            root.on(ModalEvents.cancel, () => {
                dismiss();
            });
            root.on(ModalEvents.hidden, () => {
                // Closing through the X has the same meaning as "Answer
                // me later"; otherwise the poll would reopen it 5 seconds
                // later and feel broken or aggressive.
                if (!leaving) {
                    dismiss();
                }
                modalOpen = false;
            });
            return modal;
        });
    });

    return {init};
});
