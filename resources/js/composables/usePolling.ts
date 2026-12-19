import { router } from '@inertiajs/vue3';
import { onScopeDispose, ref, toValue, watch } from 'vue';
import type { MaybeRefOrGetter } from 'vue';

export interface UsePollingOptions {
    only: string[];
    intervalSeconds: MaybeRefOrGetter<number>;
    maxBackoffSeconds?: number;
    maxSeconds?: number;
    stopWhen?: MaybeRefOrGetter<boolean>;
    onSuccess?: () => void;
    onError?: () => void;
}

export function usePolling(options: UsePollingOptions) {
    const maxBackoffSeconds = options.maxBackoffSeconds ?? 60;

    const isPolling = ref(false);
    const isLoading = ref(false);
    const hasError = ref(false);
    const consecutiveErrors = ref(0);
    const currentDelaySeconds = ref(
        Math.max(1, toValue(options.intervalSeconds)),
    );
    const lastUpdatedAt = ref<string | null>(null);

    let timerId: ReturnType<typeof setTimeout> | null = null;
    let startedAtMs: number | null = null;
    let stoppedManually = false;
    let disposed = false;
    let listenerAttached = false;

    function clearTimer(): void {
        if (timerId !== null) {
            clearTimeout(timerId);
            timerId = null;
        }
    }

    function baseIntervalSeconds(): number {
        return Math.max(1, toValue(options.intervalSeconds));
    }

    function isStoppedByCondition(): boolean {
        return Boolean(
            options.stopWhen !== undefined && toValue(options.stopWhen),
        );
    }

    function isExpiredByMaxSeconds(): boolean {
        if (options.maxSeconds === undefined || startedAtMs === null) {
            return false;
        }

        return Date.now() - startedAtMs >= options.maxSeconds * 1000;
    }

    function isDocumentHidden(): boolean {
        return typeof document !== 'undefined' && document.hidden;
    }

    function canRun(): boolean {
        return (
            !disposed &&
            !stoppedManually &&
            !isStoppedByCondition() &&
            !isExpiredByMaxSeconds()
        );
    }

    function scheduleNext(delaySeconds: number): void {
        clearTimer();

        if (!canRun() || isDocumentHidden()) {
            return;
        }

        const safeDelay = Math.max(1, delaySeconds);
        currentDelaySeconds.value = safeDelay;
        timerId = setTimeout(() => {
            timerId = null;
            executeReload();
        }, safeDelay * 1000);
    }

    function markError(): void {
        hasError.value = true;
        consecutiveErrors.value += 1;
        const backoff = Math.min(
            maxBackoffSeconds,
            baseIntervalSeconds() * 2 ** consecutiveErrors.value,
        );
        currentDelaySeconds.value = backoff;
        options.onError?.();
    }

    function executeReload(): void {
        if (!canRun()) {
            stopInternal();
            return;
        }

        if (isDocumentHidden() || isLoading.value) {
            return;
        }

        clearTimer();
        let failedInRequest = false;

        router.reload({
            only: options.only,
            onStart: () => {
                isLoading.value = true;
            },
            onSuccess: () => {
                if (disposed) {
                    return;
                }

                hasError.value = false;
                consecutiveErrors.value = 0;
                currentDelaySeconds.value = baseIntervalSeconds();
                lastUpdatedAt.value = new Date().toISOString();
                options.onSuccess?.();
            },
            onError: () => {
                if (disposed) {
                    return;
                }

                failedInRequest = true;
                markError();
            },
            onHttpException: () => {
                if (disposed) {
                    return false;
                }

                failedInRequest = true;
                markError();

                return false;
            },
            onNetworkError: () => {
                if (disposed) {
                    return false;
                }

                failedInRequest = true;
                markError();

                return false;
            },
            onFinish: () => {
                isLoading.value = false;

                if (!canRun()) {
                    stopInternal();
                    return;
                }

                if (isDocumentHidden()) {
                    return;
                }

                scheduleNext(
                    failedInRequest
                        ? currentDelaySeconds.value
                        : baseIntervalSeconds(),
                );
            },
        });
    }

    function handleVisibilityChange(): void {
        if (!canRun()) {
            return;
        }

        if (isDocumentHidden()) {
            clearTimer();
            return;
        }

        executeReload();
    }

    function attachVisibilityListener(): void {
        if (listenerAttached || typeof document === 'undefined') {
            return;
        }

        document.addEventListener('visibilitychange', handleVisibilityChange);
        listenerAttached = true;
    }

    function detachVisibilityListener(): void {
        if (!listenerAttached || typeof document === 'undefined') {
            return;
        }

        document.removeEventListener(
            'visibilitychange',
            handleVisibilityChange,
        );
        listenerAttached = false;
    }

    function stopInternal(): void {
        clearTimer();
        isPolling.value = false;
    }

    function start(): void {
        if (disposed) {
            return;
        }

        stoppedManually = false;
        attachVisibilityListener();

        if (isStoppedByCondition() || isExpiredByMaxSeconds()) {
            stopInternal();
            return;
        }

        if (startedAtMs === null) {
            startedAtMs = Date.now();
        }

        isPolling.value = true;
        currentDelaySeconds.value = baseIntervalSeconds();
        scheduleNext(baseIntervalSeconds());
    }

    function stop(): void {
        stoppedManually = true;
        stopInternal();
        detachVisibilityListener();
    }

    function triggerNow(): void {
        if (disposed || isStoppedByCondition() || isExpiredByMaxSeconds()) {
            return;
        }

        if (isLoading.value) {
            return;
        }

        executeReload();
    }

    watch(
        () => isStoppedByCondition(),
        (shouldStop) => {
            if (shouldStop) {
                stopInternal();
                return;
            }

            if (!stoppedManually && !disposed) {
                attachVisibilityListener();
                if (startedAtMs === null) {
                    startedAtMs = Date.now();
                }
                isPolling.value = true;
                scheduleNext(baseIntervalSeconds());
            }
        },
    );

    watch(
        () => baseIntervalSeconds(),
        (nextInterval) => {
            if (consecutiveErrors.value === 0) {
                currentDelaySeconds.value = nextInterval;
            }
        },
    );

    onScopeDispose(() => {
        disposed = true;
        stopInternal();
        detachVisibilityListener();
    });

    if (!isStoppedByCondition()) {
        start();
    } else {
        attachVisibilityListener();
    }

    return {
        isPolling,
        isLoading,
        hasError,
        consecutiveErrors,
        currentDelaySeconds,
        lastUpdatedAt,
        start,
        stop,
        triggerNow,
    };
}
