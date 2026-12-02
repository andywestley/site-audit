import { describe, it, expect, vi } from 'vitest';
const CookieDetector = require('./CookieDetector');

describe('CookieDetector', () => {
    it('should detect Cookiebot platform', async () => {
        const mockPage = {
            $: vi.fn().mockImplementation((selector) => {
                if (selector.includes('#CybotCookiebotDialog')) return { id: 'cookiebot' };
                return null;
            }),
            evaluate: vi.fn().mockResolvedValue(null)
        };

        const result = await CookieDetector.detect(mockPage);
        expect(result).not.toBeNull();
        expect(result.platform).toBe('Cookiebot');
        expect(result.selector).toContain('#CybotCookiebotDialog');
    });

    it('should detect Silktide Modern (v2 / stcm-*) platform', async () => {
        const mockPage = {
            $: vi.fn().mockImplementation((selector) => {
                if (selector.includes('#stcm-wrapper')) return { id: 'stcm-wrapper' };
                return null;
            }),
            evaluate: vi.fn().mockResolvedValue(null)
        };

        const result = await CookieDetector.detect(mockPage);
        expect(result).not.toBeNull();
        expect(result.platform).toBe('Silktide');
        expect(result.selector).toContain('stcm-accept-all');
    });

    it('should detect Silktide Classic (v1) platform', async () => {
        const mockPage = {
            $: vi.fn().mockImplementation((selector) => {
                if (selector.includes('#silktide-wrapper')) return { id: 'silktide-wrapper' };
                return null;
            }),
            evaluate: vi.fn().mockResolvedValue(null)
        };

        const result = await CookieDetector.detect(mockPage);
        expect(result).not.toBeNull();
        expect(result.platform).toBe('Silktide');
        expect(result.selector).toContain('silktide-banner-button-accept');
    });

    it('should detect OneTrust platform', async () => {
        const mockPage = {
            $: vi.fn().mockImplementation((selector) => {
                if (selector.includes('#onetrust-banner-sdk')) return { id: 'onetrust' };
                return null;
            }),
            evaluate: vi.fn().mockResolvedValue(null)
        };

        const result = await CookieDetector.detect(mockPage);
        expect(result).not.toBeNull();
        expect(result.platform).toBe('OneTrust');
        expect(result.selector).toContain('#onetrust-accept-btn-handler');
    });

    it('should fallback to DuckDuckGo Autoconsent rules when first-party checks miss', async () => {
        const mockPage = {
            $: vi.fn().mockResolvedValue(null),
            evaluate: vi.fn().mockResolvedValue({
                name: 'CookieYes',
                selector: '.cky-consent-container [data-cky-tag=accept-button]'
            })
        };

        const result = await CookieDetector.detect(mockPage);
        expect(result).not.toBeNull();
        expect(result.platform).toBe('CookieYes');
        expect(result.selector).toBe('.cky-consent-container [data-cky-tag=accept-button]');
    });

    it('should return null if no platform is detected', async () => {
        const mockPage = {
            $: vi.fn().mockResolvedValue(null),
            evaluate: vi.fn().mockResolvedValue(null)
        };

        const result = await CookieDetector.detect(mockPage);
        expect(result).toBeNull();
    });
});
