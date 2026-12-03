// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Accessible tab navigation for the notification settings workspace.
 *
 * @module     mod_satisfactionsurvey/notification_settings
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define([], function() {
    'use strict';

    const initPreviews = (root) => {
        root.querySelectorAll('[data-message-preview]').forEach(preview => {
            if (preview.dataset.previewReady) {
                return;
            }
            preview.dataset.previewReady = '1';
            const form = root.closest('form');
            const update = () => {
                const variables = {};
                preview.querySelectorAll('[data-preview-variable]').forEach(input => {
                    variables[input.dataset.previewVariable] = input.value;
                });
                preview.querySelectorAll('[data-preview-field]').forEach(node => {
                    const field = form?.elements.namedItem(node.dataset.previewField);
                    let text = field?.value.trim() || node.dataset.previewDefault || '';
                    Object.entries(variables).forEach(([key, value]) => {
                        // Replacement strings must remain literal, including $& and $`.
                        text = text.split('{$a->' + key + '}').join(value);
                    });
                    const limit = Number(node.dataset.previewLimit || 0);
                    if (limit && Array.from(text).length > limit) {
                        text = Array.from(text).slice(0, limit).join('') + '…';
                    }
                    node.textContent = text;
                });
            };
            let timer;
            preview.closest('[data-msg-panel]')?.addEventListener('input', () => {
                window.clearTimeout(timer);
                timer = window.setTimeout(update, 150);
            });
            update();
        });
    };

    const activate = (root, tabkey, moveFocus) => {
        const tabs = Array.from(root.querySelectorAll('[data-msg-tab]'));
        const panels = root.querySelectorAll('[data-msg-panel]');
        const selected = tabs.find(tab => tab.dataset.msgTab === tabkey) || tabs[0];
        if (!selected) {
            return;
        }

        tabs.forEach(tab => {
            const active = tab === selected;
            tab.classList.toggle('active', active);
            tab.setAttribute('aria-selected', active ? 'true' : 'false');
            tab.setAttribute('tabindex', active ? '0' : '-1');
        });
        panels.forEach(panel => {
            const active = panel.dataset.msgPanel === selected.dataset.msgTab;
            panel.hidden = !active;
            panel.classList.toggle('active', active);
        });

        const hidden = root.closest('form')?.querySelector('input[name="activetab"]');
        if (hidden) {
            hidden.value = selected.dataset.msgTab;
        }

        const url = new URL(window.location.href);
        url.searchParams.set('activetab', selected.dataset.msgTab);
        window.history.replaceState(window.history.state, '', url);

        if (moveFocus) {
            selected.focus();
        }
    };

    return {
        init: (initialtab) => {
            const root = document.querySelector('.ss-msgsettings-workspace');
            if (!root) {
                return;
            }

            const tabs = Array.from(root.querySelectorAll('[data-msg-tab]'));
            tabs.forEach((tab, index) => {
                tab.addEventListener('click', () => activate(root, tab.dataset.msgTab, false));
                tab.addEventListener('keydown', event => {
                    let next = null;
                    if (event.key === 'ArrowRight' || event.key === 'ArrowDown') {
                        next = tabs[(index + 1) % tabs.length];
                    } else if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') {
                        next = tabs[(index - 1 + tabs.length) % tabs.length];
                    } else if (event.key === 'Home') {
                        next = tabs[0];
                    } else if (event.key === 'End') {
                        next = tabs[tabs.length - 1];
                    }
                    if (next) {
                        event.preventDefault();
                        activate(root, next.dataset.msgTab, true);
                    }
                });
            });

            activate(root, initialtab, false);
            initPreviews(root);
        },
    };
});
