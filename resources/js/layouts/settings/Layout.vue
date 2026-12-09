<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { toUrl } from '@/lib/utils';
import { edit as editPassword } from '@/routes/settings/password';
import { edit as editProfile } from '@/routes/settings/profile';
import { show as showTwoFactor } from '@/routes/settings/two-factor';
import type { NavItem } from '@/types';

const sidebarNavItems: NavItem[] = [
    {
        title: 'Profil',
        href: editProfile(),
    },
    {
        title: 'Password',
        href: editPassword(),
    },
    {
        title: 'Autentikasi Dua Faktor',
        href: showTwoFactor(),
    },
];

const { isCurrentOrParentUrl } = useCurrentUrl();
</script>

<template>
    <div class="px-4 py-6 sm:px-6">
        <Heading
            title="Pengaturan akun"
            description="Kelola profil, password, dan keamanan akun kamu"
        />

        <div class="flex flex-col gap-6 lg:flex-row lg:gap-12">
            <aside class="w-full max-w-xl lg:w-56">
                <nav
                    class="flex flex-col space-y-1.5"
                    aria-label="Navigasi pengaturan"
                >
                    <Button
                        v-for="item in sidebarNavItems"
                        :key="toUrl(item.href)"
                        variant="ghost"
                        :class="[
                            'min-h-11 w-full justify-start',
                            isCurrentOrParentUrl(item.href)
                                ? 'bg-[var(--primary-soft-bg)] font-semibold text-[var(--primary-soft-text)] hover:bg-[var(--primary-soft-bg)] hover:text-[var(--primary-soft-text)]'
                                : 'text-foreground hover:bg-[var(--surface)]',
                        ]"
                        as-child
                    >
                        <Link
                            :href="item.href"
                            :aria-current="
                                isCurrentOrParentUrl(item.href)
                                    ? 'page'
                                    : undefined
                            "
                        >
                            <component
                                :is="item.icon"
                                v-if="item.icon"
                                class="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            <span>{{ item.title }}</span>
                        </Link>
                    </Button>
                </nav>
            </aside>

            <Separator class="lg:hidden" />

            <div class="flex-1 md:max-w-2xl">
                <section class="max-w-xl space-y-10">
                    <slot />
                </section>
            </div>
        </div>
    </div>
</template>
