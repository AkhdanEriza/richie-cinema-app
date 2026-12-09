<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';

defineOptions({
    layout: {
        title: 'Aktifkan akun staf',
        description:
            'Tetapkan password untuk mulai menggunakan akun staf Richie Cinema kamu',
    },
});

const props = defineProps<{
    name: string;
    submitUrl: string;
    passwordRules: string;
}>();
</script>

<template>
    <Head title="Aktifkan Akun Staf" />

    <p class="mb-5 text-sm leading-relaxed text-muted-foreground">
        Halo <span class="font-medium text-foreground">{{ props.name }}</span>,
        buat password untuk mengaktifkan akun kamu.
    </p>

    <Form
        :action="props.submitUrl"
        method="post"
        :reset-on-success="['password', 'password_confirmation']"
        class="flex flex-col gap-5"
        v-slot="{ errors, processing }"
    >
        <div class="grid gap-5">
            <div class="grid gap-2">
                <Label for="password">Password baru</Label>
                <PasswordInput
                    id="password"
                    name="password"
                    required
                    v-focus
                    autocomplete="new-password"
                    placeholder="Minimal 12 karakter"
                    :passwordrules="props.passwordRules"
                    aria-describedby="invite-password-hint"
                    :aria-invalid="Boolean(errors.password)"
                />
                <p
                    id="invite-password-hint"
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
                    placeholder="Ulangi password baru"
                    :passwordrules="props.passwordRules"
                    :aria-invalid="Boolean(errors.password_confirmation)"
                />
                <InputError :message="errors.password_confirmation" />
            </div>

            <Button
                type="submit"
                class="min-h-11 w-full bg-primary text-primary-foreground hover:bg-[var(--primary-hover)]"
                :disabled="processing"
                data-test="accept-invitation-button"
            >
                <Spinner v-if="processing" />
                <span>Aktifkan Akun</span>
            </Button>
        </div>
    </Form>
</template>
