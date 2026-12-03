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
 * Question builder interactions: add/edit via modal forms (dynamic_form),
 * duplicate, delete, import, and drag-and-drop reordering.
 *
 * @module     mod_satisfactionsurvey/question_builder
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define([
    'mod_satisfactionsurvey/repository',
    'mod_satisfactionsurvey/sortable',
    'core_form/modalform',
    'core/str',
    'core/notification',
    'core/toast',
], function(Repository, Sortable, ModalForm, Str, Notification, Toast) {
    'use strict';

    /** @type {Object} Builder configuration (cmid, surveyid, contextid). */
    let config = {};

    /**
     * Show a useful error if a dynamic form could not be loaded. Some
     * fragment failures do not include a JavaScript message; forwarding
     * those directly to the notification API produces an "undefined" toast.
     *
     * @param {*} error Rejected value from ModalForm.show().
     */
    const reportFormError = (error) => {
        if (error && (error.message || error.errorcode)) {
            Notification.exception(error);
            return;
        }
        Str.get_string('questionform_loaderror', 'mod_satisfactionsurvey')
            .then(message => Toast.add(message))
            .catch(Notification.exception);
    };

    /**
     * Attach the common reload and stable submission-error behaviour.
     * @param {HTMLFormElement} form
     */
    const prepareForm = (form) => {
        form.addEventListener(form.events.FORM_SUBMITTED, () => {
            window.location.reload();
        });
        form.onSubmitError = (exception) => Promise.all([
            Str.get_string('error', 'core'),
            Str.get_string('err_questionsave', 'mod_satisfactionsurvey'),
            Str.get_string('continue', 'core'),
        ]).then(([title, fallback, continuelabel]) => {
            const message = exception && typeof exception.message === 'string'
                && exception.message !== 'undefined' ? exception.message : fallback;
            return Notification.alert(title, message, continuelabel);
        });
        return form;
    };

    /**
     * Open the question create/edit modal.
     *
     * @param {Object} args Extra form args ({qtype} or {id}).
     * @param {String} titlekey Language string for the modal title.
     */
    const openQuestionForm = (args, titlekey) => {
        const form = prepareForm(new ModalForm({
            formClass: 'mod_satisfactionsurvey\\form\\question_form',
            args: Object.assign({cmid: config.cmid, surveyid: config.surveyid}, args),
            modalConfig: {title: Str.get_string(titlekey, 'mod_satisfactionsurvey')},
        }));
        Promise.resolve(form.show()).catch(reportFormError);
    };

    /**
     * Open the purpose-built matrix form. A Likert matrix is a set of
     * statements sharing one response scale, not a single choice question.
     * @param {string|number} id
     */
    const openLikertMatrixForm = (id = 0) => {
        const form = prepareForm(new ModalForm({
            formClass: 'mod_satisfactionsurvey\\form\\likert_matrix_form',
            args: {cmid: config.cmid, surveyid: config.surveyid, id},
            modalConfig: {
                large: true,
                title: Str.get_string(id ? 'likertmatrix_edit_title' : 'likertmatrix_modal_title',
                    'mod_satisfactionsurvey'),
            },
        }));
        Promise.resolve(form.show()).catch(reportFormError);
    };

    /**
     * Open the JSON, CSV or Moodle XML import modal.
     */
    const openImportForm = () => {
        const form = prepareForm(new ModalForm({
            formClass: 'mod_satisfactionsurvey\\form\\import_form',
            args: {cmid: config.cmid},
            modalConfig: {
                title: Str.get_string('importquestions', 'mod_satisfactionsurvey'),
            },
        }));
        Promise.resolve(form.show()).catch(reportFormError);
    };

    /**
     * Current question id order read from the DOM.
     *
     * @param {HTMLElement} list The list container.
     * @returns {Number[]}
     */
    const currentOrder = (list) => Array.from(
        list.querySelectorAll('[data-region="question-item"]'))
        .flatMap((item) => (item.dataset.questionids || item.dataset.questionid)
            .split(',').map((id) => parseInt(id, 10)));

    /**
     * Refresh the visible 1..N index badges after a reorder.
     *
     * @param {HTMLElement} list The list container.
     */
    const renumber = (list) => {
        list.querySelectorAll('[data-region="question-index"]')
            .forEach((badge, index) => {
                badge.textContent = String(index + 1);
            });
    };

    /**
     * Return every question selector in the current builder.
     * @param {HTMLElement} root
     */
    const selectors = (root) => Array.from(
        root.querySelectorAll('[data-region="question-selector"]'));

    /**
     * Synchronise selection highlights, counter, select-all state and action.
     *
     * @param {HTMLElement} root Builder root.
     */
    const updateSelection = (root) => {
        const checkboxes = selectors(root);
        const selected = checkboxes.filter((checkbox) => checkbox.checked);
        const selectall = root.querySelector('[data-action="select-all-questions"]');
        const deletebutton = root.querySelector('[data-action="delete-selected-questions"]');

        checkboxes.forEach((checkbox) => {
            checkbox.closest('[data-region="question-item"]')
                ?.classList.toggle('is-selected', checkbox.checked);
        });
        if (selectall) {
            selectall.checked = checkboxes.length > 0 && selected.length === checkboxes.length;
            selectall.indeterminate = selected.length > 0 && selected.length < checkboxes.length;
        }
        if (deletebutton) {
            deletebutton.disabled = selected.length === 0;
        }
        Str.get_string('questionsselected', 'mod_satisfactionsurvey', selected.length)
            .then((label) => {
                const counter = root.querySelector('[data-region="selected-count"]');
                if (counter) {
                    counter.textContent = label;
                }
                return null;
            }).catch(Notification.exception);
    };

    /**
     * Ask for confirmation and atomically delete all selected cards.
     * @param {HTMLElement} root
     */
    const confirmBulkDelete = (root) => {
        const selectedids = selectors(root)
            .filter((checkbox) => checkbox.checked)
            .map((checkbox) => parseInt(checkbox.value, 10))
            .filter((id) => Number.isInteger(id) && id > 0);
        if (!selectedids.length) {
            return;
        }
        Str.get_strings([
            {key: 'delete', component: 'core'},
            {key: 'confirmdeletequestions', component: 'mod_satisfactionsurvey', param: selectedids.length},
            {key: 'delete', component: 'core'},
            {key: 'cancel', component: 'core'},
        ]).then(([title, question, yeslabel, nolabel]) => {
            Notification.confirm(title, question, yeslabel, nolabel, () => {
                const button = root.querySelector('[data-action="delete-selected-questions"]');
                if (button) {
                    button.disabled = true;
                    button.classList.add('is-loading');
                }
                Repository.deleteQuestions(config.cmid, selectedids)
                    .then(() => window.location.reload())
                    .catch((error) => {
                        if (button) {
                            button.classList.remove('is-loading');
                        }
                        updateSelection(root);
                        Notification.exception(error);
                    });
            });
            return null;
        }).catch(Notification.exception);
    };

    /**
     * Wire every builder action through event delegation.
     *
     * @param {Object} initconfig {cmid, surveyid, contextid}.
     */
    const init = (initconfig) => {
        config = initconfig;
        const root = document.querySelector('[data-region="question-builder"]');
        if (!root) {
            return;
        }
        const list = root.querySelector('[data-region="question-list"]');

        root.addEventListener('change', (event) => {
            if (event.target.matches('[data-region="question-selector"]')) {
                updateSelection(root);
                return;
            }
            if (event.target.matches('[data-action="select-all-questions"]')) {
                selectors(root).forEach((checkbox) => {
                    checkbox.checked = event.target.checked;
                });
                updateSelection(root);
            }
        });

        root.addEventListener('click', (event) => {
            const trigger = event.target.closest('[data-action]');
            if (!trigger) {
                return;
            }
            const item = trigger.closest('[data-region="question-item"]');
            const questionid = item ? parseInt(item.dataset.questionid, 10) : 0;
            const matrix = item?.dataset.matrix === '1';

            switch (trigger.dataset.action) {
                case 'add-question':
                    if (trigger.dataset.qtype === 'likert') {
                        openLikertMatrixForm();
                    } else {
                        openQuestionForm({qtype: trigger.dataset.qtype, id: 0},
                            'addquestion');
                    }
                    break;
                case 'edit-question':
                    if (matrix) {
                        openLikertMatrixForm(questionid);
                    } else {
                        openQuestionForm({id: questionid}, 'editquestion');
                    }
                    break;
                case 'duplicate-question':
                    Repository.duplicateQuestion(config.cmid, questionid, matrix)
                        .then(() => window.location.reload())
                        .catch(Notification.exception);
                    break;
                case 'delete-question':
                    confirmDelete(questionid, matrix);
                    break;
                case 'delete-selected-questions':
                    confirmBulkDelete(root);
                    break;
                case 'import-questions':
                    openImportForm();
                    break;
            }
        });

        if (list) {
            Sortable.init(list, {
                itemSelector: '[data-region="question-item"]',
                handleSelector: '.drag-handle',
                onReorder: (container) => {
                    renumber(container);
                    Repository.reorderQuestions(config.cmid, currentOrder(container))
                        .then(() => Str.get_string('reordersaved',
                            'mod_satisfactionsurvey'))
                        .then((message) => Toast.add(message))
                        .catch(Notification.exception);
                },
            });
        }
        updateSelection(root);
    };

    /**
     * Ask for confirmation, then delete a question.
     *
     * @param {Number} questionid Question id.
     * @param {Boolean} matrix Whether the question is a matrix head.
     */
    const confirmDelete = (questionid, matrix = false) => {
        Str.get_strings([
            {key: 'delete', component: 'core'},
            {key: matrix ? 'confirmdeletematrix' : 'confirmdeletequestion', component: 'mod_satisfactionsurvey'},
            {key: 'delete', component: 'core'},
            {key: 'cancel', component: 'core'},
        ]).then(([title, question, yeslabel, nolabel]) => {
            Notification.confirm(title, question, yeslabel, nolabel, () => {
                Repository.deleteQuestion(config.cmid, questionid, matrix)
                    .then(() => window.location.reload())
                    .catch(Notification.exception);
            });
            return null;
        }).catch(Notification.exception);
    };

    return {init};
});
