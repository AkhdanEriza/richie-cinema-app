import type { StudioType } from '@/types/catalog';

export type TicketValidationOutcome =
    | 'accepted'
    | 'rejected_invalid_token'
    | 'rejected_not_found'
    | 'rejected_already_used'
    | 'rejected_not_valid'
    | 'rejected_outside_window';

export interface ValidatorCinemaSummary {
    slug: string;
    name: string;
    city: string;
}

export interface TicketValidationResultDetails {
    film_title: string | null;
    studio_name: string | null;
    studio_type: StudioType | null;
    starts_at: string | null;
    ends_at: string | null;
    seat_label: string | null;
    used_at: string | null;
}

export interface TicketValidationResult {
    outcome: TicketValidationOutcome;
    message: string;
    attempted_at: string;
    details: TicketValidationResultDetails | null;
}

export interface TicketValidationItem {
    outcome: TicketValidationOutcome;
    outcome_label: string;
    attempted_at: string;
    film_title: string | null;
    studio_name: string | null;
    studio_type: StudioType | null;
    seat_label: string | null;
    starts_at: string | null;
}

export interface ValidatorHistoryFilters {
    date: string | null;
    outcome: TicketValidationOutcome | null;
}
