<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Clapperboard,
    Clock,
    FileQuestion,
    Home,
    RefreshCw,
    ShieldAlert,
    Timer,
} from '@lucide/vue';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { home } from '@/routes';

const props = withDefaults(
    defineProps<{
        status: 403 | 404 | 419 | 429 | 500 | 503;
        title: string;
        description: string;
        badgeLabel: string;
        tone: 'danger' | 'warning' | 'primary';
        retryAfter?: number | null;
        reloadUrl?: string | null;
        showReloadPrimary?: boolean;
        showReloadSecondary?: boolean;
        useFullNavigationHome?: boolean;
    }>(),
    {
        retryAfter: null,
        reloadUrl: null,
        showReloadPrimary: false,
        showReloadSecondary: false,
        useFullNavigationHome: false,
    },
);

const remainingSeconds = ref<number | null>(
    props.retryAfter !== null && props.retryAfter > 0
        ? Math.ceil(props.retryAfter)
        : null,
);

let countdownTimer: ReturnType<typeof setInterval> | null = null;

function stopCountdown(): void {
    if (countdownTimer !== null) {
        clearInterval(countdownTimer);
        countdownTimer = null;
    }
}

function startCountdown(initialSeconds: number | null | undefined): void {
    stopCountdown();

    if (
        initialSeconds === null ||
        initialSeconds === undefined ||
        initialSeconds <= 0
    ) {
        remainingSeconds.value = null;

        return;
    }

    remainingSeconds.value = Math.ceil(initialSeconds);

    countdownTimer = setInterval(() => {
        if (remainingSeconds.value === null || remainingSeconds.value <= 1) {
            remainingSeconds.value = 0;
            stopCountdown();

            return;
        }

        remainingSeconds.value -= 1;
    }, 1000);
}

watch(
    () => props.retryAfter,
    (nextValue) => {
        startCountdown(nextValue);
    },
);

onMounted(() => {
    startCountdown(props.retryAfter);
});

onUnmounted(() => {
    stopCountdown();
});

const formattedCountdown = computed(() => {
    if (remainingSeconds.value === null) {
        return null;
    }

    if (remainingSeconds.value <= 0) {
        return 'Kamu sudah bisa mencoba lagi sekarang.';
    }

    const minutes = Math.floor(remainingSeconds.value / 60);
    const seconds = remainingSeconds.value % 60;

    if (minutes > 0 && seconds > 0) {
        return `Coba lagi dalam ${minutes} menit ${seconds} detik.`;
    }

    if (minutes > 0) {
        return `Coba lagi dalam ${minutes} menit.`;
    }

    return `Coba lagi dalam ${seconds} detik.`;
});

const badgeClasses = computed(() => {
    if (props.tone === 'danger') {
        return 'bg-[var(--danger-bg)] text-[var(--danger-text)] border border-[var(--danger)]/25';
    }

    if (props.tone === 'warning') {
        return 'bg-[var(--warning-bg)] text-[var(--warning-text)] border border-[var(--seat-held-border)]/25';
    }

    return 'bg-[var(--primary-soft-bg)] text-[var(--primary-soft-text)] border border-primary/25';
});

const statusIcon = computed(() => {
    switch (props.status) {
        case 403:
            return ShieldAlert;
        case 404:
            return FileQuestion;
        case 419:
            return Clock;
        case 429:
            return Timer;
        case 500:
        case 503:
        default:
            return AlertTriangle;
    }
});

function reloadPage(): void {
    if (props.reloadUrl) {
        window.location.assign(props.reloadUrl);

        return;
    }

    window.location.reload();
}
</script>

<template>
    <div
        class="flex min-h-svh flex-col bg-background text-foreground selection:bg-[var(--primary-soft-bg)] selection:text-[var(--primary-soft-text)]"
    >
        <a
            href="#main-content"
            class="sr-only focus:not-sr-only focus:fixed focus:top-4 focus:left-4 focus:z-50 focus:rounded-md focus:bg-primary focus:px-4 focus:py-2.5 focus:text-sm focus:font-medium focus:text-primary-foreground"
        >
            Lewati ke konten
        </a>

        <header class="border-b border-border/30 bg-background">
            <div
                class="mx-auto flex w-full max-w-[1200px] items-center justify-between px-4 py-3 sm:px-6"
            >
                <a
                    v-if="useFullNavigationHome"
                    :href="home().url"
                    class="inline-flex min-h-11 items-center gap-2.5 rounded-lg px-2 py-1 text-foreground transition-colors hover:text-primary"
                >
                    <span
                        class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-[var(--primary-soft-bg)] text-primary"
                        aria-hidden="true"
                    >
                        <Clapperboard class="size-5" />
                    </span>
                    <span class="leading-tight">
                        <span class="block text-base font-bold tracking-tight">
                            Richie Cinema
                        </span>
                        <span class="block text-xs text-muted-foreground">
                            Cek jadwal, pilih kursi, langsung nonton.
                        </span>
                    </span>
                </a>
                <Link
                    v-else
                    :href="home()"
                    class="inline-flex min-h-11 items-center gap-2.5 rounded-lg px-2 py-1 text-foreground transition-colors hover:text-primary"
                >
                    <span
                        class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-[var(--primary-soft-bg)] text-primary"
                        aria-hidden="true"
                    >
                        <Clapperboard class="size-5" />
                    </span>
                    <span class="leading-tight">
                        <span class="block text-base font-bold tracking-tight">
                            Richie Cinema
                        </span>
                        <span class="block text-xs text-muted-foreground">
                            Cek jadwal, pilih kursi, langsung nonton.
                        </span>
                    </span>
                </Link>
            </div>
        </header>

        <main
            id="main-content"
            tabindex="-1"
            class="flex flex-1 items-center justify-center px-4 py-8 outline-none sm:px-6 sm:py-12"
        >
            <section
                aria-labelledby="error-page-heading"
                class="w-full max-w-2xl overflow-hidden rounded-2xl border border-border/50 bg-card shadow-sm"
            >
                <div class="grid md:grid-cols-[200px_1fr]">
                    <div
                        class="flex flex-col justify-between gap-4 border-b border-dashed border-border/50 bg-[var(--surface)] p-6 md:border-r md:border-b-0 md:p-8"
                    >
                        <div class="space-y-3">
                            <span
                                class="inline-flex items-center gap-1.5 rounded-md px-2.5 py-1 text-xs font-semibold"
                                :class="badgeClasses"
                            >
                                <component
                                    :is="statusIcon"
                                    class="size-3.5 shrink-0"
                                    aria-hidden="true"
                                />
                                <span>{{ badgeLabel }}</span>
                            </span>

                            <p
                                class="text-4xl font-bold tracking-tight text-foreground tabular-nums sm:text-5xl"
                            >
                                {{ status }}
                            </p>
                        </div>

                        <p
                            class="text-xs leading-relaxed text-muted-foreground"
                        >
                            Kode status halaman
                        </p>
                    </div>

                    <div class="flex flex-col justify-between gap-6 p-6 sm:p-8">
                        <div class="space-y-3">
                            <h1
                                id="error-page-heading"
                                class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl"
                            >
                                {{ title }}
                            </h1>
                            <p
                                class="max-w-prose text-base leading-relaxed text-muted-foreground"
                            >
                                {{ description }}
                            </p>

                            <div
                                v-if="formattedCountdown"
                                role="status"
                                aria-live="polite"
                                class="inline-flex items-center gap-2 rounded-lg border border-[var(--seat-held-border)]/30 bg-[var(--warning-bg)] px-3.5 py-2 text-sm font-medium text-[var(--warning-text)] tabular-nums"
                            >
                                <Timer
                                    class="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                <span>{{ formattedCountdown }}</span>
                            </div>
                        </div>

                        <div
                            class="flex flex-col gap-3 pt-2 sm:flex-row sm:flex-wrap"
                        >
                            <button
                                v-if="showReloadPrimary"
                                type="button"
                                class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)]"
                                @click="reloadPage"
                            >
                                <RefreshCw
                                    class="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                <span>Muat Ulang Halaman</span>
                            </button>

                            <a
                                v-if="useFullNavigationHome"
                                :href="home().url"
                                :class="
                                    showReloadPrimary
                                        ? 'inline-flex min-h-11 items-center justify-center gap-2 rounded-lg border border-border bg-background px-5 py-2.5 text-sm font-semibold text-foreground transition-colors hover:bg-[var(--surface)]'
                                        : 'inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)]'
                                "
                            >
                                <Home
                                    class="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                <span>Kembali ke Beranda</span>
                            </a>
                            <Link
                                v-else
                                :href="home()"
                                :class="
                                    showReloadPrimary
                                        ? 'inline-flex min-h-11 items-center justify-center gap-2 rounded-lg border border-border bg-background px-5 py-2.5 text-sm font-semibold text-foreground transition-colors hover:bg-[var(--surface)]'
                                        : 'inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)]'
                                "
                            >
                                <Home
                                    class="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                <span>Kembali ke Beranda</span>
                            </Link>

                            <button
                                v-if="showReloadSecondary"
                                type="button"
                                class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg border border-border bg-background px-5 py-2.5 text-sm font-semibold text-foreground transition-colors hover:bg-[var(--surface)]"
                                @click="reloadPage"
                            >
                                <RefreshCw
                                    class="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                <span>Coba Muat Ulang</span>
                            </button>
                        </div>
                    </div>
                </div>
            </section>
        </main>

        <footer class="border-t border-border/30 bg-background">
            <div
                class="mx-auto flex w-full max-w-[1200px] items-center justify-between px-4 py-4 text-xs text-muted-foreground sm:px-6"
            >
                <p>Richie Cinema. Cek jadwal, pilih kursi, langsung nonton.</p>
            </div>
        </footer>
    </div>
</template>
