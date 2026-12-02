import { describe, it, expect, vi } from 'vitest';
const AutoconsentDetector = require('./AutoconsentDetector');

describe('AutoconsentDetector', () => {
    it('should format CMP names properly', () => {
        expect(AutoconsentDetector.formatCmpName('onetrust')).toBe('OneTrust');
        expect(AutoconsentDetector.formatCmpName('cookieyes')).toBe('CookieYes');
        expect(AutoconsentDetector.formatCmpName('civic-cookie-control')).toBe('Civic Cookie Control');
        expect(AutoconsentDetector.formatCmpName('my-custom-cmp')).toBe('My Custom CMP');
    });

    it('should extract optIn action selectors from rules', () => {
        const steps = [
            {
                if: { exists: '#some-btn' },
                then: [
                    { waitForThenClick: 'button.accept-all' }
                ]
            }
        ];
        expect(AutoconsentDetector.extractOptInSelector(steps)).toBe('button.accept-all');
    });

    it('should provide cached prehide selectors', () => {
        const prehide = AutoconsentDetector.getPrehideSelectors();
        expect(Array.isArray(prehide)).toBe(true);
        expect(prehide.length).toBeGreaterThan(50);
    });

    it('should provide candidate rules', () => {
        const candidates = AutoconsentDetector.getCandidates();
        expect(Array.isArray(candidates)).toBe(true);
        expect(candidates.length).toBeGreaterThan(100);
        expect(candidates[0]).toHaveProperty('name');
        expect(candidates[0]).toHaveProperty('selector');
    });

    it('should detect a CMP when page evaluate matches', async () => {
        const mockPage = {
            evaluate: vi.fn().mockResolvedValue({
                name: 'CookieHub',
                selector: '#ch2-dialog .ch2-allow-all-btn'
            })
        };

        const result = await AutoconsentDetector.detect(mockPage);
        expect(result).toEqual({
            platform: 'CookieHub',
            selector: '#ch2-dialog .ch2-allow-all-btn'
        });
    });

    it('should return null when page evaluate finds no match', async () => {
        const mockPage = {
            evaluate: vi.fn().mockResolvedValue(null)
        };

        const result = await AutoconsentDetector.detect(mockPage);
        expect(result).toBeNull();
    });
});
