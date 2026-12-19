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
