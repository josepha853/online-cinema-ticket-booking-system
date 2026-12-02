import { api } from './api';

export interface TicketType {
    type_id: number;
    name: string;
    price: string | number;
    quantity_remaining: number;
}

export interface Theater {
    theater_id: number;
    name: string;
    city: string;
    address: string;
}

export interface CatalogFilters {
    cities: string[];
    theaters: Theater[];
    genres: string[];
    languages: string[];
    showtimes: string[];
}

export interface SeatingLayout {
    layout_id: number;
    layout_name: string;
    layout_data: {
        rows: Array<{
            label: string;
            seats: number[];
        }>;
    };
}

export interface MovieShow {
    show_id: number;
    show_date: string;
    start_time: string;
    end_time: string;
    language: string;
    show_type: string;
    auditorium: {
        name: string;
        theater: Theater;
        active_layout?: SeatingLayout | null;
    };
    ticket_types: TicketType[];
}

export interface Movie {
    movie_id: number;
    title: string;
    description: string | null;
    genre: string | null;
    cast: string | null;
    language: string;
    duration: number;
    rating: string | number | null;
    poster_path: string | null;
    trailer_url: string | null;
    shows: MovieShow[];
}

export interface MovieFilters {
    q?: string;
    city?: string;
    theater_id?: string;
    genre?: string;
    language?: string;
    date?: string;
    time?: string;
}

interface ApiListResponse<T> {
    data: T[];
    meta: {
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
}

interface ApiDataResponse<T> {
    data: T;
}

export async function getCatalogFilters(): Promise<CatalogFilters> {
    const response = await api.get<ApiDataResponse<CatalogFilters>>('/catalog/filters');
    return response.data.data;
}

export async function getMovies(
    filters: MovieFilters,
    page = 1,
): Promise<ApiListResponse<Movie>> {
    const response = await api.get<ApiListResponse<Movie>>('/catalog/movies', {
        params: Object.fromEntries(
            Object.entries({ ...filters, page }).filter(([, value]) => value !== undefined && value !== ''),
        ),
    });

    return response.data;
}
