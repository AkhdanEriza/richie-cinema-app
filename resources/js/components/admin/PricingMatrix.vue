<script setup lang="ts">
import { AlertCircle } from '@lucide/vue';
import { formatRupiah, formatStudioType } from '@/composables/useFormatters';
import type { DayType } from '@/types/admin';
import type { StudioType } from '@/types/catalog';

interface EditableRule {
    studio_type: StudioType;
    day_type: DayType;
    price: number | '';
}

const props = withDefaults(
    defineProps<{
        rules: EditableRule[];
        errors: Record<string, string>;
        priceMin: number;
        priceMax: number;
        disabled?: boolean;
    }>(),
    {
        disabled: false,
    },
);

const emit = defineEmits<{
    'update:price': [index: number, value: number | ''];
}>();

const studioTypes: StudioType[] = ['regular', 'premier', 'large_screen'];
const dayTypes: Array<{ key: DayType; label: string; hint: string }> = [
    { key: 'weekday', label: 'Hari Kerja', hint: 'Senin sampai Jumat' },
    { key: 'weekend', label: 'Akhir Pekan', hint: 'Sabtu dan Minggu' },
];

function ruleIndexFor(studioType: StudioType, dayType: DayType): number {
    return props.rules.findIndex(
        (rule) => rule.studio_type === studioType && rule.day_type === dayType,
    );
}

function inputIdFor(studioType: StudioType, dayType: DayType): string {
    return `pricing-${studioType}-${dayType}`;
}

function errorFor(index: number): string | undefined {
    if (index < 0) {
        return undefined;
    }

    return props.errors[`rules.${index}.price`];
}

function handleInput(index: number, event: Event): void {
    const raw = (event.target as HTMLInputElement).value.trim();
    if (raw === '') {
        emit('update:price', index, '');
        return;
    }

    const parsed = Number(raw);
    emit(
        'update:price',
        index,
        Number.isFinite(parsed) && Number.isInteger(parsed) ? parsed : '',
    );
}
</script>

<template>
    <div
        class="overflow-x-auto rounded-2xl border border-border/40 bg-background"
    >
        <table class="w-full border-collapse text-left text-sm">
            <caption class="sr-only">
                Matriks harga tiket berdasarkan tipe studio dan jenis hari
            </caption>
            <thead>
                <tr
                    class="border-b border-border/40 bg-[var(--surface)] text-xs font-semibold text-foreground"
                >
                    <th scope="col" class="px-4 py-3.5">Tipe Studio</th>
                    <th
                        v-for="day in dayTypes"
                        :key="day.key"
                        scope="col"
                        class="px-4 py-3.5"
                    >
                        <span class="block">{{ day.label }}</span>
                        <span class="font-normal text-muted-foreground">
                            {{ day.hint }}
                        </span>
                    </th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border/30">
                <tr v-for="studioType in studioTypes" :key="studioType">
                    <th
                        scope="row"
                        class="px-4 py-4 align-top font-bold whitespace-nowrap text-foreground"
                    >
                        {{ formatStudioType(studioType) }}
                    </th>

                    <td
                        v-for="day in dayTypes"
                        :key="`${studioType}-${day.key}`"
                        class="min-w-48 px-4 py-4 align-top"
                    >
                        <template
                            v-if="ruleIndexFor(studioType, day.key) !== -1"
                        >
                            <div class="space-y-1.5">
                                <label
                                    :for="inputIdFor(studioType, day.key)"
                                    class="sr-only"
                                >
                                    Harga {{ formatStudioType(studioType) }}
                                    {{ day.label }}
                                </label>
                                <div class="relative flex items-center">
                                    <span
                                        class="pointer-events-none absolute left-3 text-sm font-semibold text-muted-foreground"
                                        aria-hidden="true"
                                    >
                                        Rp
                                    </span>
                                    <input
                                        :id="inputIdFor(studioType, day.key)"
                                        :value="
                                            rules[
                                                ruleIndexFor(
                                                    studioType,
                                                    day.key,
                                                )
                                            ].price
                                        "
                                        type="number"
                                        inputmode="numeric"
                                        step="1"
                                        :min="priceMin"
                                        :max="priceMax"
                                        :disabled="disabled"
                                        placeholder="Opsional"
                                        :aria-invalid="
                                            errorFor(
                                                ruleIndexFor(
                                                    studioType,
                                                    day.key,
                                                ),
                                            )
                                                ? 'true'
                                                : undefined
                                        "
                                        :aria-describedby="
                                            errorFor(
                                                ruleIndexFor(
                                                    studioType,
                                                    day.key,
                                                ),
                                            )
                                                ? `${inputIdFor(studioType, day.key)}-error`
                                                : `${inputIdFor(studioType, day.key)}-preview`
                                        "
                                        :class="[
                                            'min-h-11 w-full rounded-lg border bg-background pr-3 pl-9 text-sm font-semibold text-foreground tabular-nums focus:border-primary disabled:cursor-not-allowed disabled:opacity-50',
                                            errorFor(
                                                ruleIndexFor(
                                                    studioType,
                                                    day.key,
                                                ),
                                            )
                                                ? 'border-[var(--danger)]'
                                                : 'border-border/60',
                                        ]"
                                        @input="
                                            handleInput(
                                                ruleIndexFor(
                                                    studioType,
                                                    day.key,
                                                ),
                                                $event,
                                            )
                                        "
                                    />
                                </div>

                                <p
                                    v-if="
                                        errorFor(
                                            ruleIndexFor(studioType, day.key),
                                        )
                                    "
                                    :id="`${inputIdFor(studioType, day.key)}-error`"
                                    role="alert"
                                    class="flex items-start gap-1 text-xs font-medium text-[var(--danger-text)]"
                                >
                                    <AlertCircle
                                        class="mt-0.5 size-3.5 shrink-0"
                                        aria-hidden="true"
                                    />
                                    <span>{{
                                        errorFor(
                                            ruleIndexFor(studioType, day.key),
                                        )
                                    }}</span>
                                </p>
                                <p
                                    v-else
                                    :id="`${inputIdFor(studioType, day.key)}-preview`"
                                    class="text-xs text-muted-foreground tabular-nums"
                                >
                                    {{
                                        rules[ruleIndexFor(studioType, day.key)]
                                            .price !== ''
                                            ? formatRupiah(
                                                  Number(
                                                      rules[
                                                          ruleIndexFor(
                                                              studioType,
                                                              day.key,
                                                          )
                                                      ].price,
                                                  ),
                                              )
                                            : 'Belum diisi'
                                    }}
                                </p>
                            </div>
                        </template>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
