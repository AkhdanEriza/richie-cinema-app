import type { GenreItem, PaginationMeta, StudioType } from './catalog';

export type DayType = 'weekday' | 'weekend';

export interface AdminPageContext {
    role_label: string;
    cinema_name: string | null;
    can_manage_films: boolean;
    can_manage_cinemas: boolean;
}

export interface AdminPaginated<T> {
    data: T[];
    meta: PaginationMeta;
}

export interface AdminFilmItem {
    slug: string;
    title: string;
    duration_minutes: number;
    age_rating: string;
    release_date: string;
    poster: string | null;
    poster_url: string | null;
    genres: GenreItem[];
    is_deleted: boolean;
    updated_at: string | null;
    upcoming_showtimes_count?: number;
}

export interface AdminFilmDetail extends AdminFilmItem {
    synopsis: string;
    trailer_url: string | null;
}

export interface AdminFilmFilters {
    q: string | null;
    sort: 'release_date' | 'title' | 'duration_minutes';
    direction: 'asc' | 'desc';
    per_page: number;
    scope: 'active' | 'trashed';
}

export interface AdminPosterOption {
    file: string;
    url: string;
}

export interface AdminFilmFormOptions {
    genres: GenreItem[];
    posters: AdminPosterOption[];
    age_ratings: string[];
}

export interface AdminCinemaItem {
    slug: string;
    name: string;
    city: string;
    address: string;
    phone: string | null;
    is_enabled: boolean;
    updated_at: string | null;
    studios_count?: number;
}

export interface AdminCinemaFilters {
    q: string | null;
    sort: 'name' | 'city';
    direction: 'asc' | 'desc';
    per_page: number;
}

export interface AdminCinemaOption {
    slug: string;
    name: string;
}

export interface AdminStudioItem {
    ulid: string;
    name: string;
    type: StudioType;
    grid_rows: number;
    grid_cols: number;
    updated_at: string | null;
    cinema?: AdminCinemaOption;
    seats_count?: number;
    enabled_seats_count?: number;
    showtimes_count?: number;
    upcoming_showtimes_count?: number;
}

export interface AdminStudioFilters {
    q: string | null;
    cinema: string | null;
    type: StudioType | null;
    sort: 'name' | 'type' | 'grid_rows';
    direction: 'asc' | 'desc';
    per_page: number;
}

export interface AdminStudioSeatItem {
    row_label: string;
    number: number;
    grid_row: number;
    grid_col: number;
    is_enabled: boolean;
    has_active_claim: boolean;
    has_booking_history: boolean;
}

export interface AdminStudioLayoutDetail extends AdminStudioItem {
    upcoming_showtimes_count: number;
    has_upcoming_showtimes: boolean;
}

export interface AdminPricingRuleCell {
    studio_type: StudioType;
    day_type: DayType;
    price: number | null;
}

export interface AdminShowtimeFilmOption {
    slug: string;
    title: string;
    duration_minutes: number;
    release_date: string;
    is_deleted: boolean;
}

export interface AdminShowtimeStudioOption {
    ulid: string;
    name: string;
    type: StudioType;
    cinema: AdminCinemaOption;
}

export interface AdminShowtimePricingRuleOption {
    cinema_slug: string;
    studio_type: StudioType;
    day_type: DayType;
    price: number;
}

export interface AdminShowtimePreviewItem {
    ulid: string;
    film_title: string;
    starts_at: string;
    ends_at: string;
}

export interface AdminShowtimeItem {
    ulid: string;
    starts_at: string;
    ends_at: string;
    starts_at_wib: string;
    price_per_seat: number;
    updated_at: string | null;
    cinema?: AdminCinemaOption;
    studio?: {
        ulid: string;
        name: string;
        type: StudioType;
    };
    film?: {
        slug: string;
        title: string;
        duration_minutes: number;
        age_rating: string;
        is_deleted: boolean;
    };
    active_bookings_count?: number;
}

export interface AdminShowtimeFilters {
    q: string | null;
    cinema: string | null;
    studio: string | null;
    film: string | null;
    date: string | null;
    period: 'all' | 'upcoming' | 'past';
    sort: 'starts_at' | 'price_per_seat' | 'created_at';
    direction: 'asc' | 'desc';
    per_page: number;
}

export interface AdminShowtimeFilterStudioOption {
    ulid: string;
    name: string;
    type: StudioType;
    cinema_slug: string;
    cinema_name: string;
}

export interface AdminShowtimeFilterFilmOption {
    slug: string;
    title: string;
}

export interface AdminShowtimeFormOptions {
    films: AdminShowtimeFilmOption[];
    studios: AdminShowtimeStudioOption[];
    pricing_rules: AdminShowtimePricingRuleOption[];
    studio_day_showtimes: AdminShowtimePreviewItem[];
    cleaning_gap_minutes: number;
    max_days_ahead: number;
    price_min: number;
    price_max: number;
}
