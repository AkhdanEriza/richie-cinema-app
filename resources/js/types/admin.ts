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
