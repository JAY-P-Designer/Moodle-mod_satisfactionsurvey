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
 * Dashboard AMD module - full bulk action support added.
 *
 * New bulk actions: bulkactivate, bulkdeactivate, bulkblock, bulkunblock,
 * bulkresendreminder, bulkexport (excel/csv/pdf).
 *
 * @module     mod_satisfactionsurvey/dashboard
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define([
    'mod_satisfactionsurvey/charts',
    'core/notification',
    'core/str',
    'core/ajax',
    'core/modal_factory',
    'core/modal_events',
    'core_form/modalform',
    'core/log',
], function(Charts, Notification, Str, Ajax, ModalFactory, ModalEvents, ModalForm, Log) {
    'use strict';

    // ── Professional toast notifications ────────────────────────────────────
    /**
     * Lightweight, dependency-free toast system for management/bulk action
     * feedback - stacked top-right, colour-coded by type, auto-dismiss with
     * a progress bar, manual close, subtle slide-in/out animation. Used
     * instead of core/notification's page-level banner (core\output\
     * notification::NOTIFY_*), which requires a full page reload/redirect
     * to display and is not appropriate for actions that are meant to feel
     * instant and never navigate away from the dashboard.
     */
    let toastContainer = null;

    const escapeHtml = (value) => String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');

    const ensureToastContainer = () => {
        if (toastContainer && document.body.contains(toastContainer)) {
            return toastContainer;
        }
        toastContainer = document.createElement('div');
        toastContainer.id = 'ss_toast_container';
        toastContainer.style.cssText = 'position:fixed;top:1rem;right:1rem;z-index:100050;'
            + 'display:flex;flex-direction:column;gap:.6rem;max-width:min(380px, calc(100vw - 2rem));'
            + 'pointer-events:none';
        document.body.appendChild(toastContainer);
        return toastContainer;
    };

    const TOAST_THEME = {
        success: {bg: '#16a34a', icon: 'fa-circle-check'},
        error:   {bg: '#dc2626', icon: 'fa-circle-exclamation'},
        info:    {bg: '#2563eb', icon: 'fa-circle-info'},
        warning: {bg: '#d97706', icon: 'fa-triangle-exclamation'},
    };

    /**
     * Show a professional toast notification.
     *
     * @param {String} type    One of success|error|info|warning.
     * @param {String} message Message text (plain, will be HTML-escaped).
     * @param {Number} [duration=5000] Auto-dismiss delay in ms.
     */
    const showToast = (type, message, duration) => {
        const theme = TOAST_THEME[type] || TOAST_THEME.info;
        const container = ensureToastContainer();

        if (!document.getElementById('ss_toast_styles')) {
            const style = document.createElement('style');
            style.id = 'ss_toast_styles';
            style.textContent = `
                @keyframes ss_toast_in  { from{opacity:0;transform:translateX(24px)} to{opacity:1;transform:none} }
                @keyframes ss_toast_out { from{opacity:1;transform:none} to{opacity:0;transform:translateX(24px)} }
                @keyframes ss_toast_bar { from{width:100%} to{width:0%} }
            `;
            document.head.appendChild(style);
        }

        const toast = document.createElement('div');
        toast.style.cssText = 'pointer-events:auto;background:#fff;border-radius:10px;'
            + 'box-shadow:0 10px 32px rgba(0,0,0,.18);overflow:hidden;'
            + 'animation:ss_toast_in .25s ease;border-left:4px solid ' + theme.bg;

        const span = document.createElement('span');
        span.textContent = message; // TextContent - safe, no HTML injection.

        toast.innerHTML = '<div style="display:flex;align-items:flex-start;gap:.65rem;'
            + 'padding:.8rem .9rem">'
            + '<i class="fa ' + theme.icon + '" style="color:' + theme.bg
            + ';font-size:1.1rem;margin-top:.1rem;flex-shrink:0"></i>'
            + '<span style="flex:1;font-size:.85rem;color:#1f2937;line-height:1.4"></span>'
            + '<button type="button" aria-label="'
            + escapeHtml(M.util.get_string('a11y_close', 'mod_satisfactionsurvey'))
            + '" style="background:none;border:none;'
            + 'cursor:pointer;color:#9ca3af;font-size:1rem;line-height:1;padding:0;flex-shrink:0">'
            + '&times;</button>'
            + '</div>'
            + '<div style="height:3px;background:' + theme.bg + ';opacity:.35;'
            + 'animation:ss_toast_bar ' + (duration || 5000) + 'ms linear forwards"></div>';

        toast.querySelector('span').appendChild(span);

        const dismiss = () => {
            toast.style.animation = 'ss_toast_out .2s ease forwards';
            setTimeout(() => toast.remove(), 200);
        };
        toast.querySelector('button').addEventListener('click', dismiss);
        const timer = setTimeout(dismiss, duration || 5000);
        toast.addEventListener('mouseenter', () => clearTimeout(timer));

        container.appendChild(toast);
    };

    // ── Confirmation helper ──────────────────────────────────────────────────
    /**
     * Show a confirm dialog with PROPER Yes/No button labels (core Moodle
     * 'yes'/'no' strings) and a real title ('confirm'), then run the
     * callback if accepted. Passing empty strings to Notification.confirm
     * (as this code used to) renders a broken/unlabelled button in some
     * Moodle 5 themes - always supply real labels instead.
     *
     * @param {String}   confirmkey Language string key (mod_satisfactionsurvey)
     *                              for the confirmation message body.
     * @param {Function} onaccept   Called if the user confirms.
     */
    const confirmAction = (confirmkey, onaccept) => {
        Promise.all([
            Str.get_string(confirmkey, 'mod_satisfactionsurvey'),
            Str.get_string('confirm', 'core'),
            Str.get_string('yes', 'core'),
            Str.get_string('no', 'core'),
        ]).then(([message, title, yeslabel, nolabel]) => {
            Notification.confirm(title, message, yeslabel, nolabel, onaccept);
            return null;
        }).catch(Notification.exception);
    };

    // ── Busy-state helper ────────────────────────────────────────────────────
    /**
     * Disable a trigger element and show a spinner in place of its icon
     * while a request is in flight - gives the user immediate confirmation
     * the click registered, without waiting for the network round-trip.
     * Returns a restore function that undoes it.
     *
     * @param {HTMLElement} el The clicked button/link.
     * @return {Function} Call to restore the element's original state.
     */
    const setElementBusy = (el) => {
        const original = el.innerHTML;
        const wasDisabled = el.disabled;
        el.style.pointerEvents = 'none';
        el.style.opacity = '.6';
        if ('disabled' in el) {
            el.disabled = true;
        }
        const icon = el.querySelector('i.fa');
        if (icon) {
            icon.className = 'fa fa-spinner fa-spin';
        }
        return () => {
            el.style.pointerEvents = '';
            el.style.opacity = '';
            if ('disabled' in el) {
                el.disabled = wasDisabled;
            }
            el.innerHTML = original;
        };
    };

    // ── KPI animation ────────────────────────────────────────────────────────
    const animateKpis = (region) => {
        region.querySelectorAll('[data-region="kpi-grid"] [data-region="kpi-value"]')
            .forEach((el) => {
                const raw = el.textContent.trim();
                const target = parseFloat(raw.replace(/[^\d.-]/g, ''));
                const suffix = raw.replace(/^-?[\d.,]+/, '');
                if (isNaN(target) || target === 0) {
                    return;
                }
                const duration = 700;
                const start = performance.now();
                const step = (now) => {
                    const progress = Math.min(1, (now - start) / duration);
                    const eased = 1 - Math.pow(1 - progress, 3);
                    el.textContent = Math.round(target * eased) + suffix;
                    if (progress < 1) {
                        window.requestAnimationFrame(step);
                    } else {
                        el.textContent = raw;
                    }
                };
                window.requestAnimationFrame(step);
            });
    };

    // ── URL sync ─────────────────────────────────────────────────────────────
    const syncUrl = (params, tab, replace) => {
        const url = new URL(window.location.href);
        url.search = params.toString();
        if (tab && tab !== 'painel') {
            url.searchParams.set('tab', tab);
        } else {
            url.searchParams.delete('tab');
        }
        window.history[replace ? 'replaceState' : 'pushState'](
            {ssTab: tab, ssParams: url.searchParams.toString()}, '', url);
    };

    const currentParams = () => new URLSearchParams(window.location.search);

    // Preserve the exact dashboard state (active tab + server-side filters)
    // when opening the separate notification settings page. The destination
    // carries this return URL through saves and manual reminder sends.
    const initPreservedReturnLinks = (region) => {
        region.querySelectorAll('a[href*="/mod/satisfactionsurvey/notification_settings.php"]')
            .forEach(link => {
                if (link.dataset.returnBound === '1') {
                    return;
                }
                link.dataset.returnBound = '1';
                link.addEventListener('click', () => {
                    const target = new URL(link.href, window.location.origin);
                    target.searchParams.set('returnurl', window.location.href);
                    link.href = target.toString();
                });
            });
    };

    // ── Content refresh ──────────────────────────────────────────────────────
    let refreshSequence = 0;

    /**
     * Resolve the permanent dashboard shell and replaceable content node.
     * Action handlers are rebound inside ss-content after every refresh, so
     * some callers naturally pass that node while tabs pass the outer shell.
     * Accepting both prevents a successful action from silently skipping its
     * visual refresh merely because querySelector() does not match itself.
     *
     * @param {HTMLElement} region Dashboard shell or content node.
     * @return {{shell: HTMLElement|null, content: HTMLElement|null}}
     */
    const resolveDashboardNodes = (region) => {
        if (!region) {
            return {shell: null, content: null};
        }
        const shell = region.matches('[data-region="dashboard"]')
            ? region
            : region.closest('[data-region="dashboard"]');
        const content = region.matches('[data-region="ss-content"]')
            ? region
            : shell?.querySelector('[data-region="ss-content"]') || null;
        return {shell, content};
    };

    /**
     * Preserve client-only management state across an AJAX DOM replacement.
     * Server-backed filters already live in the URL; these values do not.
     *
     * @param {HTMLElement} contentRegion Current content node.
     * @return {Object}
     */
    const captureContentState = (contentRegion) => {
        const sortIcon = contentRegion.querySelector(
            'th[data-sort] i.fa-sort-up, th[data-sort] i.fa-sort-down');
        const sortHeader = sortIcon?.closest('th[data-sort]');
        return {
            search: contentRegion.querySelector('[data-role="live-search"]')?.value || '',
            view: contentRegion.querySelector('[data-view].active')?.dataset.view || 'table',
            selected: Array.from(contentRegion.querySelectorAll(
                '[data-role="survey-checkbox"]:checked')).map(cb => cb.value),
            sort: sortHeader?.dataset.sort || null,
            sortDirection: sortIcon?.classList.contains('fa-sort-down') ? 'desc' : 'asc',
            scrollX: window.scrollX,
            scrollY: window.scrollY,
        };
    };

    /**
     * Restore search, view, selection, sorting and viewport after refresh.
     * Missing/deleted surveys are simply ignored.
     *
     * @param {HTMLElement} contentRegion Fresh content node.
     * @param {Object} state State returned by captureContentState().
     */
    const restoreContentState = (contentRegion, state) => {
        if (!state) {
            return;
        }

        if (state.sort) {
            const header = contentRegion.querySelector('th[data-sort="' + state.sort + '"]');
            if (header) {
                header.click();
                if (state.sortDirection === 'desc') {
                    header.click();
                }
            }
        }

        const search = contentRegion.querySelector('[data-role="live-search"]');
        if (search && state.search) {
            search.value = state.search;
            search.dispatchEvent(new Event('input', {bubbles: true}));
        }

        if (state.view && state.view !== 'table') {
            contentRegion.querySelector('[data-view="' + state.view + '"]')?.click();
        }

        const selected = new Set(state.selected || []);
        contentRegion.querySelectorAll('[data-role="survey-checkbox"]').forEach(cb => {
            cb.checked = selected.has(cb.value);
        });
        const firstCheckbox = contentRegion.querySelector('[data-role="survey-checkbox"]');
        if (firstCheckbox) {
            firstCheckbox.dispatchEvent(new Event('change', {bubbles: true}));
        }

        window.requestAnimationFrame(() => {
            window.scrollTo({left: state.scrollX, top: state.scrollY, behavior: 'auto'});
        });
    };

    const refreshContent = (region, canmanage, params, skipUrlSync) => {
        const {shell, content: contentRegion} = resolveDashboardNodes(region);
        if (!shell || !contentRegion) {
            return Promise.reject(new Error('Dashboard content region not found'));
        }
        const contentState = captureContentState(contentRegion);
        const requestSequence = ++refreshSequence;
        const activeNav = shell.querySelector('[data-tab].active');
        const activeTab = activeNav ? activeNav.dataset.tab : null;
        const fetchParams = new URLSearchParams(params);
        if (activeTab) {
            fetchParams.set('tab', activeTab);
        }
        fetchParams.set('ajax', '1');
        // GET, not POST: dashboard.php's own filter_form is explicitly
        // documented as GET-only ("Uses GET so filtered views produce
        // shareable URLs") and was never designed/tested to accept POST -
        // switching this specific request to POST caused it to fail
        // silently on some hosts (no error shown, but the refresh simply
        // never took effect). Cache staleness is instead defeated two
        // other ways: a per-request timestamp busts any URL-keyed cache
        // (browser or intermediary proxy/CDN), and `cache: 'no-store'`
        // tells the browser's own HTTP cache to never store or reuse this
        // response regardless of server headers.
        fetchParams.set('_', Date.now().toString());
        return fetch(window.location.pathname + '?' + fetchParams.toString(), {
            method:      'GET',
            credentials: 'same-origin',
            cache:       'no-store',
        })
            .then(r => {
                if (!r.ok) {
                    throw new Error('HTTP ' + r.status);
                }
                return r.text();
            })
            .then(html => {
                // If the administrator changed tabs or filters again while
                // this request was in flight, never let an older response
                // overwrite the newer state.
                if (requestSequence !== refreshSequence) {
                    return;
                }
                const chartMatch = html.match(
                    /<script type="application\/json" data-region="ajax-chart-data">([\s\S]*?)<\/script>/);
                let chartDefs = [];
                if (chartMatch) {
                    try {
                        chartDefs = JSON.parse(chartMatch[1]);
                    } catch (e) {}
                    html = html.replace(chartMatch[0], '');
                }
                contentRegion.innerHTML = html;
                if (activeTab && activeTab !== 'painel') {
                    contentRegion.querySelectorAll('[data-panel]').forEach(p =>
                        p.classList.toggle('active', p.dataset.panel === activeTab));
                }
                wireContent(contentRegion, chartDefs, canmanage);
                restoreContentState(contentRegion, contentState);
                if (!skipUrlSync) {
                    syncUrl(params, activeTab, false);
                }
            });
    };

    // ── Row-change highlight ─────────────────────────────────────────────────
    /**
     * Briefly flash the table rows for the given survey ids so a change
     * (status, participation, etc.) is visually obvious the instant the
     * table re-renders - reinforcing that the action already took effect
     * without the user needing to refresh the page to "believe" it.
     *
     * @param {HTMLElement} contentRegion The freshly-rendered content region.
     * @param {Number[]}    ids           Survey ids that were just acted on.
     */
    const flashRows = (contentRegion, ids) => {
        if (!ids || !ids.length) {
            return;
        }
        if (!document.getElementById('ss_flash_styles')) {
            const style = document.createElement('style');
            style.id = 'ss_flash_styles';
            style.textContent = `
                @keyframes ss_row_flash {
                    0%   { background-color: rgba(37, 99, 235, .16); }
                    100% { background-color: transparent; }
                }
                .ss-row-flash { animation: ss_row_flash 1.6s ease-out; }
            `;
            document.head.appendChild(style);
        }
        ids.forEach(id => {
            const row = contentRegion.querySelector('tr[data-row="' + id + '"]');
            if (row) {
                row.classList.remove('ss-row-flash');
                // Force reflow so re-adding the class restarts the animation
                // even if the same row was flashed very recently.
                void row.offsetWidth;
                row.classList.add('ss-row-flash');
            }
        });
    };

    // ── Single management action ─────────────────────────────────────────────
    const runManagementAction = (region, canmanage, url, confirmkey, triggerEl) => {
        const execute = () => {
            // Immediate visual feedback on the clicked element - the user
            // never has to wonder whether the click registered.
            const restore = triggerEl ? setElementBusy(triggerEl) : null;

            const actionurl = new URL(url, window.location.origin);
            actionurl.searchParams.set('ajax', '1');
            const body = new URLSearchParams(actionurl.searchParams);
            fetch(actionurl.origin + actionurl.pathname, {
                method:      'POST',
                credentials: 'same-origin',
                headers:     {'Content-Type': 'application/x-www-form-urlencoded'},
                body:        body.toString(),
            })
                .then(r => {
                    if (!r.ok) {
                        throw new Error('HTTP ' + r.status);
                    }
                    return r.json();
                })
                .then(result => {
                    showToast(result.success ? 'success' : 'error', result.message);
                    if (result.success) {
                        const surveyid = parseInt(actionurl.searchParams.get('surveyid'), 10);
                        return refreshContent(region, canmanage, currentParams(), true)
                            .then(() => {
                                const content = resolveDashboardNodes(region).content;
                                if (content && Number.isFinite(surveyid)) {
                                    flashRows(content, [surveyid]);
                                }
                            });
                    } else {
                        if (restore) {
                            restore();
                        }
                    }
                    return null;
                })
                .catch(err => {
                    Log.error('mod_satisfactionsurvey action failed:', err);
                    showToast('error', String(err));
                    if (restore) {
                        restore();
                    }
                });
        };
        if (!confirmkey) {
            execute(); return;
        }
        confirmAction(confirmkey, execute);
    };

    // ── Bulk action helper ───────────────────────────────────────────────────
    /**
     * Resolve the manage_actions.php URL. Uses M.cfg.wwwroot (always set
     * correctly by Moodle core on every page load) rather than reading it
     * back off a form's action attribute or the current page path - both
     * proved unreliable, especially after an AJAX partial refresh replaces
     * the DOM the form used to live in.
     *
     * @return {String} Absolute URL to manage_actions.php.
     */
    const bulkActionUrl = () => M.cfg.wwwroot + '/mod/satisfactionsurvey/manage_actions.php';

    const runBulkAction = (region, canmanage, action, surveyids, extra, confirmkey, triggerEl) => {
        const execute = () => {
            const base = bulkActionUrl();

            // Export: submit a hidden form (POST redirect, not AJAX) -
            // a file download is expected to leave the page, this is fine.
            if (action === 'bulkexport') {
                const form = document.createElement('form');
                form.method = 'post';
                form.action = M.cfg.wwwroot + '/mod/satisfactionsurvey/export_bulk.php';
                const fields = {
                    surveyids: surveyids.join(','),
                    sesskey:   M.cfg.sesskey,
                    ...(extra || {}),
                };
                Object.entries(fields).forEach(([k, v]) => {
                    const inp = document.createElement('input');
                    inp.type = 'hidden'; inp.name = k; inp.value = v;
                    form.appendChild(inp);
                });
                document.body.appendChild(form);
                form.submit();
                document.body.removeChild(form);
                return;
            }

            // Immediate visual feedback on the clicked toolbar button.
            const restore = triggerEl ? setElementBusy(triggerEl) : null;

            // All other bulk actions: POST with JSON response, never navigates.
            const body = new URLSearchParams({
                action:    action,
                surveyids: surveyids.join(','),
                sesskey:   M.cfg.sesskey,
                ajax:      '1',
                ...(extra || {}),
            });

            fetch(base, {
                method:      'POST',
                credentials: 'same-origin',
                headers:     {'Content-Type': 'application/x-www-form-urlencoded'},
                body:        body.toString(),
            })
                .then(r => {
                    if (!r.ok) {
                        throw new Error('HTTP ' + r.status);
                    }
                    return r.json();
                })
                .then(result => {
                    showToast(result.success ? 'success' : 'error', result.message);
                    if (result.success) {
                        return refreshContent(region, canmanage, currentParams(), true)
                            .then(() => {
                                const content = resolveDashboardNodes(region).content;
                                if (content) {
                                    flashRows(content, surveyids);
                                }
                            });
                    } else if (restore) {
                        restore();
                    }
                    return null;
                })
                .catch(err => {
                    Log.error('mod_satisfactionsurvey action failed:', err);
                    showToast('error', String(err));
                    if (restore) {
                        restore();
                    }
                });
        };

        if (!confirmkey) {
            execute(); return;
        }
        confirmAction(confirmkey, execute);
    };

    // ── Questions preview modal ───────────────────────────────────────────────
    const previewQuestions = (link) => {
        const surveyid = parseInt(link.dataset.surveyid, 10);
        Promise.all([
            Str.get_string('manage_previewquestions', 'mod_satisfactionsurvey'),
            // NOTE: "CANCEL" is not a real registered Moodle modal type
            // (the standard set is DEFAULT / SAVE_CANCEL / ALERT) - using
            // it here silently made ModalFactory.create() throw
            // synchronously, before the click handler's try/catch chain
            // ever got a chance to run, so clicking "Ver perguntas"
            // appeared to do absolutely nothing at all. DEFAULT is always
            // valid and, since we only need a close/dismiss affordance
            // (no save action), matches the modal's actual purpose here.
            ModalFactory.create({type: ModalFactory.types.DEFAULT, large: false}),
        ]).then(([title, modal]) => {
            modal.setTitle(title);
            modal.setBody(Ajax.call([{
                methodname: 'mod_satisfactionsurvey_get_survey_questions',
                args: {surveyid},
            }])[0].then(result => {
                if (!result.count) {
                    return Str.get_string('manage_noquestionsyet', 'mod_satisfactionsurvey');
                }
                return '<table class="table table-sm mb-0"><tbody>'
                    + result.questions.map(q =>
                        '<tr><td>' + q.name
                        + (q.required ? ' <span class="badge bg-danger">*</span>' : '')
                        + '</td><td class="text-muted small">' + q.qtype + '</td></tr>')
                        .join('')
                    + '</tbody></table>';
            }));
            modal.show();
            modal.getRoot().on(ModalEvents.hidden, () => modal.destroy());
        }).catch(Notification.exception);
    };

    // ── Quick edit modal ─────────────────────────────────────────────────────
    const openQuickEdit = (link, region, canmanage) => {
        const form = new ModalForm({
            formClass: 'mod_satisfactionsurvey\\form\\quick_edit_form',
            args: {surveyid: parseInt(link.dataset.surveyid, 10)},
            modalConfig: {large: true},
        });
        form.addEventListener(form.events.FORM_SUBMITTED, () =>
            refreshContent(region, canmanage, currentParams(), true).catch(Notification.exception));
        form.show();
    };

    // ── Duplicate modal ───────────────────────────────────────────────────────
    const openDuplicate = (link, region, canmanage) => {
        const form = new ModalForm({
            formClass: 'mod_satisfactionsurvey\\form\\duplicate_form',
            args: {surveyid: parseInt(link.dataset.surveyid, 10)},
            modalConfig: {large: true},
        });
        form.addEventListener(form.events.FORM_SUBMITTED, () =>
            refreshContent(region, canmanage, currentParams(), true).catch(Notification.exception));
        form.show();
    };

    // ── Get selected survey IDs ───────────────────────────────────────────────
    const getSelectedIds = (region) => {
        return Array.from(region.querySelectorAll('[data-role="survey-checkbox"]:checked'))
            .map(cb => parseInt(cb.value, 10));
    };


    // ── Reminder preview/edit modal ───────────────────────────────────────────
    /**
     * Open a lightweight, dependency-free overlay (no core/modal_factory)
     * showing the reminder subject + body, editable, before sending.
     * Works for both single survey (url set, ids null) and bulk (ids set).
     * Built with plain DOM rather than ModalFactory so it can never fail
     * silently due to a modal-type/event-name mismatch in a given Moodle
     * version - it is guaranteed to render as long as this script runs.
     *
     * @param {HTMLElement}    region    Dashboard root.
     * @param {Boolean}        canmanage
     * @param {String|null}    url       Per-row action URL (single survey).
     * @param {Number[]|null}  ids       Bulk survey ids.
     */
    const openReminderModal = (region, canmanage, url, ids) => {
        const baseActionUrl = bulkActionUrl();

        let previewUrl = null;
        if (url) {
            const u = new URL(url, window.location.origin);
            u.searchParams.set('action', 'previewreminder');
            u.searchParams.set('ajax', '1');
            previewUrl = u.toString();
        }

        // Bulk: fetch the REAL total pending-recipient count across all
        // selected surveys (never assume it equals the number of surveys
        // selected - those are two entirely different numbers).
        const bulkPreviewUrl = ids && ids.length
            ? baseActionUrl + '?' + new URLSearchParams({
                  action:    'previewbulkreminder',
                  surveyids: ids.join(','),
                  sesskey:   M.cfg.sesskey,
                  ajax:      '1',
              }).toString()
            : null;

        const fetchDefaults = previewUrl
            ? fetch(previewUrl, {credentials: 'same-origin'})
                .then(r => r.json())
                .catch(() => ({success: false, subject: '', body: '', pending: 0}))
            : (bulkPreviewUrl
                ? fetch(bulkPreviewUrl, {credentials: 'same-origin'})
                    .then(r => r.json())
                    .then(result => ({
                        success: result.success,
                        subject: result.subject || '',
                        body: result.body || '',
                        // Distinct students, not the sum of per-survey recipient
                        // counts - a student pending on 2 selected surveys
                        // should be reported once, matching the modal's copy
                        // ("N student(s) who have not yet responded").
                        pending: result.uniquestudents || result.pending || 0,
                        survey: result.surveycount > 1
                            ? M.util.get_string('selectedsurveyscount',
                                'mod_satisfactionsurvey', result.surveycount)
                            : (result.surveys && result.surveys[0]) || '',
                        course: '',
                    }))
                    .catch(() => ({success: false, subject: '', body: '', pending: 0}))
                : Promise.resolve({
                    success: true, subject: '', body: '', pending: 0, survey: '', course: '',
                }));

        fetchDefaults.then(defaults => {
            const closeLabel = escapeHtml(M.util.get_string('a11y_close', 'mod_satisfactionsurvey'));
            const modalTitle = escapeHtml(M.util.get_string('reminder_modal_title', 'mod_satisfactionsurvey'));
            const subjectLabel = escapeHtml(M.util.get_string('reminder_modal_subject', 'mod_satisfactionsurvey'));
            const bodyLabel = escapeHtml(M.util.get_string('reminder_modal_body', 'mod_satisfactionsurvey'));
            const hint = escapeHtml(M.util.get_string('reminder_modal_hint', 'mod_satisfactionsurvey'));
            const cancelLabel = escapeHtml(M.util.get_string('action_cancel', 'mod_satisfactionsurvey'));
            const sendLabel = escapeHtml(M.util.get_string('action_send', 'mod_satisfactionsurvey'));
            const pendingLabel = escapeHtml(M.util.get_string('reminder_modal_pending',
                'mod_satisfactionsurvey', defaults.pending));

            // Build overlay from scratch - no external modal API involved.
            const overlay = document.createElement('div');
            overlay.style.cssText = 'position:fixed;inset:0;z-index:100000;'
                + 'background:rgba(15,23,42,.6);display:flex;align-items:center;'
                + 'justify-content:center;padding:1rem';

            const box = document.createElement('div');
            box.style.cssText = 'background:#fff;border-radius:12px;max-width:560px;'
                + 'width:100%;max-height:90vh;overflow:auto;box-shadow:0 24px 64px rgba(0,0,0,.35)';

            const pendingInfo = defaults.pending
                ? '<div style="background:#dbeafe;border:1px solid #bfdbfe;border-radius:8px;'
                  + 'padding:.65rem .9rem;margin-bottom:1rem;font-size:.85rem;color:#1e3a8a">'
                  + '<i class="fa fa-users me-1" aria-hidden="true"></i> '
                  + pendingLabel
                  + (defaults.survey ? ' (<em>' + escapeHtml(defaults.survey) + '</em>)' : '')
                  + '</div>'
                : '';

            box.innerHTML =
                '<div style="background:#2563eb;padding:1.1rem 1.5rem;display:flex;'
                + 'align-items:center;gap:.65rem">'
                + '<i class="fa fa-paper-plane" style="color:#fff;font-size:1.1rem"></i>'
                + '<span style="color:#fff;font-weight:700;font-size:1rem;flex:1">'
                + modalTitle + '</span>'
                + '<button type="button" data-close-modal aria-label="' + closeLabel
                + '" style="background:none;'
                + 'border:none;color:#fff;font-size:1.3rem;cursor:pointer;line-height:1;opacity:.85">'
                + '&times;</button>'
                + '</div>'
                + '<div style="padding:1.25rem 1.5rem">'
                + pendingInfo
                + '<div style="margin-bottom:1rem">'
                + '<label style="display:block;font-size:.82rem;font-weight:600;color:#374151;'
                + 'margin-bottom:.35rem">' + subjectLabel + '</label>'
                + '<input type="text" data-field="subject" style="width:100%;padding:.55rem .75rem;'
                + 'border:1px solid #d1d5db;border-radius:6px;font-size:.875rem;box-sizing:border-box"'
                + ' value="' + escapeHtml(defaults.subject || '') + '">'
                + '</div>'
                + '<div style="margin-bottom:.5rem">'
                + '<label style="display:block;font-size:.82rem;font-weight:600;color:#374151;'
                + 'margin-bottom:.35rem">' + bodyLabel + '</label>'
                + '<textarea data-field="body" rows="6" style="width:100%;padding:.55rem .75rem;'
                + 'border:1px solid #d1d5db;border-radius:6px;font-size:.875rem;box-sizing:border-box;'
                + 'font-family:inherit;resize:vertical">' + escapeHtml(defaults.body || '') + '</textarea>'
                + '<div style="font-size:.75rem;color:#9ca3af;margin-top:.35rem">'
                + hint + '</div>'
                + '</div>'
                + '</div>'
                + '<div style="padding:0 1.5rem 1.25rem;display:flex;justify-content:flex-end;gap:.6rem">'
                + '<button type="button" data-close-modal style="padding:.6rem 1.1rem;'
                + 'border:1.5px solid #dee2e6;border-radius:6px;background:#fff;cursor:pointer;'
                + 'font-size:.875rem;font-family:inherit;color:#495057">' + cancelLabel + '</button>'
                + '<button type="button" data-send-reminder style="padding:.6rem 1.4rem;'
                + 'border:none;border-radius:6px;background:#2563eb;color:#fff;cursor:pointer;'
                + 'font-size:.875rem;font-weight:600;font-family:inherit">'
                + '<i class="fa fa-paper-plane me-1" aria-hidden="true"></i> ' + sendLabel + '</button>'
                + '</div>';

            overlay.appendChild(box);
            document.body.appendChild(overlay);

            const close = () => {
                overlay.remove();
            };
            overlay.addEventListener('click', e => {
                if (e.target === overlay) {
                close();
            }
});
            box.querySelectorAll('[data-close-modal]').forEach(btn =>
                btn.addEventListener('click', close));

            box.querySelector('[data-send-reminder]').addEventListener('click', () => {
                const subject = box.querySelector('[data-field="subject"]').value.trim();
                const body = box.querySelector('[data-field="body"]').value.trim();
                if (!subject || !body) {
                    return;
                }

                if (url && !ids) {
                    // Single survey.
                    const actionUrl = new URL(url, window.location.origin);
                    const reminderBody = new URLSearchParams(actionUrl.searchParams);
                    reminderBody.set('ajax', '1');
                    reminderBody.set('reminder_subject', subject);
                    reminderBody.set('reminder_body', body);
                    fetch(actionUrl.origin + actionUrl.pathname, {
                        method:      'POST',
                        credentials: 'same-origin',
                        headers:     {'Content-Type': 'application/x-www-form-urlencoded'},
                        body:        reminderBody.toString(),
                    })
                        .then(r => {
                            if (!r.ok) {
                            throw new Error('HTTP ' + r.status);
                        } return r.json();
})
                        .then(result => {
                            showToast(result.success ? 'success' : 'error', result.message);
                            if (result.success) {
                                return refreshContent(region, canmanage, currentParams(), true)
                                    .then(() => {
                                        const content = resolveDashboardNodes(region).content;
                                        const surveyid = parseInt(actionUrl.searchParams.get('surveyid'), 10);
                                        if (content && Number.isFinite(surveyid)) {
                                            flashRows(content, [surveyid]);
                                        }
                                    });
                            }
                            return null;
                        })
                        .catch(Notification.exception);
                } else if (ids && ids.length) {
                    // Bulk.
                    const reminderBody = new URLSearchParams({
                        action:           'bulkresendreminder',
                        surveyids:        ids.join(','),
                        sesskey:          M.cfg.sesskey,
                        ajax:             '1',
                        reminder_subject: subject,
                        reminder_body:    body,
                    });
                    fetch(baseActionUrl, {
                        method:      'POST',
                        credentials: 'same-origin',
                        headers:     {'Content-Type': 'application/x-www-form-urlencoded'},
                        body:        reminderBody.toString(),
                    })
                        .then(r => {
                            if (!r.ok) {
                            throw new Error('HTTP ' + r.status);
                        } return r.json();
})
                        .then(result => {
                            showToast(result.success ? 'success' : 'error', result.message);
                            if (result.success) {
                                return refreshContent(region, canmanage, currentParams(), true)
                                    .then(() => {
                                        const content = resolveDashboardNodes(region).content;
                                        if (content) {
                                            flashRows(content, ids);
                                        }
                                    });
                            }
                            return null;
                        })
                        .catch(Notification.exception);
                }

                close();
            });
        }).catch(Notification.exception);
    };

    // ── Management actions wiring ─────────────────────────────────────────────
    const initManagementActions = (region, canmanage) => {

        // Per-row actions.
        const perRowActions = {
            blocknow:            'manage_confirmblock',
            unblocknow:          'manage_confirmunblock',
            toggleavailability:  null,
            setvisibility:       null,
            // Single unified toggle for blocking, mirroring
            // toggleavailability: no confirmation needed, since it is a
            // reversible one-click action just like Ativar/Desativar.
            toggleblocking:      null,
            resendreminder:      '__modal__', // Handled via openReminderModal
            "delete":              'manage_confirmdelete',
        };
        Object.entries(perRowActions).forEach(([action, confirmkey]) => {
            region.querySelectorAll('[data-action="' + action + '"]').forEach(link => {
                link.addEventListener('click', e => {
                    e.preventDefault();
                    if (confirmkey === '__modal__') {
                        openReminderModal(region, canmanage, link.dataset.url, null);
                    } else {
                        runManagementAction(region, canmanage, link.dataset.url, confirmkey, link);
                    }
                });
            });
        });

        region.querySelectorAll('[data-action="quickedit"]').forEach(link =>
            link.addEventListener('click', e => {
                e.preventDefault(); openQuickEdit(link, region, canmanage);
            }));
        region.querySelectorAll('[data-action="duplicate"]').forEach(link =>
            link.addEventListener('click', e => {
                e.preventDefault(); openDuplicate(link, region, canmanage);
            }));

        // Checkbox selection.
        const toolbar = region.querySelector('[data-region="bulk-toolbar"]');
        const table = region.querySelector('[data-region="survey-datatable"]');
        if (!toolbar || !table) {
            return;
        }

        const countEl = toolbar.querySelector('[data-region="selected-count"]');
        const selectAll = table.querySelector('[data-role="select-all"]');

        const refreshSelection = () => {
            const ids = getSelectedIds(region);
            toolbar.classList.toggle('d-none', ids.length === 0);
            if (countEl) {
                countEl.textContent = String(ids.length);
            }
            // Keep all bulk surveyids fields in sync.
            toolbar.querySelectorAll('[data-field="surveyids"]').forEach(f => {
                f.value = ids.join(',');
            });
        };

        table.addEventListener('change', e => {
            if (e.target.matches('[data-role="survey-checkbox"]')) {
                refreshSelection();
            }
        });
        if (selectAll) {
            selectAll.addEventListener('change', () => {
                table.querySelectorAll('[data-role="survey-checkbox"]:not([disabled])')
                    .forEach(cb => {
                        const row = cb.closest('tr');
                        if (!row || row.style.display !== 'none') {
                            cb.checked = selectAll.checked;
                        }
                    });
                refreshSelection();
            });
        }
        refreshSelection();

        const datesButton = toolbar.querySelector('[data-action="bulk-dates"]');
        if (datesButton) {
            datesButton.addEventListener('click', () => {
                const ids = getSelectedIds(region);
                if (!ids.length) {
                    return;
                }
                Promise.all([
                    Str.get_string('bulk_dates_title', 'mod_satisfactionsurvey'),
                    Str.get_string('bulk_dates_apply', 'mod_satisfactionsurvey'),
                ]).then(([title, saveButtonText]) => {
                    const form = new ModalForm({
                        formClass: 'mod_satisfactionsurvey\\form\\bulk_dates_form',
                        args: {surveyids: ids.join(',')},
                        modalConfig: {title, large: true},
                        saveButtonText,
                        returnFocus: datesButton,
                    });
                    form.addEventListener(form.events.FORM_SUBMITTED, event => {
                        showToast('success', event.detail.message);
                        refreshContent(region, canmanage, currentParams(), true)
                            .then(() => {
                                const content = resolveDashboardNodes(region).content;
                                if (content) {
                                    flashRows(content, ids);
                                }
                            }).catch(Notification.exception);
                    });
                    return form.show();
                }).catch(Notification.exception);
            });
        }

        // Bulk date-shift form.
        const shiftForm = toolbar.querySelector('[data-form="bulk-shift"]');
        if (shiftForm) {
            shiftForm.addEventListener('submit', e => {
                e.preventDefault();
                const ids = getSelectedIds(region);
                if (!ids.length) {
                    return;
                }
                const deltadays = e.submitter?.value || 0;
                runBulkAction(region, canmanage, 'bulkshift', ids, {deltadays}, null, e.submitter);
            });
        }

        // Bulk button actions (activate, deactivate, block, unblock, reminder, delete, export).
        const bulkButtonConfirms = {
            bulkdelete:          'manage_confirmdelete',
            bulkblock:           'manage_confirmblock',
            bulkunblock:         'manage_confirmunblock',
            bulkresendreminder:  null, // Handled via modal
            bulkactivate:        null,
            bulkdeactivate:      null,
            bulkmandatory:       null,
            bulkoptional:        'manage_confirmoptional',
            bulkhide:            null,
            bulkshow:            null,
            bulkexport:          null,
        };

        toolbar.querySelectorAll('[data-bulk-action]').forEach(btn => {
            btn.addEventListener('click', e => {
                e.preventDefault();
                const ids = getSelectedIds(region);
                if (!ids.length) {
                    return;
                }
                const action = btn.dataset.bulkAction;

                // Bulk resend: open modal with editable subject/body.
                if (action === 'bulkresendreminder') {
                    openReminderModal(region, canmanage, null, ids);
                    return;
                }

                const extra = action === 'bulkexport' ? {format: btn.dataset.format || 'csv'} : {};
                const key = bulkButtonConfirms[action];
                runBulkAction(region, canmanage, action, ids, extra, key, btn);
            });
        });
    };

    // ── Live search ───────────────────────────────────────────────────────────
    const initLiveSearch = (region) => {
        const input = region.querySelector('[data-role="live-search"]');
        const table = region.querySelector('[data-region="survey-datatable"]');
        const cardsContainer = region.querySelector('[data-region="cards-container"]');
        const noMatch = region.querySelector('[data-region="no-match"]');
        const countBadge = region.querySelector('[data-region="visible-count"]');
        if (!input || !table) {
            return;
        }

        const apply = () => {
            const term = input.value.trim().toLowerCase();
            let visible = 0;
            table.querySelectorAll('tbody tr[data-row]').forEach(row => {
                const hay = [row.dataset.name, row.dataset.course, row.dataset.teacher]
                    .join(' ').toLowerCase();
                const match = term === '' || hay.includes(term);
                row.style.display = match ? '' : 'none';
                if (match) {
                    visible++;
                }
            });
            if (cardsContainer) {
                cardsContainer.querySelectorAll('[data-card]').forEach(card => {
                    const hay = [card.dataset.name, card.dataset.course, card.dataset.teacher]
                        .join(' ').toLowerCase();
                    card.classList.toggle('d-none', !(term === '' || hay.includes(term)));
                });
            }
            if (noMatch) {
                noMatch.classList.toggle('d-none', visible > 0);
            }
            if (countBadge) {
                countBadge.textContent = String(visible);
            }
        };
        input.addEventListener('input', apply);
    };

    // ── Sortable columns ─────────────────────────────────────────────────────
    const initSortableColumns = (region) => {
        const table = region.querySelector('[data-region="survey-datatable"]');
        if (!table) {
            return;
        }
        const tbody = table.querySelector('tbody');
        let currentSort = null,
ascending = true;
        table.querySelectorAll('th[data-sort]').forEach(th => {
            th.addEventListener('keydown', event => {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    th.click();
                }
            });
            th.addEventListener('click', () => {
                const key = th.dataset.sort;
                ascending = currentSort === key ? !ascending : true;
                currentSort = key;
                table.querySelectorAll('th[data-sort]').forEach(header => {
                    header.setAttribute('aria-sort', 'none');
                    const indicator = header.querySelector('[data-role="sort-indicator"]');
                    if (indicator) {
                        delete indicator.dataset.direction;
                    }
                });
                th.setAttribute('aria-sort', ascending ? 'ascending' : 'descending');
                const icon = th.querySelector('[data-role="sort-indicator"]');
                if (icon) {
                    icon.dataset.direction = ascending ? 'ascending' : 'descending';
                }
                const colIndex = Array.from(th.parentNode.children).indexOf(th);
                Array.from(tbody.querySelectorAll('tr[data-row]'))
                    .sort((a, b) => {
                        const ca = a.children[colIndex]?.textContent.trim() ?? '';
                        const cb = b.children[colIndex]?.textContent.trim() ?? '';
                        const na = parseFloat(ca.replace(/[^\d.-]/g, ''));
                        const nb = parseFloat(cb.replace(/[^\d.-]/g, ''));
                        const cmp = (!isNaN(na) && !isNaN(nb) && /\d/.test(ca))
                            ? na - nb
                            : ca.localeCompare(cb, undefined, {sensitivity: 'base'});
                        return ascending ? cmp : -cmp;
                    })
                    .forEach(r => tbody.appendChild(r));
            });
        });
    };

    // ── Card view ────────────────────────────────────────────────────────────
    const buildCardsView = (region) => {
        const tableRegion = region.querySelector('[data-region="survey-table"]');
        const container = region.querySelector('[data-region="cards-container"]');
        if (!tableRegion || !container) {
            return Promise.resolve();
        }
        let rows = [];
        try {
            rows = JSON.parse(tableRegion.dataset.rows || '[]');
        } catch (e) {
            return Promise.resolve();
        }
        return Promise.all([
            Str.get_string('ind_responses', 'mod_satisfactionsurvey'),
            Str.get_string('manage_previewasstudent', 'mod_satisfactionsurvey'),
        ]).then(([responseslabel, previewlabel]) => {
            rows.forEach(row => {
                const col = document.createElement('div');
                const visibility = tableRegion.querySelector('tr[data-row="' + Number(row.surveyid)
                    + '"] [data-region="survey-visibility"]')?.innerHTML || '';
                col.className = 'col';
                col.dataset.card = '1';
                col.dataset.name = row.name || '';
                col.dataset.course = row.coursename || '';
                col.dataset.teacher = row.teachername || '';
                col.innerHTML = `
                    <div class="card h-100 shadow-sm">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <h6 class="card-title mb-0">
                                    ${row.hasprimaryurl
                                        ? `<a href="${row.primaryurl}" class="text-decoration-none">${row.name}</a>`
                                        : `<span>${row.name}</span>`}
                                    ${row.blockscopeall
                                        ? '<span class="badge bg-danger ms-1"><i class="fa fa-globe me-1"></i>'
                                            + row.blockscopelabel + '</span>' : ''}
                                </h6>
                                <span class="badge bg-${row.statusclass}">${row.statuslabel}</span>
                            </div>
                            <div class="mb-2">${visibility}</div>
                            <p class="text-muted small mb-2">
                                <i class="fa fa-graduation-cap me-1"></i><a href="${escapeHtml(row.courseurl)}"
                                    class="ss-course-link">${escapeHtml(row.coursename)}</a>
                                ${row.teachername
                                    ? ' &middot; <i class="fa fa-chalkboard-user me-1"></i>' + row.teachername : ''}
                            </p>
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="small"><strong>${row.responses}</strong> / ${row.invited} ${responseslabel}</span>
                                <span class="badge bg-${row.participationclass}">${row.participation}%</span>
                            </div>
                        </div>
                        <div class="card-footer bg-transparent d-flex gap-1">
                            ${row.canviewactivity ? `<a href="${row.viewurl}"
                                class="btn btn-sm btn-outline-primary flex-fill"><i class="fa fa-eye"></i></a>` : ''}
                            ${row.canpreview ? `<a href="${row.previewurl}"
                                class="btn btn-sm btn-outline-primary flex-fill" title="${previewlabel}"
                                aria-label="${previewlabel}"><i class="fa fa-glasses" aria-hidden="true"></i></a>` : ''}
                            ${row.caneditquestions ? `<a href="${row.editurl}"
                                class="btn btn-sm btn-outline-secondary flex-fill"><i class="fa fa-pen-to-square"></i></a>` : ''}
                            ${row.canviewreports ? `<a href="${row.reportsurl}"
                                class="btn btn-sm btn-outline-info flex-fill"><i class="fa fa-chart-bar"></i></a>` : ''}
                        </div>
                    </div>`;
                container.appendChild(col);
                col.querySelectorAll('[data-action="setvisibility"]').forEach(button => {
                    button.addEventListener('click', event => {
                        event.preventDefault();
                        runManagementAction(region, tableRegion.dataset.canmanage === '1',
                            button.dataset.url, null, button);
                    });
                });
            });
        }).catch(Notification.exception);
    };

    // ── View toggle ──────────────────────────────────────────────────────────
    const initViewToggle = (region) => {
        const buttons = region.querySelectorAll('[data-view]');
        const tableView = region.querySelector('[data-region="table-view"]');
        const cardsView = region.querySelector('[data-region="cards-view"]');
        if (!buttons.length || !tableView || !cardsView) {
            return;
        }
        let cardsBuilt = false;
        buttons.forEach(button => {
            button.addEventListener('click', () => {
                buttons.forEach(b => b.classList.remove('active'));
                button.classList.add('active');
                const showCards = button.dataset.view === 'cards';
                tableView.classList.toggle('d-none', showCards);
                cardsView.classList.toggle('d-none', !showCards);
                if (showCards && !cardsBuilt) {
                    cardsBuilt = true;
                    buildCardsView(region).then(() => {
                        // Cards are built asynchronously (translated label).
                        // Reapply the current live-search term once they exist.
                        region.querySelector('[data-role="live-search"]')
                            ?.dispatchEvent(new Event('input', {bubbles: true}));
                    });
                }
            });
        });
    };

    // ── CSV export ───────────────────────────────────────────────────────────
    const initCsvExport = (region) => {
        const button = region.querySelector('[data-action="export-csv"]');
        const table = region.querySelector('[data-region="survey-datatable"]');
        if (!button || !table) {
            return;
        }
        button.addEventListener('click', () => {
            const headers = Array.from(table.querySelectorAll('thead th'))
                .map(th => th.textContent.trim()).filter(t => t !== '');
            const lines = [headers.join(',')];
            table.querySelectorAll('tbody tr[data-row]').forEach(row => {
                if (row.style.display === 'none') {
                    return;
                }
                const cells = Array.from(row.children)
                    .filter(c => !c.querySelector('input[type="checkbox"]'))
                    .map(c => '"' + c.textContent.trim().replace(/"/g, '""').replace(/\s+/g, ' ') + '"');
                lines.push(cells.join(','));
            });
            const blob = new Blob([lines.join('\n')], {type: 'text/csv;charset=utf-8;'});
            const url = window.URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url; link.download = 'satisfactionsurvey-dashboard.csv';
            document.body.appendChild(link); link.click();
            document.body.removeChild(link);
            window.URL.revokeObjectURL(url);
        });
    };

    // ── Overview print / PDF ────────────────────────────────────────────────
    const initOverviewPrint = (region) => {
        const button = region.querySelector('[data-action="print-dashboard"]');
        if (!button) {
            return;
        }
        button.addEventListener('click', () => {
            // Give Chart.js one layout pass before the browser captures the
            // canvases for printing or "Save as PDF".
            window.dispatchEvent(new Event('resize'));
            window.setTimeout(() => window.print(), 120);
        });
    };

    // The analytical sections live in the dashboard's permanent top tab bar,
    // while their panels are replaced through AJAX. Resolve the CURRENT
    // panels on every activation so the persistent buttons never retain
    // references to markup removed by a filter refresh.
    const initAnalyticsTabs = (region) => {
        const shell = region.closest('[data-region="dashboard"]');
        const tablist = shell?.querySelector('.nav[role="tablist"]');
        if (!tablist) {
            return;
        }
        const buttons = [...tablist.querySelectorAll('[data-analytics-tab]')];
        if (!buttons.length) {
            return;
        }

        const setActive = (target, remember = true) => {
            const content = shell.querySelector('[data-region="ss-content"]');
            const panels = [...content.querySelectorAll('[data-analytics-panel]')];
            const available = new Set(panels.map(panel => panel.dataset.analyticsPanel));
            const requested = panels.length === 0 || available.has(target) ? target : 'summary';
            const button = buttons.find(item => item.dataset.analyticsTab === requested)
                || buttons[0];
            const active = button.dataset.analyticsTab;
            buttons.forEach(item => {
                const selected = item === button;
                item.classList.toggle('active', selected);
                item.setAttribute('aria-selected', selected ? 'true' : 'false');
                item.tabIndex = selected ? 0 : -1;
            });
            panels.forEach(panel => {
                panel.hidden = panel.dataset.analyticsPanel !== active;
            });
            if (remember) {
                try {
                    window.sessionStorage.setItem('mod_satisfactionsurvey_analytics_tab', active);
                } catch (error) {
                    // Storage can be unavailable in restrictive browser modes.
                }
            }
            window.setTimeout(() => window.dispatchEvent(new Event('resize')), 20);
        };

        // When the overview is already present, hide analytical destinations
        // that have no matching panel/data. While another main tab is open,
        // retain all four buttons because they are also the navigation back
        // into the analytical overview; availability is resolved after the
        // AJAX response arrives.
        const currentPanels = [...region.querySelectorAll('[data-analytics-panel]')];
        if (currentPanels.length) {
            const available = new Set(currentPanels.map(panel => panel.dataset.analyticsPanel));
            buttons.forEach(button => {
                button.hidden = !available.has(button.dataset.analyticsTab);
            });
        } else {
            buttons.forEach(button => {
                button.hidden = false;
            });
        }

        buttons.forEach(button => {
            if (button.dataset.analyticsBound === '1') {
                return;
            }
            button.dataset.analyticsBound = '1';
            button.addEventListener('click', () => setActive(button.dataset.analyticsTab));
        });
        if (tablist.dataset.analyticsKeyboardBound !== '1') {
            tablist.dataset.analyticsKeyboardBound = '1';
            tablist.addEventListener('keydown', event => {
                if (!event.target.matches('[data-analytics-tab]')
                        || !['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) {
                            return;
                        }
                event.preventDefault();
                const visibleButtons = buttons.filter(button => !button.hidden);
                const current = Math.max(0, visibleButtons.indexOf(document.activeElement));
                const next = event.key === 'Home' ? 0
                    : (event.key === 'End' ? visibleButtons.length - 1
                        : (current + (event.key === 'ArrowRight' ? 1 : -1)
                            + visibleButtons.length) % visibleButtons.length);
                visibleButtons[next].focus();
                setActive(visibleButtons[next].dataset.analyticsTab);
            });
        }
        let preferred = 'summary';
        try {
            preferred = window.sessionStorage.getItem(
                'mod_satisfactionsurvey_analytics_tab') || preferred;
        } catch (error) {
            // Use the visible summary section.
        }
        if (currentPanels.length) {
            setActive(preferred, false);
        }
    };

    // ── Interactive comparison explorer ────────────────────────────────────
    const initComparisonExplorer = (region) => {
        const explorer = region.querySelector('[data-region="comparison-explorer"]');
        const source = explorer?.querySelector('[data-region="comparison-data"]');
        if (!explorer || !source) {
            return;
        }

        let data;
        try {
            data = JSON.parse(source.textContent || '{}');
        } catch (error) {
            Notification.exception(error);
            return;
        }

        const dimensions = Array.isArray(data.dimensions) ? data.dimensions : [];
        const metrics = Array.isArray(data.metrics) ? data.metrics : [];
        const dimensionSelect = explorer.querySelector('[data-filter="comparison-dimension"]');
        const metricSelect = explorer.querySelector('[data-filter="comparison-metric"]');
        const sortSelect = explorer.querySelector('[data-filter="comparison-sort"]');
        const limitSelect = explorer.querySelector('[data-filter="comparison-limit"]');
        const canvas = explorer.querySelector('#chart-comparison-explorer');
        const canvasWrap = explorer.querySelector('[data-region="comparison-canvas-wrap"]');
        const results = explorer.querySelector('[data-region="comparison-results"]');
        const summary = explorer.querySelector('.ss-comparison-summary');
        const empty = explorer.querySelector('[data-region="comparison-empty"]');
        const tbody = explorer.querySelector('[data-region="comparison-ranking"]');
        let chart = null;

        const viewButtons = [...explorer.querySelectorAll('[data-comparison-view]')];
        const viewPanels = [...explorer.querySelectorAll('[data-comparison-panel]')];
        const setComparisonView = (target, remember = true) => {
            const button = viewButtons.find(item => item.dataset.comparisonView === target)
                || viewButtons[0];
            if (!button) {
                return;
            }
            const active = button.dataset.comparisonView;
            viewButtons.forEach(item => {
                const selected = item === button;
                item.classList.toggle('active', selected);
                item.setAttribute('aria-selected', selected ? 'true' : 'false');
                item.tabIndex = selected ? 0 : -1;
            });
            viewPanels.forEach(panel => {
                panel.hidden = panel.dataset.comparisonPanel !== active;
            });
            if (remember) {
                try {
                    window.sessionStorage.setItem(
                        'mod_satisfactionsurvey_comparison_view', active);
                } catch (error) {
                    // Storage can be unavailable in restrictive browser modes.
                }
            }
            if (active === 'chart') {
                window.setTimeout(() => window.dispatchEvent(new Event('resize')), 20);
            }
        };
        viewButtons.forEach(button => button.addEventListener('click', () =>
            setComparisonView(button.dataset.comparisonView)));
        const viewTablist = explorer.querySelector('.ss-comparison-view-tabs');
        viewTablist?.addEventListener('keydown', event => {
            if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) {
                return;
            }
            event.preventDefault();
            const current = Math.max(0, viewButtons.indexOf(document.activeElement));
            const next = event.key === 'Home' ? 0 : (event.key === 'End' ? viewButtons.length - 1
                : (current + (event.key === 'ArrowRight' ? 1 : -1) + viewButtons.length)
                    % viewButtons.length);
            viewButtons[next].focus();
            setComparisonView(viewButtons[next].dataset.comparisonView);
        });
        let preferredView = 'chart';
        try {
            preferredView = window.sessionStorage.getItem(
                'mod_satisfactionsurvey_comparison_view') || preferredView;
        } catch (error) {
            // Use the chart view.
        }
        setComparisonView(preferredView, false);

        if (!dimensionSelect || !metricSelect || !sortSelect || !limitSelect
                || !canvas || !tbody) {
                    return;
                }

        const metricByKey = (key) => metrics.find(metric => metric.key === key);
        const valueFor = (item, metric) => item?.values?.[metric.key];
        const isNumeric = (value) => value !== null && value !== undefined
            && Number.isFinite(Number(value));
        const formatValue = (value, metric) => {
            if (!metric || !isNumeric(value)) {
                return 'N/A';
            }
            const decimals = Number(metric.decimals || 0);
            return new Intl.NumberFormat(undefined, {
                minimumFractionDigits: decimals,
                maximumFractionDigits: decimals,
            }).format(Number(value)) + (metric.suffix || '');
        };

        const setSummary = (name, item, metric, value) => {
            const valueNode = explorer.querySelector('[data-value="comparison-' + name + '"]');
            const labelNode = explorer.querySelector('[data-label="comparison-' + name + '"]');
            if (valueNode) {
                valueNode.textContent = formatValue(value, metric);
            }
            if (labelNode && item) {
                labelNode.textContent = item.label;
                labelNode.title = item.label;
            }
        };

        const render = () => {
            const dimension = dimensions.find(item => item.key === dimensionSelect.value)
                || dimensions[0];
            const metric = metricByKey(metricSelect.value) || metrics[0];
            if (!dimension || !metric) {
                return;
            }

            let items = (dimension.items || []).filter(item =>
                isNumeric(valueFor(item, metric)));
            const direction = sortSelect.value;
            items.sort((a, b) => {
                if (direction === 'name') {
                    return String(a.label).localeCompare(String(b.label), undefined,
                        {sensitivity: 'base'});
                }
                const difference = Number(valueFor(a, metric)) - Number(valueFor(b, metric));
                return direction === 'asc' ? difference : -difference;
            });

            const limit = Number(limitSelect.value || 0);
            const visible = limit > 0 ? items.slice(0, limit) : items;
            const hasData = visible.length > 0;
            results?.classList.toggle('d-none', !hasData);
            summary?.classList.toggle('d-none', !hasData);
            empty?.classList.toggle('d-none', hasData);

            if (chart) {
                chart.destroy();
                chart = null;
            }
            if (!hasData) {
                tbody.innerHTML = '';
                return;
            }

            const byValue = [...visible].sort((a, b) =>
                Number(valueFor(b, metric)) - Number(valueFor(a, metric)));
            const best = byValue[0];
            const lowest = byValue[byValue.length - 1];
            const bestValue = Number(valueFor(best, metric));
            const lowestValue = Number(valueFor(lowest, metric));
            setSummary('best', best, metric, bestValue);
            setSummary('lowest', lowest, metric, lowestValue);
            const differenceNode = explorer.querySelector('[data-value="comparison-difference"]');
            if (differenceNode) {
                differenceNode.textContent = formatValue(bestValue - lowestValue, metric);
            }

            const title = explorer.querySelector('[data-region="comparison-title"]');
            const caption = explorer.querySelector('[data-region="comparison-caption"]');
            if (title) {
                title.textContent = metric.label;
            }
            if (caption) {
                caption.textContent = dimension.label + ' · ' + visible.length;
            }

            const values = visible.map(item => Number(valueFor(item, metric)));
            const backgrounds = values.map(value => value === bestValue
                ? 'rgba(22,163,74,.78)'
                : (value === lowestValue ? 'rgba(220,38,38,.72)' : 'rgba(15,108,191,.72)'));
            const borders = values.map(value => value === bestValue
                ? '#15803d' : (value === lowestValue ? '#b91c1c' : '#0f6cbf'));
            if (canvasWrap) {
                canvasWrap.style.height = Math.max(280, Math.min(900,
                    visible.length * 40 + 80)) + 'px';
            }
            chart = Charts.create(canvas, 'horizontalBar',
                visible.map(item => item.label), [{
                    label: metric.label,
                    values: values,
                    backgroundColors: backgrounds,
                    borderColors: borders,
                }]);
            if (metric.key === 'participation' && chart?.options?.scales?.x) {
                chart.options.scales.x.max = 100;
                chart.update();
            }

            const satisfactionMetric = metricByKey('satisfaction');
            const participationMetric = metricByKey('participation');
            const responsesMetric = metricByKey('responses');
            const surveysMetric = metricByKey('surveys');
            tbody.innerHTML = visible.map((item, index) => '<tr>'
                + '<td class="text-center"><span class="ss-ranking-position">' + (index + 1) + '</span></td>'
                + '<td>' + (item.url
                    ? '<a class="ss-ranking-label ss-ranking-link" href="' + escapeHtml(item.url)
                        + '" title="' + escapeHtml(item.label) + '">' + escapeHtml(item.label)
                        + '<i class="fa fa-arrow-up-right-from-square" aria-hidden="true"></i></a>'
                    : '<span class="ss-ranking-label" title="' + escapeHtml(item.label) + '">'
                        + escapeHtml(item.label) + '</span>') + '</td>'
                + '<td class="text-end" data-metric-column="satisfaction">'
                + formatValue(item.values.satisfaction, satisfactionMetric) + '</td>'
                + '<td class="text-end" data-metric-column="participation">'
                + formatValue(item.values.participation, participationMetric) + '</td>'
                + '<td class="text-end" data-metric-column="responses">'
                + formatValue(item.values.responses, responsesMetric) + '</td>'
                + '<td class="text-end" data-metric-column="surveys">'
                + formatValue(item.values.surveys, surveysMetric) + '</td>'
                + '</tr>').join('');
            explorer.querySelectorAll('[data-metric-column]').forEach(cell => {
                cell.classList.toggle('ss-active-metric', cell.dataset.metricColumn === metric.key);
            });
        };

        [dimensionSelect, metricSelect, sortSelect, limitSelect].forEach(select =>
            select.addEventListener('change', render));
        render();
    };

    // ── Tab navigation ───────────────────────────────────────────────────────
    const activateTab = (region, target) => {
        let preferredAnalytics = 'summary';
        try {
            preferredAnalytics = window.sessionStorage.getItem(
                'mod_satisfactionsurvey_analytics_tab') || preferredAnalytics;
        } catch (error) {
            // Use Summary when browser storage is unavailable.
        }
        region.querySelectorAll('[data-tab]').forEach(n => {
            let isactive = n.dataset.tab === target;
            // Four top-level destinations share the overview AJAX panel.
            // Keep only the chosen analytical destination highlighted.
            if (isactive && target === 'painel' && n.dataset.analyticsTab) {
                isactive = n.dataset.analyticsTab === preferredAnalytics;
            }
            n.classList.toggle('active', isactive);
            n.setAttribute('aria-selected', isactive ? 'true' : 'false');
            if (n.dataset.analyticsTab) {
                n.tabIndex = isactive ? 0 : -1;
            }
        });
        const targetPanel = region.querySelector('[data-panel="' + target + '"]');
        if (targetPanel) {
            region.querySelectorAll('[data-panel]').forEach(p =>
                p.classList.toggle('active', p.dataset.panel === target));
        }
    };

    const initTabs = (region, canmanage) => {
        region.querySelectorAll('[data-tab]').forEach(item => {
            item.addEventListener('click', () => {
                const target = item.dataset.tab;
                const previous = region.querySelector('[data-tab].active')?.dataset.tab;
                activateTab(region, target);
                const params = currentParams();
                params.delete('tab');
                syncUrl(params, target, false);

                // Tabs are a view over live dashboard data. Re-fetch the
                // partial whenever the user changes tab so management actions
                // made elsewhere are immediately reflected on return, while
                // keeping the Moodle page shell and scroll position intact.
                if (previous !== target) {
                    const contentRegion = region.querySelector('[data-region="ss-content"]');
                    if (contentRegion) {
                        contentRegion.setAttribute('aria-busy', 'true');
                    }
                    refreshContent(region, canmanage, params, true)
                        .catch(Notification.exception)
                        .finally(() => {
                            if (contentRegion) {
                                contentRegion.removeAttribute('aria-busy');
                            }
                        });
                }
            });
        });
    };

    // ── Questions preview wiring ─────────────────────────────────────────────
    const initQuestionsPreview = (region) => {
        region.querySelectorAll('[data-action="previewquestions"]').forEach(link =>
            link.addEventListener('click', e => {
                e.preventDefault(); previewQuestions(link);
            }));
    };

    // ── Wire content region ──────────────────────────────────────────────────
    const wireContent = (contentRegion, chartDefs, canmanage) => {
        (chartDefs || []).forEach(def => {
            const canvas = contentRegion.querySelector('#' + def.canvasid);
            if (canvas) {
                Charts.create(canvas, def.charttype, JSON.parse(def.labels), JSON.parse(def.datasets));
            }
        });
        animateKpis(contentRegion);
        initLiveSearch(contentRegion);
        initSortableColumns(contentRegion);
        initViewToggle(contentRegion);
        initCsvExport(contentRegion);
        initOverviewPrint(contentRegion);
        initComparisonExplorer(contentRegion);
        initAnalyticsTabs(contentRegion);
        initQuestionsPreview(contentRegion);
        initPreservedReturnLinks(contentRegion);
        // Selection/export is available to read-only profiles that have the
        // dedicated export capability. Mutation controls are absent from the
        // rendered HTML unless canmanage is true, so this shared wiring stays
        // safe while allowing Quality users to export selected surveys.
        initManagementActions(contentRegion, canmanage);

        const shell = contentRegion.closest('[data-region="dashboard"]');
        if (shell) {
            contentRegion.querySelectorAll('[data-tab-jump]').forEach(btn =>
                btn.addEventListener('click', () => {
                    const target = shell.querySelector('[data-tab="' + btn.dataset.tabJump + '"]');
                    if (target) {
                        target.click();
                    }
                }));
        }

        // Re-wire the filter bar EVERY time this content region is
        // (re)rendered - the filter form lives inside the active Painel or
        // Inquéritos tab, which is fully replaced on every AJAX refresh.
        // Binding its submit/change listeners only once at page load (the
        // previous approach) left every freshly-rendered form completely
        // unwired after the FIRST successful filter submission: the next
        // interaction then fell back to the browser's native GET submit -
        // a full page navigation instead of the AJAX partial refresh, with
        // no way to tell from the outside that anything had gone wrong
        // beyond "the filters don't seem to do anything".
        //
        // Use the permanent outer shell for the filter form. The shared
        // refresh helper also accepts the inner node because action handlers
        // are rebound there after each replacement.
        if (shell) {
            initFilterBarAjax(shell, canmanage);
        }
    };

    // ── Filter bar AJAX ──────────────────────────────────────────────────────
    const initFilterBarAjax = (region, canmanage) => {
        const form = region.querySelector('[data-form="filterbar"]');
        if (!form) {
            return;
        }
        form.addEventListener('submit', e => {
            e.preventDefault();
            const params = new URLSearchParams(new FormData(form));
            form.setAttribute('data-loading', '1');
            refreshContent(region, canmanage, params)
                .catch(err => {
                    Log.error('mod_satisfactionsurvey dashboard refresh failed:', err);
                    showToast('error', String(err));
                })
                .finally(() => form.removeAttribute('data-loading'));
        });

        // Cascading filters (Período → Categoria): changing either one
        // auto-submits the whole form immediately, rather than waiting for
        // "Aplicar filtros" - the server re-renders BOTH dropdowns scoped to
        // the new selection every time (see filter_form::get_options()), so
        // this single re-submit is what actually drives the cascade. When
        // período changes, the previously selected categoria almost always
        // no longer applies (it belonged to a different subtree), so it is
        // reset to "Todos" client-side before submitting to avoid a stale
        // categoryid silently surviving into an unrelated período.
        const periodselect = form.querySelector('[name="periodid"]');
        const categoryselect = form.querySelector('[name="categoryid"]');
        const courseselect = form.querySelector('[name="courseid"]');
        const surveyselect = form.querySelector('[name="surveyid"]');
        const teacherselect = form.querySelector('[name="teacherid"]');

        form.querySelectorAll('[data-cascade-trigger]').forEach(select => {
            select.addEventListener('change', () => {
                if (select === periodselect && categoryselect) {
                    categoryselect.value = '0';
                }
                if ((select === periodselect || select === categoryselect) && courseselect) {
                    courseselect.value = '0';
                }
                if ((select === periodselect || select === categoryselect
                        || select === courseselect) && teacherselect) {
                    teacherselect.value = '0';
                }
                if ((select === periodselect || select === categoryselect
                        || select === courseselect || select === teacherselect) && surveyselect) {
                    surveyselect.value = '0';
                }
                form.requestSubmit();
            });
        });

        // "Limpar" - was a plain anchor navigating to
        // dashboard.php?resetfilters=1 (a full page reload with no AJAX
        // involved at all), which is exactly what made clicking it feel
        // like it "took me to the dashboard page" instead of just clearing
        // the filters in place. Reset every field to its neutral default
        // client-side (every select's first option is always "Todos"/
        // "all", per filter_form::get_options()) and resubmit through the
        // SAME already-wired AJAX handler above - this both refreshes the
        // table instantly and overwrites the stored filter preference with
        // the all-defaults set, achieving the same end result as the
        // server-side resetfilters branch without a hard navigation.
        const resetlink = region.querySelector('[data-action="reset-filters"]');
        if (resetlink) {
            resetlink.addEventListener('click', e => {
                e.preventDefault();
                form.querySelectorAll('select').forEach(select => {
                    select.selectedIndex = 0;
                });
                form.querySelectorAll('input[type="date"]').forEach(input => {
                    input.value = '';
                });
                form.requestSubmit();
            });
        }
    };

    // ── Init ─────────────────────────────────────────────────────────────────
    return {
        init: (config) => {
            const region = document.querySelector('[data-region="dashboard"]');
            const contentRegion = region?.querySelector('[data-region="ss-content"]');
            if (!region || !contentRegion) {
                return;
            }
            const canmanage = Boolean(config?.canmanage);

            initTabs(region, canmanage);
            initPreservedReturnLinks(region);
            // Filter bar is wired inside wireContent() now (see its
            // docblock) - called once here for the initial page load, and
            // again after every AJAX refresh, so it never goes stale.
            let charts = [];
            const chartData = document.querySelector('script[data-region="initial-chart-data"]');
            if (chartData) {
                try {
                    charts = JSON.parse(chartData.textContent || '[]');
                } catch (e) {
                    Log.error('mod_satisfactionsurvey: invalid chart data', e);
                }
            }
            wireContent(contentRegion, charts, canmanage);

            // Manual refresh button: a plain AJAX re-fetch, with no
            // background polling and no ticking clock - removed on
            // request, since silently re-fetching the whole dashboard
            // every 45s cost real resources (server load + the admin's
            // own battery/bandwidth) for a feature that was more novelty
            // than genuinely needed on an admin panel like this one.
            const refreshBtn = region.querySelector('[data-action="manual-refresh"]');
            if (refreshBtn) {
                refreshBtn.addEventListener('click', () => {
                    refreshContent(region, canmanage, currentParams(), true)
                        .catch(Notification.exception);
                });
            }

            const initialTab = new URLSearchParams(window.location.search).get('tab');
            if (initialTab && initialTab !== 'painel') {
                activateTab(region, initialTab);
            }
            syncUrl(currentParams(), initialTab || 'painel', true);

            window.addEventListener('popstate', () => {
                const params = currentParams();
                const tab = params.get('tab') || 'painel';
                params.delete('tab');
                activateTab(region, tab);
                refreshContent(region, canmanage, params, true).catch(Notification.exception);
            });
        },
    };
});
