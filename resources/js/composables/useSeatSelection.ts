import { ref, toValue, watch } from 'vue';
import type { MaybeRefOrGetter } from 'vue';
import type { SeatState } from '@/types/booking';

export function useSeatSelection(
    max: MaybeRefOrGetter<number>,
    seats: MaybeRefOrGetter<readonly SeatState[]>,
) {
    const selected = ref<string[]>([]);
    const conflictHighlights = ref<string[]>([]);
    const announcement = ref('');

    function findSeat(label: string): SeatState | undefined {
        return toValue(seats).find((seat) => seat.label === label);
    }

    function maxCount(): number {
        return Math.max(0, toValue(max));
    }

    function toggle(label: string): boolean {
        const limit = maxCount();
        const current = selected.value;

        if (current.includes(label)) {
            selected.value = current.filter((item) => item !== label);
            announcement.value = `Kursi ${label} dibatalkan, ${selected.value.length} dari ${limit}.`;
            return true;
        }

        const seat = findSeat(label);
        if (!seat || seat.state !== 'available') {
            return false;
        }

        if (current.length >= limit) {
            announcement.value = `Maksimal ${limit} kursi per pesanan.`;
            return false;
        }

        selected.value = [...current, label];
        conflictHighlights.value = conflictHighlights.value.filter(
            (item) => item !== label,
        );
        announcement.value = `Kursi ${label} dipilih, ${selected.value.length} dari ${limit}.`;
        return true;
    }

    function remove(label: string): void {
        if (!selected.value.includes(label)) {
            return;
        }

        const limit = maxCount();
        selected.value = selected.value.filter((item) => item !== label);
        announcement.value = `Kursi ${label} dibatalkan, ${selected.value.length} dari ${limit}.`;
    }

    function clear(): void {
        if (selected.value.length === 0) {
            return;
        }

        selected.value = [];
        announcement.value = 'Semua pilihan kursi dikosongkan.';
    }

    function applyServerConflicts(conflicts: readonly string[]): string[] {
        const conflictSet = new Set(conflicts);
        if (conflictSet.size === 0) {
            return [];
        }

        const removed = selected.value.filter((label) =>
            conflictSet.has(label),
        );
        selected.value = selected.value.filter(
            (label) => !conflictSet.has(label),
        );

        const highlighted = Array.from(
            new Set([...conflictHighlights.value, ...conflicts]),
        );
        conflictHighlights.value = highlighted;

        const announcedList = removed.length > 0 ? removed : [...conflicts];
        announcement.value = `Kursi ${announcedList.join(', ')} baru saja diambil orang lain. Pilih kursi lain, ya.`;

        return removed;
    }

    watch(
        () => toValue(seats),
        (nextSeats) => {
            if (selected.value.length === 0) {
                return;
            }

            const stateByLabel = new Map(
                nextSeats.map((seat) => [seat.label, seat.state]),
            );
            const dropped: string[] = [];
            const retained: string[] = [];

            for (const label of selected.value) {
                if (stateByLabel.get(label) === 'available') {
                    retained.push(label);
                } else {
                    dropped.push(label);
                }
            }

            if (dropped.length === 0) {
                return;
            }

            selected.value = retained;
            conflictHighlights.value = Array.from(
                new Set([...conflictHighlights.value, ...dropped]),
            );
            announcement.value = `Kursi ${dropped.join(', ')} baru saja diambil, pilih kursi lain.`;
        },
        { deep: true },
    );

    return {
        selected,
        conflictHighlights,
        announcement,
        toggle,
        remove,
        clear,
        applyServerConflicts,
    };
}
