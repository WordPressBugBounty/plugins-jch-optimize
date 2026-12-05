/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 *  @package   jchoptimize/core
 *  @author    Samuel Marshall <samuel@jch-optimize.net>
 *  @copyright Copyright (c) 2025 Samuel Marshall / JCH Optimize
 *  @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

function jchLazyLoadBgImages(root = document) {

    const valid = [];

    Object.values(window.jchLazyLoadSelectors).forEach((s) => {
        try {
            document.createDocumentFragment().querySelector(s);
            valid.push(s);
        } catch (e) {
            console.warn('Invalid selector skipped:', s);
        }
    });

    // root can be the document or a specific DOM subtree (lazy-loaded block)
    try {
        if (valid.length > 0) {
            const elements = root.querySelectorAll(valid.join(','));

            elements.forEach((element) => {
                // lazysizes reads the visibility of an element's parent, and the root element's is the document
                if (
                    element
                    && element !== document.documentElement
                    && !element.classList.contains('jch-lazyload')
                    && !element.classList.contains('jch-lazyloaded')
                ) {
                    element.classList.add('jch-lazyload');
                }
            });
        }
    } catch (e) {
        console.warn('jchLazyLoadBgImages:', e.message);
    }
}

// Marks what is in the page once it has loaded, then lets the CSS give its background to whatever is added to it later:
// what a script adds, Reduce DOM's sections among them, is shown on demand or only read for its style
function jchLazyLoadBgImagesReady() {
    jchLazyLoadBgImages(document);
    document.documentElement.classList.add('jch-lazyload-ready');
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', jchLazyLoadBgImagesReady);
} else {
    jchLazyLoadBgImagesReady();
}
