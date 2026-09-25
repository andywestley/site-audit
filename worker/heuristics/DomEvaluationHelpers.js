/**
 * @file DomEvaluationHelpers.js
 * @description Centralized client-side DOM inspection helpers for Puppeteer scanner engines.
 * Standardizes CSS selector generation, geometry extraction, accessibility name resolution, and element visibility checks.
 * @author Site Audit
 */

const DomEvaluationHelpers = {
    /**
     * Generates a concise, unique CSS selector path for a DOM element.
     * 
     * @param {Element} element 
     * @returns {string}
     */
    getSelector(element) {
        if (!element || element.nodeType !== 1) return '';
        const docBody = typeof document !== 'undefined' ? document.body : null;
        const docEl = typeof document !== 'undefined' ? document.documentElement : null;
        if (docBody && element === docBody) return 'body';
        if (element.id) return `#${element.id}`;

        const path = [];
        let curr = element;
        while (curr && curr.nodeType === 1 && curr !== docBody && curr !== docEl && path.length < 5) {
            let tag = curr.tagName.toLowerCase();
            if (curr.id) {
                tag += `#${curr.id}`;
                path.unshift(tag);
                break;
            }
            if (curr.className && typeof curr.className === 'string') {
                const cleanClass = curr.className.trim().split(/\s+/).filter(c => c && !c.includes(':') && !c.includes('[') && !c.includes('(')).slice(0, 2).join('.');
                if (cleanClass) tag += `.${cleanClass}`;
            }
            const parent = curr.parentNode;
            if (parent && parent.children) {
                const siblings = Array.from(parent.children).filter(c => c.tagName === curr.tagName);
                if (siblings.length > 1) {
                    const index = siblings.indexOf(curr) + 1;
                    tag += `:nth-of-type(${index})`;
                }
            }
            path.unshift(tag);
            curr = curr.parentNode;
        }
        return path.join(' > ') || element.tagName.toLowerCase();
    },

    /**
     * Returns absolute bounding rectangle including scroll offsets.
     * 
     * @param {Element} element 
     * @returns {{x: number, y: number, width: number, height: number, top: number, left: number, bottom: number, right: number}}
     */
    getRect(element) {
        if (!element || typeof element.getBoundingClientRect !== 'function') {
            return { x: 0, y: 0, width: 0, height: 0, top: 0, left: 0, bottom: 0, right: 0 };
        }
        const rect = element.getBoundingClientRect();
        const scrollX = typeof window !== 'undefined' ? (window.scrollX || window.pageXOffset || 0) : 0;
        const scrollY = typeof window !== 'undefined' ? (window.scrollY || window.pageYOffset || 0) : 0;
        return {
            x: Math.round(rect.left + scrollX),
            y: Math.round(rect.top + scrollY),
            width: Math.round(rect.width),
            height: Math.round(rect.height),
            top: Math.round(rect.top + scrollY),
            left: Math.round(rect.left + scrollX),
            bottom: Math.round(rect.bottom + scrollY),
            right: Math.round(rect.right + scrollX)
        };
    },

    /**
     * Determines whether an element is visible in the viewport and rendered.
     * 
     * @param {Element} element 
     * @returns {boolean}
     */
    isVisible(element) {
        if (!element || element.nodeType !== 1) return false;
        if (typeof window === 'undefined' || typeof window.getComputedStyle !== 'function') return true;
        const style = window.getComputedStyle(element);
        if (style.display === 'none' || style.visibility === 'hidden' || parseFloat(style.opacity || '1') === 0) {
            return false;
        }
        const rect = element.getBoundingClientRect();
        return rect.width > 0 && rect.height > 0;
    },

    /**
     * Resolves accessible text name according to aria-label, aria-labelledby, alt, title, and text content.
     * 
     * @param {Element} element 
     * @returns {string}
     */
    getAccessibleName(element) {
        if (!element) return '';
        if (element.getAttribute && element.getAttribute('aria-label')) {
            return element.getAttribute('aria-label').trim();
        }
        if (element.getAttribute && element.getAttribute('aria-labelledby')) {
            const ids = element.getAttribute('aria-labelledby').split(/\s+/);
            const labels = ids.map(id => {
                const el = typeof document !== 'undefined' ? document.getElementById(id) : null;
                return el ? el.textContent.trim() : '';
            }).filter(Boolean);
            if (labels.length > 0) return labels.join(' ');
        }
        if (element.getAttribute && element.getAttribute('alt')) {
            return element.getAttribute('alt').trim();
        }
        if (element.getAttribute && element.getAttribute('title')) {
            return element.getAttribute('title').trim();
        }
        if (element.getAttribute && element.getAttribute('placeholder')) {
            return element.getAttribute('placeholder').trim();
        }
        return (element.textContent || '').trim().replace(/\s+/g, ' ');
    },

    /**
     * Returns a stringified script containing client-side helper functions for page.evaluate.
     * 
     * @returns {string}
     */
    getInjectedScript() {
        return `
            window.__domHelpers = window.__domHelpers || {
                getSelector: ${this.getSelector.toString()},
                getRect: ${this.getRect.toString()},
                isVisible: ${this.isVisible.toString()},
                getAccessibleName: ${this.getAccessibleName.toString()}
            };
        `;
    }
};

module.exports = DomEvaluationHelpers;
