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
 * Bulk-creation form behaviour: cascading Período -> Semestre ->
 * Departamento filtering
 * (entirely client-side, using the parent-id map computed server-side by
 * bulk_create_form::get_semester_parent_map() - the category tree is small
 * enough to send once rather than needing an AJAX round-trip per
 * selection), and toggling the specific-courses picker's visibility
 * against the "apply to the whole period/semester" checkbox.
 *
 * @module     mod_satisfactionsurvey/bulk_create
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define(['core/str', 'core/notification'], function(Str, Notification) {
    'use strict';

    // AMD modules may load before strings_for_js has populated M.str.
    // Await core/str once, then render exclusively from the resolved values.
    const strings = {};
    let stringPromise;
    const str = (key, value) => {
        const text = strings[key] || '';
        return value === undefined ? text : text.replace(/\{\$a\}/g, String(value));
    };

    /** @var {String[]} The 13 supported question types, in display order. */
    const QTYPES = [
        'shorttext', 'longtext', 'comment', 'yesno',
        'singlechoice', 'multichoice', 'dropdown',
        'scale5', 'scale10', 'likert', 'stars', 'numeric', 'teacher',
    ];

    /** @var {Object} Human-readable label per type, for the select + badge. */
    const QTYPE_LABELS = {};

    const STRING_KEYS = [
        ...QTYPES.map((type) => 'qtype_' + type),
        'bulk_questionsready', 'bulk_noquestions', 'bulk_startbuttons',
        'bulk_questionplaceholder', 'bulk_optionplaceholder', 'bulk_requiredlabel',
        'bulk_remove', 'bulk_addquestion', 'bulk_pasteplaceholder', 'bulk_addmany',
        'bulk_downloadtemplate', 'bulk_csvtemplate', 'bulk_gifttemplate',
        'bulk_uploadfile', 'bulk_csvfile', 'bulk_giftfile', 'bulk_xmlfile',
        'bulk_untitledquestion', 'bulk_needatleastonequestion', 'bulk_csvtemplatecontent',
        'bulk_gifttemplatecontent', 'bulk_csvfilename', 'bulk_giftfilename',
        'bulk_importfailed', 'bulk_importempty', 'bulk_questionnamerequired',
        'bulk_questionoptionsrequired', 'err_invalidjson',
    ];

    const loadStrings = () => {
        if (!stringPromise) {
            stringPromise = Str.getStrings(STRING_KEYS.map((key) => ({
                key, component: 'mod_satisfactionsurvey',
            }))).then((values) => {
                STRING_KEYS.forEach((key, index) => {
                    strings[key] = values[index];
                });
                QTYPES.forEach((type) => {
                    QTYPE_LABELS[type] = str('qtype_' + type);
                });
            });
        }
        return stringPromise;
    };

    /** @var {Object} Icon per type, for the card header badge. */
    const QTYPE_ICONS = {
        shorttext: 'fa-i-cursor', longtext: 'fa-align-left', comment: 'fa-comment',
        yesno: 'fa-toggle-on', singlechoice: 'fa-circle-dot', multichoice: 'fa-square-check',
        dropdown: 'fa-caret-down', scale5: 'fa-ranking-star', scale10: 'fa-ranking-star',
        likert: 'fa-bars', stars: 'fa-star', numeric: 'fa-hashtag',
        teacher: 'fa-chalkboard-user',
    };

    /** @var {String[]} Types that need an "Opções" (one per line) field. */
    const OPTION_TYPES = ['singlechoice', 'multichoice', 'dropdown', 'likert'];


    /**
     * Escape a value for safe HTML attribute embedding.
     *
     * @param {String} text
     * @returns {String}
     */
    const escapeAttr = (text) => String(text || '').replace(/"/g, '&quot;');

    /**
     * Escape a value for safe HTML text-node embedding.
     *
     * @param {String} text
     * @returns {String}
     */
    const escapeHtml = (text) => String(text || '')
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

    /**
     * Return the delimiter that produces the most columns in the header.
     * @param {string} text
     */
    const detectCsvDelimiter = (text) => {
        const firstline = String(text || '').replace(/^\uFEFF/, '').split(/\r?\n/, 1)[0];
        let delimiter = ';';
        let mostcolumns = 0;
        [';', ',', '\t'].forEach((candidate) => {
            const columns = firstline.split(candidate).length;
            if (columns > mostcolumns) {
                delimiter = candidate;
                mostcolumns = columns;
            }
        });
        return delimiter;
    };

    /**
     * Parse RFC 4180-style CSV records, including quoted line breaks and
     * escaped double quotes. Splitting the file by newline before parsing is
     * deliberately avoided: exported option values/labels are multiline
     * cells, so doing that turned one 12-question Likert matrix into 109
     * apparent questions.
     *
     * @param {String} text Raw file contents.
     * @param {String} delimiter Detected field delimiter.
     * @returns {Array<Array<String>>} Parsed logical records.
     */
    const parseCsvRecords = (text, delimiter) => {
        const records = [];
        let record = [];
        let field = '';
        let inquotes = false;
        const input = String(text || '').replace(/^\uFEFF/, '');

        const finishRecord = () => {
            record.push(field);
            field = '';
            if (record.some((value) => String(value).trim() !== '')) {
                records.push(record);
            }
            record = [];
        };

        for (let index = 0; index < input.length; index++) {
            const character = input[index];
            if (inquotes) {
                if (character === '"' && input[index + 1] === '"') {
                    field += '"';
                    index++;
                } else if (character === '"') {
                    inquotes = false;
                } else {
                    field += character;
                }
            } else if (character === '"') {
                inquotes = true;
            } else if (character === delimiter) {
                record.push(field);
                field = '';
            } else if (character === '\n' || character === '\r') {
                if (character === '\r' && input[index + 1] === '\n') {
                    index++;
                }
                finishRecord();
            } else {
                field += character;
            }
        }
        if (field !== '' || record.length) {
            finishRecord();
        }
        return records;
    };

    /**
     * Restore the formula-safety prefix used by the server-side CSV export.
     * @param {*} value
     */
    const restoreCsvCell = (value) => /^'[=+\-@]/u.test(String(value || ''))
        ? String(value).slice(1) : String(value || '');

    /**
     * Split a multiline options cell without losing the meaningful value 0.
     * @param {*} value
     */
    const csvOptionLines = (value) => String(value || '')
        .split(/\r\n|\n|\r/)
        .map((line) => line.trim())
        .filter((line) => line !== '');

    /**
     * Convert the usual Portuguese/English CSV values to a boolean.
     * @param {*} value
     * @param {*} defaultvalue
     */
    const csvRequired = (value, defaultvalue = true) => {
        const normalized = String(value ?? '').trim().toLowerCase();
        if (normalized === '') {
            return defaultvalue;
        }
        return !['nao', 'não', 'no', '0', 'false'].includes(normalized);
    };

    /**
     * Parse either the compact builder template
     * (pergunta,tipo,obrigatoria,opcoes) or the complete semicolon-delimited
     * format produced by question_builder::export_csv(). Column names, not
     * positions, drive the complete format so columns may be reordered.
     *
     * @param {String} text Raw file contents.
     * @returns {Array} Parsed question rows (without the header line).
     */
    const parseCsv = (text) => {
        const delimiter = detectCsvDelimiter(text);
        const records = parseCsvRecords(text, delimiter);
        if (!records.length) {
            return [];
        }

        const header = records[0].map((value) => restoreCsvCell(value).trim().toLowerCase());
        const completeformat = header.includes('qtype') && header.includes('name');
        const compactaliases = {
            name: ['pergunta', 'question', 'name'],
            qtype: ['tipo', 'type', 'qtype'],
            required: ['obrigatoria', 'obrigatória', 'required'],
            options: ['opcoes', 'opções', 'options'],
        };
        const compactformat = Object.values(compactaliases)
            .some((aliases) => aliases.includes(header[0]));
        const datarecords = completeformat || compactformat ? records.slice(1) : records;

        const columnIndex = (names, fallback = -1) => {
            for (const name of names) {
                const index = header.indexOf(name);
                if (index !== -1) {
                    return index;
                }
            }
            return fallback;
        };
        const compactindexes = {
            name: columnIndex(compactaliases.name, 0),
            qtype: columnIndex(compactaliases.qtype, 1),
            required: columnIndex(compactaliases.required, 2),
            options: columnIndex(compactaliases.options, 3),
        };

        return datarecords.map((cells) => {
            if (!completeformat) {
                const name = restoreCsvCell(cells[compactindexes.name] || '').trim();
                const rawtype = restoreCsvCell(cells[compactindexes.qtype] || '').trim().toLowerCase();
                const compactoptions = restoreCsvCell(cells[compactindexes.options] || '')
                    .split(/[;\r\n]+/).map((option) => option.trim()).filter(Boolean);
                return {
                    name,
                    qtype: QTYPES.includes(rawtype) ? rawtype : 'shorttext',
                    required: csvRequired(cells[compactindexes.required], true),
                    options: compactoptions.join('\n'),
                    optionValues: compactoptions,
                    description: '', helptext: '', placeholder: '', sectionname: '', config: {},
                };
            }

            const row = {};
            header.forEach((column, index) => {
                row[column] = restoreCsvCell(cells[index] || '');
            });
            const rawtype = String(row.qtype || '').trim().toLowerCase();
            const values = csvOptionLines(row.option_values);
            const labels = csvOptionLines(row.option_labels);
            const optionlabels = labels.length ? labels : values;
            const optionvalues = values.length === optionlabels.length ? values : optionlabels;
            let config = {};
            if (String(row.config_json || '').trim() !== '') {
                try {
                    const parsedconfig = JSON.parse(row.config_json);
                    config = parsedconfig && typeof parsedconfig === 'object' && !Array.isArray(parsedconfig)
                        ? parsedconfig : {};
                } catch (error) {
                    config = {};
                }
            }
            return {
                name: String(row.name || '').trim(),
                qtype: QTYPES.includes(rawtype) ? rawtype : 'shorttext',
                required: csvRequired(row.required, false),
                options: optionlabels.join('\n'),
                optionValues: optionvalues,
                description: row.description || '',
                helptext: row.helptext || '',
                placeholder: row.placeholder || '',
                sectionname: row.sectionname || '',
                config,
            };
        }).filter((row) => row.name);
    };

    /**
     * Trigger a browser download of the CSV template, generated entirely
     * client-side (Blob + temporary link) - no server round-trip needed,
     * consistent with the CSV export already used on the dashboard table.
     */
    const downloadCsvTemplate = () => {
        const blob = new Blob(['\ufeff' + str('bulk_csvtemplatecontent')], {type: 'text/csv;charset=utf-8;'});
        const url = window.URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = str('bulk_csvfilename');
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        window.URL.revokeObjectURL(url);
    };

    /**
     * @var {String} GIFT template offered by "Baixar modelo GIFT" - the
     *  exact plain-text syntax Moodle's own GIFT question import/export
     *  uses (lib/questionlib + qformat_gift), so a file exported from a
     *  Moodle quiz question bank can be pasted/uploaded here unchanged,
     *  and a file built here can just as easily be pasted into a real
     *  Moodle quiz's GIFT import if ever needed the other way round.
     */


    /**
     * Parse a GIFT-format document into question-row objects, following
     * the same syntax Moodle's own qformat_gift uses:
     *   - Lines starting with "//" are comments and are stripped first.
     *   - Questions are separated by one or more blank lines.
     *   - An optional "::Title::" prefix supplies the question name;
     *     without it, the question stem itself is used as the name.
     *   - The LAST "{ ... }" block in a question holds its answer(s):
     *       {TRUE} / {T} / {FALSE} / {F}      -> yes/no
     *       { ~opt1 ~opt2 ~opt3 }             -> single/multiple choice
     *         (exactly one "=" marked correct answer among "~" others
     *         is treated the same as plain single-choice here - a
     *         satisfaction survey has no "correct" answer, only options)
     *       { #... }  or  { #}                -> numeric rating
     *       {}  (empty)                       -> long free text
     *       anything else / unrecognised      -> short free text,
     *         falling back gracefully instead of failing the whole file.
     *
     * @param {String} text Raw file contents.
     * @returns {Array} Parsed rows, same shape as parseCsv()'s output.
     */
    const parseGift = (text) => {
        const stripped = text
            .replace(/\r\n/g, '\n')
            .split('\n')
            .filter((line) => !/^\s*\/\//.test(line))
            .join('\n');

        const blocks = stripped.split(/\n\s*\n+/).map((b) => b.trim()).filter(Boolean);

        return blocks.map((block) => {
            let title = '';
            let body = block;
            const titlematch = body.match(/^::(.*?)::/);
            if (titlematch) {
                title = titlematch[1].trim();
                body = body.slice(titlematch[0].length).trim();
            }

            const bracematch = body.match(/\{([^{}]*)\}\s*$/);
            let stem = body;
            let answerblock = '';
            if (bracematch) {
                stem = body.slice(0, bracematch.index).trim().replace(/:$/, '');
                answerblock = bracematch[1].trim();
            }

            const name = title || stem || str('bulk_untitledquestion');
            let qtype = 'shorttext';
            let options = '';

            if (/^(TRUE|T)$/i.test(answerblock) || /^(FALSE|F)$/i.test(answerblock)) {
                qtype = 'yesno';
            } else if (/^#/.test(answerblock)) {
                qtype = 'numeric';
            } else if (answerblock === '') {
                qtype = 'longtext';
            } else if (/[~=]/.test(answerblock)) {
                const choiceoptions = answerblock
                    .split(/[~=]/)
                    .map((o) => o.replace(/%[^%]*%/g, '').trim())
                    .filter(Boolean);
                if (choiceoptions.length) {
                    qtype = 'singlechoice';
                    options = choiceoptions.join('\n');
                }
            }

            return {name, qtype, required: true, options};
        }).filter((row) => row.name);
    };

    /**
     * Trigger a browser download of the GIFT template.
     */
    const downloadGiftTemplate = () => {
        const blob = new Blob(['\ufeff' + str('bulk_gifttemplatecontent')], {type: 'text/plain;charset=utf-8;'});
        const url = window.URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = str('bulk_giftfilename');
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        window.URL.revokeObjectURL(url);
    };

    /**
     * Parse a Moodle mod_feedback export/import XML document
     * (<FEEDBACK><ITEMS><ITEM TYPE="..." REQUIRED="0|1">...</ITEM>...)
     * into question-row objects, using the browser's native XML parser
     * (DOMParser) - no external library needed.
     *
     * Recognised ITEM types and their PRESENTATION syntax, exactly as
     * Moodle's own feedback module writes/reads them:
     *   - "label"           -> not a real question, skipped entirely
     *     (it is a display-only instructions/heading block).
     *   - "textfield"       -> PRESENTATION "size|maxlength" -> shorttext.
     *   - "textarea"        -> long free text -> longtext.
     *   - "multichoice"     -> PRESENTATION "r>>>>>opt1|opt2|..." (r),
     *     "c>>>>>..." (c) or "d>>>>>..." (d) -> singlechoice / multichoice
     *     / dropdown respectively, with the pipe-separated list becoming
     *     this question's options. Each option may itself carry a
     *     "value##label" prefix (used by multichoicerated) - only the
     *     label half is kept.
     *   - "multichoicerated"-> same PRESENTATION shape as multichoice,
     *     but always mapped to our own "likert" type (a rated scale of
     *     labelled options is exactly what Likert represents here).
     *   - "numeric"         -> numeric rating.
     *   - anything else (captcha, pagebreak, section break, boolean...)
     *     -> skipped rather than guessed at, so nothing nonsensical gets
     *     silently imported as a free-text question.
     *
     * @param {String} text Raw XML file contents.
     * @returns {Array} Parsed rows, same shape as parseCsv()'s output.
     */
    const parseFeedbackXml = (text) => {
        let doc;
        try {
            doc = new DOMParser().parseFromString(text, 'application/xml');
            if (doc.querySelector('parsererror')) {
                return [];
            }
        } catch (error) {
            return [];
        }

        const items = Array.from(doc.querySelectorAll('ITEM'));
        const skiptypes = ['captcha', 'pagebreak', 'section_break', 'sectionbreak', 'boolean'];

        return items.map((item) => {
            const type = (item.getAttribute('TYPE') || '').toLowerCase();
            if (type === 'label' || skiptypes.includes(type)) {
                return null;
            }

            const gettext = (tag) => {
                const el = item.querySelector(tag);
                return el ? el.textContent.trim() : '';
            };

            const name = gettext('ITEMTEXT');
            const required = item.getAttribute('REQUIRED') === '1';
            const presentation = gettext('PRESENTATION');

            if (!name) {
                return null;
            }

            let qtype = 'shorttext';
            let options = '';

            if (type === 'textfield') {
                qtype = 'shorttext';
            } else if (type === 'textarea') {
                qtype = 'longtext';
            } else if (type === 'numeric') {
                qtype = 'numeric';
            } else if (type === 'multichoice' || type === 'multichoicerated') {
                const sepindex = presentation.indexOf('>>>>>');
                const kind = sepindex > -1 ? presentation.slice(0, sepindex).trim() : 'r';
                const optionstext = sepindex > -1 ? presentation.slice(sepindex + 5) : presentation;
                const optionlist = optionstext.split('|')
                    .map((opt) => opt.replace(/^-?\d+##/, '').trim())
                    .filter(Boolean);

                if (type === 'multichoicerated') {
                    qtype = 'likert';
                } else if (kind === 'c') {
                    qtype = 'multichoice';
                } else if (kind === 'd') {
                    qtype = 'dropdown';
                } else {
                    qtype = 'singlechoice';
                }
                options = optionlist.join('\n');
            }

            return {name, qtype, required, options};
        }).filter(Boolean);
    };

    /**
     * Question Builder: a polished, card-based visual editor for adding
     * a survey's questions before publishing - one at a time, several at
     * once by pasting one question per line, or by uploading a CSV file
     * built from the downloadable template. Every path ends up as rows
     * in the same list, kept in sync with the hidden questionsjson field
     * on every change and again right before the form submits, so
     * bulk_create.php and survey_bulk_service::bulk_create() never need
     * to know a visual builder exists at all - they still just read
     * questionsjson, exactly as before.
     */
    const initQuestionBuilder = () => {
        const container = document.getElementById('ss_question_builder');
        const hiddenField = document.getElementById('id_questionsjson');
        const form = hiddenField ? hiddenField.closest('form') : null;
        if (!container || !hiddenField || !form) {
            return;
        }

        if (container.dataset.initialised === '1') {
            return;
        }
        container.dataset.initialised = '1';
        let rawJsonDirty = false;
        hiddenField.addEventListener('input', () => {
            rawJsonDirty = true;
        });

        const errorEl = document.createElement('div');
        errorEl.className = 'alert alert-danger';
        errorEl.setAttribute('role', 'alert');
        errorEl.setAttribute('tabindex', '-1');
        errorEl.hidden = true;
        container.appendChild(errorEl);
        const showError = (message) => {
            errorEl.textContent = message;
            errorEl.hidden = false;
            errorEl.focus();
            errorEl.scrollIntoView({behavior: 'smooth', block: 'center'});
        };
        const clearError = () => {
            errorEl.hidden = true;
        };

        let rows = [];
        let nextId = 1;

        const readQuestions = (payload) => {
            if (!payload || !Array.isArray(payload.questions)
                    || payload.questions.some((q) => !q || typeof q !== 'object')) {
                throw new Error(str('err_invalidjson'));
            }
            return payload.questions.map((q) => ({
                id: nextId++,
                qtype: q.qtype || 'shorttext',
                name: q.name || '',
                required: !!q.required,
                description: q.description || '',
                helptext: q.helptext || '',
                placeholder: q.placeholder || '',
                sectionname: q.sectionname || '',
                config: q.config && typeof q.config === 'object' ? q.config : {},
                options: Array.isArray(q.options)
                    ? q.options.map((o) => o.label || o.value || '').join('\n') : '',
                optionValues: Array.isArray(q.options)
                    ? q.options.map((o) => String(o.value ?? o.label ?? '')) : [],
            }));
        };
        if (hiddenField.value.trim()) {
            try {
                rows = readQuestions(JSON.parse(hiddenField.value));
            } catch (error) {
                rawJsonDirty = true;
                showError(str('err_invalidjson'));
            }
        }

        const syncHiddenField = () => {
            if (rawJsonDirty) {
                return;
            }
            const payload = {
                schema: 1,
                questions: rows.map((row) => {
                    const labels = OPTION_TYPES.includes(row.qtype)
                        ? csvOptionLines(row.options) : [];
                    const values = Array.isArray(row.optionValues)
                        && row.optionValues.length === labels.length
                        ? row.optionValues : labels;
                    return {
                        qtype: row.qtype,
                        name: row.name,
                        description: row.description || '',
                        helptext: row.helptext || '',
                        placeholder: row.placeholder || '',
                        sectionname: row.sectionname || '',
                        required: row.required ? 1 : 0,
                        config: row.config && typeof row.config === 'object' ? row.config : {},
                        options: labels.map((label, index) => ({
                            label,
                            value: String(values[index] ?? label),
                        })),
                    };
                }),
            };
            hiddenField.value = JSON.stringify(payload);
        };

        const listEl = document.createElement('div');
        const summaryEl = document.createElement('div');
        summaryEl.className = 'qb-summary';
        container.appendChild(summaryEl);
        container.appendChild(listEl);

        const render = () => {
            syncHiddenField();

            summaryEl.innerHTML = rows.length
                ? '<i class="fa fa-circle-check text-success me-1" aria-hidden="true"></i>'
                    + escapeHtml(str('bulk_questionsready', rows.length))
                : '';

            if (!rows.length) {
                listEl.innerHTML = '<div class="qb-empty">'
                    + '<i class="fa fa-clipboard-question" aria-hidden="true"></i>'
                    + escapeHtml(str('bulk_noquestions')) + '<br>'
                    + '<span class="small">' + escapeHtml(str('bulk_startbuttons')) + '</span>'
                    + '</div>';
                listEl.className = '';
            } else {
                listEl.className = 'qb-list';
                listEl.innerHTML = rows.map((row, index) => {
                    const needsoptions = OPTION_TYPES.includes(row.qtype);
                    return '<div class="qb-card" data-row="' + row.id + '">'
                        + '<div class="qb-card-head">'
                        + '<span class="qb-card-number">' + (index + 1) + '</span>'
                        + '<div class="qb-card-name">'
                        + '<input type="text" class="form-control form-control-sm" data-field="name" '
                        + 'placeholder="' + escapeAttr(str('bulk_questionplaceholder'))
                        + '" value="' + escapeAttr(row.name) + '"></div>'
                        + '<span class="qb-type-badge"><i class="fa ' + (QTYPE_ICONS[row.qtype] || 'fa-question')
                        + '" aria-hidden="true"></i>' + QTYPE_LABELS[row.qtype] + '</span>'
                        + '<button type="button" class="btn btn-sm btn-outline-danger qb-remove-btn" '
                        + 'data-action="remove" title="' + escapeAttr(str('bulk_remove'))
                        + '"><i class="fa fa-trash" aria-hidden="true"></i></button>'
                        + '</div>'
                        + '<div class="qb-card-body">'
                        + '<select class="form-select form-select-sm" data-field="qtype">'
                        + QTYPES.map((t) => '<option value="' + t + '"' + (t === row.qtype ? ' selected' : '')
                            + '>' + QTYPE_LABELS[t] + '</option>').join('')
                        + '</select>'
                        + '<div class="qb-options-wrap">' + (needsoptions
                            ? '<textarea class="form-control form-control-sm" rows="1" data-field="options" '
                                + 'placeholder="' + escapeAttr(str('bulk_optionplaceholder')) + '">'
                                + escapeHtml(row.options) + '</textarea>'
                            : '') + '</div>'
                        + '<label class="qb-required-toggle">'
                        + '<input type="checkbox" class="form-check-input" data-field="required"'
                        + (row.required ? ' checked' : '') + '> '
                        + escapeHtml(str('bulk_requiredlabel')) + '</label>'
                        + '<span></span>'
                        + '</div>'
                        + '</div>';
                }).join('');
            }

            listEl.querySelectorAll('[data-row]').forEach((card) => {
                const rowid = parseInt(card.dataset.row, 10);
                const row = rows.find((r) => r.id === rowid);
                if (!row) {
                    return;
                }
                card.querySelectorAll('[data-field]').forEach((field) => {
                    const eventname = field.type === 'checkbox' ? 'change' : 'input';
                    field.addEventListener(eventname, () => {
                        const key = field.dataset.field;
                        row[key] = field.type === 'checkbox' ? field.checked : field.value;
                        if (key === 'qtype') {
                            render();
                        } else {
                            syncHiddenField();
                        }
                    });
                });
                const removebtn = card.querySelector('[data-action="remove"]');
                if (removebtn) {
                    removebtn.addEventListener('click', () => {
                        rows = rows.filter((r) => r.id !== rowid);
                        render();
                    });
                }
            });
        };

        // Both data-toggle (Moodle 4.5 / Bootstrap 4) and data-bs-toggle
        // (Moodle 5+ / Bootstrap 5) are required for this dynamic markup.
        // Toolbar: add one, add several by pasting lines, upload a CSV
        // built from the downloadable template, or download that
        // template in the first place.
        const toolbar = document.createElement('div');
        toolbar.className = 'qb-toolbar';
        toolbar.innerHTML =
            '<div class="qb-toolbar-group">'
            + '<button type="button" class="btn btn-sm btn-primary" data-action="addone">'
            + '<i class="fa fa-plus me-1" aria-hidden="true"></i>'
            + escapeHtml(str('bulk_addquestion')) + '</button>'
            + '</div>'
            + '<div class="qb-divider"></div>'
            + '<div class="qb-toolbar-group">'
            + '<textarea class="form-control form-control-sm" rows="1" style="min-width:16rem" '
            + 'placeholder="' + escapeAttr(str('bulk_pasteplaceholder'))
            + '" id="ss_bulk_paste"></textarea>'
            + '<button type="button" class="btn btn-sm btn-outline-primary" data-action="addbulk">'
            + escapeHtml(str('bulk_addmany')) + '</button>'
            + '</div>'
            + '<div class="qb-divider"></div>'
            + '<div class="qb-toolbar-group">'
            + '<div class="dropdown">'
            + '<button type="button" class="btn btn-sm btn-outline-secondary dropdown-toggle" '
            + 'data-toggle="dropdown" data-bs-toggle="dropdown" aria-expanded="false">'
            + '<i class="fa fa-download me-1" aria-hidden="true"></i>'
            + escapeHtml(str('bulk_downloadtemplate')) + '</button>'
            + '<ul class="dropdown-menu">'
            + '<li><button type="button" class="dropdown-item" data-action="downloadcsv">'
            + '<i class="fa fa-file-csv me-2 text-success" aria-hidden="true"></i>'
            + escapeHtml(str('bulk_csvtemplate')) + '</button></li>'
            + '<li><button type="button" class="dropdown-item" data-action="downloadgift">'
            + '<i class="fa fa-file-lines me-2 text-primary" aria-hidden="true"></i>'
            + escapeHtml(str('bulk_gifttemplate')) + '</button></li>'
            + '</ul>'
            + '</div>'
            + '<div class="dropdown">'
            + '<button type="button" class="btn btn-sm btn-outline-success dropdown-toggle" '
            + 'data-toggle="dropdown" data-bs-toggle="dropdown" aria-expanded="false">'
            + '<i class="fa fa-upload me-1" aria-hidden="true"></i>'
            + escapeHtml(str('bulk_uploadfile')) + '</button>'
            + '<ul class="dropdown-menu">'
            + '<li><button type="button" class="dropdown-item" data-action="triggercsvupload">'
            + '<i class="fa fa-file-csv me-2 text-success" aria-hidden="true"></i>'
            + escapeHtml(str('bulk_csvfile')) + '</button></li>'
            + '<li><button type="button" class="dropdown-item" data-action="triggergiftupload">'
            + '<i class="fa fa-file-lines me-2 text-primary" aria-hidden="true"></i>'
            + escapeHtml(str('bulk_giftfile')) + '</button></li>'
            + '<li><button type="button" class="dropdown-item" data-action="triggerxmlupload">'
            + '<i class="fa fa-file-code me-2 text-warning" aria-hidden="true"></i>'
            + escapeHtml(str('bulk_xmlfile')) + '</button></li>'
            + '</ul>'
            + '</div>'
            + '</div>'
            // Three STANDALONE hidden file inputs, deliberately kept
            // OUTSIDE the dropdown-menu markup and never wrapped in a
            // <label> - clicking a <label> that wraps a hidden file
            // input while nested inside a Bootstrap dropdown-item proved
            // an unreliable way to actually open the native file picker
            // (the dropdown's own auto-close-on-click handling can race
            // with/interfere with the label's implicit click-through to
            // its input in some browsers). Each dropdown button above
            // instead calls .click() on the matching input here
            // PROGRAMMATICALLY - the same reliable, universally-used
            // pattern real-world upload UIs (Gmail attachments, GitHub,
            // etc.) rely on specifically to avoid this class of bug.
            + '<input type="file" accept=".csv,text/csv" id="ss_csv_upload" class="d-none">'
            + '<input type="file" accept=".txt,text/plain" id="ss_gift_upload" class="d-none">'
            + '<input type="file" accept=".xml,text/xml" id="ss_xml_upload" class="d-none">';
        container.insertBefore(toolbar, container.firstChild);

        // Wire each dropdown button to open its matching hidden file input.
        [
            ['triggercsvupload', 'ss_csv_upload'],
            ['triggergiftupload', 'ss_gift_upload'],
            ['triggerxmlupload', 'ss_xml_upload'],
        ].forEach(([action, inputid]) => {
            const btn = toolbar.querySelector('[data-action="' + action + '"]');
            const fileinput = toolbar.querySelector('#' + inputid);
            if (btn && fileinput) {
                btn.addEventListener('click', () => fileinput.click());
            }
        });

        toolbar.querySelector('[data-action="addone"]').addEventListener('click', () => {
            rows.push({id: nextId++, qtype: 'shorttext', name: '', required: true, options: ''});
            render();
        });

        toolbar.querySelector('[data-action="addbulk"]').addEventListener('click', () => {
            const textarea = document.getElementById('ss_bulk_paste');
            const lines = (textarea.value || '').split('\n').map((l) => l.trim()).filter(Boolean);
            lines.forEach((line) => {
                rows.push({id: nextId++, qtype: 'shorttext', name: line, required: true, options: ''});
            });
            textarea.value = '';
            render();
        });

        toolbar.querySelector('[data-action="downloadcsv"]').addEventListener('click', downloadCsvTemplate);
        toolbar.querySelector('[data-action="downloadgift"]').addEventListener('click', downloadGiftTemplate);

        /**
         * Wire a file input to read its selected file as text and hand
         * the contents to the given parser, pushing every parsed item as
         * a new question row - shared by both the CSV and GIFT upload
         * inputs, since the only real difference between them is which
         * parser function is used.
         *
         * @param {String} inputid Element id of the file input.
         * @param {Function} parser parseCsv or parseGift.
         */
        const wireFileUpload = (inputid, parser) => {
            const input = toolbar.querySelector('#' + inputid);
            if (!input) {
                return;
            }
            input.addEventListener('change', (event) => {
                const file = event.target.files[0];
                if (!file) {
                    return;
                }
                const reader = new FileReader();
                reader.onload = () => {
                    let parsed;
                    try {
                        parsed = parser(String(reader.result || ''));
                    } catch (error) {
                        showError(str('bulk_importfailed'));
                        return;
                    }
                    if (!parsed.length) {
                        showError(str('bulk_importempty'));
                        return;
                    }
                    clearError();
                    parsed.forEach((item) => {
                        rows.push({
                            id: nextId++,
                            qtype: item.qtype || 'shorttext',
                            name: item.name || '',
                            required: item.required !== false,
                            options: item.options || '',
                            optionValues: Array.isArray(item.optionValues) ? item.optionValues : [],
                            description: item.description || '',
                            helptext: item.helptext || '',
                            placeholder: item.placeholder || '',
                            sectionname: item.sectionname || '',
                            config: item.config && typeof item.config === 'object' ? item.config : {},
                        });
                    });
                    render();
                };
                reader.onerror = () => showError(str('bulk_importfailed'));
                reader.readAsText(file, 'UTF-8');
                event.target.value = '';
            });
        };

        wireFileUpload('ss_csv_upload', parseCsv);
        wireFileUpload('ss_gift_upload', parseGift);
        wireFileUpload('ss_xml_upload', parseFeedbackXml);

        // Visibility-only toggle for the raw JSON fallback field,
        // deliberately NOT using mform's hideIf() (see the PHP-side
        // comment in bulk_create_form.php for why: hideIf also excludes
        // the field's value from being submitted at all, which silently
        // broke "Criar em massa" whenever this box was left unchecked -
        // the default state). Toggling a plain CSS class here never
        // touches whether the field's value is submitted; the visual
        // builder's syncHiddenField() keeps it correctly populated
        // either way, whether the raw box is shown or not.
        const showRawCheckbox = document.getElementById('id_showrawjson');
        const rawJsonWrap = document.getElementById('fitem_id_questionsjson');
        if (showRawCheckbox && rawJsonWrap) {
            const applyVisibility = () => {
                const hasError = Array.from(rawJsonWrap.querySelectorAll('.invalid-feedback, .error'))
                    .some((error) => error.textContent.trim());
                rawJsonWrap.style.display = showRawCheckbox.checked || rawJsonDirty || hasError ? '' : 'none';
            };
            showRawCheckbox.addEventListener('change', applyVisibility);
            applyVisibility();
        }

        // Guard against a silent, hard-to-notice failure: if the
        // required "at least one question" server-side rule fails
        // because this section happens to be collapsed/out of view when
        // some OTHER required field elsewhere in the form is empty, the
        // resulting error can render inside a collapsed fieldset the
        // student never sees expand - looking exactly like "clicking
        // Criar em massa does nothing". Checking and reporting THIS
        // specific rule ourselves, loudly, client-side, before the
        // browser even attempts to submit, means this particular failure
        // mode can never again go unnoticed regardless of what else may
        // be wrong elsewhere on the form.
        form.addEventListener('submit', (event) => {
            // Cancel must remain usable even when the builder contains errors.
            if (event.submitter && event.submitter.name === 'cancel') {
                return;
            }
            clearError();
            if (rawJsonDirty) {
                try {
                    rows = readQuestions(JSON.parse(hiddenField.value));
                    rawJsonDirty = false;
                    render();
                } catch (error) {
                    event.preventDefault();
                    if (rawJsonWrap) {
                        rawJsonWrap.style.display = '';
                    }
                    showError(str('err_invalidjson'));
                    return;
                }
            }
            syncHiddenField();
            let message = rows.length ? '' : str('bulk_needatleastonequestion');
            rows.some((row, index) => {
                if (!String(row.name).trim()) {
                    message = str('bulk_questionnamerequired', index + 1);
                } else if (OPTION_TYPES.includes(row.qtype) && !csvOptionLines(row.options).length) {
                    message = str('bulk_questionoptionsrequired', index + 1);
                }
                return !!message;
            });
            if (message) {
                event.preventDefault();
                showError(message);
            }
        }, true);

        render();
    };

    return {
        // Public for the Moodle QUnit/runtime smoke tests and reusable by
        // future import UIs; normal page code only calls init().
        parseCsv,

        /**
         * Wire the form. The semester and department parent maps are read
         * from the page's JSON script element (data-region="bulk-create-maps").
         */
        init: () => loadStrings().then(() => {
            initQuestionBuilder();

            let maps = {};
            const mapsNode = document.querySelector('script[data-region="bulk-create-maps"]');
            if (mapsNode) {
                try {
                    maps = JSON.parse(mapsNode.textContent || '{}');
                } catch (e) {
                    maps = {};
                }
            }
            // Map of semesterid (string) -> periodid (int).
            const semesterparents = maps.semesterparents || {};
            // Map of departmentid (string) -> semesterid (int).
            const departmentparents = maps.departmentparents || {};

            const periodSelect = document.getElementById('id_periodid');
            const semesterSelect = document.getElementById('id_semesterid');
            const departmentSelect = document.getElementById('id_departmentids');
            let filterDepartments = () => {};

            if (departmentSelect) {
                const departmentOptions = Array.from(departmentSelect.options);
                filterDepartments = () => {
                    const periodid = periodSelect ? periodSelect.value : '0';
                    const semesterid = semesterSelect ? semesterSelect.value : '0';
                    let selectionChanged = false;

                    departmentOptions.forEach((option) => {
                        const parentsemester = String(departmentparents[option.value] || '');
                        const parentperiod = String(semesterparents[parentsemester] || '');
                        const applicable = parentsemester !== ''
                            && (semesterid === '0' || parentsemester === semesterid)
                            && (periodid === '0' || parentperiod === periodid);
                        option.hidden = !applicable;
                        option.disabled = !applicable;
                        if (!applicable && option.selected) {
                            option.selected = false;
                            selectionChanged = true;
                        }
                    });

                    // Moodle's autocomplete enhancement listens for the
                    // native change event and refreshes its selected chips.
                    if (selectionChanged) {
                        departmentSelect.dispatchEvent(new Event('change', {bubbles: true}));
                    }
                };
            }

            if (periodSelect && semesterSelect) {
                const allOptions = Array.from(semesterSelect.options);

                const applyFilter = () => {
                    const periodid = periodSelect.value;
                    allOptions.forEach((option) => {
                        if (option.value === '0') {
                            option.hidden = false;
                            return;
                        }
                        const parent = String(semesterparents[option.value] || '');
                        option.hidden = periodid !== '0' && parent !== periodid;
                    });
                    // If the currently selected semester no longer matches
                    // the chosen period, reset back to "all".
                    const current = allOptions.find((option) => option.value === semesterSelect.value);
                    if (current && current.hidden) {
                        semesterSelect.value = '0';
                    }
                    filterDepartments();
                };
                periodSelect.addEventListener('change', applyFilter);
                semesterSelect.addEventListener('change', filterDepartments);
                applyFilter();
            } else {
                filterDepartments();
            }

            const applyCheckbox = document.getElementById('id_applytocategory');
            const coursesField = document.getElementById('fitem_id_courseids');
            const destinationSelect = document.getElementById('id_destination');
            const courseTargetFields = [
                'fitem_id_periodid', 'fitem_id_semesterid',
                'fitem_id_departmentids',
                'fitem_id_applytocategory', 'fitem_id_courseids',
                'fitem_id_includecoursename',
            ].map((id) => document.getElementById(id)).filter(Boolean);
            const siteNotice = document.getElementById('fitem_id_sitewidenotice');
            if (applyCheckbox && coursesField) {
                const toggle = () => {
                    const sitewide = destinationSelect && destinationSelect.value === 'site';
                    courseTargetFields.forEach((field) => {
                        field.style.display = sitewide ? 'none' : '';
                    });
                    const departmentsField = document.getElementById('fitem_id_departmentids');
                    if (departmentsField) {
                        departmentsField.style.display = sitewide || !applyCheckbox.checked ? 'none' : '';
                    }
                    coursesField.style.display = sitewide || applyCheckbox.checked ? 'none' : '';
                    if (siteNotice) {
                        siteNotice.style.display = sitewide ? '' : 'none';
                    }
                };
                applyCheckbox.addEventListener('change', toggle);
                if (destinationSelect) {
                    destinationSelect.addEventListener('change', toggle);
                }
                toggle();
            }
        }).catch((error) => {
            const container = document.getElementById('ss_question_builder');
            if (container) {
                container.textContent = container.dataset.loadError || '';
                container.classList.add('alert', 'alert-danger');
                container.setAttribute('role', 'alert');
            }
            Notification.exception(error);
        }),
    };
});
