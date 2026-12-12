export type AgeRating = 'SU' | '13+' | '17+' | '21+';

export type StudioType = 'regular' | 'premier' | 'large_screen';

export type FilmCatalogStatus = 'now_showing' | 'coming_soon' | null;

export interface GenreItem {
    slug: string;
    name: string;
}

export interface FilmCardItem {
    slug: string;
    title: string;
    poster_url: string | null;
    age_rating: AgeRating;
    duration_minutes: number;
    genres: GenreItem[];
    status: FilmCatalogStatus;
    release_date: string;
}

export interface FilmDetailItem extends FilmCardItem {
    synopsis: string;
    trailer_url: string | null;
}

export interface CinemaStudioItem {
    name: string;
    type: StudioType;
    seat_count: number;
}

export interface CinemaItem {
    slug: string;
    name: string;
    city: string;
    address: string;
    phone: string | null;
    studios: CinemaStudioItem[];
}

export interface CinemaOption {
    slug: string;
    name: string;
}

export interface ShowtimeItem {
    ulid: string;
    starts_at: string;
    ends_at: string;
    price_per_seat: number;
    studio: {
        name: string;
        type: StudioType;
    };
    cinema: {
        slug: string;
        name: string;
    };
    is_bookable: boolean;
    available_seats: number;
    is_almost_full: boolean;
}

export interface CinemaFilmScheduleItem {
    film: FilmCardItem;
    showtimes: ShowtimeItem[];
}

export interface PaginationMeta {
    page: number;
    per_page: number;
    total: number;
    last_page: number;
}

export interface Paginated<T> {
    data: T[];
    meta: PaginationMeta;
}

export interface FilmIndexFilters {
    q: string | null;
    genre: string | null;
    status: 'now' | 'soon' | null;
    sort: 'release_date' | 'title';
}

export interface FilmShowFilters {
    date: string;
    cinema: string | null;
    studio_type: StudioType | null;
    nearest_date: string | null;
}

export interface CinemaShowFilters {
    date: string;
    nearest_date: string | null;
}
