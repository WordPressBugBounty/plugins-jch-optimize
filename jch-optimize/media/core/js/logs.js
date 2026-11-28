/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 *  @package   jchoptimize/core
 *  @author    Samuel Marshall <samuel@jch-optimize.net>
 *  @copyright Copyright (c) 2026 Samuel Marshall / JCH Optimize
 *  @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

/*
 * The admin Logs page: one tab per log channel. The platform prints
 * <div id="jch-logs"></div> and sets
 * window.jchLogsConfig = {url, token: {name, value}, optionsUrl}; url is the
 * platform's AJAX address for core's Admin\Ajax\Logs, token is added to every
 * request, and optionsUrl (optional) is where the Log level setting is
 * changed. The operation goes in 'op', because WordPress's admin-ajax.php
 * reads 'action' to choose its handler.
 */
(function () {
    'use strict';

    const PAGE_SIZE = 100;
    const DOWNLOAD_PAGE_SIZE = 500;

    const THRESHOLDS = {
        off: 'Nothing is being logged',
        error: 'Errors are being logged',
        warning: 'Warnings and errors are being logged',
        info: 'Information, warnings and errors are being logged',
        debug: 'Everything, including debug messages, is being logged',
    };

    const FILTERS = [
        {value: 'debug', label: 'All levels'},
        {value: 'info', label: 'Info and above'},
        {value: 'warning', label: 'Warnings and above'},
        {value: 'error', label: 'Errors only'},
    ];

    /* PSR-3 levels, grouped into the four styles a badge can have. */
    const LEVEL_STYLES = {
        emergency: 'error',
        alert: 'error',
        critical: 'error',
        error: 'error',
        warning: 'warning',
        notice: 'info',
        info: 'info',
        debug: 'debug',
    };

    /* ---------- helpers ---------- */

    function el(tag, attributes, children) {
        const node = document.createElement(tag);

        for (const [name, value] of Object.entries(attributes || {})) {
            if (value === null || value === undefined || value === false) {
                continue;
            }

            if (name === 'text') {
                node.textContent = value;
            } else if (name === 'on') {
                for (const [event, handler] of Object.entries(value)) {
                    node.addEventListener(event, handler);
                }
            } else {
                node.setAttribute(name, value === true ? '' : value);
            }
        }

        for (const child of [].concat(children || [])) {
            if (child !== null && child !== undefined && child !== false) {
                node.append(child instanceof Node ? child : document.createTextNode(String(child)));
            }
        }

        return node;
    }

    function formatBytes(bytes) {
        if (bytes < 1024) {
            return bytes + ' B';
        }

        return bytes < 1048576 ? (bytes / 1024).toFixed(1) + ' KB' : (bytes / 1048576).toFixed(1) + ' MB';
    }

    function formatTime(iso) {
        const date = iso ? new Date(iso) : null;

        return date && !isNaN(date) ? date.toLocaleString() : '';
    }

    function debounce(fn, wait) {
        let timer;

        return function (...args) {
            clearTimeout(timer);
            timer = setTimeout(() => fn.apply(this, args), wait);
        };
    }

    function entryAsText(entry) {
        const level = (entry.level || '-').toUpperCase();
        const context = entry.context ? ' ' + JSON.stringify(entry.context) : '';

        return (entry.time || '-') + ' [' + level + '] ' + entry.message + context;
    }

    /*
     * Takes the stack trace out of an entry so it can be collapsed: from the logged exception, or,
     * in lines written before the logger kept it there, from the message after "Stack trace:".
     */
    function splitTrace(entry) {
        const exception = entry.context && entry.context.exception;

        if (exception && typeof exception === 'object' && exception.trace) {
            const {trace, ...rest} = exception;

            return {message: entry.message, trace, context: Object.assign({}, entry.context, {exception: rest})};
        }

        const at = entry.message.indexOf('\nStack trace:');

        if (at === -1) {
            return {message: entry.message, trace: '', context: entry.context};
        }

        return {
            message: entry.message.slice(0, at),
            trace: entry.message.slice(at + 1).replace(/^Stack trace:\n?/, ''),
            context: entry.context,
        };
    }

    /* ---------- request ---------- */

    function createApi(config) {
        return {
            async call(op, params, post) {
                const url = new URL(config.url, window.location.href);
                const data = new URLSearchParams(Object.assign({op}, params || {}));

                if (config.token && config.token.name) {
                    data.set(config.token.name, config.token.value);
                }

                let response;

                if (post) {
                    response = await fetch(url, {method: 'POST', body: data, credentials: 'same-origin'});
                } else {
                    data.forEach((value, name) => url.searchParams.set(name, value));
                    response = await fetch(url, {credentials: 'same-origin'});
                }

                let json;

                try {
                    json = await response.json();
                } catch (e) {
                    throw new Error('The server did not return the data (HTTP ' + response.status + ').');
                }

                if (!json.success) {
                    throw new Error(json.message || 'The request failed.');
                }

                return json.data;
            },
        };
    }

    /* ---------- page ---------- */

    function mount(root, api, config) {
        const state = {
            channels: [],
            channel: null,
            level: 'debug',
            search: '',
            entries: [],
            total: 0,
            loading: false,
            confirmingClear: false,
            request: 0,
        };

        const header = el('div', {class: 'jch-logs-header'});
        const tabs = el('div', {class: 'jch-logs-tabs', role: 'tablist', 'aria-label': 'Logs'});
        const panel = el('div', {class: 'jch-logs-panel', role: 'tabpanel'});
        const description = el('p', {class: 'jch-logs-muted'});
        const status = el('p', {class: 'jch-logs-muted', 'aria-live': 'polite'});
        const list = el('ol', {class: 'jch-logs-list'});
        const more = el('button', {
            type: 'button',
            class: 'btn btn-secondary jch-logs-more',
            hidden: true,
            text: 'Show older entries',
            on: {click: () => loadEntries(true)},
        });

        const levelSelect = el('select', {
            class: 'form-select',
            'aria-label': 'Level',
            on: {change: () => {
                state.level = levelSelect.value;
                loadEntries(false);
            }},
        }, FILTERS.map((filter) => el('option', {value: filter.value, text: filter.label})));

        const searchInput = el('input', {
            type: 'search',
            class: 'form-control',
            placeholder: 'Search messages and details',
            'aria-label': 'Search',
            on: {input: debounce(() => {
                state.search = searchInput.value;
                loadEntries(false);
            }, 300)},
        });

        const refreshButton = el('button', {
            type: 'button',
            class: 'btn btn-secondary',
            text: 'Refresh',
            on: {click: () => refresh()},
        });

        const downloadButton = el('button', {
            type: 'button',
            class: 'btn btn-secondary',
            text: 'Download',
            on: {click: () => download()},
        });

        const clearButton = el('button', {
            type: 'button',
            class: 'btn btn-danger',
            text: 'Clear log',
            on: {click: () => clear()},
        });

        const toolbar = el('div', {class: 'jch-logs-toolbar'}, [
            levelSelect,
            searchInput,
            refreshButton,
            downloadButton,
            clearButton,
        ]);

        panel.append(description, toolbar, status, list, more);
        root.append(header, tabs, panel);

        function currentChannel() {
            return state.channels.find((channel) => channel.id === state.channel) || null;
        }

        function renderHeader(level) {
            const children = [THRESHOLDS[level] || THRESHOLDS.warning, '.'];

            if (config.optionsUrl) {
                children.push(' ', el('a', {href: config.optionsUrl, text: 'Change the log level'}));
            }

            header.replaceChildren(el('p', {}, children));
        }

        function renderTabs() {
            tabs.replaceChildren(...state.channels.map((channel) => {
                const selected = channel.id === state.channel;

                return el('button', {
                    type: 'button',
                    role: 'tab',
                    class: 'jch-logs-tab' + (selected ? ' jch-logs-tab--active' : ''),
                    'aria-selected': selected ? 'true' : 'false',
                    on: {click: () => selectChannel(channel.id)},
                }, [
                    channel.label,
                    el('span', {class: 'jch-logs-tab__size', text: channel.size ? formatBytes(channel.size) : 'empty'}),
                ]);
            }));
        }

        function renderEntry(entry) {
            const style = LEVEL_STYLES[entry.level] || 'plain';
            const meta = el('div', {class: 'jch-logs-entry__meta'}, [
                el('span', {
                    class: 'jch-logs-level jch-logs-level--' + style,
                    text: entry.level ? entry.level.toUpperCase() : 'TEXT',
                }),
                entry.time ? el('time', {datetime: entry.time, title: entry.time, text: formatTime(entry.time)}) : null,
            ]);

            const {message, trace, context} = splitTrace(entry);
            const children = [meta, el('div', {class: 'jch-logs-entry__message', text: message})];

            if (trace) {
                children.push(el('details', {class: 'jch-logs-entry__context my-2'}, [
                    el('summary', {text: 'Stack trace'}),
                    el('pre', {text: trace}),
                ]));
            }

            if (context && Object.keys(context).length) {
                children.push(el('details', {class: 'jch-logs-entry__context my-2'}, [
                    el('summary', {text: 'Details'}),
                    el('pre', {text: JSON.stringify(context, null, 2)}),
                ]));
            }

            return el('li', {class: 'jch-logs-entry jch-logs-entry--' + style}, children);
        }

        function renderEntries() {
            const channel = currentChannel();

            description.textContent = channel ? channel.description : '';
            list.replaceChildren(...state.entries.map(renderEntry));
            more.hidden = state.entries.length >= state.total;
            downloadButton.disabled = state.total === 0;
            clearButton.disabled = !channel || !channel.size;

            if (state.total === 0) {
                status.textContent = state.search || state.level !== 'debug'
                    ? 'No entries match.'
                    : 'Nothing has been logged here yet.';
            } else {
                status.textContent = 'Showing ' + state.entries.length.toLocaleString() + ' of '
                    + state.total.toLocaleString() + (state.total === 1 ? ' entry' : ' entries') + ', newest first.';
            }
        }

        function showError(error) {
            status.textContent = '';
            list.replaceChildren(el('li', {class: 'jch-logs-error', role: 'alert', text: error.message}));
            more.hidden = true;
        }

        function setLoading(loading) {
            state.loading = loading;
            panel.classList.toggle('jch-logs-loading', loading);
            refreshButton.disabled = loading;
        }

        function resetClear() {
            state.confirmingClear = false;
            clearButton.textContent = 'Clear log';
        }

        async function loadChannels() {
            const data = await api.call('channels');

            state.channels = data.channels;
            renderHeader(data.level);

            if (!currentChannel()) {
                const fromHash = window.location.hash.slice(1);

                state.channel = state.channels.some((channel) => channel.id === fromHash)
                    ? fromHash
                    : (state.channels[0] || {}).id;
            }

            renderTabs();
        }

        async function loadEntries(append) {
            if (!state.channel) {
                return;
            }

            // A later request (another tab, filter or search) supersedes this one.
            const request = ++state.request;

            setLoading(true);

            try {
                const data = await api.call('entries', {
                    channel: state.channel,
                    level: state.level,
                    search: state.search,
                    offset: append ? state.entries.length : 0,
                    limit: PAGE_SIZE,
                });

                if (request !== state.request) {
                    return;
                }

                state.entries = append ? state.entries.concat(data.entries) : data.entries;
                state.total = data.total;
                renderEntries();
            } catch (error) {
                if (request === state.request) {
                    showError(error);
                }
            } finally {
                if (request === state.request) {
                    setLoading(false);
                }
            }
        }

        async function refresh() {
            resetClear();
            setLoading(true);

            try {
                await loadChannels();
            } catch (error) {
                showError(error);
                setLoading(false);

                return;
            }

            await loadEntries(false);
        }

        function selectChannel(id) {
            if (id === state.channel) {
                return;
            }

            state.channel = id;
            history.replaceState(null, '', '#' + id);
            resetClear();
            renderTabs();
            loadEntries(false);
        }

        async function download() {
            downloadButton.disabled = true;

            try {
                const lines = [];
                let total = Infinity;

                while (lines.length < total) {
                    const data = await api.call('entries', {
                        channel: state.channel,
                        level: state.level,
                        search: state.search,
                        offset: lines.length,
                        limit: DOWNLOAD_PAGE_SIZE,
                    });

                    total = data.total;
                    data.entries.forEach((entry) => lines.push(entryAsText(entry)));

                    if (!data.entries.length) {
                        break;
                    }
                }

                // Oldest first, as a log file reads.
                const blob = new Blob([lines.reverse().join('\n') + '\n'], {type: 'text/plain'});
                const link = el('a', {
                    href: URL.createObjectURL(blob),
                    download: 'jch-optimize-' + state.channel + '-' + new Date().toISOString().slice(0, 10) + '.log',
                });

                document.body.append(link);
                link.click();
                link.remove();
                setTimeout(() => URL.revokeObjectURL(link.href), 1000);
            } catch (error) {
                showError(error);
            } finally {
                downloadButton.disabled = state.total === 0;
            }
        }

        async function clear() {
            // Two clicks instead of a confirm() dialog.
            if (!state.confirmingClear) {
                state.confirmingClear = true;
                clearButton.textContent = 'Click again to clear';

                return;
            }

            resetClear();
            setLoading(true);

            try {
                await api.call('clear', {channel: state.channel}, true);
            } catch (error) {
                showError(error);
                setLoading(false);

                return;
            }

            await refresh();
        }

        refresh();
    }

    function init() {
        const root = document.getElementById('jch-logs');
        const config = window.jchLogsConfig;

        if (!root || !config) {
            return;
        }

        root.classList.add('jch-logs');
        mount(root, createApi(config), config);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        setTimeout(init);
    }
})();
