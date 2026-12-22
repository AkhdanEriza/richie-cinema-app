<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    Building2,
    Clapperboard,
    Film as FilmIcon,
    Home,
    Search,
    Ticket,
} from '@lucide/vue';
import { computed, nextTick, onUnmounted, ref } from 'vue';
import DemoBanner from '@/components/DemoBanner.vue';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { dashboard, home, login, register } from '@/routes';
import { index as bookingsIndex } from '@/routes/bookings';
import { index as cinemasIndex } from '@/routes/cinemas';
import { index as filmsIndex } from '@/routes/films';

const page = usePage();
const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();

const authUser = computed(() => page.props.auth?.user ?? null);
const headerSearch = ref('');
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

function submitHeaderSearch(): void {
    const trimmed = headerSearch.value.trim();
    router.get(
        filmsIndex(trimmed.length >= 2 ? { query: { q: trimmed } } : undefined),
    );
}

const navItems = computed(() => {
    const items = [
        {
            label: 'Beranda',
            href: home(),
            active: isCurrentUrl(home()),
            icon: Home,
        },
        {
            label: 'Film',
            href: filmsIndex(),
            active: isCurrentOrParentUrl(filmsIndex()),
            icon: FilmIcon,
        },
        {
            label: 'Bioskop',
            href: cinemasIndex(),
            active: isCurrentOrParentUrl(cinemasIndex()),
            icon: Building2,
        },
    ];

    if (authUser.value?.role === 'customer') {
        items.push({
            label: 'Pesanan',
            href: bookingsIndex(),
            active:
                isCurrentOrParentUrl(bookingsIndex()) ||
                page.url.startsWith('/tickets'),
            icon: Ticket,
        });
    }

    return items;
});
</script>

<template>
    <div
        class="flex min-h-svh flex-col bg-background pb-[calc(5rem+env(safe-area-inset-bottom))] text-foreground selection:bg-[var(--primary-soft-bg)] selection:text-[var(--primary-soft-text)] md:pb-0"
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

        <header
            class="sticky top-0 z-30 border-b border-border/30 bg-background/95 backdrop-blur-xs"
        >
            <div
                class="mx-auto flex w-full max-w-[1200px] items-center justify-between gap-2 px-4 py-2.5 sm:gap-3 sm:px-6"
            >
                <div class="flex min-w-0 items-center gap-4 sm:gap-6">
                    <Link
                        :href="home()"
                        class="inline-flex min-h-11 min-w-0 items-center gap-2 rounded-lg px-1 py-1 text-foreground transition-colors hover:text-primary sm:gap-2.5 sm:px-1.5"
                    >
                        <span
                            class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-[var(--primary-soft-bg)] text-primary"
                            aria-hidden="true"
                        >
                            <Clapperboard class="size-5" />
                        </span>
                        <span class="min-w-0 leading-tight">
                            <span
                                class="block truncate text-sm font-bold tracking-tight sm:text-base"
                            >
                                Richie Cinema
                            </span>
                            <span
                                class="hidden text-xs text-muted-foreground sm:block"
                            >
                                Cikarang
                            </span>
                        </span>
                    </Link>

                    <nav
                        aria-label="Navigasi utama"
                        class="hidden items-center gap-1 md:flex"
                    >
                        <Link
                            v-for="item in navItems"
                            :key="item.label"
                            :href="item.href"
                            :aria-current="item.active ? 'page' : undefined"
                            :class="
                                item.active
                                    ? 'inline-flex min-h-11 items-center border-b-2 border-primary px-3.5 text-sm font-bold text-primary'
                                    : 'inline-flex min-h-11 items-center border-b-2 border-transparent px-3.5 text-sm font-medium text-muted-foreground transition-colors hover:text-foreground'
                            "
                        >
                            {{ item.label }}
                        </Link>
                    </nav>
                </div>

                <div class="flex items-center gap-2 sm:gap-3">
                    <form
                        role="search"
                        aria-label="Cari film di header"
                        class="hidden items-center gap-1.5 lg:flex"
                        @submit.prevent="submitHeaderSearch"
                    >
                        <label for="header-film-search" class="sr-only">
                            Cari judul film
                        </label>
                        <input
                            id="header-film-search"
                            v-model="headerSearch"
                            type="search"
                            maxlength="60"
                            placeholder="Cari film..."
                            class="min-h-11 w-48 rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground placeholder:text-muted-foreground focus:border-primary"
                        />
                        <button
                            type="submit"
                            aria-label="Cari film"
                            class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg border border-border/60 bg-background text-foreground transition-colors hover:bg-[var(--surface)]"
                        >
                            <Search class="size-4" aria-hidden="true" />
                        </button>
                    </form>

                    <template v-if="authUser">
                        <Link
                            :href="dashboard()"
                            class="inline-flex min-h-11 items-center justify-center rounded-lg bg-primary px-4 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)]"
                        >
                            Dashboard
                        </Link>
                    </template>
                    <template v-else>
                        <Link
                            :href="login()"
                            class="inline-flex min-h-11 items-center justify-center rounded-lg border border-border/60 bg-background px-3.5 text-sm font-semibold text-foreground transition-colors hover:bg-[var(--surface)]"
                        >
                            Masuk
                        </Link>
                        <Link
                            :href="register()"
                            class="inline-flex min-h-11 items-center justify-center rounded-lg bg-primary px-3.5 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)]"
                        >
                            Daftar
                        </Link>
                    </template>
                </div>
            </div>
        </header>

        <main
            id="main-content"
            tabindex="-1"
            class="min-w-0 flex-1 outline-none"
        >
            <slot />
        </main>

        <footer class="border-t border-border/30 bg-[var(--surface)]">
            <div
                class="mx-auto flex w-full max-w-[1200px] flex-col gap-4 px-4 py-8 text-sm text-muted-foreground sm:flex-row sm:items-center sm:justify-between sm:px-6"
            >
                <div class="space-y-1">
                    <p class="font-bold text-foreground">Richie Cinema</p>
                    <p class="text-xs">
                        Cek jadwal, pilih kursi, langsung nonton.
                    </p>
                    <p class="text-xs">
                        Portofolio simulasi 3 bioskop di Cikarang, tidak
                        berafiliasi dengan XXI, CGV, atau Cinépolis.
                    </p>
                </div>

                <nav
                    aria-label="Navigasi footer"
                    class="flex flex-wrap items-center gap-2"
                >
                    <Link
                        :href="home()"
                        class="inline-flex min-h-11 items-center rounded-lg px-2.5 text-xs font-semibold text-foreground hover:text-primary"
                    >
                        Beranda
                    </Link>
                    <Link
                        :href="filmsIndex()"
                        class="inline-flex min-h-11 items-center rounded-lg px-2.5 text-xs font-semibold text-foreground hover:text-primary"
                    >
                        Daftar Film
                    </Link>
                    <Link
                        :href="cinemasIndex()"
                        class="inline-flex min-h-11 items-center rounded-lg px-2.5 text-xs font-semibold text-foreground hover:text-primary"
                    >
                        Daftar Bioskop
                    </Link>
                    <Link
                        v-if="authUser?.role === 'customer'"
                        :href="bookingsIndex()"
                        class="inline-flex min-h-11 items-center rounded-lg px-2.5 text-xs font-semibold text-foreground hover:text-primary"
                    >
                        Pesanan Saya
                    </Link>
                </nav>
            </div>
        </footer>

        <nav
            aria-label="Navigasi seluler"
            class="fixed inset-x-0 bottom-0 z-40 border-t border-border/40 bg-background pb-[env(safe-area-inset-bottom)] md:hidden"
        >
            <div
                :class="
                    navItems.length === 4
                        ? 'grid grid-cols-4'
                        : 'grid grid-cols-3'
                "
            >
                <Link
                    v-for="item in navItems"
                    :key="item.label"
                    :href="item.href"
                    :aria-current="item.active ? 'page' : undefined"
                    :class="
                        item.active
                            ? 'flex min-h-[56px] flex-col items-center justify-center gap-1 border-t-2 border-primary bg-[var(--surface)] px-2 text-xs font-bold text-primary'
                            : 'flex min-h-[56px] flex-col items-center justify-center gap-1 border-t-2 border-transparent px-2 text-xs font-medium text-muted-foreground hover:text-foreground'
                    "
                >
                    <component
                        :is="item.icon"
                        class="size-5 shrink-0"
                        aria-hidden="true"
                    />
                    <span>{{ item.label }}</span>
                </Link>
            </div>
        </nav>
    </div>
</template>
