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
    };
    ticket_types: TicketType[];
}

export interface Movie {
    movie_id: number;
    title: string;
    description: string;
    genre: string;
    cast: string;
    language: string;
    duration: number;
    rating: string | number;
    poster_path: string | null;
    trailer_url: string | null;
    shows: MovieShow[];
}

export interface MovieFilters {
    q?: string;
    city?: string;
    genre?: string;
    language?: string;
    date?: string;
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
