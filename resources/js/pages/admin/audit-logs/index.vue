<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ArrowDownUp, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import ErrorState from '@/components/ErrorState.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import SkeletonBlock from '@/components/SkeletonBlock.vue';
import { formatDateTimeWib } from '@/composables/useFormatters';
import { index as auditLogsIndex } from '@/routes/admin/audit-logs';
import type {
    AdminAuditCategory,
    AdminAuditLogFilters,
    AdminAuditLogItem,
    AdminCinemaOption,
    AdminPageContext,
    AdminPaginated,
} from '@/types/admin';

const props = defineProps<{
    audit_logs: AdminPaginated<AdminAuditLogItem>;
    filters: AdminAuditLogFilters;
    categories: AdminAuditCategory[];
    cinemas: AdminCinemaOption[];
    admin: AdminPageContext;
}>();

const eventInput = ref(props.filters.event ?? '');
const actorInput = ref(props.filters.actor ?? '');
const fromInput = ref(props.filters.from ?? '');
const toInput = ref(props.filters.to ?? '');
const localFilters = ref<AdminAuditLogFilters>({ ...props.filters });
const loading = ref(false);
const hasError = ref(false);
const lastQuery = ref<Record<string, string | number>>({});

const canFilterCategory = computed(() => props.categories.length > 1);
const hasActiveFilters = computed(
    () =>
        (canFilterCategory.value && Boolean(props.filters.category)) ||
        Boolean(props.filters.event) ||
        Boolean(props.filters.actor) ||
        Boolean(props.filters.cinema) ||
        Boolean(props.filters.from) ||
        Boolean(props.filters.to),
);

watch(
    () => props.filters,
    (next) => {
        localFilters.value = { ...next };
        eventInput.value = next.event ?? '';
        actorInput.value = next.actor ?? '';
        fromInput.value = next.from ?? '';
        toInput.value = next.to ?? '';
    },
);

function buildQuery(
    overrides: Partial<AdminAuditLogFilters> & { page?: number },
): Record<string, string | number> {
    const merged: AdminAuditLogFilters = {
        ...localFilters.value,
        event:
            overrides.event !== undefined
                ? overrides.event
                : eventInput.value.trim() || null,
        actor:
            overrides.actor !== undefined
                ? overrides.actor
                : actorInput.value.trim() || null,
        from:
            overrides.from !== undefined
                ? overrides.from
                : fromInput.value || null,
        to: overrides.to !== undefined ? overrides.to : toInput.value || null,
        ...(overrides.category !== undefined
            ? { category: overrides.category }
            : {}),
        ...(overrides.cinema !== undefined ? { cinema: overrides.cinema } : {}),
        ...(overrides.sort !== undefined ? { sort: overrides.sort } : {}),
        ...(overrides.direction !== undefined
            ? { direction: overrides.direction }
            : {}),
        ...(overrides.per_page !== undefined
            ? { per_page: overrides.per_page }
            : {}),
    };
    localFilters.value = merged;

    const query: Record<string, string | number> = {};
    if (canFilterCategory.value && merged.category) {
        query.category = merged.category;
    }
    if (merged.event) {
        query.event = merged.event;
    }
    if (merged.actor) {
        query.actor = merged.actor;
    }
    if (props.cinemas.length > 0 && merged.cinema) {
        query.cinema = merged.cinema;
    }
    if (merged.from) {
        query.from = merged.from;
    }
    if (merged.to) {
        query.to = merged.to;
    }
    if (merged.sort !== 'occurred_at') {
        query.sort = merged.sort;
    }
    if (merged.direction !== 'desc') {
        query.direction = merged.direction;
    }
    if (merged.per_page !== 20) {
        query.per_page = merged.per_page;
    }
    const page = overrides.page ?? 1;
    if (page > 1) {
        query.page = page;
    }

    return query;
}

function visit(query: Record<string, string | number>): void {
    lastQuery.value = query;
    hasError.value = false;

    router.get(auditLogsIndex({ query }), undefined, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onStart: () => {
            loading.value = true;
        },
        onFinish: () => {
            loading.value = false;
        },
        onError: () => {
            hasError.value = true;
        },
        onHttpException: () => {
            hasError.value = true;

            return false;
        },
        onNetworkError: () => {
            hasError.value = true;

            return false;
        },
    });
}

function submitFilters(): void {
    visit(
        buildQuery({
            event: eventInput.value.trim() || null,
            actor: actorInput.value.trim() || null,
            from: fromInput.value || null,
            to: toInput.value || null,
            page: 1,
        }),
    );
}

function resetFilters(): void {
    eventInput.value = '';
    actorInput.value = '';
    fromInput.value = '';
    toInput.value = '';
    localFilters.value = {
        category: canFilterCategory.value ? null : 'data',
        event: null,
        actor: null,
        cinema: null,
        from: null,
        to: null,
        sort: 'occurred_at',
        direction: 'desc',
        per_page: 20,
    };
    visit({});
}

function toggleSort(column: AdminAuditLogFilters['sort']): void {
    const nextDirection =
        localFilters.value.sort === column &&
        localFilters.value.direction === 'asc'
            ? 'desc'
            : 'asc';
    visit(buildQuery({ sort: column, direction: nextDirection, page: 1 }));
}

function ariaSortFor(
    column: AdminAuditLogFilters['sort'],
): 'ascending' | 'descending' | 'none' {
    if (props.filters.sort !== column) {
        return 'none';
    }

    return props.filters.direction === 'asc' ? 'ascending' : 'descending';
}

function categoryLabel(category: AdminAuditCategory): string {
    switch (category) {
        case 'auth':
            return 'Autentikasi';
        case 'security':
            return 'Keamanan';
        case 'payment':
            return 'Pembayaran';
        default:
            return 'Data';
    }
}
</script>

<template>
    <Head title="Audit Log" />

    <div class="space-y-5">
        <div>
            <h1
                class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl"
            >
                Audit Log
            </h1>
            <p class="mt-1 text-sm text-muted-foreground">
                Jejak aktivitas hanya-baca tanpa rahasia.
                <template v-if="!canFilterCategory">
                    Admin Bioskop hanya melihat kategori Data pada bioskop
                    penugasan.
                </template>
            </p>
        </div>

        <form
            role="search"
            class="space-y-3 rounded-2xl border border-border/40 bg-[var(--surface)] p-4"
            @submit.prevent="submitFilters"
        >
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div v-if="canFilterCategory" class="space-y-1">
                    <label
                        for="audit-category"
                        class="block text-xs font-semibold text-foreground"
                    >
                        Kategori
                    </label>
                    <select
                        id="audit-category"
                        :value="filters.category ?? ''"
                        class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground"
                        @change="
                            visit(
                                buildQuery({
                                    category:
                                        (($event.target as HTMLSelectElement)
                                            .value as AdminAuditCategory) ||
                                        null,
                                    page: 1,
                                }),
                            )
                        "
                    >
                        <option value="">Semua Kategori</option>
                        <option
                            v-for="cat in categories"
                            :key="cat"
                            :value="cat"
                        >
                            {{ categoryLabel(cat) }}
                        </option>
                    </select>
                </div>

                <div class="space-y-1">
                    <label
                        for="audit-event"
                        class="block text-xs font-semibold text-foreground"
                    >
                        Peristiwa
                    </label>
                    <input
                        id="audit-event"
                        v-model="eventInput"
                        type="text"
                        maxlength="60"
                        placeholder="mis. data.showtime_created"
                        class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground placeholder:text-muted-foreground"
                    />
                </div>

                <div class="space-y-1">
                    <label
                        for="audit-actor"
                        class="block text-xs font-semibold text-foreground"
                    >
                        ULID Aktor
                    </label>
                    <input
                        id="audit-actor"
                        v-model="actorInput"
                        type="text"
                        maxlength="26"
                        placeholder="26 karakter ULID"
                        class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground placeholder:text-muted-foreground"
                    />
                </div>

                <div v-if="cinemas.length > 0" class="space-y-1">
                    <label
                        for="audit-cinema"
                        class="block text-xs font-semibold text-foreground"
                    >
                        Bioskop
                    </label>
                    <select
                        id="audit-cinema"
                        :value="filters.cinema ?? ''"
                        class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground"
                        @change="
                            visit(
                                buildQuery({
                                    cinema:
                                        ($event.target as HTMLSelectElement)
                                            .value || null,
                                    page: 1,
                                }),
                            )
                        "
                    >
                        <option value="">Semua Bioskop</option>
                        <option
                            v-for="cinema in cinemas"
                            :key="cinema.slug"
                            :value="cinema.slug"
                        >
                            {{ cinema.name }}
                        </option>
                    </select>
                </div>
            </div>

            <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                <div class="grid flex-1 grid-cols-1 gap-3 sm:grid-cols-3">
                    <div class="space-y-1">
                        <label
                            for="audit-from"
                            class="block text-xs font-semibold text-foreground"
                        >
                            Dari tanggal (WIB)
                        </label>
                        <input
                            id="audit-from"
                            v-model="fromInput"
                            type="date"
                            class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground tabular-nums"
                        />
                    </div>

                    <div class="space-y-1">
                        <label
                            for="audit-to"
                            class="block text-xs font-semibold text-foreground"
                        >
                            Sampai tanggal (WIB)
                        </label>
                        <input
                            id="audit-to"
                            v-model="toInput"
                            type="date"
                            class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground tabular-nums"
                        />
                    </div>

                    <div class="space-y-1">
                        <label
                            for="audit-per-page"
                            class="block text-xs font-semibold text-foreground"
                        >
                            Per halaman
                        </label>
                        <select
                            id="audit-per-page"
                            :value="filters.per_page"
                            class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground tabular-nums"
                            @change="
                                visit(
                                    buildQuery({
                                        per_page: Number(
                                            ($event.target as HTMLSelectElement)
                                                .value,
                                        ),
                                        page: 1,
                                    }),
                                )
                            "
                        >
                            <option :value="10">10</option>
                            <option :value="20">20</option>
                            <option :value="50">50</option>
                        </select>
                    </div>
                </div>

                <div class="flex gap-2">
                    <button
                        type="submit"
                        class="inline-flex min-h-11 items-center justify-center rounded-lg bg-primary px-4 text-sm font-semibold text-primary-foreground hover:bg-[var(--primary-hover)]"
                    >
                        Terapkan
                    </button>
                    <button
                        v-if="hasActiveFilters"
                        type="button"
                        class="inline-flex min-h-11 items-center justify-center gap-1 rounded-lg border border-border/60 bg-background px-3 text-sm font-semibold text-foreground hover:bg-[var(--surface)]"
                        @click="resetFilters"
                    >
                        <X class="size-4" aria-hidden="true" />
                        <span>Reset</span>
                    </button>
                </div>
            </div>
        </form>

        <SkeletonBlock v-if="loading" variant="cinema-list" :count="4" />

        <ErrorState
            v-else-if="hasError"
            title="Gagal memuat audit log"
            description="Terjadi kendala saat memuat catatan audit. Coba muat ulang sekarang."
            @retry="visit(lastQuery)"
        />

        <template v-else-if="audit_logs.data.length > 0">
            <!-- Mobile Cards -->
            <div class="space-y-3 md:hidden">
                <article
                    v-for="(item, idx) in audit_logs.data"
                    :key="`${item.occurred_at}-${item.event}-${idx}`"
                    class="space-y-2.5 rounded-2xl border border-border/40 bg-background p-4"
                >
                    <div class="flex items-start justify-between gap-2">
                        <p class="text-sm font-bold break-all text-foreground">
                            {{ item.event }}
                        </p>
                        <span
                            class="shrink-0 rounded-md bg-[var(--neutral-bg)] px-2 py-0.5 text-xs font-semibold text-[var(--neutral-text)]"
                        >
                            {{ categoryLabel(item.category) }}
                        </span>
                    </div>

                    <p class="text-xs text-muted-foreground tabular-nums">
                        {{ formatDateTimeWib(item.occurred_at) }}
                    </p>

                    <p class="text-xs text-foreground">
                        {{ item.actor?.name ?? 'Sistem' }}
                        <template v-if="item.cinema">
                            , {{ item.cinema.name }}
                        </template>
                    </p>

                    <details
                        v-if="item.metadata_text"
                        class="rounded-lg border border-border/30 bg-[var(--surface)] p-2.5 text-xs"
                    >
                        <summary class="min-h-7 font-semibold text-foreground">
                            Lihat metadata
                        </summary>
                        <pre
                            class="mt-2 overflow-x-auto break-words whitespace-pre-wrap text-foreground"
                            >{{ item.metadata_text }}</pre>
                    </details>
                </article>
            </div>

            <!-- Desktop Table -->
            <div
                class="hidden overflow-x-auto rounded-2xl border border-border/40 bg-background md:block"
            >
                <table class="w-full border-collapse text-left text-sm">
                    <caption class="sr-only">
                        Daftar catatan audit Richie Cinema
                    </caption>
                    <thead>
                        <tr
                            class="border-b border-border/40 bg-[var(--surface)] text-xs font-semibold text-muted-foreground"
                        >
                            <th
                                scope="col"
                                :aria-sort="ariaSortFor('occurred_at')"
                                class="px-4 py-3"
                            >
                                <button
                                    type="button"
                                    class="inline-flex min-h-11 items-center gap-1.5 font-semibold text-foreground hover:text-primary"
                                    @click="toggleSort('occurred_at')"
                                >
                                    <span>Waktu (WIB)</span>
                                    <ArrowDownUp
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />
                                </button>
                            </th>
                            <th
                                scope="col"
                                :aria-sort="ariaSortFor('category')"
                                class="px-4 py-3"
                            >
                                <button
                                    type="button"
                                    class="inline-flex min-h-11 items-center gap-1.5 font-semibold text-foreground hover:text-primary"
                                    @click="toggleSort('category')"
                                >
                                    <span>Kategori</span>
                                    <ArrowDownUp
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />
                                </button>
                            </th>
                            <th
                                scope="col"
                                :aria-sort="ariaSortFor('event')"
                                class="px-4 py-3"
                            >
                                <button
                                    type="button"
                                    class="inline-flex min-h-11 items-center gap-1.5 font-semibold text-foreground hover:text-primary"
                                    @click="toggleSort('event')"
                                >
                                    <span>Peristiwa</span>
                                    <ArrowDownUp
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />
                                </button>
                            </th>
                            <th scope="col" class="px-4 py-3">
                                Aktor & Bioskop
                            </th>
                            <th scope="col" class="px-4 py-3">Metadata</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/30">
                        <tr
                            v-for="(item, idx) in audit_logs.data"
                            :key="`${item.occurred_at}-${item.event}-${idx}`"
                            class="align-top hover:bg-[var(--surface)]/50"
                        >
                            <td
                                class="px-4 py-3 text-xs whitespace-nowrap text-foreground tabular-nums"
                            >
                                {{ formatDateTimeWib(item.occurred_at) }}
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span
                                    class="rounded-md bg-[var(--neutral-bg)] px-2 py-0.5 text-xs font-semibold text-[var(--neutral-text)]"
                                >
                                    {{ categoryLabel(item.category) }}
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-semibold text-foreground">
                                    {{ item.event }}
                                </p>
                                <p
                                    v-if="item.subject_type"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ item.subject_type }}
                                </p>
                            </td>
                            <td class="px-4 py-3 text-xs">
                                <p class="font-semibold text-foreground">
                                    {{ item.actor?.name ?? 'Sistem' }}
                                </p>
                                <p
                                    v-if="item.cinema"
                                    class="text-muted-foreground"
                                >
                                    {{ item.cinema.name }}
                                </p>
                                <p
                                    v-if="item.ip_address"
                                    class="text-muted-foreground tabular-nums"
                                >
                                    IP: {{ item.ip_address }}
                                </p>
                            </td>
                            <td class="px-4 py-3 text-xs">
                                <details v-if="item.metadata_text">
                                    <summary
                                        class="font-semibold text-primary hover:underline"
                                    >
                                        Lihat detail
                                    </summary>
                                    <pre
                                        class="mt-2 max-w-md overflow-x-auto rounded-lg border border-border/30 bg-[var(--surface)] p-2 break-words whitespace-pre-wrap text-foreground"
                                        >{{ item.metadata_text }}</pre>
                                </details>
                                <span v-else class="text-muted-foreground">
                                    Tidak ada
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationBar
                :meta="audit_logs.meta"
                @change="(page) => visit(buildQuery({ page }))"
            />
        </template>

        <EmptyState
            v-else
            :title="
                hasActiveFilters
                    ? 'Tidak ada log yang cocok'
                    : 'Belum ada catatan audit'
            "
            :description="
                hasActiveFilters
                    ? 'Coba ubah rentang tanggal atau filter peristiwa.'
                    : 'Catatan perubahan data dan keamanan akan muncul di sini.'
            "
            :action-label="hasActiveFilters ? 'Hapus Filter' : undefined"
            @action="resetFilters"
        />
    </div>
</template>
