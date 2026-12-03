// This file is part of Moodle - https://moodle.org/
// Licensed under the GNU GPL v3 or later: https://www.gnu.org/copyleft/gpl.html
/** Place the server-rendered institutional surveys above the Dashboard blocks. */
define([], function() {
    'use strict';
    return {
        init: () => {
            const card = document.getElementById('ss-user-dashboard-surveys');
            const main = document.querySelector('#region-main [role="main"]')
                || document.querySelector('#region-main') || document.querySelector('[role="main"]');
            if (card && main && card.parentNode !== main) {
                main.prepend(card);
            }
        },
    };
});
