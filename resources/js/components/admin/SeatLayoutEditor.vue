<script setup lang="ts">
import { Ban, Columns2, Grid2x2, Lock, Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import type { AdminStudioSeatItem } from '@/types/admin';

const props = withDefaults(
    defineProps<{
        gridRows: number;
        gridCols: number;
        modelValue: AdminStudioSeatItem[];
        structureLocked: boolean;
        maxSeats?: number;
    }>(),
    {
        maxSeats: 400,
    },
);

const emit = defineEmits<{
    'update:modelValue': [seats: AdminStudioSeatItem[]];
}>();

const editorMode = ref<'structure' | 'toggle'>(
    props.structureLocked ? 'toggle' : 'structure',
);
const aisleColumn = ref(Math.max(1, Math.ceil(props.gridCols / 2)));
const announcement = ref('');

const effectiveMode = computed<'structure' | 'toggle'>(() =>
    props.structureLocked ? 'toggle' : editorMode.value,
);

const seatMap = computed(() => {
    const map = new Map<string, AdminStudioSeatItem>();
    for (const seat of props.modelValue) {
        map.set(`${seat.grid_row}:${seat.grid_col}`, seat);
    }

    return map;
});

const totalSeats = computed(() => props.modelValue.length);
const enabledSeatsCount = computed(
    () => props.modelValue.filter((seat) => seat.is_enabled).length,
);
const disabledSeatsCount = computed(
    () => props.modelValue.filter((seat) => !seat.is_enabled).length,
);
const totalCells = computed(() => props.gridRows * props.gridCols);
const aislesCount = computed(() =>
    Math.max(0, totalCells.value - totalSeats.value),
);

const rowIndices = computed(() =>
    Array.from({ length: props.gridRows }, (_, index) => index + 1),
);
const colIndices = computed(() =>
    Array.from({ length: props.gridCols }, (_, index) => index + 1),
);

function indexToRowLabel(rowIndex: number): string {
    let n = rowIndex;
    let label = '';

    while (n > 0) {
        const remainder = (n - 1) % 26;
        label = String.fromCharCode(65 + remainder) + label;
        n = Math.floor((n - 1) / 26);
    }

    return label;
}

function getSeatAt(row: number, col: number): AdminStudioSeatItem | undefined {
    return seatMap.value.get(`${row}:${col}`);
}

function cellLabel(row: number, col: number): string {
    const seat = getSeatAt(row, col);
    if (!seat) {
        return `Baris ${row} kolom ${col}, lorong`;
    }

    const code = `${seat.row_label}${seat.number}`;
    if (seat.has_active_claim) {
        return `Baris ${row} kolom ${col}, kursi ${code}, memiliki klaim aktif`;
    }
    if (!seat.is_enabled) {
        return `Baris ${row} kolom ${col}, kursi ${code}, nonaktif`;
    }

    return `Baris ${row} kolom ${col}, kursi ${code}, aktif`;
}

function nextAvailableNumberInRow(
    seats: AdminStudioSeatItem[],
    rowLabel: string,
): number {
    const used = new Set(
        seats
            .filter((seat) => seat.row_label === rowLabel)
            .map((seat) => seat.number),
    );
    let candidate = 1;
    while (used.has(candidate)) {
        candidate += 1;
    }

    return candidate;
}

function renumberRowsSafely(seats: AdminStudioSeatItem[]): {
    updated: AdminStudioSeatItem[];
    skippedRows: number;
} {
    const byRow = new Map<number, AdminStudioSeatItem[]>();
    for (const seat of seats) {
        const group = byRow.get(seat.grid_row) ?? [];
        group.push({ ...seat });
        byRow.set(seat.grid_row, group);
    }

    const result: AdminStudioSeatItem[] = [];
    const reservedCodes = new Set(
        seats
            .filter((seat) => seat.has_booking_history)
            .map((seat) => `${seat.row_label}${seat.number}`),
    );
    let skippedRows = 0;

    for (const row of Array.from(byRow.keys()).sort((a, b) => a - b)) {
        const rowSeats = (byRow.get(row) ?? []).sort(
            (a, b) => a.grid_col - b.grid_col,
        );
        const hasHistory = rowSeats.some((seat) => seat.has_booking_history);

        if (hasHistory) {
            result.push(...rowSeats);
            skippedRows += 1;
            continue;
        }

        const label = indexToRowLabel(row);
        let nextNum = 1;
        for (const seat of rowSeats) {
            while (reservedCodes.has(`${label}${nextNum}`)) {
                nextNum += 1;
            }
            const code = `${label}${nextNum}`;
            reservedCodes.add(code);
            result.push({
                ...seat,
                row_label: label,
                number: nextNum,
            });
            nextNum += 1;
        }
    }

    return { updated: result, skippedRows };
}

function handleCellClick(row: number, col: number): void {
    const existing = getSeatAt(row, col);

    if (effectiveMode.value === 'toggle') {
        if (!existing) {
            announcement.value = `Baris ${row} kolom ${col} adalah lorong.`;
            return;
        }

        if (existing.is_enabled && existing.has_active_claim) {
            announcement.value = `Kursi ${existing.row_label}${existing.number} tidak bisa dinonaktifkan karena masih memiliki klaim aktif.`;
            return;
        }

        const nextState = !existing.is_enabled;
        const nextSeats = props.modelValue.map((seat) =>
            seat.grid_row === row && seat.grid_col === col
                ? { ...seat, is_enabled: nextState }
                : seat,
        );
        emit('update:modelValue', nextSeats);
        announcement.value = `Kursi ${existing.row_label}${existing.number} sekarang ${nextState ? 'aktif' : 'nonaktif'}.`;
        return;
    }

    if (existing) {
        if (existing.has_booking_history) {
            announcement.value = `Kursi ${existing.row_label}${existing.number} tidak bisa dihapus karena pernah dipakai pada riwayat pesanan.`;
            return;
        }

        const remaining = props.modelValue.filter(
            (seat) => !(seat.grid_row === row && seat.grid_col === col),
        );
        emit('update:modelValue', remaining);
        announcement.value = `Kursi ${existing.row_label}${existing.number} diubah menjadi lorong.`;
        return;
    }

    if (props.modelValue.length >= props.maxSeats) {
        announcement.value = `Maksimal ${props.maxSeats} kursi per studio.`;
        return;
    }

    const rowLabel = indexToRowLabel(row);
    const number = nextAvailableNumberInRow(props.modelValue, rowLabel);
    const added: AdminStudioSeatItem = {
        row_label: rowLabel,
        number,
        grid_row: row,
        grid_col: col,
        is_enabled: true,
        has_active_claim: false,
        has_booking_history: false,
    };
    emit('update:modelValue', [...props.modelValue, added]);
    announcement.value = `Kursi ${rowLabel}${number} ditambahkan di baris ${row} kolom ${col}.`;
}

function generateAutoRows(): void {
    if (props.structureLocked) {
        return;
    }

    const historicalSeats = props.modelValue.filter(
        (seat) => seat.has_booking_history,
    );
    if (historicalSeats.length > 0) {
        announcement.value =
            'Sebagian kursi memiliki riwayat pesanan, sehingga tidak ditimpa otomatis. Tambahkan kursi pada sel lorong secara manual.';
        return;
    }

    const generated: AdminStudioSeatItem[] = [];
    for (let r = 1; r <= props.gridRows; r++) {
        const label = indexToRowLabel(r);
        for (let c = 1; c <= props.gridCols; c++) {
            if (generated.length >= props.maxSeats) {
                break;
            }

            generated.push({
                row_label: label,
                number: c,
                grid_row: r,
                grid_col: c,
                is_enabled: true,
                has_active_claim: false,
                has_booking_history: false,
            });
        }
        if (generated.length >= props.maxSeats) {
            break;
        }
    }

    emit('update:modelValue', generated);
    announcement.value = `${generated.length} kursi dibuat otomatis mengikuti ukuran grid.`;
}

function insertAisle(): void {
    if (props.structureLocked) {
        return;
    }

    const col = Math.min(Math.max(1, aisleColumn.value), props.gridCols);
    let skippedHistorical = 0;

    const filtered = props.modelValue.filter((seat) => {
        if (seat.grid_col !== col) {
            return true;
        }
        if (seat.has_booking_history) {
            skippedHistorical += 1;
            return true;
        }

        return false;
    });

    const { updated, skippedRows } = renumberRowsSafely(filtered);
    emit('update:modelValue', updated);

    if (skippedHistorical > 0) {
        announcement.value = `Lorong disisipkan pada kolom ${col}, tetapi ${skippedHistorical} kursi dengan riwayat pesanan tetap dipertahankan.`;
    } else if (skippedRows > 0) {
        announcement.value = `Lorong disisipkan pada kolom ${col}. ${skippedRows} baris dengan riwayat pesanan tetap memakai nomor lama.`;
    } else {
        announcement.value = `Lorong disisipkan pada kolom ${col} dan nomor kursi diperbarui otomatis.`;
    }
}

function renumberAll(): void {
    if (props.structureLocked) {
        return;
    }

    const { updated, skippedRows } = renumberRowsSafely(props.modelValue);
    emit('update:modelValue', updated);
    announcement.value =
        skippedRows > 0
            ? `Penomoran diperbarui. ${skippedRows} baris dengan riwayat pesanan dilewati.`
            : 'Penomoran semua baris kursi diperbarui otomatis.';
}

function clearRemovableSeats(): void {
    if (props.structureLocked) {
        return;
    }

    const kept = props.modelValue.filter((seat) => seat.has_booking_history);
    const removedCount = props.modelValue.length - kept.length;
    emit('update:modelValue', kept);
    announcement.value =
        kept.length > 0
            ? `${removedCount} kursi dihapus. ${kept.length} kursi dengan riwayat pesanan tetap dipertahankan.`
            : 'Seluruh kursi dikosongkan menjadi lorong.';
}
</script>

<template>
    <div class="space-y-4">
        <div class="sr-only" role="status" aria-live="polite">
            {{ announcement }}
        </div>

        <!-- Summary bar -->
        <div
            class="flex flex-wrap items-center gap-x-6 gap-y-2 rounded-xl border border-border/40 bg-[var(--surface)] px-4 py-3 text-sm"
        >
            <p class="font-semibold text-foreground tabular-nums">
                Total kursi:
                <span
                    :class="
                        totalSeats === 0 || totalSeats > maxSeats
                            ? 'text-[var(--danger-text)]'
                            : 'text-primary'
                    "
                    >{{ totalSeats }}</span
                >
                / {{ maxSeats }}
            </p>
            <p class="text-muted-foreground tabular-nums">
                Aktif:
                <strong class="text-foreground">{{ enabledSeatsCount }}</strong>
            </p>
            <p class="text-muted-foreground tabular-nums">
                Nonaktif:
                <strong class="text-foreground">{{
                    disabledSeatsCount
                }}</strong>
            </p>
            <p class="text-muted-foreground tabular-nums">
                Lorong:
                <strong class="text-foreground">{{ aislesCount }}</strong>
            </p>
        </div>

        <!-- Controls & mode switch -->
        <div
            class="flex flex-col gap-3 rounded-xl border border-border/40 bg-background p-4"
        >
            <div class="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    :aria-pressed="effectiveMode === 'structure'"
                    :disabled="structureLocked"
                    :class="[
                        'inline-flex min-h-11 items-center gap-2 rounded-lg border px-3.5 text-sm font-semibold transition-colors disabled:cursor-not-allowed disabled:opacity-50',
                        effectiveMode === 'structure'
                            ? 'border-primary bg-[var(--primary-soft-bg)] text-[var(--primary-soft-text)]'
                            : 'border-border/60 bg-background text-foreground hover:bg-[var(--surface)]',
                    ]"
                    @click="editorMode = 'structure'"
                >
                    <Grid2x2 class="size-4" aria-hidden="true" />
                    <span>Kursi / Lorong</span>
                </button>
                <button
                    type="button"
                    :aria-pressed="effectiveMode === 'toggle'"
                    :class="[
                        'inline-flex min-h-11 items-center gap-2 rounded-lg border px-3.5 text-sm font-semibold transition-colors',
                        effectiveMode === 'toggle'
                            ? 'border-primary bg-[var(--primary-soft-bg)] text-[var(--primary-soft-text)]'
                            : 'border-border/60 bg-background text-foreground hover:bg-[var(--surface)]',
                    ]"
                    @click="editorMode = 'toggle'"
                >
                    <Ban class="size-4" aria-hidden="true" />
                    <span>Aktif / Nonaktif Kursi</span>
                </button>
            </div>

            <div
                class="flex flex-wrap items-end gap-2 border-t border-border/30 pt-3"
            >
                <button
                    type="button"
                    :disabled="structureLocked"
                    class="inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-border/60 bg-background px-3.5 text-sm font-semibold text-foreground hover:bg-[var(--surface)] disabled:cursor-not-allowed disabled:opacity-50"
                    @click="generateAutoRows"
                >
                    <Plus class="size-4" aria-hidden="true" />
                    <span>Buat Baris Otomatis</span>
                </button>

                <div class="flex items-end gap-2">
                    <div class="space-y-1">
                        <label
                            for="layout-aisle-col"
                            class="block text-xs font-semibold text-muted-foreground"
                        >
                            Kolom lorong
                        </label>
                        <select
                            id="layout-aisle-col"
                            v-model.number="aisleColumn"
                            :disabled="structureLocked"
                            class="min-h-11 rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground tabular-nums disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <option
                                v-for="col in colIndices"
                                :key="col"
                                :value="col"
                            >
                                Kolom {{ col }}
                            </option>
                        </select>
                    </div>
                    <button
                        type="button"
                        :disabled="structureLocked"
                        class="inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-border/60 bg-background px-3.5 text-sm font-semibold text-foreground hover:bg-[var(--surface)] disabled:cursor-not-allowed disabled:opacity-50"
                        @click="insertAisle"
                    >
                        <Columns2 class="size-4" aria-hidden="true" />
                        <span>Jadikan Lorong</span>
                    </button>
                </div>

                <button
                    type="button"
                    :disabled="structureLocked || totalSeats === 0"
                    class="inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-border/60 bg-background px-3.5 text-sm font-semibold text-foreground hover:bg-[var(--surface)] disabled:cursor-not-allowed disabled:opacity-50"
                    @click="renumberAll"
                >
                    <span>Nomor Ulang Otomatis</span>
                </button>

                <button
                    type="button"
                    :disabled="structureLocked || totalSeats === 0"
                    class="inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-[var(--danger)]/40 bg-[var(--danger-bg)] px-3.5 text-sm font-semibold text-[var(--danger-text)] hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-50"
                    @click="clearRemovableSeats"
                >
                    <Trash2 class="size-4" aria-hidden="true" />
                    <span>Kosongkan Grid</span>
                </button>
            </div>
        </div>

        <!-- Legend -->
        <div
            class="flex flex-wrap items-center gap-4 text-xs text-muted-foreground"
            aria-label="Legenda tata letak kursi"
        >
            <div class="inline-flex items-center gap-1.5">
                <span
                    class="inline-flex size-6 items-center justify-center rounded-md border-2 border-[var(--seat-border)] bg-background text-[10px] font-bold text-foreground"
                    aria-hidden="true"
                    >A1</span
                >
                <span>Kursi aktif</span>
            </div>
            <div class="inline-flex items-center gap-1.5">
                <span
                    class="inline-flex size-6 items-center justify-center rounded-md border-2 border-dashed border-[var(--border)] bg-[var(--surface)] text-[var(--text-muted)]"
                    aria-hidden="true"
                >
                    <Ban class="size-3.5" />
                </span>
                <span>Kursi nonaktif</span>
            </div>
            <div class="inline-flex items-center gap-1.5">
                <span
                    class="inline-flex size-6 items-center justify-center rounded-md border-2 border-[var(--seat-held-border)] bg-[var(--warning-bg)] text-[var(--warning-text)]"
                    aria-hidden="true"
                >
                    <Lock class="size-3.5" />
                </span>
                <span>Klaim aktif (terkunci)</span>
            </div>
            <div class="inline-flex items-center gap-1.5">
                <span
                    class="inline-flex size-6 items-center justify-center rounded-md border border-dashed border-border/60 bg-transparent text-muted-foreground"
                    aria-hidden="true"
                >
                    <Plus v-if="!structureLocked" class="size-3" />
                </span>
                <span>Lorong</span>
            </div>
        </div>

        <!-- Grid editor -->
        <div
            class="overflow-x-auto rounded-2xl border border-border/40 bg-background p-4"
        >
            <div class="mx-auto min-w-max space-y-3">
                <div
                    class="mx-auto mb-4 w-full max-w-md rounded-t-2xl border-t-4 border-[var(--primary)] bg-[var(--surface)] py-1.5 text-center text-xs font-bold tracking-wider text-foreground"
                    aria-hidden="true"
                >
                    LAYAR
                </div>

                <!-- Column headers -->
                <div class="flex items-center gap-1.5 pl-10">
                    <span
                        v-for="col in colIndices"
                        :key="`head-${col}`"
                        class="inline-flex min-w-11 justify-center text-xs font-semibold text-muted-foreground tabular-nums"
                    >
                        {{ col }}
                    </span>
                </div>

                <div
                    role="grid"
                    aria-label="Denah tata letak kursi studio"
                    class="space-y-1.5"
                >
                    <div
                        v-for="row in rowIndices"
                        :key="`row-${row}`"
                        role="row"
                        class="flex items-center gap-1.5"
                    >
                        <span
                            class="sticky left-0 z-10 inline-flex min-h-11 w-8 shrink-0 items-center justify-center rounded-md bg-background text-xs font-bold text-foreground tabular-nums"
                            aria-hidden="true"
                        >
                            {{ indexToRowLabel(row) }}
                        </span>

                        <div
                            v-for="col in colIndices"
                            :key="`cell-${row}-${col}`"
                            role="gridcell"
                        >
                            <button
                                v-if="getSeatAt(row, col)"
                                type="button"
                                :aria-label="cellLabel(row, col)"
                                :aria-pressed="getSeatAt(row, col)!.is_enabled"
                                :aria-disabled="
                                    effectiveMode === 'toggle'
                                        ? getSeatAt(row, col)!
                                              .has_active_claim &&
                                          getSeatAt(row, col)!.is_enabled
                                        : getSeatAt(row, col)!
                                              .has_booking_history
                                "
                                :class="[
                                    'inline-flex min-h-11 min-w-11 flex-col items-center justify-center rounded-lg border-2 px-1 text-[11px] font-bold tabular-nums transition-colors',
                                    getSeatAt(row, col)!.has_active_claim
                                        ? 'border-[var(--seat-held-border)] bg-[var(--warning-bg)] text-[var(--warning-text)]'
                                        : getSeatAt(row, col)!.is_enabled
                                          ? 'border-[var(--seat-border)] bg-background text-foreground hover:border-primary hover:bg-[var(--primary-soft-bg)]'
                                          : 'border-dashed border-[var(--border)] bg-[var(--surface)] text-muted-foreground hover:border-foreground',
                                ]"
                                @click="handleCellClick(row, col)"
                            >
                                <Lock
                                    v-if="getSeatAt(row, col)!.has_active_claim"
                                    class="size-3 shrink-0"
                                    aria-hidden="true"
                                />
                                <Ban
                                    v-else-if="!getSeatAt(row, col)!.is_enabled"
                                    class="size-3 shrink-0"
                                    aria-hidden="true"
                                />
                                <span>
                                    {{ getSeatAt(row, col)!.row_label
                                    }}{{ getSeatAt(row, col)!.number }}
                                </span>
                            </button>

                            <button
                                v-else
                                type="button"
                                :aria-label="cellLabel(row, col)"
                                :disabled="
                                    structureLocked ||
                                    effectiveMode === 'toggle'
                                "
                                class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg border border-dashed border-border/50 bg-transparent text-muted-foreground transition-colors hover:border-primary hover:bg-[var(--surface)] hover:text-primary disabled:cursor-default disabled:hover:border-border/50 disabled:hover:bg-transparent disabled:hover:text-muted-foreground"
                                @click="handleCellClick(row, col)"
                            >
                                <Plus
                                    v-if="
                                        effectiveMode === 'structure' &&
                                        !structureLocked
                                    "
                                    class="size-3.5"
                                    aria-hidden="true"
                                />
                                <span v-else class="sr-only">Lorong</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
