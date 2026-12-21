import { mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import CountdownTimer from './CountdownTimer.vue';

const reloadMock = vi.fn();

vi.mock('@inertiajs/vue3', () => ({
    router: {
        reload: (...args: unknown[]) => reloadMock(...args),
    },
}));

describe('CountdownTimer', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        reloadMock.mockReset();
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('renders timer role, formatted remaining time, and warning/critical badges', async () => {
        vi.setSystemTime(new Date('2026-12-20T06:00:00Z'));

        const wrapper = mount(CountdownTimer, {
            props: {
                expiresAt: '2026-12-20T06:03:00Z',
                serverNow: '2026-12-20T06:00:00Z',
            },
        });

        expect(wrapper.find('[role="timer"]').exists()).toBe(true);
        expect(wrapper.text()).toContain('Selesaikan pembayaran dalam');
        expect(wrapper.text()).toContain('03:00');

        vi.setSystemTime(new Date('2026-12-20T06:02:00Z'));
        vi.advanceTimersByTime(1000);
        await wrapper.vm.$nextTick();

        expect(wrapper.text()).toContain('Hampir habis');
        expect(wrapper.text()).toContain('00:59');

        vi.setSystemTime(new Date('2026-12-20T06:02:45Z'));
        vi.advanceTimersByTime(1000);
        await wrapper.vm.$nextTick();

        expect(wrapper.text()).toContain('Segera berakhir');
        expect(wrapper.text()).toContain('00:14');

        wrapper.unmount();
    });

    it('emits expired and triggers router.reload once when countdown reaches zero', async () => {
        vi.setSystemTime(new Date('2026-12-20T06:00:00Z'));

        const wrapper = mount(CountdownTimer, {
            props: {
                expiresAt: '2026-12-20T06:00:02Z',
                serverNow: '2026-12-20T06:00:00Z',
            },
        });

        vi.advanceTimersByTime(3000);
        await wrapper.vm.$nextTick();

        expect(wrapper.emitted('expired')).toHaveLength(1);
        expect(reloadMock).toHaveBeenCalledTimes(1);
        expect(reloadMock).toHaveBeenCalledWith();
        expect(wrapper.text()).toContain('Waktu habis');

        wrapper.unmount();
    });
});
