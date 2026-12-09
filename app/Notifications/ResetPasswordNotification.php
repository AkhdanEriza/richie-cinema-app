<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class ResetPasswordNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $token,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $email = method_exists($notifiable, 'getEmailForPasswordReset')
            ? $notifiable->getEmailForPasswordReset()
            : '';

        $url = route('password.reset', [
            'token' => $this->token,
            'email' => $email,
        ], true);

        $rawExpire = config('auth.passwords.users.expire', 60);
        $expireMinutes = is_int($rawExpire) ? $rawExpire : 60;

        return (new MailMessage)
            ->subject('Atur Ulang Password - Richie Cinema')
            ->greeting('Halo,')
            ->line('Kami menerima permintaan untuk mengatur ulang password akun Richie Cinema kamu.')
            ->action('Atur Ulang Password', $url)
            ->line("Tautan ini berlaku selama {$expireMinutes} menit dan hanya dapat dipakai satu kali.")
            ->line('Jika kamu tidak merasa meminta atur ulang password, abaikan saja email ini.');
    }
}
