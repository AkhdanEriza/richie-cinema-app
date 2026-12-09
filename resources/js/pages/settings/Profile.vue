<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/settings/profile';
import { send } from '@/routes/verification';

const props = defineProps<{
    profile: {
        name: string;
        email: string;
        email_verified: boolean;
    };
    mustVerifyEmail?: boolean;
    status?: string;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Pengaturan profil',
                href: edit(),
            },
        ],
    },
});
</script>

<template>
    <Head title="Pengaturan Profil" />

    <h1 class="sr-only">Pengaturan profil</h1>

    <div class="flex flex-col space-y-6">
        <Heading
            variant="small"
            title="Profil"
            description="Perbarui nama dan alamat email akun kamu"
        />

        <Form
            v-bind="ProfileController.update.form()"
            class="space-y-5"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="name">Nama lengkap</Label>
                <Input
                    id="name"
                    name="name"
                    :default-value="props.profile.name"
                    required
                    autocomplete="name"
                    placeholder="Nama lengkap kamu"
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
                    :default-value="props.profile.email"
                    required
                    autocomplete="username"
                    placeholder="nama@contoh.com"
                    class="min-h-11"
                    aria-describedby="profile-email-hint"
                    :aria-invalid="Boolean(errors.email)"
                />
                <p
                    id="profile-email-hint"
                    class="text-xs text-muted-foreground"
                >
                    Mengubah alamat email memerlukan konfirmasi password dan
                    verifikasi ulang.
                </p>
                <InputError :message="errors.email" />
            </div>

            <div
                v-if="props.mustVerifyEmail && !props.profile.email_verified"
                class="space-y-3 rounded-lg bg-[var(--warning-bg)] p-4 text-sm text-[var(--warning-text)]"
            >
                <p class="font-medium">
                    Alamat email kamu belum terverifikasi.
                </p>

                <Link
                    :href="send()"
                    method="post"
                    as="button"
                    class="inline-flex min-h-11 items-center font-semibold underline decoration-current underline-offset-4"
                >
                    Kirim ulang email verifikasi
                </Link>

                <div
                    v-if="props.status === 'verification-link-sent'"
                    role="status"
                    aria-live="polite"
                    class="rounded-md bg-[var(--success-bg)] px-3 py-2 text-sm font-medium text-[var(--success-text)]"
                >
                    Tautan verifikasi baru sudah dikirim ke alamat email kamu.
                </div>
            </div>

            <div class="flex items-center gap-4">
                <Button
                    type="submit"
                    class="min-h-11 bg-primary text-primary-foreground hover:bg-[var(--primary-hover)]"
                    :disabled="processing"
                    data-test="update-profile-button"
                >
                    Simpan Perubahan
                </Button>
            </div>
        </Form>
    </div>
</template>
