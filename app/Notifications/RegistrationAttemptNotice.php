<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class RegistrationAttemptNotice extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Percobaan pendaftaran dengan email kamu')
            ->greeting('Halo '.$notifiable->name.',')
            ->line('Ada yang mencoba mendaftar dengan alamat ini. Jika itu kamu, masuk atau atur ulang password.')
            ->action('Masuk ke Akun', route('login'))
            ->line('Jika lupa password, kamu bisa mengaturnya ulang di '.route('password.request').'.')
            ->line('Jika bukan kamu yang melakukan ini, amankan akun kamu dengan mengatur ulang password.');
    }
}
