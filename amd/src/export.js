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
 * Export toolbar behaviour: before following the PDF link, snapshot every
 * rendered chart as PNG and upload it so the server-side PDF can embed the
 * exact charts the user is seeing.
 *
 * @module     mod_satisfactionsurvey/export
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define([
    'mod_satisfactionsurvey/repository',
    'mod_satisfactionsurvey/charts',
    'core/notification',
], function(Repository, Charts, Notification) {
    'use strict';

    /**
     * Wire the PDF export button.
     *
     * @param {Number} cmid Course module id.
     * @param {Object<String, Object>} instances Chart instances by canvas id.
     */
    const init = (cmid, instances) => {
        const button = document.querySelector('[data-action="export-pdf"]');
        if (!button) {
            return;
        }
        button.addEventListener('click', (event) => {
            const ids = Object.keys(instances);
            if (!ids.length || button.dataset.uploaded === '1') {
                return; // Follow the link normally.
            }
            event.preventDefault();
            const images = ids.map((canvasid) => ({
                canvasid: canvasid,
                dataurl: Charts.toPng(instances[canvasid]),
            }));
            Repository.uploadChartImages(cmid, images)
                .then(() => {
                    button.dataset.uploaded = '1';
                    window.location.assign(button.href);
                    return null;
                })
                .catch((error) => {
                    // Fall back to a chart-less PDF rather than failing.
                    Notification.exception(error);
                    window.location.assign(button.href);
                });
        });
    };

    return {init};
});
