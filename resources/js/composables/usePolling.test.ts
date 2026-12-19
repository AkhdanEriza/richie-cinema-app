import { mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, ref } from 'vue';
import { usePolling } from './usePolling';

type ReloadOptions = {
    only?: string[];
    preserveScroll?: boolean;
    preserveState?: boolean;
    onStart?: () => void;
    onSuccess?: () => void;
    onError?: () => void;
    onHttpException?: () => boolean;
    onNetworkError?: () => boolean;
    onFinish?: () => void;
};

const reloadMock = vi.fn<(options: ReloadOptions) => void>();

vi.mock('@inertiajs/vue3', () => ({
    router: {
        reload: (options: ReloadOptions) => reloadMock(options),
    },
}));

function setDocumentHidden(hidden: boolean): void {
    Object.defineProperty(document, 'hidden', {
        configurable: true,
        get: () => hidden,
    });
    document.dispatchEvent(new Event('visibilitychange'));
}

describe('usePolling (T-FE-03)', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        reloadMock.mockReset();
        setDocumentHidden(false);
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('reloads only requested props with preserved state and scroll on interval', () => {
        let polling!: ReturnType<typeof usePolling>;
        const wrapper = mount(
            defineComponent({
                setup() {
                    polling = usePolling({
                        only: ['seats'],
                        intervalSeconds: 10,
                    });

                    return {};
                },
                template: '<div />',
            }),
        );

        expect(polling.isPolling.value).toBe(true);
        expect(reloadMock).not.toHaveBeenCalled();

        vi.advanceTimersByTime(10_000);
        expect(reloadMock).toHaveBeenCalledTimes(1);

        const callOptions = reloadMock.mock.calls[0][0];
        expect(callOptions.only).toEqual(['seats']);

        callOptions.onStart?.();
        callOptions.onSuccess?.();
        callOptions.onFinish?.();

        expect(polling.hasError.value).toBe(false);
        expect(polling.consecutiveErrors.value).toBe(0);
        expect(polling.currentDelaySeconds.value).toBe(10);

        vi.advanceTimersByTime(10_000);
        expect(reloadMock).toHaveBeenCalledTimes(2);

        wrapper.unmount();
        vi.advanceTimersByTime(30_000);
        expect(reloadMock).toHaveBeenCalledTimes(2);
    });

    it('pauses when tab is hidden and refreshes immediately when visible again', () => {
        const wrapper = mount(
            defineComponent({
                setup() {
                    usePolling({
                        only: ['seats'],
                        intervalSeconds: 10,
                    });

                    return {};
                },
                template: '<div />',
            }),
        );

        setDocumentHidden(true);
        vi.advanceTimersByTime(30_000);
        expect(reloadMock).not.toHaveBeenCalled();

        setDocumentHidden(false);
        expect(reloadMock).toHaveBeenCalledTimes(1);

        wrapper.unmount();
    });

    it('doubles delay on repeated errors up to 60s cap and resets on success', () => {
        let polling!: ReturnType<typeof usePolling>;
        const wrapper = mount(
            defineComponent({
                setup() {
                    polling = usePolling({
                        only: ['seats'],
                        intervalSeconds: 10,
                        maxBackoffSeconds: 60,
                    });

                    return {};
                },
                template: '<div />',
            }),
        );

        // Error 1 -> 20s
        vi.advanceTimersByTime(10_000);
        let opts = reloadMock.mock.calls[0][0];
        opts.onHttpException?.();
        opts.onFinish?.();
        expect(polling.hasError.value).toBe(true);
        expect(polling.consecutiveErrors.value).toBe(1);
        expect(polling.currentDelaySeconds.value).toBe(20);

        vi.advanceTimersByTime(19_999);
        expect(reloadMock).toHaveBeenCalledTimes(1);
        vi.advanceTimersByTime(1);
        expect(reloadMock).toHaveBeenCalledTimes(2);

        // Error 2 -> 40s
        opts = reloadMock.mock.calls[1][0];
        opts.onNetworkError?.();
        opts.onFinish?.();
        expect(polling.currentDelaySeconds.value).toBe(40);

        // Error 3 -> capped at 60s
        vi.advanceTimersByTime(40_000);
        opts = reloadMock.mock.calls[2][0];
        opts.onError?.();
        opts.onFinish?.();
        expect(polling.currentDelaySeconds.value).toBe(60);

        // Recovery -> back to 10s
        vi.advanceTimersByTime(60_000);
        opts = reloadMock.mock.calls[3][0];
        opts.onSuccess?.();
        opts.onFinish?.();
        expect(polling.hasError.value).toBe(false);
        expect(polling.consecutiveErrors.value).toBe(0);
        expect(polling.currentDelaySeconds.value).toBe(10);

        wrapper.unmount();
    });

    it('stops immediately when stopWhen turns true', async () => {
        const stopped = ref(false);
        let polling!: ReturnType<typeof usePolling>;
        const wrapper = mount(
            defineComponent({
                setup() {
                    polling = usePolling({
                        only: ['seats'],
                        intervalSeconds: 10,
                        stopWhen: stopped,
                    });

                    return {};
                },
                template: '<div />',
            }),
        );

        expect(polling.isPolling.value).toBe(true);
        stopped.value = true;
        await wrapper.vm.$nextTick();

        expect(polling.isPolling.value).toBe(false);
        vi.advanceTimersByTime(30_000);
        expect(reloadMock).not.toHaveBeenCalled();

        wrapper.unmount();
    });

    it('stops after maxSeconds elapses', () => {
        let polling!: ReturnType<typeof usePolling>;
        const wrapper = mount(
            defineComponent({
                setup() {
                    polling = usePolling({
                        only: ['seats'],
                        intervalSeconds: 10,
                        maxSeconds: 20,
                    });

                    return {};
                },
                template: '<div />',
            }),
        );

        vi.advanceTimersByTime(10_000);
        reloadMock.mock.calls[0][0].onSuccess?.();
        reloadMock.mock.calls[0][0].onFinish?.();
        expect(polling.isPolling.value).toBe(true);

        vi.advanceTimersByTime(10_000);
        expect(reloadMock).toHaveBeenCalledTimes(1);
        expect(polling.isPolling.value).toBe(false);

        vi.advanceTimersByTime(30_000);
        expect(reloadMock).toHaveBeenCalledTimes(1);

        wrapper.unmount();
    });
});
