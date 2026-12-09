<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { email } from '@/routes/password';

defineOptions({
    layout: {
        title: 'Lupa password?',
        description:
            'Masukkan email kamu untuk menerima tautan atur ulang password',
    },
});

defineProps<{
    status?: string;
}>();
</script>

<template>
    <Head title="Lupa Password" />

    <div
        v-if="status"
        role="status"
        aria-live="polite"
        class="mb-5 rounded-lg bg-[var(--success-bg)] px-4 py-3 text-center text-sm font-medium text-[var(--success-text)]"
    >
        {{ status }}
    </div>

    <div class="space-y-5">
        <Form
            v-bind="email.form()"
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
                    autocomplete="email"
                    v-focus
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
                data-test="email-password-reset-link-button"
            >
                <Spinner v-if="processing" />
                <span>Kirim Tautan Atur Ulang</span>
            </Button>
        </Form>

        <div class="text-center text-sm text-muted-foreground">
            <span>Sudah ingat? </span>
            <TextLink :href="login()">Kembali ke halaman masuk</TextLink>
        </div>
    </div>
</template>
