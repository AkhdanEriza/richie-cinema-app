<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { Clapperboard, History, LogOut, ScanLine, Store } from '@lucide/vue';
import { computed, nextTick, onUnmounted, ref } from 'vue';
import DemoBanner from '@/components/DemoBanner.vue';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { logout } from '@/routes';
import {
    dashboard as validatorDashboard,
    history as validatorHistory,
} from '@/routes/validator';
import type { ValidatorCinemaSummary } from '@/types/validator';

const page = usePage();
const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();

const cinema = computed(
    () => (page.props.cinema as ValidatorCinemaSummary | undefined) ?? null,
);
const authUser = computed(() => page.props.auth?.user ?? null);
const routeAnnouncement = ref('');

const removeNavigateListener = router.on('navigate', async () => {
    await nextTick();
    const heading = document.querySelector<HTMLElement>('#main-content h1');
    if (heading) {
        routeAnnouncement.value = heading.textContent?.trim() ?? '';
    }
});

onUnmounted(() => {
    removeNavigateListener();
});

const navItems = computed(() => [
    {
        label: 'Pindai Tiket',
        href: validatorDashboard(),
        active: isCurrentUrl(validatorDashboard()),
        icon: ScanLine,
    },
    {
        label: 'Riwayat',
        href: validatorHistory(),
        active: isCurrentOrParentUrl(validatorHistory()),
        icon: History,
    },
]);

function handleLogout(): void {
    router.post(logout());
}
</script>

<template>
    <div
        class="flex min-h-svh flex-col bg-background text-foreground selection:bg-[var(--primary-soft-bg)] selection:text-[var(--primary-soft-text)]"
    >
        <a
            href="#main-content"
            class="sr-only focus:not-sr-only focus:fixed focus:top-4 focus:left-4 focus:z-50 focus:rounded-md focus:bg-primary focus:px-4 focus:py-2.5 focus:text-sm focus:font-semibold focus:text-primary-foreground"
        >
            Lewati ke konten
        </a>

        <div class="sr-only" role="status" aria-live="polite">
            {{ routeAnnouncement }}
        </div>

        <DemoBanner />

        <header class="border-b border-border/40 bg-background">
            <div
                class="mx-auto flex w-full max-w-[1040px] flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-6"
            >
                <div class="flex min-w-0 items-center gap-3">
                    <Link
                        :href="validatorDashboard()"
                        class="inline-flex min-h-11 min-w-0 items-center gap-2.5 rounded-lg px-1 py-1 text-foreground transition-colors hover:text-primary"
                    >
                        <span
                            class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-[var(--primary-soft-bg)] text-primary"
                            aria-hidden="true"
                        >
                            <Clapperboard class="size-5" />
                        </span>
                        <span class="min-w-0 leading-tight">
                            <span
                                class="block truncate text-sm font-bold tracking-tight sm:text-base"
                            >
                                Petugas Pintu
                            </span>
                            <span
                                v-if="cinema"
                                class="flex items-center gap-1 truncate text-xs text-muted-foreground"
                            >
                                <Store
                                    class="size-3.5 shrink-0"
                                    aria-hidden="true"
                                />
                                <span class="truncate">{{ cinema.name }}</span>
                            </span>
                        </span>
                    </Link>
                </div>

                <div class="flex items-center gap-2 sm:gap-3">
                    <nav
                        aria-label="Navigasi petugas"
                        class="flex items-center gap-1"
                    >
                        <Link
                            v-for="item in navItems"
                            :key="item.label"
                            :href="item.href"
                            :aria-current="item.active ? 'page' : undefined"
                            :class="
                                item.active
                                    ? 'inline-flex min-h-11 items-center gap-2 border-b-2 border-primary px-3 text-sm font-bold text-primary'
                                    : 'inline-flex min-h-11 items-center gap-2 border-b-2 border-transparent px-3 text-sm font-medium text-muted-foreground transition-colors hover:text-foreground'
                            "
                        >
                            <component
                                :is="item.icon"
                                class="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            <span>{{ item.label }}</span>
                        </Link>
                    </nav>

                    <span
                        v-if="authUser"
                        class="hidden text-xs font-medium text-muted-foreground md:inline"
                    >
                        {{ authUser.name }}
                    </span>

                    <button
                        type="button"
                        class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-lg border border-border/60 bg-background px-3 text-sm font-semibold text-foreground transition-colors hover:bg-[var(--surface)]"
                        @click="handleLogout"
                    >
                        <LogOut class="size-4 shrink-0" aria-hidden="true" />
                        <span>Keluar</span>
                    </button>
                </div>
            </div>
        </header>

        <main
            id="main-content"
            tabindex="-1"
            class="mx-auto w-full max-w-[1040px] flex-1 px-4 py-5 outline-none sm:px-6 sm:py-8"
        >
            <slot />
        </main>
    </div>
</template>
