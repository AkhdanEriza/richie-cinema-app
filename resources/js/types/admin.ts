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

export type AdminStaffRole = 'super_admin' | 'cinema_admin' | 'validator';

export interface AdminStaffItem {
    ulid: string;
    name: string;
    email: string;
    role: AdminStaffRole;
    role_label: string;
    cinema: AdminCinemaOption | null;
    has_password: boolean;
    two_factor_enabled: boolean;
    is_locked: boolean;
    locked_at: string | null;
    created_at: string | null;
    updated_at: string | null;
}

export interface AdminStaffFilters {
    q: string | null;
    role: AdminStaffRole | null;
    cinema: string | null;
    status: 'all' | 'active' | 'locked' | 'pending_invitation';
    sort: 'created_at' | 'name' | 'email' | 'role';
    direction: 'asc' | 'desc';
    per_page: number;
}

export interface AdminStaffPermissions {
    can_edit: boolean;
    can_lock: boolean;
    can_unlock: boolean;
    can_resend_invitation: boolean;
    can_reset_two_factor: boolean;
}

export interface AdminCustomerItem {
    ulid: string;
    name: string;
    email: string;
    is_verified: boolean;
    email_verified_at: string | null;
    is_locked: boolean;
    locked_at: string | null;
    bookings_count?: number;
    created_at: string | null;
}

export interface AdminCustomerFilters {
    q: string | null;
    status: 'all' | 'active' | 'locked';
    verified: 'all' | 'verified' | 'unverified';
    sort: 'created_at' | 'name' | 'email' | 'bookings_count';
    direction: 'asc' | 'desc';
    per_page: number;
}

export interface AdminCustomerBookingSummary {
    total: number;
    paid: number;
    pending_payment: number;
    expired: number;
    cancelled: number;
}

export interface AdminCustomerPermissions {
    can_lock: boolean;
    can_unlock: boolean;
}

export type AdminAuditCategory = 'auth' | 'data' | 'security' | 'payment';

export interface AdminAuditLogItem {
    occurred_at: string;
    category: AdminAuditCategory;
    event: string;
    actor: {
        ulid: string;
        name: string;
        role: string;
    } | null;
    actor_role: string | null;
    cinema: AdminCinemaOption | null;
    subject_type: string | null;
    ip_address: string | null;
    request_id: string | null;
    metadata_text: string | null;
}

export interface AdminAuditLogFilters {
    category: AdminAuditCategory | null;
    event: string | null;
    actor: string | null;
    cinema: string | null;
    from: string | null;
    to: string | null;
    sort: 'occurred_at' | 'category' | 'event';
    direction: 'asc' | 'desc';
    per_page: number;
}

export interface AdminConfigItem {
    key: string;
    label: string;
    value: string | intOrBool | string[];
    unit: string | null;
    type: 'number' | 'currency' | 'boolean' | 'list' | 'text';
}

type intOrBool = number | boolean;

export interface AdminConfigGroup {
    id: string;
    title: string;
    description: string;
    items: AdminConfigItem[];
}

export type AdminOccupancyStatus =
    | 'empty'
    | 'low'
    | 'filling'
    | 'almost_full'
    | 'full';

export interface AdminDashboardShowtime {
    ulid: string;
    starts_at: string;
    ends_at: string;
    price_per_seat: number;
    film_title: string;
    studio_name: string;
    studio_type: StudioType;
    cinema_name: string;
    occupied_seats: number;
    total_seats: number;
    occupancy_percent: number;
    occupancy_status: AdminOccupancyStatus;
}

export interface AdminDashboardTodaySales {
    date_wib: string;
    revenue: number;
    tickets_sold: number;
    paid_bookings: number;
}

export interface AdminDashboardAlerts {
    late_success_anomalies_7d: number;
    failed_logins_24h: number;
}

export type AdminSalesReportView =
    | 'summary'
    | 'films'
    | 'cinemas'
    | 'showtimes';

export interface AdminSalesReportFilters {
    from: string;
    to: string;
    cinema: string | null;
    film: string | null;
    studio_type: StudioType | null;
    sort: string;
    direction: 'asc' | 'desc';
    per_page: number;
}

export interface AdminSalesReportFilmOption {
    slug: string;
    title: string;
    is_deleted: boolean;
}

export interface AdminSalesReportStudioTypeOption {
    value: StudioType;
    label: string;
}

export interface AdminSalesReportOptions {
    cinemas: AdminCinemaOption[];
    films: AdminSalesReportFilmOption[];
    studio_types: AdminSalesReportStudioTypeOption[];
}

export interface AdminSalesReportSummary {
    revenue: number;
    tickets_sold: number;
    paid_orders: number;
    average_order_value: number;
    total_sold_showtimes: number;
    total_capacity: number;
    occupancy_percent: number;
    payment_conversion_percent: number | null;
    conversion_paid_count: number;
    conversion_finalized_count: number;
    attendance_rate_percent: number | null;
    used_tickets: number;
    issued_tickets: number;
}

export interface AdminSalesReportDailyPoint {
    day: string;
    revenue: number;
    tickets: number;
    orders: number;
}

export interface AdminSalesReportFilmRow {
    slug: string;
    title: string;
    is_deleted: boolean;
    showtimes_count: number;
    tickets: number;
    orders: number;
    revenue: number;
    sold_showtimes: number;
    capacity: number;
    occupancy_percent: number;
}

export interface AdminSalesReportCinemaRow {
    slug: string;
    name: string;
    showtimes_count: number;
    tickets: number;
    orders: number;
    revenue: number;
    sold_showtimes: number;
    capacity: number;
    occupancy_percent: number;
}

export interface AdminSalesReportShowtimeRow {
    ulid: string;
    starts_at: string;
    showtime_is_deleted: boolean;
    film_slug: string;
    film_title: string;
    film_is_deleted: boolean;
    studio_name: string;
    studio_type: StudioType;
    cinema_slug: string;
    cinema_name: string;
    capacity: number;
    sold: number;
    occupancy_percent: number;
    revenue: number;
}

export interface AdminSalesReportShowtimePagination {
    data: AdminSalesReportShowtimeRow[];
    meta: PaginationMeta;
}

export type AdminBookingStatus =
    | 'pending_payment'
    | 'paid'
    | 'expired'
    | 'cancelled';

export type AdminPaymentStatus =
    | 'initiated'
    | 'succeeded'
    | 'failed'
    | 'expired';

export type AdminPaymentMethod = 'qris' | 'ewallet' | 'virtual_account';

export type AdminTicketStatus = 'valid' | 'used';

export interface AdminBookingCustomer {
    ulid: string | null;
    name: string;
    email: string | null;
}

export interface AdminBookingShowtimeSummary {
    ulid: string;
    starts_at: string;
    ends_at: string;
    is_deleted: boolean;
    film: {
        slug: string;
        title: string;
        age_rating: string;
        duration_minutes: number;
        is_deleted: boolean;
    } | null;
    studio: {
        ulid: string;
        name: string;
        type: StudioType;
    } | null;
}

export interface AdminBookingListItem {
    ulid: string;
    code: string;
    status: AdminBookingStatus;
    seat_count: number;
    unit_price: number;
    total_amount: number;
    created_at: string | null;
    expires_at: string;
    paid_at: string | null;
    cancelled_at: string | null;
    expired_at: string | null;
    seats: string[];
    customer: AdminBookingCustomer | null;
    cinema: {
        slug: string;
        name: string;
        city: string;
    } | null;
    showtime: AdminBookingShowtimeSummary | null;
}

export interface AdminBookingFilters {
    q: string | null;
    status: AdminBookingStatus | null;
    showtime: string | null;
    cinema: string | null;
    from: string | null;
    to: string | null;
    sort: 'created_at' | 'total_amount' | 'status' | 'code';
    direction: 'asc' | 'desc';
    per_page: number;
}

export interface AdminBookingShowtimeOption {
    ulid: string;
    starts_at: string;
    film_title: string;
    studio_name: string;
    cinema_name: string;
}

export interface AdminBookingTimelineItem {
    key: string;
    label: string;
    occurred_at: string;
    tone: 'info' | 'success' | 'warning' | 'neutral';
}

export interface AdminBookingPaymentAttempt {
    ulid: string;
    status: AdminPaymentStatus;
    method: AdminPaymentMethod;
    amount: number;
    created_at: string | null;
    completed_at: string | null;
    expires_at: string;
}

export interface AdminBookingTicketItem {
    ulid: string;
    seat_label: string;
    status: AdminTicketStatus;
    used_at: string | null;
}

export interface AdminBookingTicketSummary {
    total: number;
    valid: number;
    used: number;
}

export interface AdminBookingDetail extends AdminBookingListItem {
    timeline: AdminBookingTimelineItem[];
    payment_attempts: AdminBookingPaymentAttempt[];
    tickets_summary: AdminBookingTicketSummary;
    tickets: AdminBookingTicketItem[];
}
