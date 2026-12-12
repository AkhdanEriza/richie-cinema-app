import { onUnmounted } from 'vue';

export function useDebouncedSearch(
    callback: (value: string) => void,
    delayMs = 300,
) {
    let timer: ReturnType<typeof setTimeout> | null = null;

    function cancel(): void {
        if (timer !== null) {
            clearTimeout(timer);
            timer = null;
        }
    }

    function schedule(value: string): void {
        cancel();
        timer = setTimeout(() => {
            timer = null;
            callback(value);
        }, delayMs);
    }

    onUnmounted(() => {
        cancel();
    });

    return {
        schedule,
        cancel,
    };
}
