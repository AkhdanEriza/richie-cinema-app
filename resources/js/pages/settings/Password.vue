<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import PasswordController from '@/actions/App/Http/Controllers/Settings/PasswordController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/settings/password';

type Props = {
    passwordRules: string;
};

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Ubah password',
                href: edit(),
            },
        ],
    },
});
</script>

<template>
    <Head title="Ubah Password" />

    <h1 class="sr-only">Ubah password</h1>

    <div class="space-y-6">
        <Heading
            variant="small"
            title="Ubah password"
            description="Gunakan password yang panjang dan unik agar akun kamu tetap aman"
        />

        <Form
            v-bind="PasswordController.update.form()"
            :options="{
                preserveScroll: true,
            }"
            reset-on-success
            :reset-on-error="[
                'password',
                'password_confirmation',
                'current_password',
            ]"
            class="space-y-5"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="current_password">Password saat ini</Label>
                <PasswordInput
                    id="current_password"
                    name="current_password"
                    required
                    autocomplete="current-password"
                    placeholder="Masukkan password saat ini"
                    :aria-invalid="Boolean(errors.current_password)"
                />
                <InputError :message="errors.current_password" />
            </div>

            <div class="grid gap-2">
                <Label for="password">Password baru</Label>
                <PasswordInput
                    id="password"
                    name="password"
                    required
                    autocomplete="new-password"
                    placeholder="Minimal 12 karakter"
                    :passwordrules="props.passwordRules"
                    aria-describedby="settings-password-hint"
                    :aria-invalid="Boolean(errors.password)"
                />
                <p
                    id="settings-password-hint"
                    class="text-xs text-muted-foreground"
                >
                    Minimal 12 karakter. Boleh memakai spasi atau frase.
                </p>
                <InputError :message="errors.password" />
            </div>

            <div class="grid gap-2">
                <Label for="password_confirmation"
                    >Konfirmasi password baru</Label
                >
                <PasswordInput
                    id="password_confirmation"
                    name="password_confirmation"
                    required
                    autocomplete="new-password"
                    placeholder="Ulangi password baru"
                    :passwordrules="props.passwordRules"
                    :aria-invalid="Boolean(errors.password_confirmation)"
                />
                <InputError :message="errors.password_confirmation" />
            </div>

            <div class="flex items-center gap-4">
                <Button
                    type="submit"
                    class="min-h-11 bg-primary text-primary-foreground hover:bg-[var(--primary-hover)]"
                    :disabled="processing"
                    data-test="update-password-button"
                >
                    Simpan Password
                </Button>
            </div>
        </Form>
    </div>
</template>
