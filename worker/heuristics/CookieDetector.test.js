import { describe, it, expect, vi } from 'vitest';
const CookieDetector = require('./CookieDetector');

describe('CookieDetector', () => {
    it('should detect Cookiebot platform', async () => {
        const mockPage = {
            $: vi.fn().mockImplementation((selector) => {
                if (selector === '#CybotCookiebotDialog') return { id: 'cookiebot' };
                return null;
            })
        };

        const result = await CookieDetector.detect(mockPage);
        expect(result).toEqual({ platform: 'Cookiebot', selector: '#CybotCookiebotDialog' });
    });

    it('should return null if no platform is detected', async () => {
        const mockPage = {
            $: vi.fn().mockResolvedValue(null)
        };

        const result = await CookieDetector.detect(mockPage);
        expect(result).toBeNull();
    });

    it('should detect OneTrust platform', async () => {
        const mockPage = {
            $: vi.fn().mockImplementation((selector) => {
                if (selector === '#onetrust-banner-sdk') return { id: 'onetrust' };
                return null;
            })
        };

        const result = await CookieDetector.detect(mockPage);
        expect(result).toEqual({ platform: 'OneTrust', selector: '#onetrust-banner-sdk' });
    });
});
