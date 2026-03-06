/**
 * @file HeuristicUtils.js
 * @description Utility functions for heuristic analysis, including line number identification and configuration loading.
 * @author FourCore
 */
const fs = require('fs');
const path = require('path');

class HeuristicUtils {
    static getDefinitions() {
        try {
            const configPath = path.resolve(__dirname, '../../config/heuristics.json');
            if (fs.existsSync(configPath)) {
                return JSON.parse(fs.readFileSync(configPath, 'utf8'));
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
}

module.exports = HeuristicUtils;
