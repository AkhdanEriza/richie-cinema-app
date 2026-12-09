<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use App\Support\EmailVerificationUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class VerifyEmailNotification extends Notification implements ShouldQueue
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
        $url = app(EmailVerificationUrl::class)->generate($notifiable);

        return (new MailMessage)
            ->subject('Verifikasi email kamu')
            ->greeting('Halo '.$notifiable->name.',')
            ->line('Terima kasih sudah mendaftar di Richie Cinema. Klik tombol di bawah untuk memverifikasi alamat email kamu.')
            ->action('Verifikasi Email', $url)
            ->line('Tautan verifikasi ini berlaku selama 60 menit.')
            ->line('Jika kamu tidak merasa mendaftar, abaikan saja email ini.');
    }
}
