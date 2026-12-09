<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use App\Support\StaffInvitationUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class StaffInvitationNotification extends Notification implements ShouldQueue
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
        $url = app(StaffInvitationUrl::class)->generate($notifiable);

        return (new MailMessage)
            ->subject('Undangan Akun Staf - Richie Cinema')
            ->greeting('Halo '.$notifiable->name.',')
            ->line('Kamu diundang untuk mengaktifkan akun staf Richie Cinema.')
            ->action('Atur Password Akun', $url)
            ->line('Tautan undangan ini berlaku selama 24 jam dan hanya dapat dipakai satu kali.')
            ->line('Jika kamu tidak mengenali undangan ini, abaikan saja email ini.');
    }
}
