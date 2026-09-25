/**
 * @file HeuristicUtils.js
 * @description Utility functions for heuristic analysis, including line number identification, issue factory normalization, and configuration loading.
 * @author Site Audit
 */
const fs = require('fs');
const path = require('path');
const DomEvaluationHelpers = require('./DomEvaluationHelpers');

class HeuristicUtils {
    static get dom() {
        return DomEvaluationHelpers;
    }

    static getDefinitions() {
        try {
            const configPath = path.resolve(__dirname, '../../config/remediation_dictionary.json');
            if (fs.existsSync(configPath)) {
                const data = JSON.parse(fs.readFileSync(configPath, 'utf8'));
                return data.heuristic || {};
            }
        } catch (e) {
            console.error('[HeuristicUtils] Error loading definitions:', e.message);
        }
        return {};
    }

    static identifyLineNumber(sourceHtml, snippet) {
        if (!sourceHtml || !snippet) return 0;

        // Simple string search
        const index = sourceHtml.indexOf(snippet);
        if (index !== -1) {
            // Count newlines up to the match
            return sourceHtml.substring(0, index).split('\n').length;
        }
        return 0;
    }

    /**
     * Standardized Issue Object Builder.
     * 
     * @param {Object} params
     * @param {string} params.code Violation code identifier
     * @param {string} params.message Human-readable issue description
     * @param {Element|null} [params.element] DOM Element reference
     * @param {string} [params.selector] CSS selector
     * @param {string} [params.snippet] HTML outer snippet
     * @param {string} [params.wcag] WCAG / Criteria tag
     * @param {string} [params.type] 'error' | 'warning' | 'notice'
     * @param {string} [params.sourceType] 'heuristic' | 'coga' | 'values' | 'neurodivergence' | 'content' | 'metadata' | 'static'
     * @param {Object} [params.metadata] Additional JSON metadata
     * @returns {Object}
     */
    static createIssue({ code, message, element = null, selector = '', snippet = '', wcag = '', type = 'error', sourceType = 'heuristic', metadata = {} }) {
        let finalSnippet = snippet;
        let finalSelector = selector;

        if (element) {
            if (!finalSnippet) {
                try {
                    const clone = element.cloneNode ? element.cloneNode(false) : null;
                    finalSnippet = clone ? (clone.outerHTML || '') : (element.outerHTML || '');
                } catch (e) {
                    finalSnippet = element.outerHTML ? element.outerHTML.substring(0, 300) : '';
                }
            }
            if (!finalSelector) {
                finalSelector = DomEvaluationHelpers.getSelector(element);
            }
        }

        return {
            code,
            message,
            snippet: (finalSnippet || '').substring(0, 1000),
            selector: finalSelector || '',
            wcag: wcag || '',
            type: type || 'error',
            source_type: sourceType,
            metadata: metadata || {}
        };
    }
}

module.exports = HeuristicUtils;
