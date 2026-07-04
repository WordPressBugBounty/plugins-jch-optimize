/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 *  @package   jchoptimize/core
 *  @author    Samuel Marshall <samuel@jch-optimize.net>
 *  @copyright Copyright (c) 2024 Samuel Marshall / JCH Optimize
 *  @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

(function () {
    console.info('🔍 JCH Optimize: Dynamic selector detection, please wait...');

    const getParam = (name) => {
        const params = new URLSearchParams(window.location.search);
        return params.get(name);
    };

    const getNumber = (name, fallback) => {
        const val = getParam(name);
        if (val === null) return fallback;
        const num = parseInt(val, 10);
        return isNaN(num) ? fallback : num;
    };

    const getBoolean = (name, fallback) => {
        const val = getParam(name);
        if (val === null) return fallback;

        // allow flexible truthy values
        return ['1', 'true', 'yes', 'on'].includes(val.toLowerCase());
    };

    const getString = (name, fallback) => {
        const val = getParam(name);
        return val === null ? fallback : val;
    };

    const FOLD_OFFSET = getNumber('jch_fold', 100);
    const SETTLE_DELAY = getNumber('jch_settle', 5000);
    const OBSERVE_DELAY = getNumber('jch_observe', 0);

    const DEBUG = getBoolean('jch_debug', false);
    const DEBUG_TARGET = getString('jch_debug_target', null); // null = log everything (use %23 for #)

    const observedElements = new Map();
    const finalSelectors = new Set();

    // ---------------------------
    // 🧰 Debug Helpers
    // ---------------------------

    const isDebugTarget = (el) => {
        if (!DEBUG) return false;
        if (!el || el.nodeType !== 1) return false;
        if (!DEBUG_TARGET) return true;
        return el.matches(DEBUG_TARGET) || el.closest(DEBUG_TARGET);
    };

    const log = (...args) => {
        if (DEBUG) console.log(...args);
    };

    // ---------------------------
    // 📐 Utilities
    // ---------------------------

    const isAboveFold = (el) => {
        if (!el || el.nodeType !== 1) return false;
        if (!el.isConnected) return false;
        const rect = el.getBoundingClientRect();
        return rect.top < (window.innerHeight + FOLD_OFFSET);
    };

    const ensureRecord = (el) => {
        if (!observedElements.has(el)) {
            observedElements.set(el, {
                classesAdded: new Set(),
                idChanged: null,
                attributesChanged: new Set(),
                elementAdded: false
            });
        }
        return observedElements.get(el);
    };

    const hasAttributeMutation = (record) => {
        return record &&
            (record.classesAdded.size > 0 ||
                record.idChanged !== null ||
                record.attributesChanged.size > 0);
    };

    const selectorMatchesMutation = (selector, record) => {
        for (const cls of record.classesAdded) {
            if (selector.includes(`.${cls}`)) return true;
        }

        if (record.idChanged && selector.includes(`#${record.idChanged}`)) {
            return true;
        }

        for (const attr of record.attributesChanged) {
            if (selector.includes(`[${attr}`)) return true;
        }

        return false;
    };

    const normalizeSelector = (selector) =>
        selector.replace(/::[a-zA-Z-]+/, '');

    const matchesSelector = (el, selector) => {
        try {
            return el.matches(selector);
        } catch {
            return false;
        }
    };

    const splitSelectors = (selectorText) =>
        selectorText.split(',').map(s => s.trim());

    const matchesMutationScope = (el, selector) => {
        try {
            // Always try direct match first (covers ".ancestor .self" cases)
            if (el.matches(selector)) return true;

            // If no combinators → nothing more to do
            if (!hasCombinator(selector)) return false;

            // Sibling combinators: check in parent scope
            if (/[+~]/.test(selector)) {
                const parent = el.parentElement;
                if (!parent) return false;
                return !!parent.querySelector(selector);
            }

            // Descendant / child: check subtree
            return !!el.querySelector(selector);

        } catch {
            return false;
        }
    };

    const hasCombinator = (selector) => {
        let depth = 0;

        for (let i = 0; i < selector.length; i++) {
            const c = selector[i];

            if (c === '[' || c === '(') depth++;
            else if (c === ']' || c === ')') depth--;
            else if (depth === 0 && (c === ' ' || c === '>' || c === '+' || c === '~')) {
                return true;
            }
        }

        return false;
    };

    // ---------------------------
    // 🔵 Mutation Observer
    // ---------------------------

    const observer = new MutationObserver((mutations) => {
        for (const mutation of mutations) {
            if (mutation.type === 'childList') {
                mutation.addedNodes.forEach((node) => {
                    if (node.nodeType !== 1) return;

                    [node, ...node.querySelectorAll('*')].forEach((el) => {
                        ensureRecord(el).elementAdded = true;

                        if (isDebugTarget(el)) {
                            log('🧩 Element added:', el);
                        }
                    });
                });

                continue;
            }

            if (mutation.type !== 'attributes') continue;

            const el = mutation.target;
            const record = ensureRecord(el);
            const attr = mutation.attributeName;

            if (isDebugTarget(el)) {
                log('🧬 Mutation:', attr, 'on', el);
            }

            if (attr === 'class') {
                const oldClasses = new Set((mutation.oldValue || '').split(/\s+/));
                const newClasses = new Set(el.className.split(/\s+/));

                newClasses.forEach(cls => {
                    if (cls && !oldClasses.has(cls)) {
                        record.classesAdded.add(cls);
                    }
                });

            } else if (attr === 'id') {
                if (el.id !== mutation.oldValue) {
                    record.idChanged = el.id;
                }
            } else {
                record.attributesChanged.add(attr);
            }
        }
    });

    // ---------------------------
    // 🟡 Stylesheet Extraction
    // ---------------------------

    const getAllRules = () => {
        const rules = [];

        const walk = (ruleList) => {
            for (const rule of ruleList) {
                try {
                    if (rule.type === CSSRule.STYLE_RULE) {
                        rules.push(rule);
                    } else if (rule.type === CSSRule.MEDIA_RULE) {
                        if (window.matchMedia(rule.conditionText).matches) {
                            walk(rule.cssRules);
                        }
                    } else if (rule.cssRules) {
                        walk(rule.cssRules);
                    }
                } catch {
                }
            }
        };

        for (const sheet of document.styleSheets) {
            try {
                if (sheet.cssRules) walk(sheet.cssRules);
            } catch {
            }
        }

        return rules;
    };

    // ---------------------------
    // 🟢 Marker Elements
    // ---------------------------

    const createInitialBeforeMarkerRoot = () => {
        const marker = document.getElementById('jchoptimize-elements-marker');
        if (!marker || !document.body) return null;

        const root = document.body.cloneNode(true);
        const cloneMarker = root.querySelector('#jchoptimize-elements-marker');
        if (!cloneMarker) return null;

        const walker = document.createTreeWalker(root, NodeFilter.SHOW_ELEMENT);
        const nodesToRemove = [];

        let node;
        while ((node = walker.nextNode())) {
            if (
                node === cloneMarker ||
                cloneMarker.compareDocumentPosition(node) & Node.DOCUMENT_POSITION_FOLLOWING
            ) {
                nodesToRemove.push(node);
            }
        }

        nodesToRemove.reverse().forEach((el) => el.remove());

        return root;
    };

    const initialBeforeMarkerRoot = createInitialBeforeMarkerRoot();
    const initialBeforeMarkerSelectorCache = new Map();

    const selectorMatchesInitialBeforeMarker = (selector) => {
        if (!initialBeforeMarkerRoot) return false;
        if (initialBeforeMarkerSelectorCache.has(selector)) {
            return initialBeforeMarkerSelectorCache.get(selector);
        }

        let matches = false;

        try {
            matches = !!initialBeforeMarkerRoot.querySelector(selector);
        } catch {
        }

        initialBeforeMarkerSelectorCache.set(selector, matches);

        return matches;
    };

    const collectMarkerElements = () => {
        const marker = document.getElementById('jchoptimize-elements-marker');
        if (!marker) return [];

        const rect = marker.getBoundingClientRect();
        if (rect.top < window.innerHeight) return [];

        const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_ELEMENT);
        const results = [];

        let node;
        while ((node = walker.nextNode())) {
            if (marker.compareDocumentPosition(node) & Node.DOCUMENT_POSITION_FOLLOWING) {
                if (isAboveFold(node)) {
                    results.push(node);
                }
            }
        }

        return results;
    };

    // ---------------------------
    // 🔴 Processing (Split Pipelines)
    // ---------------------------

    const process = () => {
        observer.disconnect();

        console.info('⚙️ Processing...');

        const rules = getAllRules();

        const mutationElements = [...observedElements.entries()]
            .filter(([_, record]) => hasAttributeMutation(record))
            .map(([el]) => el);
        log('🧠 Mutation elements:', mutationElements.length);

        const addedElements = [...observedElements.entries()]
            .filter(([_, record]) => record.elementAdded)
            .map(([el]) => el);
        log('🧩 Added elements:', addedElements.length);

        const markerElements = collectMarkerElements();
        log('📍 Marker elements:', markerElements.length);

        for (const rule of rules) {
            const selectors = splitSelectors(rule.selectorText);
            let ruleMatched = false;

            for (const selector of selectors) {
                const normalized = normalizeSelector(selector);

                // -------------------
                // 🧠 Mutation Pipeline
                // -------------------
                for (const el of mutationElements) {
                    if (!isAboveFold(el)) continue;

                    const record = observedElements.get(el);

                    if (!matchesMutationScope(el, normalized)) continue;

                    if (!selectorMatchesMutation(normalized, record)) continue;
                    if (selectorMatchesInitialBeforeMarker(normalized)) continue;

                    if (isDebugTarget(el)) {
                        log('🟢 Mutation selector added:', selector, el, record);
                    }

                    finalSelectors.add(selector);
                    ruleMatched = true;
                    break;
                }

                if (ruleMatched) break;

                // -------------------
                // 🧩 Added Element Pipeline
                // -------------------

                for (const el of addedElements) {
                    if (!isAboveFold(el)) continue;

                    if (!matchesSelector(el, normalized)) continue;

                    if (selectorMatchesInitialBeforeMarker(normalized)) continue;

                    if (isDebugTarget(el)) {
                        log('🟢 Added element selector added:', selector, el);
                    }

                    finalSelectors.add(selector);
                    ruleMatched = true;
                    break;
                }

                if (ruleMatched) break;

                // -------------------
                // 📍 Marker Pipeline
                // -------------------

                for (const el of markerElements) {
                    if (!isAboveFold(el)) continue;

                    if (!matchesSelector(el, normalized)) continue;

                    if (selectorMatchesInitialBeforeMarker(normalized)) continue;

                    if (isDebugTarget(el)) {
                        log('🟢 Marker selector added:', selector, el);
                    }

                    finalSelectors.add(selector);
                    ruleMatched = true;
                    break;
                }

                if (ruleMatched) break;
            }
        }

        // -------------------
        // ✅ Output
        // -------------------

        const output = [...finalSelectors].sort();

        if (output.length) {
            console.table(output.map(s => ({selector: s})));
            console.info(`✅ Done. Total selectors: ${output.length}`);
            console.info('▶ Run to download: downloadDynamicSelectors()');
        } else {
            console.info('ℹ️ No Dynamic CSS Selectors detected.');
        }

        window.downloadDynamicSelectors = () => {
            const blob = new Blob(
                [JSON.stringify({
                    merge: true,
                    pro_dynamic_selectors: null,
                    dynamic_css_selectors: output,
                }, null, 2)],
                {type: 'application/json'}
            );

            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');

            a.href = url;
            a.download = buildFilename();
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);

            URL.revokeObjectURL(url);
        };

        const buildFilename = () => {
            const host = window.location.hostname
                .replace(/^www\./, '')           // remove www
                .replace(/[^a-z0-9.-]/gi, '_');  // sanitize

            const path = window.location.pathname
                .replace(/\/+$/, '')             // trim trailing slash
                .replace(/\//g, '_')             // slashes → _
                .replace(/[^a-z0-9._-]/gi, '_'); // sanitize

            const timestamp = new Date()
                .toISOString()
                .replace(/[:.]/g, '-')           // filesystem-safe
                .slice(0, 19);                  // keep it readable

            return `dynamic_selectors__${host}${path ? '__' + path : ''}__${timestamp}.json`;
        };
    };

    // ---------------------------
    // ⏳ Start
    // ---------------------------
    setTimeout(() => {
        observer.observe(document.documentElement, {
            attributes: true,
            attributeOldValue: true,
            childList: true,
            subtree: true
        });

        console.info('🔬 Observing for mutations...');
        setTimeout(process, SETTLE_DELAY);

    }, OBSERVE_DELAY);
})();
