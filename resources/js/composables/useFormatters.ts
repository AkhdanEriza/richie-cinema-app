import type { PaymentMethod } from '@/types/booking';
import type { AgeRating, StudioType } from '@/types/catalog';

const rupiahFormatter = new Intl.NumberFormat('id-ID');

const timeWibFormatter = new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Jakarta',
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
});

const dateWibFormatter = new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Jakarta',
    weekday: 'long',
    day: 'numeric',
    month: 'short',
    year: 'numeric',
});

const shortWeekdayWibFormatter = new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Jakarta',
    weekday: 'short',
});

const shortDayMonthWibFormatter = new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Jakarta',
    day: 'numeric',
    month: 'short',
});

const ymdWibFormatter = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Jakarta',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
});

function parseDateValue(value: string): Date {
    if (/^\d{4}-\d{2}-\d{2}$/.test(value)) {
        return new Date(`${value}T00:00:00+07:00`);
    }

    return new Date(value);
}

export function formatRupiah(amount: number): string {
    return `Rp ${rupiahFormatter.format(amount)}`;
}

export function formatTimeWib(isoUtc: string): string {
    const date = parseDateValue(isoUtc);
    if (Number.isNaN(date.getTime())) {
        return '-';
    }

    const formatted = timeWibFormatter.format(date).replace(/:/g, '.');

    return `${formatted} WIB`;
}

export function formatDateWib(value: string): string {
    const date = parseDateValue(value);
    if (Number.isNaN(date.getTime())) {
        return '-';
    }

    return dateWibFormatter.format(date);
}

export function formatDateTimeWib(isoUtc: string): string {
    const date = parseDateValue(isoUtc);
    if (Number.isNaN(date.getTime())) {
        return '-';
    }

    return `${formatDateWib(isoUtc)}, ${formatTimeWib(isoUtc)}`;
}

export function toWibDateString(isoUtc: string): string {
    const date = parseDateValue(isoUtc);
    if (Number.isNaN(date.getTime())) {
        return '';
    }

    return ymdWibFormatter.format(date);
}

export function formatShortDateTabWib(
    ymd: string,
    todayYmd?: string,
): {
    weekday: string;
    dayMonth: string;
    fullLabel: string;
    isToday: boolean;
} {
    const date = parseDateValue(ymd);
    const isToday = todayYmd !== undefined && ymd === todayYmd;

    if (Number.isNaN(date.getTime())) {
        return {
            weekday: ymd,
            dayMonth: '',
            fullLabel: ymd,
            isToday,
        };
    }

    const weekday = isToday
        ? 'Hari ini'
        : shortWeekdayWibFormatter.format(date);
    const dayMonth = shortDayMonthWibFormatter.format(date);
    const fullLabel = `${weekday}, ${dayMonth}`;

    return {
        weekday,
        dayMonth,
        fullLabel,
        isToday,
    };
}

export function formatDuration(minutes: number): string {
    const safeMinutes = Math.max(0, Math.round(minutes));
    const hours = Math.floor(safeMinutes / 60);
    const remainingMinutes = safeMinutes % 60;

    if (hours === 0) {
        return `${remainingMinutes} menit`;
    }

    if (remainingMinutes === 0) {
        return `${hours} jam`;
    }

    return `${hours} jam ${remainingMinutes} menit`;
}

export function formatAgeRating(rating: AgeRating): string {
    if (rating === 'SU') {
        return 'Semua Umur';
    }

    return rating;
}

export function formatStudioType(type: StudioType): string {
    switch (type) {
        case 'premier':
            return 'Premier';
        case 'large_screen':
            return 'Layar Lebar';
        case 'regular':
        default:
            return 'Reguler';
    }
}

export function formatPaymentMethod(method: PaymentMethod): string {
    switch (method) {
        case 'ewallet':
            return 'E-Wallet';
        case 'virtual_account':
            return 'Virtual Account';
        case 'qris':
        default:
            return 'QRIS';
    }
}

export function useFormatters() {
    return {
        formatRupiah,
        formatTimeWib,
        formatDateWib,
        formatDateTimeWib,
        toWibDateString,
        formatShortDateTabWib,
        formatDuration,
        formatAgeRating,
        formatStudioType,
        formatPaymentMethod,
    };
}
