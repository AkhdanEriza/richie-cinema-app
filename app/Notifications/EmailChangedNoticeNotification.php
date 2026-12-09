<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class EmailChangedNoticeNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $accountName,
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
        return (new MailMessage)
            ->subject('Alamat Email Akun Kamu Diubah - Richie Cinema')
            ->greeting('Halo '.$this->accountName.',')
            ->line('Alamat email pada akun Richie Cinema kamu baru saja diubah.')
            ->line('Jika kamu tidak merasa melakukan perubahan ini, segera hubungi pengelola Richie Cinema untuk mengamankan akun kamu.');
    }
}
