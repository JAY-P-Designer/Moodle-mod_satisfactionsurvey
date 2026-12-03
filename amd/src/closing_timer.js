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
 * Real-time closing/blocking countdown for the response form, mirroring how
 * mod_quiz locks an attempt exactly at its time limit rather than relying
 * on the student to reload the page. The remaining seconds are computed
 * server-side (from the survey's actual closedate/blockdate) to avoid any
 * client clock skew; this module only counts down locally from that
 * trusted starting point.
 *
 * When the countdown reaches zero, the submit button is disabled
 * immediately (so a half-typed submission is never sent to a server that
 * would reject it anyway) and the page reloads shortly after, so the
 * student sees the authoritative server-rendered state (closed notice, or
 * the course-blocked screen) rather than a confusing form error.
 *
 * @module     mod_satisfactionsurvey/closing_timer
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define(['core/str', 'core/notification'], function(Str, Notification) {
    'use strict';

    /** @var {Number} Show a visible countdown badge once this close, in seconds. */
    const WARNING_THRESHOLD_SECONDS = 5 * 60;

    /**
     * Format whole seconds as mm:ss (or hh:mm:ss when an hour or more remains).
     *
     * @param {Number} totalseconds Seconds remaining.
     * @returns {String}
     */
    const formatRemaining = (totalseconds) => {
        const hours = Math.floor(totalseconds / 3600);
        const minutes = Math.floor((totalseconds % 3600) / 60);
        const seconds = totalseconds % 60;
        const pad = (value) => String(value).padStart(2, '0');
        return hours > 0
            ? `${hours}:${pad(minutes)}:${pad(seconds)}`
            : `${minutes}:${pad(seconds)}`;
    };

    /**
     * Insert (once) a small fixed countdown badge above the response form.
     *
     * @param {HTMLElement} formEl The response form element.
     * @returns {HTMLElement} The badge's text node container.
     */
    const ensureBadge = (formEl) => {
        let badge = document.querySelector('[data-region="satisfactionsurvey-countdown"]');
        if (badge) {
            return badge;
        }
        badge = document.createElement('div');
        badge.setAttribute('data-region', 'satisfactionsurvey-countdown');
        badge.className = 'alert alert-warning d-flex align-items-center gap-2 mb-3';
        badge.setAttribute('role', 'timer');
        badge.setAttribute('aria-live', 'polite');
        badge.innerHTML = '<i class="fa fa-hourglass-half" aria-hidden="true"></i> '
            + '<span data-region="satisfactionsurvey-countdown-text"></span>';
        formEl.parentNode.insertBefore(badge, formEl);
        return badge;
    };

    return {
        /**
         * Start the countdown.
         *
         * @param {Number} secondsremaining Seconds until the survey stops
         *        accepting responses (min of closedate/blockdate distance),
         *        computed server-side. 0 or negative means already closed.
         */
        init: (secondsremaining) => {
            if (!secondsremaining || secondsremaining <= 0) {
                return;
            }
            const formEl = document.querySelector('.mod-satisfactionsurvey-responseform')
                || document.querySelector('form.mform');
            if (!formEl) {
                return;
            }

            let remaining = secondsremaining;
            let badgeShown = false;

            const tick = () => {
                remaining -= 1;

                if (remaining <= 0) {
                    clearInterval(interval);
                    const submitButtons = formEl.querySelectorAll(
                        'button[type="submit"], input[type="submit"]');
                    submitButtons.forEach((button) => {
                        button.disabled = true;
                    });
                    // Native Promise: jQuery promises have no finally().
                    Promise.resolve(Str.get_string('surveyclosednow', 'mod_satisfactionsurvey'))
                        .then((message) => {
                            Notification.addNotification({type: 'warning', message: message});
                            return null;
                        })
                        .catch(() => {
                            window.console.warn('mod_satisfactionsurvey: survey closed.');
                        })
                        .finally(() => {
                            window.setTimeout(() => window.location.reload(), 1500);
                        });
                    return;
                }

                if (remaining <= WARNING_THRESHOLD_SECONDS) {
                    if (!badgeShown) {
                        ensureBadge(formEl);
                        badgeShown = true;
                    }
                    const textEl = document.querySelector(
                        '[data-region="satisfactionsurvey-countdown-text"]');
                    if (textEl) {
                        Str.get_string('closingin', 'mod_satisfactionsurvey',
                            formatRemaining(remaining))
                            .then((message) => {
                                textEl.textContent = message;
                                return null;
                            })
                            .catch(() => {
                                textEl.textContent = formatRemaining(remaining);
                            });
                    }
                }
            };

            const interval = window.setInterval(tick, 1000);
        },
    };
});
