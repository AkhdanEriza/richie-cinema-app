<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    Armchair,
    Banknote,
    Building2,
    CalendarClock,
    Clapperboard,
    Film as FilmIcon,
    LogOut,
    Menu,
    PanelLeftClose,
    PanelLeftOpen,
    Settings,
    Store,
} from '@lucide/vue';
import { computed, nextTick, onUnmounted, ref } from 'vue';
import DemoBanner from '@/components/DemoBanner.vue';
import FlashMessages from '@/components/admin/FlashMessages.vue';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { home, logout } from '@/routes';
import { index as adminCinemasIndex } from '@/routes/admin/cinemas';
import { index as adminFilmsIndex } from '@/routes/admin/films';
import { index as adminPricingRulesIndex } from '@/routes/admin/pricing-rules';
import { index as adminShowtimesIndex } from '@/routes/admin/showtimes';
import { index as adminStudiosIndex } from '@/routes/admin/studios';
import { edit as settingsProfileEdit } from '@/routes/settings/profile';
import type { AdminPageContext } from '@/types/admin';

const page = usePage();
const { isCurrentOrParentUrl } = useCurrentUrl();

const authUser = computed(() => page.props.auth?.user ?? null);
const adminContext = computed(
    () => (page.props.admin as AdminPageContext | undefined) ?? null,
);

const sidebarCollapsed = ref(false);
const mobileDrawerOpen = ref(false);
const mobileMenuButtonRef = ref<HTMLButtonElement | null>(null);
const routeAnnouncement = ref('');

const removeNavigateListener = router.on('navigate', async () => {
    mobileDrawerOpen.value = false;
    await nextTick();
    const heading = document.querySelector<HTMLElement>(
        '#admin-main-content h1',
    );
    if (heading) {
        routeAnnouncement.value = heading.textContent?.trim() ?? '';
    }
});

onUnmounted(() => {
    removeNavigateListener();
});

const masterNavItems = computed(() => [
    {
        label: 'Film',
        href: adminFilmsIndex(),
        active: isCurrentOrParentUrl(adminFilmsIndex()),
        icon: FilmIcon,
    },
    {
        label: 'Bioskop',
        href: adminCinemasIndex(),
        active: isCurrentOrParentUrl(adminCinemasIndex()),
        icon: Building2,
    },
    {
        label: 'Studio & Kursi',
        href: adminStudiosIndex(),
        active: isCurrentOrParentUrl(adminStudiosIndex()),
        icon: Armchair,
    },
    {
        label: 'Harga',
        href: adminPricingRulesIndex(),
        active: isCurrentOrParentUrl(adminPricingRulesIndex()),
        icon: Banknote,
    },
    {
        label: 'Jadwal',
        href: adminShowtimesIndex(),
        active: isCurrentOrParentUrl(adminShowtimesIndex()),
        icon: CalendarClock,
    },
]);

const accountNavItems = computed(() => [
    {
        label: 'Pengaturan Akun',
        href: settingsProfileEdit(),
        active: isCurrentOrParentUrl(settingsProfileEdit()),
        icon: Settings,
    },
    {
        label: 'Katalog Publik',
        href: home(),
        active: false,
        icon: Store,
    },
]);

const scopeText = computed(() => {
    if (adminContext.value?.cinema_name) {
        return adminContext.value.cinema_name;
    }

    return 'Semua Bioskop';
});

function handleMobileOpenChange(open: boolean): void {
    mobileDrawerOpen.value = open;
    if (!open) {
        void nextTick(() => {
            mobileMenuButtonRef.value?.focus();
        });
    }
}

function submitLogout(): void {
    router.post(logout());
}
</script>

<template>
    <div class="flex min-h-svh flex-col bg-background text-foreground">
        <a
            href="#admin-main-content"
            class="sr-only focus:not-sr-only focus:fixed focus:top-4 focus:left-4 focus:z-50 focus:rounded-md focus:bg-primary focus:px-4 focus:py-2.5 focus:text-sm focus:font-semibold focus:text-primary-foreground"
        >
            Lewati ke konten
        </a>

        <div class="sr-only" role="status" aria-live="polite">
            {{ routeAnnouncement }}
        </div>

        <DemoBanner />

        <div class="flex min-w-0 flex-1">
            <!-- Desktop Sidebar -->
            <aside
                :class="[
                    'hidden shrink-0 flex-col border-r border-[var(--sidebar-border)] bg-[var(--sidebar)] transition-[width] duration-150 lg:flex',
                    sidebarCollapsed ? 'w-20' : 'w-64',
                ]"
                aria-label="Navigasi panel admin"
            >
                <div
                    class="flex items-center justify-between gap-2 border-b border-[var(--sidebar-border)] px-3 py-3.5"
                >
                    <Link
                        :href="adminFilmsIndex()"
                        aria-label="Richie Cinema, Panel Admin"
                        class="inline-flex min-h-11 min-w-0 items-center gap-2.5 rounded-lg px-1.5 text-foreground hover:text-primary"
                    >
                        <span
                            class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-[var(--primary-soft-bg)] text-primary"
                            aria-hidden="true"
                        >
                            <Clapperboard class="size-5" />
                        </span>
                        <span
                            v-if="!sidebarCollapsed"
                            class="min-w-0 leading-tight"
                        >
                            <span class="block truncate text-sm font-bold">
                                Richie Cinema
                            </span>
                            <span class="block text-xs text-muted-foreground">
                                Panel Admin
                            </span>
                        </span>
                    </Link>

                    <button
                        type="button"
                        :aria-expanded="!sidebarCollapsed"
                        :aria-label="
                            sidebarCollapsed
                                ? 'Perluas sidebar'
                                : 'Ciutkan sidebar'
                        "
                        class="inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center rounded-lg text-muted-foreground transition-colors hover:bg-background hover:text-foreground"
                        @click="sidebarCollapsed = !sidebarCollapsed"
                    >
                        <PanelLeftOpen
                            v-if="sidebarCollapsed"
                            class="size-4"
                            aria-hidden="true"
                        />
                        <PanelLeftClose
                            v-else
                            class="size-4"
                            aria-hidden="true"
                        />
                    </button>
                </div>

                <div
                    v-if="!sidebarCollapsed && adminContext"
                    class="border-b border-[var(--sidebar-border)] px-4 py-3"
                >
                    <p class="text-xs font-bold text-primary">
                        {{ adminContext.role_label }}
                    </p>
                    <p
                        class="mt-0.5 truncate text-xs text-muted-foreground"
                        :title="scopeText"
                    >
                        {{ scopeText }}
                    </p>
                </div>

                <nav
                    aria-label="Menu admin"
                    class="flex-1 space-y-5 overflow-y-auto px-2.5 py-4"
                >
                    <div class="space-y-1">
                        <p
                            v-if="!sidebarCollapsed"
                            class="px-3 text-xs font-semibold text-muted-foreground"
                        >
                            Data Master
                        </p>
                        <Link
                            v-for="item in masterNavItems"
                            :key="item.label"
                            :href="item.href"
                            :aria-label="
                                sidebarCollapsed ? item.label : undefined
                            "
                            :aria-current="item.active ? 'page' : undefined"
                            :class="[
                                'flex min-h-11 items-center gap-3 rounded-lg px-3 text-sm transition-colors',
                                sidebarCollapsed ? 'justify-center px-2' : '',
                                item.active
                                    ? 'border-l-4 border-primary bg-[var(--primary-soft-bg)] font-bold text-[var(--primary-soft-text)]'
                                    : 'border-l-4 border-transparent font-medium text-foreground hover:bg-background',
                            ]"
                        >
                            <component
                                :is="item.icon"
                                class="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            <span v-if="!sidebarCollapsed">{{
                                item.label
                            }}</span>
                        </Link>
                    </div>

                    <div class="space-y-1">
                        <p
                            v-if="!sidebarCollapsed"
                            class="px-3 text-xs font-semibold text-muted-foreground"
                        >
                            Akun
                        </p>
                        <Link
                            v-for="item in accountNavItems"
                            :key="item.label"
                            :href="item.href"
                            :aria-label="
                                sidebarCollapsed ? item.label : undefined
                            "
                            :aria-current="item.active ? 'page' : undefined"
                            :class="[
                                'flex min-h-11 items-center gap-3 rounded-lg px-3 text-sm transition-colors',
                                sidebarCollapsed ? 'justify-center px-2' : '',
                                item.active
                                    ? 'border-l-4 border-primary bg-[var(--primary-soft-bg)] font-bold text-[var(--primary-soft-text)]'
                                    : 'border-l-4 border-transparent font-medium text-foreground hover:bg-background',
                            ]"
                        >
                            <component
                                :is="item.icon"
                                class="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            <span v-if="!sidebarCollapsed">{{
                                item.label
                            }}</span>
                        </Link>
                    </div>
                </nav>

                <div class="border-t border-[var(--sidebar-border)] p-3">
                    <div
                        v-if="!sidebarCollapsed && authUser"
                        class="mb-2 px-1.5"
                    >
                        <p
                            class="truncate text-sm font-semibold text-foreground"
                        >
                            {{ authUser.name }}
                        </p>
                    </div>
                    <button
                        type="button"
                        :aria-label="sidebarCollapsed ? 'Keluar' : undefined"
                        :class="[
                            'flex min-h-11 w-full items-center gap-2.5 rounded-lg border border-border/50 bg-background px-3 text-sm font-semibold text-foreground transition-colors hover:bg-[var(--primary-soft-bg)] hover:text-[var(--primary-soft-text)]',
                            sidebarCollapsed ? 'justify-center px-2' : '',
                        ]"
                        @click="submitLogout"
                    >
                        <LogOut class="size-4 shrink-0" aria-hidden="true" />
                        <span v-if="!sidebarCollapsed">Keluar</span>
                    </button>
                </div>
            </aside>

            <!-- Main Column -->
            <div class="flex min-w-0 flex-1 flex-col">
                <header
                    class="sticky top-0 z-20 flex items-center justify-between gap-3 border-b border-border/30 bg-background px-4 py-2.5 sm:px-6 lg:hidden"
                >
                    <div class="flex min-w-0 items-center gap-2.5">
                        <button
                            ref="mobileMenuButtonRef"
                            type="button"
                            aria-controls="admin-mobile-nav"
                            :aria-expanded="mobileDrawerOpen"
                            class="inline-flex min-h-11 items-center gap-2 rounded-lg border border-border/60 bg-background px-3 text-sm font-semibold text-foreground transition-colors hover:bg-[var(--surface)]"
                            @click="handleMobileOpenChange(true)"
                        >
                            <Menu class="size-4 shrink-0" aria-hidden="true" />
                            <span>Menu</span>
                        </button>

                        <div class="min-w-0">
                            <p
                                class="truncate text-sm font-bold text-foreground"
                            >
                                Panel Admin
                            </p>
                            <p
                                v-if="adminContext"
                                class="truncate text-xs text-muted-foreground"
                            >
                                {{ adminContext.role_label }}, {{ scopeText }}
                            </p>
                        </div>
                    </div>
                </header>

                <Sheet
                    :open="mobileDrawerOpen"
                    @update:open="handleMobileOpenChange"
                >
                    <SheetContent
                        id="admin-mobile-nav"
                        side="left"
                        class="w-72 bg-[var(--sidebar)] p-0"
                    >
                        <SheetHeader
                            class="border-b border-[var(--sidebar-border)] px-4 py-4 text-left"
                        >
                            <SheetTitle class="text-base font-bold">
                                Richie Cinema
                            </SheetTitle>
                            <SheetDescription class="text-xs">
                                {{
                                    adminContext
                                        ? `${adminContext.role_label}, ${scopeText}`
                                        : 'Panel Admin'
                                }}
                            </SheetDescription>
                        </SheetHeader>

                        <nav
                            aria-label="Menu admin seluler"
                            class="flex-1 space-y-5 overflow-y-auto px-3 py-4"
                        >
                            <div class="space-y-1">
                                <p
                                    class="px-3 text-xs font-semibold text-muted-foreground"
                                >
                                    Data Master
                                </p>
                                <Link
                                    v-for="item in masterNavItems"
                                    :key="item.label"
                                    :href="item.href"
                                    :aria-current="
                                        item.active ? 'page' : undefined
                                    "
                                    :class="[
                                        'flex min-h-11 items-center gap-3 rounded-lg px-3 text-sm transition-colors',
                                        item.active
                                            ? 'border-l-4 border-primary bg-[var(--primary-soft-bg)] font-bold text-[var(--primary-soft-text)]'
                                            : 'border-l-4 border-transparent font-medium text-foreground hover:bg-background',
                                    ]"
                                >
                                    <component
                                        :is="item.icon"
                                        class="size-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                    <span>{{ item.label }}</span>
                                </Link>
                            </div>

                            <div class="space-y-1">
                                <p
                                    class="px-3 text-xs font-semibold text-muted-foreground"
                                >
                                    Akun
                                </p>
                                <Link
                                    v-for="item in accountNavItems"
                                    :key="item.label"
                                    :href="item.href"
                                    :aria-current="
                                        item.active ? 'page' : undefined
                                    "
                                    :class="[
                                        'flex min-h-11 items-center gap-3 rounded-lg px-3 text-sm transition-colors',
                                        item.active
                                            ? 'border-l-4 border-primary bg-[var(--primary-soft-bg)] font-bold text-[var(--primary-soft-text)]'
                                            : 'border-l-4 border-transparent font-medium text-foreground hover:bg-background',
                                    ]"
                                >
                                    <component
                                        :is="item.icon"
                                        class="size-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                    <span>{{ item.label }}</span>
                                </Link>
                            </div>
                        </nav>

                        <div
                            class="border-t border-[var(--sidebar-border)] p-3"
                        >
                            <p
                                v-if="authUser"
                                class="mb-2 truncate px-1 text-sm font-semibold text-foreground"
                            >
                                {{ authUser.name }}
                            </p>
                            <button
                                type="button"
                                class="flex min-h-11 w-full items-center gap-2.5 rounded-lg border border-border/50 bg-background px-3 text-sm font-semibold text-foreground transition-colors hover:bg-[var(--primary-soft-bg)] hover:text-[var(--primary-soft-text)]"
                                @click="submitLogout"
                            >
                                <LogOut
                                    class="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                <span>Keluar</span>
                            </button>
                        </div>
                    </SheetContent>
                </Sheet>

                <main
                    id="admin-main-content"
                    tabindex="-1"
                    class="min-w-0 flex-1 px-4 py-6 outline-none sm:px-6 lg:px-8"
                >
                    <div class="mx-auto w-full max-w-[1200px] space-y-5">
                        <FlashMessages />
                        <slot />
                    </div>
                </main>
            </div>
        </div>
    </div>
</template>
