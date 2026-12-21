import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { effectScope, nextTick, ref } from 'vue';
import { useCountdown } from './useCountdown';

describe('useCountdown', () => {
    beforeEach(() => {
        vi.useFakeTimers();
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('follows server time even when the device clock is skewed', async () => {
        // Device clock is 5 minutes ahead of server clock.
        const serverNow = '2026-12-20T06:00:00Z';
        const expiresAt = '2026-12-20T06:10:00Z';
        vi.setSystemTime(new Date('2026-12-20T06:05:00Z'));

        const scope = effectScope();
        const countdown = scope.run(() => useCountdown(expiresAt, serverNow))!;

        expect(countdown.remainingSeconds.value).toBe(600);
        expect(countdown.formatted.value).toBe('10:00');
        expect(countdown.isExpired.value).toBe(false);

        vi.advanceTimersByTime(1000);
        await nextTick();
        expect(countdown.remainingSeconds.value).toBe(599);
        expect(countdown.formatted.value).toBe('09:59');

        scope.stop();
    });

    it('recalculates accurately after tab sleep and calls onExpire exactly once', async () => {
        const serverNow = '2026-12-20T06:00:00Z';
        const expiresAt = '2026-12-20T06:03:00Z';
        vi.setSystemTime(new Date('2026-12-20T06:00:00Z'));

        const onExpire = vi.fn();
        const scope = effectScope();
        const expiresRef = ref(expiresAt);
        const serverNowRef = ref(serverNow);
        const countdown = scope.run(() =>
            useCountdown(expiresRef, serverNowRef, { onExpire }),
        )!;

        expect(countdown.remainingSeconds.value).toBe(180);
        expect(countdown.isWarning.value).toBe(false);

        // Simulate 2 minute sleep -> enters warning threshold (60s left).
        vi.setSystemTime(new Date('2026-12-20T06:02:00Z'));
        document.dispatchEvent(new Event('visibilitychange'));
        await nextTick();

        expect(countdown.remainingSeconds.value).toBe(60);
        expect(countdown.isWarning.value).toBe(true);
        expect(countdown.announcement.value).toBe(
            'Sisa waktu pembayaran 1 menit lagi.',
        );

        // Simulate further jump past 30s -> critical.
        vi.setSystemTime(new Date('2026-12-20T06:02:40Z'));
        document.dispatchEvent(new Event('visibilitychange'));
        await nextTick();

        expect(countdown.remainingSeconds.value).toBe(20);
        expect(countdown.isCritical.value).toBe(true);
        expect(countdown.announcement.value).toBe(
            'Sisa waktu pembayaran 20 detik lagi.',
        );

        // Simulate 5-minute sleep past expiry -> fires onExpire once.
        vi.setSystemTime(new Date('2026-12-20T06:07:40Z'));
        document.dispatchEvent(new Event('visibilitychange'));
        document.dispatchEvent(new Event('visibilitychange'));
        await nextTick();

        expect(countdown.remainingSeconds.value).toBe(0);
        expect(countdown.formatted.value).toBe('00:00');
        expect(countdown.isExpired.value).toBe(true);
        expect(onExpire).toHaveBeenCalledTimes(1);

        scope.stop();
    });
});
