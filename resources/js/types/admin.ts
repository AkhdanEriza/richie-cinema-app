import type { GenreItem, PaginationMeta } from './catalog';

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
