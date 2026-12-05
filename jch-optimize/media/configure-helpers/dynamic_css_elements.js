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

    // An element that isn't rendered (display: none, or inside something that is) has an empty rect at the top of
    // the page, so it used to count as above the fold: a hidden off-canvas menu or popup form at the end of the body
    // brought its rules (labels, inputs, buttons) into the critical CSS. Such an element is judged by its nearest
    // rendered ancestor below the body instead: a dropdown hidden inside a navbar at the top still counts (the rule
    // that hides it is what the critical CSS needs), an off-canvas panel whose only ancestor is the body doesn't.
    const aboveFoldCache = new Map();

    const isAboveFold = (el) => {
        if (!el || el.nodeType !== 1) return false;
        if (!el.isConnected) return false;
        if (el === document.body || el === document.documentElement) return true;
        if (aboveFoldCache.has(el)) return aboveFoldCache.get(el);

        let result = false;

        for (let node = el; node && node !== document.body && node !== document.documentElement; node = node.parentElement) {
            if (node.getClientRects().length > 0) {
                result = node.getBoundingClientRect().top < (window.innerHeight + FOLD_OFFSET);
                break;
            }
        }

        aboveFoldCache.set(el, result);

        return result;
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

    // A <style> a script inserted (one that isn't in the server's HTML) is never in the CSS core builds the critical
    // CSS from, so its selectors can't be added to it: on zmagazine (run 00456e92, 2026-11-08) UIkit's navbar toggle
    // icon is an SVG it inserts with a <style> of its own, and ".jl-navbar-toggle svg > .line-3" was found, configured
    // and reported missing from the critical CSS on every check. Without the server's HTML every sheet is read.
    const insertedByScript = (sheet, html) => {
        const node = sheet.ownerNode;
        if (typeof html !== 'string' || html === '' || !node || node.localName !== 'style') return false;
        const start = (node.textContent || '').trim().slice(0, 120);

        return start !== '' && !html.includes(start);
    };

    const getAllRules = (html = null) => {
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
                if (insertedByScript(sheet, html)) {
                    log('🧩 Skipped a <style> a script inserted:', (sheet.ownerNode.textContent || '').trim().slice(0, 60));
                    continue;
                }
                if (sheet.cssRules) walk(sheet.cssRules);
            } catch {
            }
        }

        return rules;
    };

    // ---------------------------
    // 🟢 Marker Elements
    // ---------------------------

    // ---------------------------
    // 📄 The page as the server sent it
    // ---------------------------
    //
    // Core builds the critical CSS from the HTML the server sends, up to the fold marker, so a selector "is already
    // in the critical CSS" when it matches that HTML - not the rendered page, where scripts have already added
    // classes and elements. A component library (UIkit, Gantry) does that before the page has even loaded, long before
    // this helper starts watching: on zmagazine (2026-11-07) the navbar dropdown got the class that hides it
    // (.jl-drop), and the overlay, sticky header and icons were inserted, by 650 ms, while the helper started at about
    // 1.5 s. None of them was found, and with only the critical CSS the navbar opened to five times its height.
    //
    // A headless collector passes the HTML it received as window.jchDynamicSourceHtml; run by hand, the helper fetches
    // the page again. Without either it falls back to a copy of the rendered page, as before.

    const MARKER_TAG = /<[a-z][a-z0-9-]*\b[^>]*\bid\s*=\s*["']?jchoptimize-elements-marker\b/i;

    const loadSourceHtml = () => {
        if (typeof window.jchDynamicSourceHtml === 'string' && window.jchDynamicSourceHtml !== '') {
            return Promise.resolve(window.jchDynamicSourceHtml);
        }

        return fetch(window.location.href, {credentials: 'same-origin'})
            .then((response) => (response.ok ? response.text() : null))
            .catch(() => null);
    };

    /** The server's HTML up to core's fold marker (all of its body when it has none), as a document. */
    const parseSource = (html) => {
        if (typeof html !== 'string' || html === '') return null;

        const bodyAt = html.search(/<body[\s>]/i);
        const rest = bodyAt < 0 ? '' : html.slice(bodyAt);
        const marker = rest.search(MARKER_TAG);
        const cut = marker < 0 ? html : html.slice(0, bodyAt + marker);

        try {
            const doc = new DOMParser().parseFromString(cut, 'text/html');
            log('📄 Server HTML:', marker < 0 ? 'no fold marker, the whole body is compared' : 'cut at the fold marker');

            return doc;
        } catch {
            return null;
        }
    };

    /** Fallback: a copy of the rendered body, up to the fold marker. */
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

    // ---------------------------
    // 🙈 What a script adds, hidden by its own rule
    // ---------------------------
    //
    // An element a script adds and a rule of the page hides (display: none, visibility: hidden), such as a lightbox's
    // container appended to the body, is above the fold by no measure: it has no box, and its parent is the body. But
    // without that rule it is shown, unstyled, wherever it sits, and can push or widen the first screen: on seenearme's
    // listing (run 07aa07e5, 2026-12-02) LightGallery's closed thumbnail strip widened the mobile page from 412 to 1,365
    // pixels with only the critical CSS. Such a rule is kept wherever the element is: only the one that hides it, for
    // an element the server's HTML doesn't have at all (a panel the HTML hides after the marker stays out).

    /** The server's whole HTML, as a document: what a script did not add. */
    const parseWhole = (html) => {
        if (typeof html !== 'string' || html === '') return null;

        try {
            return new DOMParser().parseFromString(html, 'text/html');
        } catch {
            return null;
        }
    };

    const hidesElement = (rule) => {
        const style = rule.style;

        return !!style && (style.getPropertyValue('display').trim() === 'none' || style.getPropertyValue('visibility').trim() === 'hidden');
    };

    /** Not rendered because of itself: no box of its own while its parent has one (or is the body). */
    const hiddenItself = (el) => {
        if (el.getClientRects().length > 0) return false;
        const parent = el.parentElement;

        return !!parent && (parent === document.body || parent.getClientRects().length > 0);
    };

    // Set by process(): the server's HTML before the marker, or the rendered copy when it couldn't be had.
    let sourceDocument = null;
    let wholeSourceDocument = null;
    let initialBeforeMarkerRoot = null;
    const initialBeforeMarkerSelectorCache = new Map();

    const selectorMatchesInitialBeforeMarker = (selector) => {
        if (!sourceDocument && !initialBeforeMarkerRoot) return false;
        if (initialBeforeMarkerSelectorCache.has(selector)) {
            return initialBeforeMarkerSelectorCache.get(selector);
        }

        let matches = false;

        try {
            matches = sourceDocument
                ? sourceDocument.documentElement.matches(selector) || !!sourceDocument.querySelector(selector)
                : !!initialBeforeMarkerRoot.querySelector(selector);
        } catch {
        }

        initialBeforeMarkerSelectorCache.set(selector, matches);

        return matches;
    };

    /** The rendered elements a selector matches outside the head, or [] for one the browser can't query. */
    const renderedMatches = (selector) => {
        try {
            return [...document.querySelectorAll(selector)].filter((el) => !document.head || !document.head.contains(el));
        } catch {
            return [];
        }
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

    const process = async () => {
        observer.disconnect();

        console.info('⚙️ Processing...');

        const html = await sourceHtml;
        sourceDocument = parseSource(html);
        wholeSourceDocument = parseWhole(html);

        if (!sourceDocument) {
            log('📄 The server HTML could not be had: comparing with the rendered page instead');
            initialBeforeMarkerRoot = createInitialBeforeMarkerRoot();
        }

        const rules = getAllRules(html);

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

                // -------------------
                // 📄 Server HTML Pipeline
                // -------------------
                // A rule for something above the fold that the server's HTML before the marker doesn't have: a class,
                // attribute or element a script added, whenever it did, so the critical CSS can't have the rule.

                if (!sourceDocument || selectorMatchesInitialBeforeMarker(normalized)) continue;

                for (const el of renderedMatches(normalized)) {
                    if (!isAboveFold(el)) continue;

                    if (isDebugTarget(el)) {
                        log('🟢 Server HTML selector added:', selector, el);
                    }

                    finalSelectors.add(selector);
                    ruleMatched = true;
                    break;
                }

                if (ruleMatched) break;

                // -------------------
                // 🙈 Hidden Pipeline
                // -------------------
                // The rule that hides an element a script added, wherever it is (see hidesElement()).

                if (!wholeSourceDocument || !hidesElement(rule)) continue;

                let inWhole = false;
                try {
                    inWhole = !!wholeSourceDocument.querySelector(normalized);
                } catch {
                }

                if (inWhole) continue;

                for (const el of renderedMatches(normalized)) {
                    if (!hiddenItself(el)) continue;

                    if (isDebugTarget(el)) {
                        log('🟢 Hidden element selector added:', selector, el);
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

        // For a headless browser (the AI-assisted optimization pipeline's page collector), which reads
        // this rather than the console the page's own scripts share.
        window.jchDynamicCssSelectors = output;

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
    const sourceHtml = loadSourceHtml();

    setTimeout(() => {
        observer.observe(document.documentElement, {
            attributes: true,
            attributeOldValue: true,
            childList: true,
            subtree: true
        });

        console.info('🔬 Observing for mutations...');
        setTimeout(() => process().catch((error) => console.error('JCH Optimize: Dynamic selector detection failed', error)), SETTLE_DELAY);

    }, OBSERVE_DELAY);
})();
