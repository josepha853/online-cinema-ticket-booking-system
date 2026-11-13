import { api } from './api';

interface ApiResponse<T> {
    data: T;
    message: string;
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

export interface StaffShow {
    show_id: number;
    show_date: string;
    start_time: string;
    movie: { title: string };
    auditorium: {
        name: string;
        theater: { name: string };
    };
    ticket_types?: Array<{
        type_id: number;
        name: string;
        price: number | string;
        quantity_remaining: number;
    }>;
}

export interface StaffCheckIn {
    checkin_id: number;
    checked_in_at: string;
    result: string;
    ticket: {
        ticket_id: number;
        ticket_code: string;
        booking_item: {
            show_seat: { seat: { row_label: string; seat_number: number } } | null;
            booking: {
                show: {
                    movie: { title: string };
                };
            };
        };
    };
}

export interface StaffDashboardData {
    tickets_checked: number;
    checked_today: number;
    group_bookings_count: number;
    pending_requests_count: number;
    cash_collected: number;
    recent_checkins: StaffCheckIn[];
}

export interface StaffCashPayment {
    payment_id: number;
    booking_id: number;
    payment_reference: string;
    method: string;
    amount: number | string;
    currency: string;
    status: string;
    paid_at: string | null;
    booking?: {
        booking_reference: string;
        user?: { name: string; email: string; phone?: string };
        show?: {
            show_date: string;
            start_time: string;
            movie?: { title: string };
        };
    };
}

export interface StaffCancellationRequest {
    cancellation_id: number;
    booking_id: number;
    reason: string | null;
    fee_amount: number | string;
    refund_amount: number | string;
    status: string;
    created_at: string;
    processed_at: string | null;
    booking?: {
        booking_reference: string;
        total_amount: number | string;
        user?: { name: string; email: string };
        show?: {
            show_date: string;
            start_time: string;
            movie?: { title: string };
        };
    };
}

export async function getStaffDashboard(): Promise<StaffDashboardData> {
    const response = await api.get<ApiResponse<StaffDashboardData>>('/staff/dashboard');
    return response.data.data;
}

export async function getStaffCheckIns(page = 1): Promise<ApiListResponse<StaffCheckIn>> {
    const response = await api.get<ApiListResponse<StaffCheckIn>>('/staff/check-ins', {
        params: { page, per_page: 20 },
    });
    return response.data;
}

export async function getStaffShows(): Promise<StaffShow[]> {
    const response = await api.get<ApiResponse<StaffShow[]>>('/staff/shows');
    return response.data.data;
}

export async function checkInStaffTicket(input: {
    show_id: number;
    qr_payload?: string;
    ticket_code?: string;
}): Promise<{ ticket: StaffCheckIn['ticket']; checkin: { checked_in_at: string } }> {
    const response = await api.post<ApiResponse<{ ticket: StaffCheckIn['ticket']; checkin: { checked_in_at: string } }>>(
        '/ticket-checkins',
        input,
    );
    return response.data.data;
}

export async function createStaffGroupBooking(data: {
    customer_name: string;
    customer_email?: string;
    customer_phone?: string;
    organization_name?: string;
    show_id: number;
    seat_ids: number[];
    ticket_type_id: number;
    payment_method: 'cash' | 'demo' | 'mtn_momo' | 'airtel_money';
}) {
    const response = await api.post<ApiResponse<any>>('/staff/group-bookings', data);
    return response.data.data;
}

export async function getStaffCashCollections(status?: string): Promise<ApiListResponse<StaffCashPayment>> {
    const response = await api.get<ApiListResponse<StaffCashPayment>>('/staff/cash-collections', {
        params: { status },
    });
    return response.data;
}

export async function collectStaffCash(paymentId: number): Promise<StaffCashPayment> {
    const response = await api.post<ApiResponse<StaffCashPayment>>(`/staff/cash-collections/${paymentId}/collect`);
    return response.data.data;
}

export async function getStaffCancellations(): Promise<ApiListResponse<StaffCancellationRequest>> {
    const response = await api.get<ApiListResponse<StaffCancellationRequest>>('/staff/cancellations');
    return response.data;
}

export async function reviewStaffCancellation(cancellationId: number, action: 'approve' | 'reject', staff_note?: string) {
    const response = await api.post<ApiResponse<StaffCancellationRequest>>(`/staff/cancellations/${cancellationId}/review`, {
        action,
        staff_note,
    });
    return response.data.data;
}

export async function getShowSeatsForStaff(showId: number) {
    const response = await api.get<ApiResponse<{
        show: StaffShow;
        seats: Array<{
            show_seat_id: number;
            seat_id: number;
            row_label: string;
            seat_number: number;
            seat_type: string;
            status: 'available' | 'booked' | 'held';
        }>;
    }>>(`/shows/${showId}/seats`);
    return response.data.data;
}
