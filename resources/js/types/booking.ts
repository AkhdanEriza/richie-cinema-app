import type { AgeRating, StudioType } from './catalog';

export type ServerSeatState =
    | 'available'
    | 'held'
    | 'sold'
    | 'unavailable'
    | 'mine';

export type VisualSeatState = ServerSeatState | 'selected';

export interface SeatState {
    label: string;
    row: number;
    col: number;
    state: ServerSeatState;
}

export interface ShowtimeSeatMapShowtime {
    ulid: string;
    starts_at: string;
    ends_at: string;
    price_per_seat: number;
    is_bookable: boolean;
    film: {
        slug: string;
        title: string;
        age_rating: AgeRating;
        duration_minutes: number;
        poster_url: string | null;
    };
    cinema: {
        slug: string;
        name: string;
        city: string;
    };
}

export interface ShowtimeSeatMapStudio {
    name: string;
    type: StudioType;
    grid_rows: number;
    grid_cols: number;
    row_labels: string[];
}

export interface PendingBookingRef {
    ulid: string;
}

export type BookingStatus =
    | 'pending_payment'
    | 'paid'
    | 'expired'
    | 'cancelled';

export type PaymentMethod = 'qris' | 'ewallet' | 'virtual_account';

export type PaymentStatus = 'initiated' | 'succeeded' | 'failed' | 'expired';

export type TicketStatus = 'valid' | 'used';

export interface CustomerTicketSummary {
    ulid: string;
    code: string;
    seat_label: string;
    status: TicketStatus;
    used_at: string | null;
}

export interface CustomerTicketDetail {
    ulid: string;
    code: string;
    seat_label: string;
    status: TicketStatus;
    used_at: string | null;
    validation_window_before_minutes: number;
    validation_window_starts_at: string;
    validation_window_ends_at: string;
    booking: {
        ulid: string;
        code: string;
        paid_at: string | null;
    };
    showtime: {
        ulid: string;
        starts_at: string;
        ends_at: string;
        film: {
            slug: string;
            title: string;
            age_rating: AgeRating;
            duration_minutes: number;
            poster_url: string | null;
        };
        cinema: {
            slug: string;
            name: string;
            city: string;
        };
        studio: {
            name: string;
            type: StudioType;
        };
    };
}

export interface CustomerPaymentAttempt {
    ulid: string;
    method: PaymentMethod;
    status: PaymentStatus;
    amount: number;
    expires_at: string;
    completed_at: string | null;
    gateway_reference: string | null;
    failure_reason: string | null;
    is_actionable: boolean;
}

export interface CustomerBookingIndexFilters {
    status: BookingStatus | null;
}

export interface CustomerBooking {
    ulid: string;
    code: string;
    status: BookingStatus;
    seat_count: number;
    unit_price: number;
    total_amount: number;
    expires_at: string;
    paid_at: string | null;
    cancelled_at: string | null;
    expired_at: string | null;
    seats: string[];
    showtime: {
        ulid: string;
        starts_at: string;
        ends_at: string;
        is_bookable: boolean;
        film: {
            slug: string;
            title: string;
            age_rating: AgeRating;
            duration_minutes: number;
            poster_url: string | null;
        };
        cinema: {
            slug: string;
            name: string;
            city: string;
        };
        studio: {
            name: string;
            type: StudioType;
        };
    };
}
