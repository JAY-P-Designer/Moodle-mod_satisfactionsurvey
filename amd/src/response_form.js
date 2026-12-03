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
 * Progressive enhancement of the dynamic response form: interactive star
 * ratings and live character counters.
 *
 * @module     mod_satisfactionsurvey/response_form
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define(['core/ajax', 'core/str'], function(Ajax, Str) {
    'use strict';

    /**
     * Paint every star up to the given value.
     *
     * @param {HTMLElement} group Container of the star radios.
     * @param {Number} value Selected value (0 clears).
     */
    const paint = (group, value) => {
        group.querySelectorAll('.satisfactionsurvey-star-option, [data-star]')
            .forEach((star) => {
                const starvalue = parseInt(star.dataset.star || star.value, 10);
                const label = star.closest('label') || star.parentElement;
                if (label) {
                    label.classList.toggle('star-filled', starvalue <= value);
                }
            });
    };

    /**
     * Enhance Forms API star radio groups.
     */
    const initStars = () => {
        document.querySelectorAll('.satisfactionsurvey-star-option').forEach((radio) => {
            const group = radio.closest('.form-group, fieldset, .fitem') || radio.parentElement;
            group.classList.add('satisfactionsurvey-stars-enhanced');
            radio.addEventListener('change', () => {
                paint(group, parseInt(radio.value, 10));
            });
            if (radio.checked) {
                paint(group, parseInt(radio.value, 10));
            }
        });
    };

    /**
     * Live "remaining characters" counter on limited textareas.
     */
    const initCounters = () => {
        document.querySelectorAll(
            '.mform textarea[maxlength], .mform input[type="text"][maxlength]')
            .forEach((field) => {
                const max = parseInt(field.getAttribute('maxlength'), 10);
                if (!max || max <= 0 || field.dataset.counterready) {
                    return;
                }
                field.dataset.counterready = '1';
                const counter = document.createElement('div');
                counter.className = 'form-text text-end small';
                counter.setAttribute('aria-live', 'polite');
                field.insertAdjacentElement('afterend', counter);
                const update = () => {
                    Str.get_string('charsremaining', 'mod_satisfactionsurvey',
                        max - field.value.length)
                        .then((text) => {
                            counter.textContent = text;
                            return null;
                        })
                        .catch(() => {
                            counter.textContent = String(max - field.value.length);
                        });
                };
                field.addEventListener('input', update);
                update();
            });
    };

    /**
     * Number every real question ("1. Faixa Etária", "2. Género"...),
     * skipping section headings, description/help text and the anonymous
     * notice (all of which are also moodleform "static" elements living
     * in their own .fitem, indistinguishable from a real question by
     * structure alone).
     *
     * CRITICAL: the label wrapper is ".col-form-label" in Moodle 4.x/5.x
     * - ".fitemtitle" is the OLD Moodle 3.x name and matches absolutely
     * nothing here. Several earlier attempts at this feature failed
     * purely because they targeted the old name; both are handled below
     * so this works on either. Doing it in JS rather than a CSS counter
     * also means the result is directly inspectable in devtools if it
     * ever needs troubleshooting again.
     */
    const initQuestionNumbers = () => {
        const card = document.querySelector('.ss-response-card');
        if (!card) {
            return;
        }
        const skipselectors = ['.satisfactionsurvey-section-heading', '.satisfactionsurvey-question-description',
            '.satisfactionsurvey-question-help', '.alert-info', '.satisfactionsurvey-matrix-part'];
        let counter = 0;
        card.querySelectorAll('.fitem').forEach((fitem) => {
            // Nested fitem (inside a group) - never a question in its
            // own right.
            if (fitem.parentElement && fitem.parentElement.closest('.fitem')) {
                return;
            }
            if (skipselectors.some((sel) => fitem.querySelector(sel) !== null)) {
                return;
            }
            const title = fitem.querySelector('.col-form-label') || fitem.querySelector('.fitemtitle');
            if (!title || title.querySelector('.ss-qnum')) {
                return; // No label, or already numbered (idempotent).
            }
            // A label with no visible text at all is a layout spacer, not
            // a question - numbering those would throw the sequence off.
            if (title.textContent.trim() === '') {
                return;
            }
            counter++;
            const span = document.createElement('span');
            span.className = 'ss-qnum';
            span.textContent = counter + '. ';
            title.insertBefore(span, title.firstChild);
        });
    };

    /**
     * Return the registered JSON field controlled by a teacher picker.
     * @param {HTMLElement} picker
     */
    const teacherValueField = (picker) => {
        const form = picker.closest('form');
        return form ? form.elements.namedItem(picker.dataset.target) : null;
    };

    /**
     * Parse a stored teacher answer without allowing malformed data to break the UI.
     * @param {*} value
     */
    const parseTeacherValue = (value) => {
        if (!value) {
            return [];
        }
        try {
            const parsed = JSON.parse(value);
            return Array.isArray(parsed) ? parsed.slice(0, 3) : [];
        } catch (error) {
            return [];
        }
    };

    /**
     * Return the progressive rows of one picker.
     * @param {HTMLElement} picker
     */
    const teacherPickerRows = (picker) => Array.from(
        picker.querySelectorAll('.ss-teacher-picker-row'));

    /**
     * Copy every visible selection into the registered JSON form value.
     * @param {HTMLElement} picker
     */
    const writeTeacherValue = (picker) => {
        const valuefield = teacherValueField(picker);
        if (!valuefield) {
            return;
        }
        const entries = teacherPickerRows(picker).map((row) => ({
            teacherid: row.querySelector('[data-role="teacher"]')?.value || '',
            mode: row.querySelector('[data-role="mode"]')?.value || '',
        })).filter((entry) => entry.teacherid || entry.mode);
        const value = entries.length ? JSON.stringify(entries) : '';
        if (valuefield.value !== value) {
            valuefield.value = value;
            valuefield.dispatchEvent(new Event('input', {bubbles: true}));
        }
    };

    /**
     * Keep duplicate teachers unavailable in the other open rows.
     * @param {HTMLElement} picker
     */
    const updateTeacherOptions = (picker) => {
        const selects = teacherPickerRows(picker)
            .map((row) => row.querySelector('[data-role="teacher"]'));
        const selected = selects.map((select) => select?.value || '').filter(Boolean);
        selects.forEach((select) => {
            if (!select) {
                return;
            }
            Array.from(select.options).forEach((option) => {
                option.disabled = option.value !== '' && option.value !== select.value
                    && selected.includes(option.value);
            });
        });
    };

    /**
     * Apply the compact progressive state to one teacher picker.
     * @param {HTMLElement} picker
     * @param {boolean} writevalue
     */
    const refreshTeacherPicker = (picker, writevalue = false) => {
        const rows = teacherPickerRows(picker);
        const active = Math.max(1, Math.min(rows.length,
            Number(picker.dataset.activeRows || 1)));
        picker.dataset.activeRows = String(active);
        rows.forEach((row, index) => {
            const teacher = row.querySelector('[data-role="teacher"]');
            const modefield = row.querySelector('.ss-teacher-mode-field');
            row.hidden = index >= active;
            if (modefield) {
                modefield.hidden = !teacher?.value;
            }
        });
        const lastrow = rows[active - 1];
        const lastteacher = lastrow?.querySelector('[data-role="teacher"]');
        const lastmode = lastrow?.querySelector('[data-role="mode"]');
        const addbutton = picker.querySelector('[data-action="add-teacher"]');
        const availableteachers = rows[0]
            ? Array.from(rows[0].querySelector('[data-role="teacher"]').options)
                .filter((option) => option.value !== '').length : 0;
        if (addbutton) {
            addbutton.hidden = active >= Math.min(rows.length, availableteachers)
                || !lastteacher?.value || !lastmode?.value;
        }
        updateTeacherOptions(picker);
        if (writevalue) {
            writeTeacherValue(picker);
        }
    };

    /**
     * Populate one picker from its registered value, including restored drafts.
     * @param {HTMLElement} picker
     * @param {Array} entries
     */
    const populateTeacherPicker = (picker, entries) => {
        const rows = teacherPickerRows(picker);
        rows.forEach((row) => {
            row.querySelector('[data-role="teacher"]').value = '';
            row.querySelector('[data-role="mode"]').value = '';
        });
        entries.slice(0, rows.length).forEach((entry, index) => {
            rows[index].querySelector('[data-role="teacher"]').value = String(entry.teacherid || '');
            rows[index].querySelector('[data-role="mode"]').value = String(entry.mode || '');
        });
        picker.dataset.activeRows = String(Math.max(1, Math.min(rows.length, entries.length || 1)));
        refreshTeacherPicker(picker);
    };

    /**
     * Synchronise automatic values and visible pickers after draft restore/reset.
     * @param {HTMLElement} root
     */
    const syncTeacherPickers = (root = document) => {
        root.querySelectorAll('.satisfactionsurvey-teacher-auto-value').forEach((field) => {
            const automatic = field.dataset.autoValue || field.defaultValue || '';
            if (automatic && field.value !== automatic) {
                field.value = automatic;
            }
        });
        root.querySelectorAll('.ss-teacher-picker').forEach((picker) => {
            const valuefield = teacherValueField(picker);
            populateTeacherPicker(picker, parseTeacherValue(valuefield?.value || ''));
        });
    };

    /** Initialise the compact teacher picker interactions. */
    const initTeacherPickers = () => {
        document.querySelectorAll('.ss-teacher-picker').forEach((picker) => {
            if (picker.dataset.ready) {
                return;
            }
            picker.dataset.ready = '1';
            const valuefield = teacherValueField(picker);
            populateTeacherPicker(picker, parseTeacherValue(valuefield?.value || ''));

            teacherPickerRows(picker).forEach((row, index) => {
                const teacher = row.querySelector('[data-role="teacher"]');
                const mode = row.querySelector('[data-role="mode"]');
                teacher.addEventListener('change', () => {
                    if (!teacher.value) {
                        mode.value = '';
                        teacherPickerRows(picker).slice(index + 1).forEach((laterrow) => {
                            laterrow.querySelector('[data-role="teacher"]').value = '';
                            laterrow.querySelector('[data-role="mode"]').value = '';
                        });
                        picker.dataset.activeRows = String(index + 1);
                    }
                    refreshTeacherPicker(picker, true);
                });
                mode.addEventListener('change', () => refreshTeacherPicker(picker, true));
                row.querySelector('[data-action="remove-teacher"]')?.addEventListener('click', () => {
                    const entries = teacherPickerRows(picker).filter((candidate) => candidate !== row)
                        .map((candidate) => ({
                            teacherid: candidate.querySelector('[data-role="teacher"]').value,
                            mode: candidate.querySelector('[data-role="mode"]').value,
                        })).filter((entry) => entry.teacherid || entry.mode);
                    populateTeacherPicker(picker, entries);
                    writeTeacherValue(picker);
                });
            });

            picker.querySelector('[data-action="add-teacher"]')?.addEventListener('click', () => {
                const rows = teacherPickerRows(picker);
                const active = Math.min(rows.length, Number(picker.dataset.activeRows || 1) + 1);
                picker.dataset.activeRows = String(active);
                refreshTeacherPicker(picker);
                rows[active - 1]?.querySelector('[data-role="teacher"]')?.focus();
            });
        });
    };

    /** Return the response form rendered inside the plugin card. */
    const getForm = () => document.querySelector('.ss-response-card form.mform');

    /**
     * Return all answer controls, grouped under their canonical q123 name.
     * @param {HTMLFormElement} form
     */
    const answerControls = (form) => {
        const groups = {};
        form.querySelectorAll('[name^="q"]').forEach((field) => {
            const match = field.name.match(/^(q[1-9][0-9]*)(?:\[([^\]]+)\])?$/);
            if (!match || field.disabled) {
                return;
            }
            groups[match[1]] = groups[match[1]] || [];
            groups[match[1]].push({field, option: match[2]});
        });
        return groups;
    };

    /**
     * Convert the live form to the compact JSON representation used by drafts.
     * @param {HTMLFormElement} form
     */
    const collectAnswers = (form) => {
        const values = {};
        Object.entries(answerControls(form)).forEach(([name, controls]) => {
            const first = controls[0].field;
            if (first.type === 'radio') {
                const checked = controls.find((item) => item.field.checked);
                values[name] = checked ? checked.field.value : '';
            } else if (first.type === 'checkbox') {
                values[name] = controls.filter((item) => item.field.checked)
                    .map((item) => item.option || item.field.value);
            } else if (first.tagName === 'SELECT' && first.multiple) {
                values[name] = Array.from(first.selectedOptions).map((option) => option.value);
            } else if (controls.length > 1 && controls.some((item) => item.option)) {
                values[name] = {};
                controls.forEach(({field, option}) => {
                    if (option) {
                        values[name][option] = field.value;
                    }
                });
            } else {
                values[name] = first.value;
            }
        });
        return values;
    };

    /**
     * Restore values without inventing answers for fields absent from the draft.
     * @param {HTMLFormElement} form
     * @param {Object} values
     */
    const restoreAnswers = (form, values) => {
        const groups = answerControls(form);
        Object.entries(values || {}).forEach(([name, value]) => {
            if (!groups[name]) {
                return;
            }
            const grouped = value && typeof value === 'object' && !Array.isArray(value);
            const wanted = Array.isArray(value) ? value.map(String) : [String(value)];
            groups[name].forEach(({field, option}) => {
                if (field.type === 'radio') {
                    field.checked = wanted.includes(String(field.value));
                } else if (field.type === 'checkbox') {
                    field.checked = wanted.includes(String(option || field.value));
                } else if (field.tagName === 'SELECT' && field.multiple) {
                    Array.from(field.options).forEach((item) => {
                        item.selected = wanted.includes(String(item.value));
                    });
                } else if (grouped && option) {
                    field.value = Object.prototype.hasOwnProperty.call(value, option)
                        ? String(value[option]) : '';
                } else {
                    field.value = String(value);
                }
            });
        });
        syncTeacherPickers(form);
    };

    /**
     * Whether one canonical question currently has an answer.
     * @param {Array} controls
     */
    const isAnswered = (controls) => controls.some(({field}) => {
        if (field.classList.contains('satisfactionsurvey-teacher-value')) {
            return parseTeacherValue(field.value).some((entry) => entry.teacherid && entry.mode);
        }
        if (field.type === 'radio' || field.type === 'checkbox') {
            return field.checked;
        }
        if (field.tagName === 'SELECT' && field.multiple) {
            return field.selectedOptions.length > 0;
        }
        return String(field.value || '').trim() !== '';
    });

    /**
     * One progress item per matrix, while retaining separate answer fields for drafts.
     * @param {HTMLFormElement} form
     */
    const progressUnits = (form) => {
        const units = new Map();
        Object.entries(answerControls(form)).forEach(([name, controls]) => {
            const key = controls[0].field.closest('.satisfactionsurvey-matrix') || name;
            if (!units.has(key)) {
                units.set(key, []);
            }
            units.get(key).push(controls);
        });
        return Array.from(units.values());
    };

    /**
     * Keep the response progress visible while the student moves through a
     * long questionnaire. A JS-controlled fixed state is used instead of
     * CSS sticky because several Moodle themes place the form inside an
     * overflow container, which silently disables sticky positioning.
     *
     * @param {HTMLElement} shell Progress panel.
     * @param {HTMLFormElement} form Response form.
     */
    const keepProgressVisible = (shell, form) => {
        const anchor = document.createElement('div');
        anchor.className = 'ss-response-progress-anchor';
        anchor.setAttribute('aria-hidden', 'true');
        shell.insertAdjacentElement('beforebegin', anchor);

        const pageTop = () => {
            let bottom = 0;
            document.querySelectorAll('.navbar.fixed-top, .navbar.sticky-top, header.fixed-top, header.sticky-top')
                .forEach((element) => {
                    const style = window.getComputedStyle(element);
                    if (element === shell || style.display === 'none' || style.visibility === 'hidden') {
                        return;
                    }
                    const rect = element.getBoundingClientRect();
                    if ((style.position === 'fixed' || style.position === 'sticky')
                            && rect.top <= 1 && rect.bottom > 0) {
                        bottom = Math.max(bottom, rect.bottom);
                    }
                });
            return Math.min(bottom + 8, window.innerHeight / 3);
        };

        const position = () => {
            const offset = pageTop();
            const anchorRect = anchor.getBoundingClientRect();
            const formRect = form.getBoundingClientRect();
            const height = shell.offsetHeight;
            const shouldFloat = anchorRect.top <= offset && formRect.bottom > 0;

            if (!shouldFloat) {
                shell.classList.remove('is-floating');
                shell.style.removeProperty('top');
                shell.style.removeProperty('left');
                shell.style.removeProperty('width');
                anchor.style.removeProperty('height');
                return;
            }

            const marginBottom = parseFloat(window.getComputedStyle(shell).marginBottom) || 0;
            anchor.style.height = height + marginBottom + 'px';
            shell.classList.add('is-floating');
            shell.style.top = Math.min(offset, formRect.bottom - height - marginBottom) + 'px';
            shell.style.left = anchorRect.left + 'px';
            shell.style.width = anchorRect.width + 'px';
        };

        let frame = 0;
        const schedule = () => {
            if (frame) {
                return;
            }
            frame = window.requestAnimationFrame(() => {
                frame = 0;
                position();
            });
        };
        window.addEventListener('scroll', schedule, {passive: true});
        window.addEventListener('resize', schedule);
        if (window.ResizeObserver) {
            const observer = new ResizeObserver(schedule);
            observer.observe(form);
            observer.observe(shell);
        }
        position();
    };

    /**
     * Add progress and draft state above the form, then keep both current.
     * @param {Object} options
     */
    const initProgressAndDraft = async(options = {}) => {
        const form = getForm();
        if (!form) {
            return;
        }
        const draftmode = Number(options.draftmode || 0);
        const cmid = Number(options.cmid || form.querySelector('[name="cmid"]')?.value || 0);
        const total = progressUnits(form).length;
        if (!total) {
            return;
        }

        const shell = document.createElement('div');
        shell.className = 'ss-response-progress';
        shell.innerHTML = '<div class="ss-response-progress-row">'
            + '<strong class="ss-response-progress-label" aria-live="polite"></strong>'
            + '<span class="ss-draft-tools"><span class="ss-draft-status" aria-live="polite"></span>'
            + '<button type="button" class="btn btn-link btn-sm ss-delete-draft d-none"></button></span></div>'
            + '<div class="progress"><div class="progress-bar" role="progressbar"'
            + ' aria-valuemin="0" aria-valuemax="100"></div></div>';
        form.insertAdjacentElement('afterbegin', shell);
        keepProgressVisible(shell, form);
        const label = shell.querySelector('.ss-response-progress-label');
        const bar = shell.querySelector('.progress-bar');
        const status = shell.querySelector('.ss-draft-status');
        const strings = await Str.get_strings([
            {key: 'draftsaved', component: 'mod_satisfactionsurvey'},
            {key: 'draftsaving', component: 'mod_satisfactionsurvey'},
            {key: 'draftrestored', component: 'mod_satisfactionsurvey'},
            {key: 'draftsavefailed', component: 'mod_satisfactionsurvey'},
            {key: 'deletedraft', component: 'mod_satisfactionsurvey'},
            {key: 'draftdeleted', component: 'mod_satisfactionsurvey'},
        ]);
        const deleteButton = shell.querySelector('.ss-delete-draft');
        deleteButton.textContent = strings[4];
        if (draftmode === 1 || draftmode === 2) {
            deleteButton.classList.remove('d-none');
        }
        const updateProgress = async() => {
            const answered = progressUnits(form).filter(unit => unit.every(isAnswered)).length;
            const percent = Math.round(answered * 100 / total);
            bar.style.width = percent + '%';
            bar.setAttribute('aria-valuenow', String(percent));
            label.textContent = await Str.get_string('surveyprogress', 'mod_satisfactionsurvey', {answered, total});
        };

        // Including the session key protects local drafts on shared browsers
        // without transmitting or permanently associating them with an account.
        const storageKey = 'mod_satisfactionsurvey:draft:' + cmid + ':'
            + String(M.cfg.sesskey || '').slice(0, 16);
        const callServer = (action, data = '{}') => Ajax.call([{
            methodname: 'mod_satisfactionsurvey_manage_draft',
            args: {cmid, action, data},
        }])[0];

        if (draftmode === 1) {
            try {
                const saved = window.localStorage.getItem(storageKey);
                if (saved) {
                    const parsed = JSON.parse(saved);
                    const expired = parsed.savedat && Date.now() - parsed.savedat > 30 * 86400000;
                    if (expired) {
                        window.localStorage.removeItem(storageKey);
                    } else {
                        restoreAnswers(form, parsed.values || parsed);
                        status.textContent = strings[2];
                    }
                }
            } catch (error) {
                window.console.warn('Browser draft could not be restored', error);
            }
        } else if (draftmode === 2 && cmid) {
            try {
                const saved = await callServer('load');
                const values = JSON.parse(saved.data || '{}');
                if (Object.keys(values).length) {
                    restoreAnswers(form, values);
                    status.textContent = strings[2];
                }
            } catch (error) {
                status.textContent = strings[3];
                window.console.warn('Server draft could not be restored', error);
            }
        }
        await updateProgress();

        let timer = null;
        let saveQueue = Promise.resolve();
        const save = async() => {
            const values = collectAnswers(form);
            if (draftmode === 1) {
                try {
                    window.localStorage.setItem(storageKey, JSON.stringify({
                        savedat: Date.now(),
                        values,
                    }));
                    status.textContent = strings[0];
                } catch (error) {
                    status.textContent = strings[3];
                }
            } else if (draftmode === 2 && cmid) {
                status.textContent = strings[1];
                try {
                    await callServer('save', JSON.stringify(values));
                    status.textContent = strings[0];
                } catch (error) {
                    status.textContent = strings[3];
                    window.console.warn('Server draft could not be saved', error);
                }
            }
        };
        form.addEventListener('input', () => {
            updateProgress();
            if (!draftmode) {
                return;
            }
            window.clearTimeout(timer);
            timer = window.setTimeout(() => {
                saveQueue = saveQueue.then(save, save);
            }, 800);
        });
        form.addEventListener('change', () => {
            updateProgress();
            if (!draftmode) {
                return;
            }
            window.clearTimeout(timer);
            timer = window.setTimeout(() => {
                saveQueue = saveQueue.then(save, save);
            }, 250);
        });
        deleteButton.addEventListener('click', async() => {
            window.clearTimeout(timer);
            try {
                await saveQueue;
                if (draftmode === 1) {
                    window.localStorage.removeItem(storageKey);
                } else if (draftmode === 2 && cmid) {
                    await callServer('delete');
                }
                form.reset();
                syncTeacherPickers(form);
                status.textContent = strings[5];
                await updateProgress();
            } catch (error) {
                status.textContent = strings[3];
            }
        });
    };

    return {
        /**
         * Boot every enhancement.
         * @param {Object} options
         */
        init: (options = {}) => {
            if (options.clearlocaldraft && options.cmid) {
                const storageKey = 'mod_satisfactionsurvey:draft:' + Number(options.cmid) + ':'
                    + String(M.cfg.sesskey || '').slice(0, 16);
                window.localStorage.removeItem(storageKey);
            }
            // Each enhancement runs independently - if one throws (a
            // pre-existing bug on some specific page), it must never
            // silently prevent the others from running too.
            [initStars, initCounters, initQuestionNumbers, initTeacherPickers].forEach((fn) => {
                try {
                    fn();
                } catch (e) {
                    window.console.error('mod_satisfactionsurvey/response_form: '
                        + fn.name + '() failed', e);
                }
            });
            initProgressAndDraft(options).catch((error) => {
                window.console.error('mod_satisfactionsurvey/response_form: draft initialization failed', error);
            });
        },
    };
});
