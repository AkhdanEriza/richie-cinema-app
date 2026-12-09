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
    <Head title="Aktifkan akun staf" />

    <p class="mb-4 text-sm text-muted-foreground">
        Halo <span class="font-medium text-foreground">{{ props.name }}</span>,
        buat password minimal 12 karakter untuk mengaktifkan akun kamu.
    </p>

    <Form
        :action="props.submitUrl"
        method="post"
        :reset-on-success="['password', 'password_confirmation']"
        class="flex flex-col gap-6"
        v-slot="{ errors, processing }"
    >
        <div class="grid gap-6">
            <div class="grid gap-2">
                <Label for="password">Password baru</Label>
                <PasswordInput
                    id="password"
                    name="password"
                    required
                    autofocus
                    autocomplete="new-password"
                    placeholder="Minimal 12 karakter"
                    :passwordrules="props.passwordRules"
                />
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
                />
                <InputError :message="errors.password_confirmation" />
            </div>

            <Button
                type="submit"
                class="w-full"
                :disabled="processing"
                data-test="accept-invitation-button"
            >
                <Spinner v-if="processing" />
                Aktifkan akun
            </Button>
        </div>
    </Form>
</template>
