import { api } from './api';

interface ApiResponse<T> {
    data: T;
    message: string;
}

export interface ManagerDashboardData {
    total_tickets_sold: number;
    total_revenue: number;
    upcoming_shows_count: number;
    occupancy_rate: number;
    total_refunds: number;
    top_movies: Array<{
        movie_id: number;
        title: string;
        genre: string;
        tickets_sold?: number;
    }>;
    charts: {
        daily_ticket_sales: { date: string; tickets_sold: number }[];
        revenue_by_theater: { theater_name: string; revenue: number }[];
        occupancy_by_show: { show: string; occupancy_rate: number }[];
        top_movies: { movie_title: string; tickets_sold: number }[];
    };
    upcoming_shows: Array<{
        show_id: number;
        show_date: string;
        start_time: string;
        movie: { title: string };
        auditorium: {
            name: string;
            theater: { name: string };
        };
    }>;
}

export async function getManagerDashboard(): Promise<ManagerDashboardData> {
    const response = await api.get<ApiResponse<ManagerDashboardData>>('/manager/dashboard');
    return response.data.data;
}

export async function getManagerTicketSales(page = 1) {
    const response = await api.get('/manager/ticket-sales', { params: { page, per_page: 20 } });
    return response.data;
}

export async function getManagerRevenue(page = 1) {
    const response = await api.get('/manager/revenue', { params: { page, per_page: 20 } });
    return response.data;
}

export async function getManagerOccupancy(page = 1) {
    const response = await api.get('/manager/occupancy', { params: { page, per_page: 20 } });
    return response.data;
}

export async function getManagerStaffActivity(page = 1) {
    const response = await api.get('/manager/staff-activity', { params: { page, per_page: 25 } });
    return response.data;
}

