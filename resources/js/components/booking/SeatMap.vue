<script setup lang="ts">
import { Ban, Bookmark, Check, Lock, X } from '@lucide/vue';
import { computed, nextTick, ref, useId } from 'vue';
import type {
    SeatState,
    ServerSeatState,
    VisualSeatState,
} from '@/types/booking';

const props = withDefaults(
    defineProps<{
        seats: SeatState[];
        rows: number;
        cols: number;
        max: number;
        modelValue: string[];
        disabled?: boolean;
        rowLabels?: string[];
        conflictLabels?: string[];
        announcement?: string;
    }>(),
    {
        disabled: false,
        rowLabels: () => [],
        conflictLabels: () => [],
        announcement: '',
    },
);

const emit = defineEmits<{
    'update:modelValue': [labels: string[]];
}>();

const limitHintId = useId();
const gridRef = ref<HTMLElement | null>(null);
const localAnnouncement = ref('');
const focusedLabel = ref<string | null>(null);

const selectedSet = computed(() => new Set(props.modelValue));
const conflictSet = computed(() => new Set(props.conflictLabels));
const isAtLimit = computed(() => props.modelValue.length >= props.max);

const seatByCoord = computed(() => {
    const map = new Map<string, SeatState>();
    for (const seat of props.seats) {
        map.set(`${seat.row}:${seat.col}`, seat);
    }

    return map;
});

const seatsByRow = computed(() => {
    const map = new Map<number, SeatState[]>();
    for (const seat of props.seats) {
        const list = map.get(seat.row) ?? [];
        list.push(seat);
        map.set(seat.row, list);
    }

    for (const list of map.values()) {
        list.sort((a, b) => a.col - b.col);
    }

    return map;
});

const rowIndices = computed(() =>
    Array.from({ length: props.rows }, (_, idx) => idx + 1),
);

const colIndices = computed(() =>
    Array.from({ length: props.cols }, (_, idx) => idx + 1),
);

const firstSeatLabel = computed(() => {
    const sortedRows = Array.from(seatsByRow.value.keys()).sort(
        (a, b) => a - b,
    );
    for (const row of sortedRows) {
        const first = seatsByRow.value.get(row)?.[0];
        if (first) {
            return first.label;
        }
    }

    return null;
});

const activeTabLabel = computed(() => {
    if (
        focusedLabel.value &&
        props.seats.some((seat) => seat.label === focusedLabel.value)
    ) {
        return focusedLabel.value;
    }

    return firstSeatLabel.value;
});

const activeAnnouncement = computed(
    () => props.announcement || localAnnouncement.value,
);

function parseSeatLabel(label: string): { row: string; number: string } {
    const match = /^([A-Z]+)(\d+)$/i.exec(label);
    if (match) {
        return { row: match[1].toUpperCase(), number: match[2] };
    }

    return { row: label, number: '' };
}

function getRowLabel(rowIndex: number): string {
    const provided = props.rowLabels[rowIndex - 1];
    if (provided) {
        return provided;
    }

    const first = seatsByRow.value.get(rowIndex)?.[0];
    if (first) {
        return parseSeatLabel(first.label).row;
    }

    return '';
}

function getSeatAt(row: number, col: number): SeatState | undefined {
    return seatByCoord.value.get(`${row}:${col}`);
}

function visualState(seat: SeatState): VisualSeatState {
    if (selectedSet.value.has(seat.label)) {
        return 'selected';
    }

    return seat.state;
}

function seatAriaLabel(seat: SeatState): string {
    const state = visualState(seat);
    const { row, number } = parseSeatLabel(seat.label);
    const position = number ? `Baris ${row}, kursi ${number}` : `Kursi ${row}`;

    const stateLabels: Record<VisualSeatState, string> = {
        available: 'tersedia',
        selected: 'dipilih',
        held: 'sedang dikunci pengguna lain',
        sold: 'sudah terjual',
        unavailable: 'tidak tersedia',
        mine: 'milik pesanan kamu',
    };

    return `${position}, ${stateLabels[state]}`;
}

function seatAriaPressed(seat: SeatState): 'true' | 'false' | undefined {
    if (seat.state !== 'available') {
        return undefined;
    }

    return selectedSet.value.has(seat.label) ? 'true' : 'false';
}

function isSeatDisabled(seat: SeatState): boolean {
    if (props.disabled) {
        return true;
    }

    if (seat.state !== 'available') {
        return true;
    }

    return !selectedSet.value.has(seat.label) && isAtLimit.value;
}

function isAtLimitBlocked(seat: SeatState): boolean {
    return (
        !props.disabled &&
        seat.state === 'available' &&
        !selectedSet.value.has(seat.label) &&
        isAtLimit.value
    );
}

function visualBoxClasses(seat: SeatState): string {
    const state = visualState(seat);
    const conflictRing = conflictSet.value.has(seat.label)
        ? 'ring-2 ring-[var(--danger)] ring-offset-1'
        : '';

    const stateClasses: Record<VisualSeatState, string> = {
        available:
            'border-2 border-[var(--seat-border)] bg-[var(--bg)] text-foreground group-hover:border-primary group-hover:bg-[var(--primary-soft-bg)]',
        selected:
            'border-2 border-[var(--primary-hover)] bg-[var(--primary)] text-[var(--on-primary)]',
        held: 'seat-held-pattern border-2 border-[var(--seat-held-border)] text-[var(--warning-text)]',
        sold: 'border-2 border-[var(--seat-border)] bg-[var(--seat-sold-bg)] text-[var(--seat-sold-icon)]',
        unavailable:
            'border-2 border-dashed border-[var(--border)] bg-[var(--surface)] text-[var(--text-muted)]',
        mine: 'border-[3px] border-[var(--success)] bg-[var(--success-bg)] text-[var(--success-text)]',
    };

    const limitMuted = isAtLimitBlocked(seat) ? 'opacity-65' : '';

    return `${stateClasses[state]} ${conflictRing} ${limitMuted}`;
}

function toggleSeat(seat: SeatState): void {
    const label = seat.label;

    if (selectedSet.value.has(label)) {
        const next = props.modelValue.filter((item) => item !== label);
        localAnnouncement.value = `Kursi ${label} dibatalkan, ${next.length} dari ${props.max}.`;
        emit('update:modelValue', next);
        return;
    }

    if (props.disabled) {
        return;
    }

    if (seat.state !== 'available') {
        localAnnouncement.value = seatAriaLabel(seat);
        return;
    }

    if (props.modelValue.length >= props.max) {
        localAnnouncement.value = `Maksimal ${props.max} kursi per pesanan.`;
        return;
    }

    const next = [...props.modelValue, label];
    localAnnouncement.value = `Kursi ${label} dipilih, ${next.length} dari ${props.max}.`;
    emit('update:modelValue', next);
}

async function moveFocusTo(target: SeatState | undefined): Promise<void> {
    if (!target) {
        return;
    }

    focusedLabel.value = target.label;
    await nextTick();

    const button = gridRef.value?.querySelector<HTMLButtonElement>(
        `button[data-seat-label="${CSS.escape(target.label)}"]`,
    );
    button?.focus();
}

function findVerticalNeighbor(
    current: SeatState,
    direction: -1 | 1,
): SeatState | undefined {
    let nextRow = current.row + direction;

    while (nextRow >= 1 && nextRow <= props.rows) {
        const rowSeats = seatsByRow.value.get(nextRow);
        if (rowSeats && rowSeats.length > 0) {
            return rowSeats.reduce((closest, candidate) => {
                const candidateDist = Math.abs(candidate.col - current.col);
                const closestDist = Math.abs(closest.col - current.col);

                return candidateDist < closestDist ? candidate : closest;
            });
        }

        nextRow += direction;
    }

    return undefined;
}

function handleSeatKeydown(event: KeyboardEvent, seat: SeatState): void {
    const rowSeats = seatsByRow.value.get(seat.row) ?? [];
    const indexInRow = rowSeats.findIndex((item) => item.label === seat.label);

    switch (event.key) {
        case 'ArrowRight': {
            event.preventDefault();
            if (indexInRow >= 0 && indexInRow < rowSeats.length - 1) {
                void moveFocusTo(rowSeats[indexInRow + 1]);
            }
            break;
        }
        case 'ArrowLeft': {
            event.preventDefault();
            if (indexInRow > 0) {
                void moveFocusTo(rowSeats[indexInRow - 1]);
            }
            break;
        }
        case 'ArrowDown': {
            event.preventDefault();
            void moveFocusTo(findVerticalNeighbor(seat, 1));
            break;
        }
        case 'ArrowUp': {
            event.preventDefault();
            void moveFocusTo(findVerticalNeighbor(seat, -1));
            break;
        }
        case 'Home': {
            event.preventDefault();
            void moveFocusTo(rowSeats[0]);
            break;
        }
        case 'End': {
            event.preventDefault();
            void moveFocusTo(rowSeats[rowSeats.length - 1]);
            break;
        }
        case ' ':
        case 'Enter': {
            event.preventDefault();
            toggleSeat(seat);
            break;
        }
    }
}

function iconForState(state: ServerSeatState | 'selected') {
    switch (state) {
        case 'selected':
            return Check;
        case 'held':
            return Lock;
        case 'sold':
            return X;
        case 'unavailable':
            return Ban;
        case 'mine':
            return Bookmark;
        default:
            return null;
    }
}
</script>

<template>
    <div class="space-y-3">
        <div class="sr-only" role="status" aria-live="polite">
            {{ activeAnnouncement }}
        </div>
        <p :id="limitHintId" class="sr-only">
            Maksimal {{ max }} kursi per pesanan.
        </p>

        <div
            class="overflow-x-auto rounded-2xl border border-border/40 bg-background px-3 py-5 sm:px-5"
        >
            <div class="mx-auto w-max space-y-5">
                <div class="pl-10" aria-hidden="true">
                    <div
                        class="w-full rounded-t-2xl border-t-4 border-[var(--primary)] bg-[var(--surface)] pt-2 pb-1.5 text-center text-xs font-bold tracking-widest text-foreground"
                    >
                        LAYAR
                    </div>
                </div>

                <div
                    ref="gridRef"
                    role="grid"
                    aria-label="Denah kursi studio"
                    :aria-rowcount="rows"
                    :aria-colcount="cols"
                    class="space-y-1"
                >
                    <div
                        v-for="rowIndex in rowIndices"
                        :key="`row-${rowIndex}`"
                        role="row"
                        :aria-rowindex="rowIndex"
                        class="grid items-center gap-1"
                        :style="{
                            gridTemplateColumns: `2.25rem repeat(${cols}, minmax(44px, 44px))`,
                        }"
                    >
                        <span
                            role="rowheader"
                            class="sticky left-0 z-10 flex h-11 w-9 items-center justify-center rounded-md bg-background text-xs font-bold text-foreground tabular-nums"
                        >
                            {{ getRowLabel(rowIndex) }}
                        </span>

                        <div
                            v-for="colIndex in colIndices"
                            :key="`cell-${rowIndex}-${colIndex}`"
                            role="gridcell"
                            :aria-colindex="colIndex"
                            class="flex h-11 w-11 items-center justify-center"
                        >
                            <button
                                v-if="getSeatAt(rowIndex, colIndex)"
                                type="button"
                                class="group flex min-h-11 min-w-11 items-center justify-center rounded-lg focus-visible:outline-2 focus-visible:outline-offset-0 focus-visible:outline-[var(--focus)]"
                                :data-seat-label="
                                    getSeatAt(rowIndex, colIndex)!.label
                                "
                                :data-seat-state="
                                    visualState(getSeatAt(rowIndex, colIndex)!)
                                "
                                :data-row="rowIndex"
                                :data-col="colIndex"
                                :tabindex="
                                    activeTabLabel ===
                                    getSeatAt(rowIndex, colIndex)!.label
                                        ? 0
                                        : -1
                                "
                                :aria-label="
                                    seatAriaLabel(
                                        getSeatAt(rowIndex, colIndex)!,
                                    )
                                "
                                :aria-pressed="
                                    seatAriaPressed(
                                        getSeatAt(rowIndex, colIndex)!,
                                    )
                                "
                                :aria-disabled="
                                    isSeatDisabled(
                                        getSeatAt(rowIndex, colIndex)!,
                                    )
                                        ? 'true'
                                        : undefined
                                "
                                :aria-describedby="
                                    isAtLimitBlocked(
                                        getSeatAt(rowIndex, colIndex)!,
                                    )
                                        ? limitHintId
                                        : undefined
                                "
                                @focus="
                                    focusedLabel = getSeatAt(
                                        rowIndex,
                                        colIndex,
                                    )!.label
                                "
                                @click="
                                    toggleSeat(getSeatAt(rowIndex, colIndex)!)
                                "
                                @keydown="
                                    handleSeatKeydown(
                                        $event,
                                        getSeatAt(rowIndex, colIndex)!,
                                    )
                                "
                            >
                                <span
                                    class="flex size-[38px] flex-col items-center justify-center rounded-md text-[10px] leading-none font-bold tabular-nums transition-colors"
                                    :class="
                                        visualBoxClasses(
                                            getSeatAt(rowIndex, colIndex)!,
                                        )
                                    "
                                >
                                    <component
                                        :is="
                                            iconForState(
                                                visualState(
                                                    getSeatAt(
                                                        rowIndex,
                                                        colIndex,
                                                    )!,
                                                ),
                                            )
                                        "
                                        v-if="
                                            iconForState(
                                                visualState(
                                                    getSeatAt(
                                                        rowIndex,
                                                        colIndex,
                                                    )!,
                                                ),
                                            )
                                        "
                                        class="mb-0.5 size-3 shrink-0"
                                        :stroke-width="2.5"
                                        aria-hidden="true"
                                    />
                                    <span aria-hidden="true">{{
                                        parseSeatLabel(
                                            getSeatAt(rowIndex, colIndex)!
                                                .label,
                                        ).number ||
                                        getSeatAt(rowIndex, colIndex)!.label
                                    }}</span>
                                </span>
                            </button>

                            <span
                                v-else
                                data-aisle="true"
                                aria-hidden="true"
                                class="block h-11 w-11"
                            />
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
