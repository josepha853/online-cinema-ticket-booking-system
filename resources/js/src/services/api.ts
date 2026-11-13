import axios from 'axios';

export const authTokenStorageKey = 'cinema_booking_token';

export const api = axios.create({
    baseURL: import.meta.env.VITE_API_BASE_URL ?? '/api/v1',
    headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    },
    timeout: 15000,
});

api.interceptors.request.use((config) => {
    const token = window.sessionStorage.getItem(authTokenStorageKey);

    if (token) {
        config.headers.Authorization = `Bearer ${token}`;
    }

    return config;
});

export function getApiErrorMessage(error: unknown): string {
    if (axios.isAxiosError(error)) {
        const responseMessage = error.response?.data?.message;

        if (typeof responseMessage === 'string') {
            return responseMessage;
        }

        if (error.response?.status === 0 || !error.response) {
            return 'Could not connect to the cinema service. Please try again.';
        }
    }

    return 'Something went wrong. Please try again.';
}

export function getApiValidationErrors(error: unknown): Record<string, string> {
    if (!axios.isAxiosError<{ errors?: Record<string, string[]> }>(error)) {
        return {};
    }

    return Object.fromEntries(
        Object.entries(error.response?.data?.errors ?? {}).map(([field, messages]) => [
            field,
            messages[0] ?? 'Invalid value.',
        ]),
    );
}
