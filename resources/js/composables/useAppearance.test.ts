import { mount } from '@vue/test-utils';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { defineComponent } from 'vue';
import { initializeTheme, useAppearance } from './useAppearance';

describe('useAppearance', () => {
    beforeEach(() => {
        document.cookie = 'appearance=;path=/;max-age=0';
        document.documentElement.classList.remove('dark');

        vi.stubGlobal('matchMedia', (query: string) => ({
            matches: false,
            media: query,
            onchange: null,
            addListener: vi.fn(),
            removeListener: vi.fn(),
            addEventListener: vi.fn(),
            removeEventListener: vi.fn(),
            dispatchEvent: vi.fn(),
        }));
    });

    afterEach(() => {
        vi.unstubAllGlobals();
        document.cookie = 'appearance=;path=/;max-age=0';
        document.documentElement.classList.remove('dark');
    });

    it('updates cookie and document class when changing appearance', () => {
        let appearanceState!: ReturnType<typeof useAppearance>;

        const TestHost = defineComponent({
            setup() {
                appearanceState = useAppearance();

                return () => null;
            },
        });

        mount(TestHost);

        appearanceState.updateAppearance('dark');
        expect(appearanceState.appearance.value).toBe('dark');
        expect(document.cookie).toContain('appearance=dark');
        expect(document.documentElement.classList.contains('dark')).toBe(true);

        appearanceState.updateAppearance('light');
        expect(appearanceState.appearance.value).toBe('light');
        expect(document.cookie).toContain('appearance=light');
        expect(document.documentElement.classList.contains('dark')).toBe(false);
    });

    it('initializes theme from cookie without browser web storage', () => {
        document.cookie = 'appearance=dark;path=/';

        initializeTheme();

        expect(document.documentElement.classList.contains('dark')).toBe(true);
    });
});
