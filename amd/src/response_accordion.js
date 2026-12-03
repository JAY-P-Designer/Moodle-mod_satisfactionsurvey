// This file is part of Moodle - https://moodle.org/
// Licensed under the GNU GPL v3 or later: https://www.gnu.org/copyleft/gpl.html
/**
 * Keep at most one response expanded, including browsers without details[name].
 * @module mod_satisfactionsurvey/response_accordion
 */
define([], function() {
    'use strict';

    const isResponse = (entry, list) => entry.parentElement === list
        && entry.tagName === 'DETAILS' && entry.classList.contains('report-response-card');

    const closeOthers = (active, list) => {
        Array.from(list.children).forEach(entry => {
            if (entry !== active && isResponse(entry, list) && entry.open) {
                entry.open = false;
            }
        });
    };

    const init = () => {
        document.querySelectorAll('.report-response-list').forEach(list => {
            if (list.dataset.responseAccordionBound === '1') {
                return;
            }
            list.dataset.responseAccordionBound = '1';
            const firstOpen = Array.from(list.children).find(entry => isResponse(entry, list) && entry.open);
            if (firstOpen) {
                closeOthers(firstOpen, list);
            }
            // Toggle does not bubble; capture also preserves native keyboard handling.
            list.addEventListener('toggle', event => {
                if (isResponse(event.target, list) && event.target.open) {
                    closeOthers(event.target, list);
                }
            }, true);
        });
    };

    return {init};
});
