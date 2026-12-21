import { computed, onScopeDispose, ref, toValue, watch } from 'vue';
import type { MaybeRefOrGetter } from 'vue';

export interface UseCountdownOptions {
    onExpire?: () => void;
}

function parseTimestampMs(value: string): number {
    const parsed = Date.parse(value);

    return Number.isNaN(parsed) ? Date.now() : parsed;
}

function formatRemaining(seconds: number): string {
    const clamped = Math.max(0, Math.floor(seconds));
    const hours = Math.floor(clamped / 3600);
    const minutes = Math.floor((clamped % 3600) / 60);
    const secs = clamped % 60;

    if (hours > 0) {
        return `${String(hours).padStart(2, '0')}:${String(minutes).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
    }

    return `${String(minutes).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
}

export function useCountdown(
    expiresAt: MaybeRefOrGetter<string>,
    serverNow: MaybeRefOrGetter<string>,
    options: UseCountdownOptions = {},
) {
    let clockOffsetMs = parseTimestampMs(toValue(serverNow)) - Date.now();
    let expiredNotified = false;
    let announcedTwoMinutes = false;
    let announcedThirtySeconds = false;
    let announcedExpired = false;
    let timerId: ReturnType<typeof setInterval> | null = null;
    let listenerAttached = false;

    const remainingSeconds = ref(0);
    const announcement = ref('');

    function computeRemainingSeconds(): number {
        const targetMs = parseTimestampMs(toValue(expiresAt));
        const serverCurrentMs = Date.now() + clockOffsetMs;

        return Math.max(0, Math.ceil((targetMs - serverCurrentMs) / 1000));
    }

    function updateAnnouncements(remaining: number): void {
        if (remaining <= 0) {
            if (!announcedExpired) {
                announcedExpired = true;
                announcement.value =
                    'Waktu pembayaran habis. Kursi kamu sudah dilepas lagi.';
            }

            return;
        }

        if (remaining <= 30 && !announcedThirtySeconds) {
            announcedThirtySeconds = true;
            announcedTwoMinutes = true;
            announcement.value =
                remaining === 30
                    ? 'Sisa waktu pembayaran 30 detik lagi.'
                    : `Sisa waktu pembayaran ${remaining} detik lagi.`;

            return;
        }

        if (remaining <= 120 && !announcedTwoMinutes) {
            announcedTwoMinutes = true;
            const remainingMinutes = Math.ceil(remaining / 60);
            announcement.value =
                remaining % 60 === 0
                    ? `Sisa waktu pembayaran ${remaining / 60} menit lagi.`
                    : `Sisa waktu pembayaran kurang dari ${remainingMinutes} menit lagi.`;
        }
    }

    function stopTimer(): void {
        if (timerId !== null) {
            clearInterval(timerId);
            timerId = null;
        }
    }

    function sync(): void {
        const remaining = computeRemainingSeconds();
        remainingSeconds.value = remaining;
        updateAnnouncements(remaining);

        if (remaining <= 0) {
            stopTimer();

            if (!expiredNotified) {
                expiredNotified = true;
                options.onExpire?.();
            }
        }
    }

    function handleVisibilityChange(): void {
        if (typeof document !== 'undefined' && !document.hidden) {
            sync();
        }
    }

    function startTimer(): void {
        stopTimer();

        if (remainingSeconds.value <= 0) {
            return;
        }

        timerId = setInterval(() => {
            sync();
        }, 1000);
    }

    let lastExpiresAt = toValue(expiresAt);

    function resetFromClock(): void {
        const nextExpiresAt = toValue(expiresAt);
        const deadlineChanged = nextExpiresAt !== lastExpiresAt;
        lastExpiresAt = nextExpiresAt;
        clockOffsetMs = parseTimestampMs(toValue(serverNow)) - Date.now();
        const initialRemaining = computeRemainingSeconds();

        if (deadlineChanged && initialRemaining > 0) {
            expiredNotified = false;
            announcedExpired = false;
            announcedTwoMinutes = initialRemaining <= 120;
            announcedThirtySeconds = initialRemaining <= 30;
        }

        sync();
        startTimer();
    }

    if (typeof document !== 'undefined') {
        document.addEventListener('visibilitychange', handleVisibilityChange);
        listenerAttached = true;
    }

    watch(
        () => [toValue(expiresAt), toValue(serverNow)] as const,
        () => {
            resetFromClock();
        },
    );

    sync();
    startTimer();

    onScopeDispose(() => {
        stopTimer();

        if (listenerAttached && typeof document !== 'undefined') {
            document.removeEventListener(
                'visibilitychange',
                handleVisibilityChange,
            );
            listenerAttached = false;
        }
    });

    const formatted = computed(() => formatRemaining(remainingSeconds.value));
    const isExpired = computed(() => remainingSeconds.value <= 0);
    const isWarning = computed(
        () => remainingSeconds.value > 30 && remainingSeconds.value <= 120,
    );
    const isCritical = computed(
        () => remainingSeconds.value > 0 && remainingSeconds.value <= 30,
    );

    return {
        remainingSeconds,
        formatted,
        isExpired,
        isWarning,
        isCritical,
        announcement,
    };
}
