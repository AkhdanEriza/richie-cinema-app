<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class PasswordChangedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $reason = 'changed',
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
        $subject = $this->reason === 'reset'
            ? 'Password Kamu Baru Saja Diatur Ulang - Richie Cinema'
            : 'Password Kamu Baru Saja Diubah - Richie Cinema';

        $intro = $this->reason === 'reset'
            ? 'Password akun Richie Cinema kamu baru saja diatur ulang.'
            : 'Password akun Richie Cinema kamu baru saja diubah.';

        return (new MailMessage)
            ->subject($subject)
            ->greeting('Halo,')
            ->line($intro)
            ->line('Untuk menjaga keamanan akun, semua sesi masuk di perangkat lain sudah kami keluarkan.')
            ->line('Jika kamu tidak merasa melakukan perubahan ini, segera hubungi pengelola Richie Cinema.');
    }
}
