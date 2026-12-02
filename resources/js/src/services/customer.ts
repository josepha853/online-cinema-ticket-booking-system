import { api } from './api';
import { Movie, MovieShow } from './catalog';

interface ApiListResponse<T> {
    data: T[];
    meta: {
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
}

interface ApiResponse<T> {
    data: T;
    message: string;
}

export interface CustomerTicket {
    ticket_id: number;
    ticket_code: string;
    checked_in: boolean;
    checked_in_at: string | null;
    status: string;
}

export interface CustomerBookingItem {
    booking_item_id: number;
    price: string | number;
    status: string;
    ticket_type: { name: string };
    show_seat: {
        seat: { row_label: string; seat_number: number };
    } | null;
    ticket: CustomerTicket | null;
}

export interface CustomerPayment {
    payment_id: number;
    payment_reference: string | null;
    method: string;
    amount: string | number;
    currency: string;
    status: string;
    paid_at: string | null;
    failed_at?: string | null;
}

export interface CustomerCancellation {
    cancellation_id: number;
    reason: string | null;
    fee_amount: string | number;
    refund_amount: string | number;
    status: string;
    created_at: string;
}

export interface CustomerRefund {
    refund_id: number;
    amount: string | number;
    reason: string | null;
    status: string;
    processed_at: string | null;
}

export interface CustomerBooking {
    booking_id: number;
    booking_reference: string;
    show_id: number;
    subtotal: string | number;
    total_amount: string | number;
    currency: string;
    status: string;
    expires_at: string | null;
    created_at: string;
    show: MovieShow & {
        movie: Movie;
    };
    items: CustomerBookingItem[];
    payments: CustomerPayment[];
    cancellations: CustomerCancellation[];
    refunds: CustomerRefund[];
}

export interface WalletSummary {
    balance: string | number;
    currency: string;
    updated_at: string | null;
}

export interface WalletTopUpResult {
    transaction: WalletTransaction;
    balance: string | number;
    currency: string;
    simulated: boolean;
}

export interface CustomerPaymentOptions {
    card_enabled: boolean;
    cash_enabled: boolean;
}

export interface CheckoutQuote {
    subtotal: string | number;
    promotion_discount: string | number;
    booking_fee: string | number;
    total: string | number;
    currency: string;
}

export interface WalletTransaction {
    transaction_id: number;
    transaction_type: string;
    amount: string | number;
    reference: string | null;
    status: string;
    created_at: string;
    booking: { booking_id: number; booking_reference: string } | null;
}

export interface LoyaltySummary {
    points_balance: number;
    updated_at: string | null;
}

export interface LoyaltyTransaction {
    loyalty_transaction_id: number;
    points: number;
    transaction_type: string;
    created_at: string;
    booking: { booking_id: number; booking_reference: string } | null;
}

export interface CustomerNotification {
    notification_id: number;
    message: string;
    type: string;
    is_read: boolean;
    sent_at: string | null;
}

export interface CustomerFavorite {
    favorite_id: number;
    movie_id: number;
    movie: Movie;
}

export interface CustomerFeedback {
    feedback_id: number;
    show_id: number;
    rating: number;
    comment: string | null;
    status: string;
    created_at: string;
    show: MovieShow & { movie: Movie };
}

export interface CustomerProfile {
    user_id: number;
    name: string;
    email: string;
    phone: string | null;
    role: 'customer' | 'staff' | 'cinema_manager' | 'admin';
    status: string;
}

export interface ShowDetails extends MovieShow {
    movie: Movie;
}

export interface ShowSeatAvailability {
    show_seat_id: number;
    seat_id: number;
    status: string;
    hold_expires_at: string | null;
    seat: {
        row_label: string;
        seat_number: number;
        seat_type: string;
    };
}

export async function getCustomerBookings(): Promise<CustomerBooking[]> {
    const response = await api.get<ApiListResponse<CustomerBooking>>('/bookings', {
        params: { per_page: 100 },
    });

    return response.data.data;
}

export async function getWalletSummary(): Promise<WalletSummary> {
    const response = await api.get<ApiResponse<WalletSummary>>('/wallet');

    return response.data.data;
}

export async function topUpCustomerWallet(amount: number, idempotencyKey: string): Promise<WalletTopUpResult> {
    const response = await api.post<ApiResponse<WalletTopUpResult>>(
        '/wallet/top-ups',
        { amount },
        { headers: { 'Idempotency-Key': idempotencyKey } },
    );

    return response.data.data;
}

export async function getCustomerPaymentOptions(showId: number): Promise<CustomerPaymentOptions> {
    const response = await api.get<ApiResponse<CustomerPaymentOptions>>('/payment-options', {
        params: { show_id: showId },
    });

    return response.data.data;
}

export async function getWalletTransactions(): Promise<WalletTransaction[]> {
    const response = await api.get<ApiListResponse<WalletTransaction>>('/wallet/transactions', {
        params: { per_page: 100 },
    });

    return response.data.data;
}

export async function getLoyaltySummary(): Promise<LoyaltySummary> {
    const response = await api.get<ApiResponse<LoyaltySummary>>('/loyalty');

    return response.data.data;
}

export async function getLoyaltyTransactions(): Promise<LoyaltyTransaction[]> {
    const response = await api.get<ApiListResponse<LoyaltyTransaction>>('/loyalty/transactions', {
        params: { per_page: 100 },
    });

    return response.data.data;
}

export async function getCustomerNotifications(): Promise<CustomerNotification[]> {
    const response = await api.get<ApiListResponse<CustomerNotification>>('/notifications', {
        params: { per_page: 100 },
    });

    return response.data.data;
}

export async function getCustomerFavorites(): Promise<CustomerFavorite[]> {
    const response = await api.get<ApiListResponse<CustomerFavorite>>('/favorites', {
        params: { per_page: 100 },
    });

    return response.data.data;
}

export async function getCustomerFeedback(): Promise<CustomerFeedback[]> {
    const response = await api.get<ApiListResponse<CustomerFeedback>>('/feedback/mine', {
        params: { per_page: 100 },
    });

    return response.data.data;
}

export async function markNotificationRead(notificationId: number): Promise<void> {
    await api.patch(`/notifications/${notificationId}/read`);
}

export async function markAllNotificationsRead(): Promise<void> {
    await api.patch('/notifications/read-all');
}

export async function removeFavorite(movieId: number): Promise<void> {
    await api.delete(`/favorites/${movieId}`);
}

export async function addFavorite(movieId: number): Promise<void> {
    await api.post('/favorites', { movie_id: movieId });
}

export async function updateCustomerProfile(values: {
    name: string;
    email: string;
    phone: string;
}): Promise<CustomerProfile> {
    const response = await api.patch<ApiResponse<CustomerProfile>>('/auth/profile', values);

    return response.data.data;
}

export async function updateCustomerPassword(values: {
    current_password: string;
    password: string;
    password_confirmation: string;
}): Promise<void> {
    await api.put('/auth/password', values);
}

export async function submitCustomerFeedback(values: {
    show_id: number;
    rating: number;
    comment: string;
}): Promise<void> {
    await api.post('/feedback', values);
}

export async function cancelCustomerBooking(bookingId: number, reason: string): Promise<void> {
    await api.delete(`/bookings/${bookingId}`, { data: { reason } });
}

export async function getShowDetails(showId: number): Promise<ShowDetails> {
    const response = await api.get<ApiResponse<ShowDetails>>(`/catalog/shows/${showId}`);

    return response.data.data;
}

export async function getCustomerBookingDetails(bookingId: number): Promise<CustomerBooking> {
    const response = await api.get<ApiResponse<CustomerBooking>>(`/bookings/${bookingId}`);

    return response.data.data;
}

export async function getShowSeats(showId: number): Promise<ShowSeatAvailability[]> {
    const response = await api.get<ApiResponse<ShowSeatAvailability[]>>(`/shows/${showId}/seats`);

    return response.data.data;
}

export async function holdShowSeats(showId: number, seatIds: number[]): Promise<void> {
    await api.post(`/shows/${showId}/seat-holds`, { seat_ids: seatIds });
}

export async function releaseShowSeats(showId: number): Promise<void> {
    await api.delete(`/shows/${showId}/seat-holds`);
}

export async function createCustomerBooking(
    showId: number,
    items: { seat_id: number; ticket_type_id: number }[],
    promotionCode: string,
    loyaltyPoints: number,
    idempotencyKey: string,
): Promise<CustomerBooking> {
    const response = await api.post<ApiResponse<CustomerBooking>>(
        `/shows/${showId}/bookings`,
        {
            items,
            ...(promotionCode ? { promotion_code: promotionCode } : {}),
            ...(loyaltyPoints > 0 ? { loyalty_points: loyaltyPoints } : {}),
        },
        { headers: { 'Idempotency-Key': idempotencyKey } },
    );

    return response.data.data;
}

export async function quoteCustomerBooking(
    showId: number,
    items: { seat_id: number; ticket_type_id: number }[],
    promotionCode: string,
): Promise<CheckoutQuote> {
    const response = await api.post<ApiResponse<CheckoutQuote>>(
        `/shows/${showId}/booking-quotes`,
        {
            items,
            ...(promotionCode ? { promotion_code: promotionCode } : {}),
        },
    );

    return response.data.data;
}

export async function payCustomerBookingWithWallet(bookingId: number, idempotencyKey: string): Promise<CustomerBooking> {
    const response = await api.post<ApiResponse<{ booking: CustomerBooking }>>(
        `/bookings/${bookingId}/payments`,
        { method: 'wallet' },
        { headers: { 'Idempotency-Key': idempotencyKey } },
    );

    return response.data.data.booking;
}

export async function payCustomerBookingWithCard(bookingId: number, idempotencyKey: string): Promise<CustomerBooking> {
    const response = await api.post<ApiResponse<{ booking: CustomerBooking }>>(
        `/bookings/${bookingId}/payments`,
        { method: 'card' },
        { headers: { 'Idempotency-Key': idempotencyKey } },
    );

    return response.data.data.booking;
}

export async function reserveCustomerBookingForCash(
    bookingId: number,
    idempotencyKey: string,
): Promise<CustomerBooking> {
    const response = await api.post<ApiResponse<{ booking: CustomerBooking }>>(
        `/bookings/${bookingId}/payments`,
        { method: 'cash' },
        { headers: { 'Idempotency-Key': idempotencyKey } },
    );

    return response.data.data.booking;
}

export async function getTicketQr(ticketId: number): Promise<Blob> {
    const response = await api.get<Blob>(`/tickets/${ticketId}/qr`, { responseType: 'blob' });

    return response.data;
}
