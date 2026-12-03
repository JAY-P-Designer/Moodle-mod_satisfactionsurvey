// This file is part of Moodle - https://moodle.org/
// Licensed under the GNU GPL v3 or later: https://www.gnu.org/copyleft/gpl.html
/** Account search while typing, retaining native GET forms without JavaScript. */
define([], function() {
    'use strict';

    const bind = root => {
        if (root.dataset.searchReady || typeof window.fetch !== 'function') {
            return;
        }
        const form = root.querySelector('form');
        const input = form.querySelector('input[name="q"]');
        const list = root.querySelector('[data-region="ss-search-results"]');
        const status = root.querySelector('[data-region="ss-search-status"]');
        let timer;
        let controller;
        let revision = 0;
        let composing = false;
        root.dataset.searchReady = '1';

        const invalidate = () => {
            clearTimeout(timer);
            revision++;
            if (controller) {
                controller.abort();
            }
            root.setAttribute('aria-busy', 'false');
            list.replaceChildren();
            status.textContent = '';
        };

        const search = async version => {
            const query = input.value.trim();
            if (!query || (Array.from(query).length < 2 && !/^\d+$/.test(query))) {
                return;
            }
            controller = typeof AbortController === 'function' ? new AbortController() : null;
            root.setAttribute('aria-busy', 'true');
            status.textContent = root.dataset.searching;
            try {
                const url = new URL(root.dataset.searchUrl, window.location.href);
                url.searchParams.set('q', query);
                url.searchParams.set('purpose', root.dataset.purpose);
                url.searchParams.set('sesskey', window.M?.cfg?.sesskey || '');
                const response = await window.fetch(url.toString(), {
                    credentials: 'same-origin',
                    cache: 'no-store',
                    signal: controller?.signal,
                });
                if (!response.ok) {
                    throw new Error('Account search failed');
                }
                const data = await response.json();
                if (!Array.isArray(data.users) || typeof data.status !== 'string') {
                    throw new Error('Invalid account search response');
                }
                if (version !== revision) {
                    return;
                }
                const results = document.createDocumentFragment();
                for (const user of data.users) {
                    const destination = new URL(user.url, window.location.href);
                    if (destination.origin !== window.location.origin) {
                        continue;
                    }
                    const item = document.createElement('li');
                    const link = document.createElement('a');
                    link.href = destination.href;
                    link.textContent = user.name;
                    if (user.idnumber) {
                        const number = document.createElement('small');
                        number.textContent = ' (' + user.idnumber + ')';
                        link.append(number);
                    }
                    item.append(link);
                    results.append(item);
                }
                list.replaceChildren(results);
                status.textContent = data.status;
            } catch (error) {
                if (version === revision && error.name !== 'AbortError') {
                    status.textContent = root.dataset.searcherror;
                }
            } finally {
                if (version === revision) {
                    root.setAttribute('aria-busy', 'false');
                }
            }
        };

        const schedule = () => {
            invalidate();
            if (!composing) {
                const version = revision;
                timer = setTimeout(() => search(version), 350);
            }
        };
        input.addEventListener('input', schedule);
        input.addEventListener('compositionstart', () => {
            composing = true;
            invalidate();
        });
        input.addEventListener('compositionend', () => {
            composing = false;
            schedule();
        });
        form.addEventListener('submit', event => {
            event.preventDefault();
            invalidate();
            search(revision);
        });
    };

    return {init: () => document.querySelectorAll('[data-region="ss-user-search"]').forEach(bind)};
});
