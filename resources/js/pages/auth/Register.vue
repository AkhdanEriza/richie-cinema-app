<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { store } from '@/routes/register';

defineProps<{
    passwordRules: string;
}>();

defineOptions({
    layout: {
        title: 'Buat akun baru',
        description:
            'Isi data diri kamu untuk mulai memesan tiket di Richie Cinema',
    },
});
</script>

<template>
    <Head title="Daftar Akun" />

    <Form
        v-bind="store.form()"
        :reset-on-success="['password', 'password_confirmation']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-5"
    >
        <div class="grid gap-5">
            <div class="grid gap-2">
                <Label for="name">Nama lengkap</Label>
                <Input
                    id="name"
                    type="text"
                    name="name"
                    required
                    v-focus
                    autocomplete="name"
                    placeholder="Nama sesuai identitas"
                    class="min-h-11"
                    :aria-invalid="Boolean(errors.name)"
                />
                <InputError :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="email">Alamat email</Label>
                <Input
                    id="email"
                    type="email"
                    name="email"
                    required
                    autocomplete="email"
                    placeholder="nama@contoh.com"
                    class="min-h-11"
                    :aria-invalid="Boolean(errors.email)"
                />
                <InputError :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <Label for="password">Password</Label>
                <PasswordInput
                    id="password"
                    name="password"
                    required
                    autocomplete="new-password"
                    placeholder="Minimal 12 karakter"
                    :passwordrules="passwordRules"
                    aria-describedby="register-password-hint"
                    :aria-invalid="Boolean(errors.password)"
                />
                <p
                    id="register-password-hint"
                    class="text-xs text-muted-foreground"
                >
                    Minimal 12 karakter. Boleh memakai spasi atau frase.
                </p>
                <InputError :message="errors.password" />
            </div>

            <div class="grid gap-2">
                <Label for="password_confirmation">Konfirmasi password</Label>
                <PasswordInput
                    id="password_confirmation"
                    name="password_confirmation"
                    required
                    autocomplete="new-password"
                    placeholder="Ulangi password kamu"
                    :passwordrules="passwordRules"
                    :aria-invalid="Boolean(errors.password_confirmation)"
                />
                <InputError :message="errors.password_confirmation" />
            </div>

            <Button
                type="submit"
                class="min-h-11 w-full bg-primary text-primary-foreground hover:bg-[var(--primary-hover)]"
                :disabled="processing"
                data-test="register-user-button"
            >
                <Spinner v-if="processing" />
                <span>Daftar Akun</span>
            </Button>
        </div>

        <div class="text-center text-sm text-muted-foreground">
            <span>Sudah punya akun? </span>
            <TextLink :href="login()">Masuk</TextLink>
        </div>
    </Form>
</template>
