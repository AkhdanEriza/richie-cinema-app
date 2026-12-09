<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class LoginBurstAlertNotification extends Notification implements ShouldQueue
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
            ->subject('Peringatan percobaan masuk berulang pada akun kamu')
            ->greeting('Halo '.$notifiable->name.',')
            ->line('Kami mendeteksi banyak percobaan masuk ke akun Richie Cinema kamu dalam satu jam terakhir.')
            ->line('Jika bukan kamu yang melakukannya, segera amankan akun dengan mengatur ulang password.')
            ->action('Atur Ulang Password', route('password.request'));
    }
}
