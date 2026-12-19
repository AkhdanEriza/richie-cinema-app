<script setup lang="ts">
import { Ban, Bookmark, Check, Lock, X } from '@lucide/vue';
</script>

<template>
    <ul
        aria-label="Legenda status kursi"
        class="flex flex-wrap items-center gap-x-4 gap-y-2.5 text-xs text-foreground"
    >
        <li class="inline-flex items-center gap-2">
            <span
                class="inline-flex size-7 shrink-0 items-center justify-center rounded-md border-2 border-[var(--seat-border)] bg-[var(--bg)]"
                aria-hidden="true"
            />
            <span>Tersedia</span>
        </li>

        <li class="inline-flex items-center gap-2">
            <span
                class="inline-flex size-7 shrink-0 items-center justify-center rounded-md border-2 border-[var(--primary-hover)] bg-[var(--primary)] text-[var(--on-primary)]"
                aria-hidden="true"
            >
                <Check class="size-4" :stroke-width="2.5" />
            </span>
            <span>Dipilih</span>
        </li>

        <li class="inline-flex items-center gap-2">
            <span
                class="seat-held-pattern inline-flex size-7 shrink-0 items-center justify-center rounded-md border-2 border-[var(--seat-held-border)] text-[var(--warning-text)]"
                aria-hidden="true"
            >
                <Lock class="size-3.5" :stroke-width="2.25" />
            </span>
            <span>Dikunci pengguna lain</span>
        </li>

        <li class="inline-flex items-center gap-2">
            <span
                class="inline-flex size-7 shrink-0 items-center justify-center rounded-md border-2 border-[var(--seat-border)] bg-[var(--seat-sold-bg)] text-[var(--seat-sold-icon)]"
                aria-hidden="true"
            >
                <X class="size-4" :stroke-width="2.5" />
            </span>
            <span>Terjual</span>
        </li>

        <li class="inline-flex items-center gap-2">
            <span
                class="inline-flex size-7 shrink-0 items-center justify-center rounded-md border-2 border-dashed border-[var(--border)] bg-[var(--surface)] text-[var(--text-muted)]"
                aria-hidden="true"
            >
                <Ban class="size-3.5" :stroke-width="2.25" />
            </span>
            <span>Tidak tersedia</span>
        </li>

        <li class="inline-flex items-center gap-2">
            <span
                class="inline-flex size-7 shrink-0 items-center justify-center rounded-md border-[3px] border-[var(--success)] bg-[var(--success-bg)] text-[var(--success-text)]"
                aria-hidden="true"
            >
                <Bookmark class="size-3.5" :stroke-width="2.25" />
            </span>
            <span>Milik pesanan kamu</span>
        </li>
    </ul>
</template>
