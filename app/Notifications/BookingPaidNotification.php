<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class BookingPaidNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<string>  $seatLabels
     */
    public function __construct(
        public readonly string $bookingUlid,
        public readonly string $bookingCode,
        public readonly string $filmTitle,
        public readonly string $cinemaName,
        public readonly string $studioName,
        public readonly string $startsAtIso,
        public readonly array $seatLabels,
        public readonly int $totalAmount,
    ) {
        $this->afterCommit();
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $startsAtWib = CarbonImmutable::parse($this->startsAtIso)
            ->setTimezone('Asia/Jakarta');
        $localized = $startsAtWib->copy()->locale('id');
        assert($localized instanceof CarbonImmutable);
        $scheduleLine = $localized->translatedFormat('l, j M Y').' pukul '.$startsAtWib->format('H.i').' WIB';
        $formattedTotal = 'Rp '.number_format($this->totalAmount, 0, ',', '.');
        $bookingUrl = route('bookings.show', ['booking' => $this->bookingUlid]);

        return (new MailMessage)
            ->subject('Pembayaran berhasil: pesanan '.$this->bookingCode)
            ->greeting('Halo '.$notifiable->name.',')
            ->line('Pembayaran untuk pesanan '.$this->bookingCode.' sudah berhasil. E-tiket kamu sudah siap dibuka di halaman pesanan.')
            ->line('Film: '.$this->filmTitle)
            ->line('Bioskop: '.$this->cinemaName.', '.$this->studioName)
            ->line('Jadwal: '.$scheduleLine)
            ->line('Kursi: '.implode(', ', $this->seatLabels))
            ->line('Total dibayar: '.$formattedTotal)
            ->action('Lihat Pesanan & Tiket', $bookingUrl)
            ->line('Demi keamanan, kode QR hanya tampil saat kamu masuk ke akun Richie Cinema.');
    }
}
