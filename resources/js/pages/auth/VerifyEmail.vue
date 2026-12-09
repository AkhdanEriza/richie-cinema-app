<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login, logout } from '@/routes';
import { send } from '@/routes/verification';

defineOptions({
    layout: {
        title: 'Cek email kamu',
        description:
            'Klik tautan verifikasi yang sudah kami kirim ke alamat email kamu.',
    },
});

const props = defineProps<{
    status?: string;
}>();

const page = usePage();
const isAuthenticated = computed(() => Boolean(page.props.auth.user));

const statusMessage = computed(() => {
    if (props.status === 'verification-link-sent') {
        return 'Jika alamat dapat menerima verifikasi, tautan baru sudah kami kirim. Cek kotak masuk kamu.';
    }

    return props.status ?? null;
});
</script>

<template>
    <Head title="Verifikasi Email" />

    <div
        v-if="statusMessage"
        role="status"
        aria-live="polite"
        class="mb-5 rounded-lg bg-[var(--success-bg)] px-4 py-3 text-center text-sm font-medium text-[var(--success-text)]"
    >
        {{ statusMessage }}
    </div>

    <Form
        v-if="isAuthenticated"
        v-bind="send.form()"
        class="space-y-4 text-center"
        v-slot="{ processing }"
    >
        <Button
            type="submit"
            variant="secondary"
            class="min-h-11 w-full"
            :disabled="processing"
        >
            <Spinner v-if="processing" />
            <span>Kirim Ulang Email Verifikasi</span>
        </Button>

        <div class="flex justify-center">
            <TextLink
                :href="logout()"
                method="post"
                as="button"
                class="text-sm"
            >
                Keluar
            </TextLink>
        </div>
    </Form>

    <Form
        v-else
        v-bind="send.form()"
        class="space-y-5"
        v-slot="{ errors, processing }"
    >
        <div class="grid gap-2">
            <Label for="email">Alamat email</Label>
            <Input
                id="email"
                type="email"
                name="email"
                required
                v-focus
                autocomplete="email"
                placeholder="nama@contoh.com"
                class="min-h-11"
                :aria-invalid="Boolean(errors.email)"
            />
            <InputError :message="errors.email" />
        </div>

        <Button
            type="submit"
            class="min-h-11 w-full bg-primary text-primary-foreground hover:bg-[var(--primary-hover)]"
            :disabled="processing"
        >
            <Spinner v-if="processing" />
            <span>Kirim Ulang Tautan Verifikasi</span>
        </Button>

        <div class="text-center text-sm text-muted-foreground">
            <TextLink :href="login()">Kembali ke halaman masuk</TextLink>
        </div>
    </Form>
</template>
