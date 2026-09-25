import { describe, it, expect } from 'vitest';
const DomEvaluationHelpers = require('./DomEvaluationHelpers');
const HeuristicUtils = require('./HeuristicUtils');

describe('DomEvaluationHelpers', () => {
    it('generates accurate CSS selectors', () => {
        const fakeDiv = {
            nodeType: 1,
            tagName: 'DIV',
            id: 'main-content',
            parentNode: null
        };
        expect(DomEvaluationHelpers.getSelector(fakeDiv)).toBe('#main-content');
    });

    it('handles null elements gracefully', () => {
        expect(DomEvaluationHelpers.getSelector(null)).toBe('');
        expect(DomEvaluationHelpers.getRect(null)).toEqual({ x: 0, y: 0, width: 0, height: 0, top: 0, left: 0, bottom: 0, right: 0 });
        expect(DomEvaluationHelpers.getAccessibleName(null)).toBe('');
    });

    it('returns valid injection script', () => {
        const script = DomEvaluationHelpers.getInjectedScript();
        expect(typeof script).toBe('string');
        expect(script).toContain('__domHelpers');
        expect(script).toContain('getSelector');
        expect(script).toContain('getRect');
    });
});

describe('HeuristicUtils.createIssue', () => {
    it('creates standardized issue objects', () => {
        const issue = HeuristicUtils.createIssue({
            code: 'TEST_CODE',
            message: 'Test message',
            selector: '#test',
            snippet: '<div id="test">Hello</div>',
            wcag: 'wcag2a',
            sourceType: 'coga',
            metadata: { key: 'value' }
        });

        expect(issue).toEqual({
            code: 'TEST_CODE',
            message: 'Test message',
            selector: '#test',
            snippet: '<div id="test">Hello</div>',
            wcag: 'wcag2a',
            type: 'error',
            source_type: 'coga',
            metadata: { key: 'value' }
        });
    });
});
