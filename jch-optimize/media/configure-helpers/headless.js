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

/**
 * The configure helpers as functions that return data, for a headless browser
 * (the AI-assisted optimization pipeline's page collector) rather than a person
 * reading the console. num_elements.js and dynamic_css_elements.js remain the
 * interactive tools.
 *
 * Core does not count the fold in the rendered page: AboveFold::html() counts
 * opening tags in the body's HTML source, skipping the contents of scripts,
 * styles and comments, and everything up to the Nth tag is "above the fold".
 * tokenize() ports that counting exactly - including what the PCRE regex does
 * with a stray `<` - so the fold can be mapped onto the rendered page. It must
 * stay in step with AboveFold: tests/js/headless.test.mjs checks it against the
 * boundaries AboveFold records in tests/_data/above-fold/expected.json.
 *
 * Loaded into a page it defines window.JchConfigureHelpers; under Node it exports
 * the same functions (the DOM ones need a document).
 */
(function (root) {
    'use strict';

    const TAG_CHAR = /[0-9a-z!]/i;
    const WORD_CHAR = /[A-Za-z0-9_]/;
    const MARKER = '<span id="jchoptimize-elements-marker"';

    // PCRE's \s (without the Unicode flag): space, \t, \n, \v, \f, \r.
    const isSpace = (c) => c === ' ' || c === '\t' || c === '\n' || c === '\r' || c === '\f' || c === '\x0B';

    /** A quoted string as regextokenizer matches one: an unterminated quote runs to the end. */
    function skipQuoted(html, pos, quote) {
        let i = pos + 1;

        while (i < html.length) {
            if (html[i] === '\\') {
                i += 2;
            } else if (html[i] === quote) {
                return i + 1;
            } else {
                i++;
            }
        }

        return html.length;
    }

    /** regextokenizer's htmlAttributesListToken, possessive: returns where the list ends. */
    function skipAttributes(html, pos) {
        let i = pos;

        while (i < html.length) {
            const c = html[i];

            if (isSpace(c)) {
                i++;
                continue;
            }

            if (c === '/' || c === '"' || c === "'" || c === '=' || c === '>' || c === '`') {
                break;
            }

            // The attribute name: [^\s/"'=>`]++
            while (i < html.length && !isSpace(html[i]) && !'/"\'=>`'.includes(html[i])) {
                i++;
            }

            // Optional value: \s*+=\s*+(?>"..."|'...'|`...`|(?<==)[^\s>'"`]++)
            let j = i;
            while (j < html.length && isSpace(html[j])) j++;

            if (html[j] === '=') {
                j++;
                const afterEquals = j;
                while (j < html.length && isSpace(html[j])) j++;
                const q = html[j];

                if (q === '"' || q === "'" || q === '`') {
                    i = skipQuoted(html, j, q);
                } else if (j === afterEquals && j < html.length && !isSpace(q) && !'>\'"`'.includes(q)) {
                    while (j < html.length && !isSpace(html[j]) && !'>\'"`'.includes(html[j])) j++;
                    i = j;
                }
                // Otherwise the value does not match and the attribute is its name alone.
            }
        }

        return i;
    }

    /** A whole `<name ...>...</name>` element (script, style or template), or -1. */
    function skipElement(html, pos, name) {
        if (html.substr(pos + 1, name.length).toLowerCase() !== name) {
            return -1;
        }

        let i = pos + 1 + name.length;

        if (i < html.length && WORD_CHAR.test(html[i])) {
            return -1; // \b
        }

        if (i < html.length && isSpace(html[i])) {
            while (i < html.length && isSpace(html[i])) i++;
            i = skipAttributes(html, i);
        }

        if (html[i] !== '>') {
            return -1;
        }

        const end = new RegExp('</' + name + '\\s*>', 'ig');
        end.lastIndex = i + 1;
        const found = end.exec(html);

        return found === null ? -1 : found.index + found[0].length;
    }

    /** regextokenizer's htmlCommentToken: `<!--` to the first `-->` or `--!>`, or -1. */
    function skipComment(html, pos) {
        if (!html.startsWith('<!--', pos)) {
            return -1;
        }

        for (let i = pos + 4; i + 2 < html.length; i++) {
            if (html[i] === '-' && html[i + 1] === '-') {
                if (html[i + 2] === '>') return i + 3;
                if (html[i + 2] === '!' && html[i + 3] === '>') return i + 4;
            }
        }

        return -1;
    }

    const nextLt = (html, i) => {
        const n = html.indexOf('<', i);
        return n < 0 ? html.length : n;
    };

    /**
     * One attempt of AboveFold's regex at offset p:
     * (?>script|style|comment|</|[^<]++)*+ then an opening tag and its trailing text, or the end.
     * Returns null where the regex fails at p (a stray `<`).
     */
    function matchAt(html, p) {
        let i = p;

        while (i < html.length) {
            if (html[i] !== '<') {
                i = nextLt(html, i);
                continue;
            }

            let e = skipElement(html, i, 'script');
            if (e < 0) e = skipElement(html, i, 'style');
            if (e < 0) e = skipComment(html, i);

            if (e >= 0) {
                i = e;
                continue;
            }

            if (html[i + 1] === '/') {
                i += 2;
                continue;
            }

            break;
        }

        if (i >= html.length) {
            return {start: p, end: html.length, tag: null};
        }

        if (i + 1 < html.length && TAG_CHAR.test(html[i + 1])) {
            let j = i + 2;
            while (j < html.length && TAG_CHAR.test(html[j])) j++;
            const gt = html.indexOf('>', j);

            if (gt >= 0) {
                let k = gt + 1;

                // [^<]*+(?><[^0-9a-z!][^<]*+)*+
                while (k < html.length) {
                    if (html[k] !== '<') {
                        k = nextLt(html, k);
                    } else if (k + 1 < html.length && !TAG_CHAR.test(html[k + 1])) {
                        k = nextLt(html, k + 1);
                    } else {
                        break;
                    }
                }

                const name = (html.slice(i + 1).match(/^[A-Za-z0-9-]+/) || [''])[0].toLowerCase();

                return {start: p, end: k, tag: {start: i, end: gt + 1, name}};
            }
        }

        return null;
    }

    /**
     * Every match AboveFold's regex makes over the body HTML, in order. Match N ends the Nth
     * "element above the fold"; characters the regex skips (after a stray `<`) belong to no match.
     */
    function tokenize(html) {
        const matches = [];
        let p = 0;

        while (p <= html.length) {
            const m = matchAt(html, p);

            if (m === null) {
                p++;
                continue;
            }

            matches.push(m);

            if (m.end >= html.length) {
                break;
            }

            p = m.end;
        }

        return matches;
    }

    /** strlen(AboveFold::html($body, $count)): the length of the first $count matches, concatenated. */
    function aboveFoldLength(bodyHtml, count, matches = tokenize(bodyHtml)) {
        let length = 0;

        for (const m of matches.slice(0, count)) {
            length += m.end - m.start;
        }

        return length;
    }

    /**
     * Where HtmlProcessor::getBodyHtml() finds the body in a whole document: the last `<body`
     * start tag outside scripts, styles, templates and comments, to the last `</body>` after it.
     *
     * @return {{start: number, length: number}|null}
     */
    function bodyRange(html) {
        let start = -1;
        let i = 0;

        while (i < html.length) {
            if (html[i] !== '<') {
                i = nextLt(html, i);
                continue;
            }

            let e = skipComment(html, i);
            if (e < 0) e = skipElement(html, i, 'script');
            if (e < 0) e = skipElement(html, i, 'style');
            if (e < 0) e = skipElement(html, i, 'template');

            if (e >= 0) {
                i = e;
                continue;
            }

            if (html.substr(i + 1, 4).toLowerCase() === 'body' && !WORD_CHAR.test(html[i + 5] || '')) {
                let j = i + 5;
                if (isSpace(html[j] || '')) {
                    while (isSpace(html[j] || '')) j++;
                    j = skipAttributes(html, j);
                }
                if (html[j] === '>') {
                    start = i;
                }
            }

            i++;
        }

        if (start < 0) {
            return null;
        }

        const close = /<\/body\s*>/ig;
        close.lastIndex = start;
        let last = null;
        let found;

        while ((found = close.exec(html)) !== null) {
            last = found;
        }

        return last === null ? null : {start, length: last.index + last[0].length - start};
    }

    /** How many fold tokens precede core's fold marker in a page's HTML (null if there is no marker). */
    function tokensBeforeMarker(documentHtml) {
        const range = bodyRange(documentHtml);

        if (range === null) {
            return null;
        }

        const body = documentHtml.substr(range.start, range.length);
        const matches = tokenize(body);
        const index = matches.findIndex((m) => m.tag !== null && body.startsWith(MARKER, m.tag.start));

        return index < 0 ? null : index;
    }

    // ------------------------------------------------------------------ in a rendered page

    /**
     * A fixed box that holds most of the page's elements is the page itself: a smooth-scrolling
     * wrapper, or a body fixed while a dialog is open.
     */
    const holdsThePage = (el) => el.querySelectorAll('*').length * 2 > document.body.querySelectorAll('*').length;

    /**
     * Whether the element, or a box it is inside, is fixed to the viewport. Nothing in such a box moves
     * when the page scrolls, so its position says nothing about the fold: an off-canvas panel's content
     * can be taller than the viewport without a visitor ever scrolling to it. A fixed box that holds the
     * page doesn't count.
     */
    function inFixedBox(el, seen) {
        const path = [];
        let fixed = false;

        for (let node = el; node && node.nodeType === 1; node = node.parentElement) {
            if (seen.has(node)) {
                fixed = seen.get(node);
                break;
            }

            path.push(node);

            if (getComputedStyle(node).position === 'fixed' && !holdsThePage(node)) {
                fixed = true;
                break;
            }
        }

        path.forEach((node) => seen.set(node, fixed));

        return fixed;
    }

    /** Whether the box lies wholly to the left or the right of the viewport. An empty box at the edge doesn't. */
    function isOffToTheSide(rect) {
        const width = document.documentElement.clientWidth || window.innerWidth;

        return rect.left >= width || (rect.right <= 0 && rect.left < 0);
    }

    /**
     * Whether the element can't mark the fold: it is positioned out of the page's flow, it is inside a
     * box fixed to the viewport, or it is off to the side of the viewport. num_elements.js applies the
     * same rule.
     */
    function isOutOfFlow(el, rect, seen) {
        const position = getComputedStyle(el).position;

        return position === 'absolute' || position === 'fixed' || isOffToTheSide(rect) || inFixedBox(el, seen);
    }

    /**
     * Maps core's fold tokens onto the rendered page. Token N+1 is the first element core would
     * treat as below the fold with a count of N. Tokens are matched to rendered elements in document
     * order by tag name, skipping elements scripts added; a token whose element was removed is left
     * unmapped. The count is the number of tokens before the first mapped, in-flow element that starts
     * at or below the fold - the same rule num_elements.js applies to the rendered DOM, or every token
     * when nothing starts below the fold (`all_above_fold`) - and `candidates` lists the alternatives
     * after it ([count, top]) for when the marker shows the map was off. An element out of the page's
     * flow (isOutOfFlow()) is never the fold: a theme that prints its off-canvas panels first in the
     * body would otherwise end the count inside them, with the whole visible page "below the fold".
     *
     * Call at the top of the page (scrollY 0), with the HTML the server sent.
     */
    function sourceFold(documentHtml, {lookahead = 40, maxCandidates = 600} = {}) {
        const range = bodyRange(documentHtml);

        if (range === null) {
            return {count: null, reason: 'no_body'};
        }

        const body = documentHtml.substr(range.start, range.length);
        const matches = tokenize(body).filter((m) => m.tag !== null);
        const bodyTagCounted = matches.length > 0 && matches[0].tag.name === 'body';
        const elements = [document.body, ...document.body.querySelectorAll('*')];
        const fold = window.innerHeight;

        let pointer = 0;
        let mapped = 0;
        let count = null;
        const candidates = [];
        const seen = new Map();

        matches.forEach((m, index) => {
            let found = -1;

            for (let q = pointer; q < Math.min(elements.length, pointer + lookahead); q++) {
                if (elements[q].tagName.toLowerCase() === m.tag.name) {
                    found = q;
                    break;
                }
            }

            if (found < 0) {
                return;
            }

            pointer = found + 1;
            mapped++;

            const el = elements[found];

            if (index === 0) {
                return;
            }

            const rect = el.getBoundingClientRect();
            const top = rect.top + window.scrollY;

            if (top >= fold && !isOutOfFlow(el, rect, seen)) {
                if (count === null) {
                    count = index;
                }

                if (candidates.length < maxCandidates) {
                    candidates.push([index, Math.round(top)]);
                }
            }
        });

        // No element starts below the fold: the whole page is above it, so every token is.
        const allAboveFold = count === null && mapped > 0;

        return {
            count: allAboveFold ? matches.length : count,
            all_above_fold: allAboveFold,
            tokens: matches.length,
            mapped,
            body_tag_counted: bodyTagCounted,
            viewport_height: fold,
            candidates,
        };
    }

    /**
     * Where core's fold marker renders - the line verifyElementMarkerOverlay() draws: the top of the
     * marker's nearest visible ancestor, in page coordinates, against the viewport height. `in_flow`
     * is false when that element is inside a box fixed to the viewport or off to the side of it: the
     * marker is then not in the page a visitor scrolls, and doesn't count as below the fold.
     */
    function markerPosition(selector = '#jchoptimize-elements-marker') {
        const marker = document.querySelector(selector);

        if (!marker) {
            return {found: false, viewport_height: window.innerHeight};
        }

        const isVisible = (el) => el.offsetParent !== null || el.getBoundingClientRect().top !== 0;
        let target = marker;

        while (target && !isVisible(target)) {
            target = target.parentElement;
        }

        if (!target) {
            return {found: true, visible: false, viewport_height: window.innerHeight};
        }

        const rect = target.getBoundingClientRect();
        const top = Math.round(rect.top + window.scrollY);
        const inFlow = !isOffToTheSide(rect) && !inFixedBox(target, new Map());

        return {found: true, visible: true, top, viewport_height: window.innerHeight, in_flow: inFlow, below_fold: inFlow && top >= window.innerHeight};
    }

    const api = {tokenize, aboveFoldLength, bodyRange, tokensBeforeMarker, sourceFold, markerPosition};

    if (typeof module === 'object' && module.exports) {
        module.exports = api;
    }

    root.JchConfigureHelpers = api;
})(typeof window !== 'undefined' ? window : globalThis);
