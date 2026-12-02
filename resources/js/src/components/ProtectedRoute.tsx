import { ReactNode } from 'react';
import { Alert, Box, Button, CircularProgress, Container } from '@mui/material';
import { Navigate, useLocation } from 'react-router-dom';
import { AuthUser, useAuth } from '../hooks/useAuth';

interface ProtectedRouteProps {
    children: ReactNode;
    allowedRoles?: AuthUser['role'][];
}

const roleHome: Record<AuthUser['role'], string> = {
    customer: '/account',
    staff: '/staff',
    cinema_manager: '/manager',
    admin: '/admin',
};

export function ProtectedRoute({ children, allowedRoles }: ProtectedRouteProps) {
    const { user, loading, authError, retrySessionCheck } = useAuth();
    const location = useLocation();

    if (loading) {
        return (
            <Box className="loading-state" role="status" aria-label="Checking account">
                <CircularProgress color="primary" />
            </Box>
        );
    }

    if (authError) {
        return (
            <Container maxWidth="md" className="account-container">
                <Alert
                    severity="error"
                    action={<Button color="inherit" size="small" onClick={retrySessionCheck}>Retry</Button>}
                >
                    {authError}
                </Alert>
            </Container>
        );
    }

    if (!user) {
        return <Navigate to="/login" state={{ from: location }} replace />;
    }

    if (allowedRoles && !allowedRoles.includes(user.role)) {
        return <Navigate to={roleHome[user.role]} replace />;
    }

    return <>{children}</>;
}
