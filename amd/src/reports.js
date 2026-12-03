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
 * Reports page: fetch aggregated datasets and render every chart card.
 *
 * @module     mod_satisfactionsurvey/reports
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define([
    'mod_satisfactionsurvey/repository',
    'mod_satisfactionsurvey/charts',
    'mod_satisfactionsurvey/export',
    'core/notification',
], function(Repository, Charts, Export, Notification) {
    'use strict';

    /** @type {Object<String, Object>} Chart.js instances by canvas id. */
    const instances = {};

    /**
     * Render every chart declared by the WS payload.
     *
     * @param {Number} cmid Course module id.
     */
    const init = (cmid) => {
        Repository.getReportData(cmid)
            .then((payload) => {
                payload.charts.forEach((definition) => {
                    const canvas = document.getElementById(definition.canvasid);
                    if (!canvas) {
                        return;
                    }
                    const labels = JSON.parse(definition.labels);
                    const datasets = JSON.parse(definition.datasets);
                    instances[definition.canvasid] = Charts.create(
                        canvas, definition.charttype, labels, datasets);
                });
                Export.init(cmid, instances);
                return null;
            })
            .catch(Notification.exception);
    };

    return {init};
});
