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
 * Single wrapper around every web service used by the plugin.
 *
 * @module     mod_satisfactionsurvey/repository
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define(['core/ajax'], function(Ajax) {
    'use strict';

    /**
     * Call one web service method.
     *
     * @param {String} methodname Full WS name.
     * @param {Object} args Arguments.
     * @returns {Promise}
     */
    const call = (methodname, args) => Ajax.call([{methodname, args}])[0];

    return {
        /**
         * Pending surveys of the current user.
         *
         * @returns {Promise<{count: Number, surveys: Array}>}
         */
        getPendingSurveys: () =>
            call('mod_satisfactionsurvey_get_pending_surveys', {}),

        /**
         * Register a "remind me later" dismissal.
         *
         * @returns {Promise}
         */
        dismissPopup: () =>
            call('mod_satisfactionsurvey_dismiss_popup', {}),

        /**
         * Delete a question.
         *
         * @param {Number} cmid Course module id.
         * @param {Number} questionid Question id.
         * @param {Boolean} matrix Whether the question is a matrix head.
         * @returns {Promise}
         */
        deleteQuestion: (cmid, questionid, matrix = false) =>
            call('mod_satisfactionsurvey_delete_question', {cmid, questionid, matrix}),

        /**
         * Delete several question cards atomically. Matrix head ids are
         * expanded to all their statements by the server.
         *
         * @param {Number} cmid Course module id.
         * @param {Number[]} questionids Selected question or matrix head ids.
         * @returns {Promise}
         */
        deleteQuestions: (cmid, questionids) =>
            call('mod_satisfactionsurvey_delete_questions', {cmid, questionids}),

        /**
         * Duplicate a question.
         *
         * @param {Number} cmid Course module id.
         * @param {Number} questionid Question id.
         * @param {Boolean} matrix Whether the question is a matrix head.
         * @returns {Promise}
         */
        duplicateQuestion: (cmid, questionid, matrix = false) =>
            call('mod_satisfactionsurvey_duplicate_question', {cmid, questionid, matrix}),

        /**
         * Persist a new question order.
         *
         * @param {Number} cmid Course module id.
         * @param {Number[]} order Question ids in the new order.
         * @returns {Promise}
         */
        reorderQuestions: (cmid, order) =>
            call('mod_satisfactionsurvey_reorder_questions', {cmid, order}),

        /**
         * Aggregated datasets for the report charts.
         *
         * @param {Number} cmid Course module id.
         * @returns {Promise<{charts: Array}>}
         */
        getReportData: (cmid) =>
            call('mod_satisfactionsurvey_get_report_data', {cmid}),

        /**
         * Upload chart canvas snapshots for the PDF export.
         *
         * @param {Number} cmid Course module id.
         * @param {Array<{canvasid: String, dataurl: String}>} images Images.
         * @returns {Promise}
         */
        uploadChartImages: (cmid, images) =>
            call('mod_satisfactionsurvey_upload_chart_images', {cmid, images}),
    };
});
