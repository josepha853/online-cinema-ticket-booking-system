import { createContext, ReactNode, useContext, useEffect, useState } from 'react';
import axios from 'axios';
import { api, authTokenStorageKey, getApiErrorMessage } from '../services/api';

export interface AuthUser {
    user_id: number;
    name: string;
    email: string;
    phone: string | null;
    role: 'customer' | 'staff' | 'cinema_manager' | 'admin';
    status: string;
}

interface AuthResponse {
    data: {
        token: string;
        user: AuthUser;
    };
}

interface AuthContextValue {
    user: AuthUser | null;
    loading: boolean;
    authError: string | null;
    signIn: (email: string, password: string) => Promise<AuthUser>;
    signUp: (values: {
        name: string;
        email: string;
        phone?: string;
        password: string;
        password_confirmation: string;
    }) => Promise<{ email: string }>;
    verifyEmail: (email: string, otp: string) => Promise<AuthUser>;
    signOut: () => Promise<void>;
    retrySessionCheck: () => void;
    updateUser: (user: AuthUser) => void;
}

const AuthContext = createContext<AuthContextValue | null>(null);

export function AuthProvider({ children }: { children: ReactNode }) {
    const [user, setUser] = useState<AuthUser | null>(null);
    const [loading, setLoading] = useState(true);
    const [authError, setAuthError] = useState<string | null>(null);

    function checkSession() {
        const token = window.sessionStorage.getItem(authTokenStorageKey);

        if (!token) {
            setUser(null);
            setLoading(false);
            return;
        }

        setLoading(true);
        setAuthError(null);
        api.get<{ data: AuthUser }>('/auth/user')
            .then((response) => setUser(response.data.data))
            .catch((error: unknown) => {
                if (axios.isAxiosError(error)) {
                    if (error.response?.status === 401) {
                        window.sessionStorage.removeItem(authTokenStorageKey);
                        setUser(null);
                        return;
                    }
                }
                setAuthError(getApiErrorMessage(error));
            })
            .finally(() => setLoading(false));
    }

    useEffect(() => {
        checkSession();
    }, []);

    async function signIn(email: string, password: string): Promise<AuthUser> {
        setAuthError(null);
        const response = await api.post<AuthResponse>('/auth/login', { email, password });
        window.sessionStorage.setItem(authTokenStorageKey, response.data.data.token);
        setUser(response.data.data.user);
        return response.data.data.user;
    }

    async function signUp(values: {
        name: string;
        email: string;
        phone?: string;
        password: string;
        password_confirmation: string;
    }): Promise<{ email: string }> {
        setAuthError(null);
        const response = await api.post<{ data: { email: string } }>('/auth/register', values);
        return response.data.data;
    }

    async function verifyEmail(email: string, otp: string): Promise<AuthUser> {
        setAuthError(null);
        const response = await api.post<AuthResponse>('/auth/verify-email', { email, otp });
        window.sessionStorage.setItem(authTokenStorageKey, response.data.data.token);
        setUser(response.data.data.user);
        return response.data.data.user;
    }

    async function signOut(): Promise<void> {
        try {
            await api.post('/auth/logout');
        } finally {
            window.sessionStorage.removeItem(authTokenStorageKey);
            setUser(null);
        }
    }

    return (
        <AuthContext.Provider value={{
            user,
            loading,
            authError,
            signIn,
            signUp,
            verifyEmail,
            signOut,
            retrySessionCheck: checkSession,
            updateUser: setUser,
        }}>
            {children}
        </AuthContext.Provider>
    );
}

export function useAuth(): AuthContextValue {
    const context = useContext(AuthContext);

    if (!context) {
        throw new Error('useAuth must be used within AuthProvider.');
    }

    return context;
}
