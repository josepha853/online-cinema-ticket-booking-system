import { FormEvent, useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import {
    Alert,
    Box,
    Button,
    Container,
    Dialog,
    DialogActions,
    DialogContent,
    DialogTitle,
    IconButton,
    InputAdornment,
    TextField,
    Typography,
} from '@mui/material';
import VisibilityRoundedIcon from '@mui/icons-material/VisibilityRounded';
import VisibilityOffRoundedIcon from '@mui/icons-material/VisibilityOffRounded';
import LockResetRoundedIcon from '@mui/icons-material/LockResetRounded';
import CheckCircleRoundedIcon from '@mui/icons-material/CheckCircleRounded';
import { useAuth } from '../hooks/useAuth';
import { api, getApiErrorMessage, getApiValidationErrors } from '../services/api';

interface AuthPageProps {
    mode: 'login' | 'register';
}

export function AuthPage({ mode }: AuthPageProps) {
    const isRegister = mode === 'register';
    const { signIn, signUp } = useAuth();
    const navigate = useNavigate();
    const location = useLocation();

    // Form inputs
    const [name, setName] = useState('');
    const [email, setEmail] = useState('');
    const [phone, setPhone] = useState('');
    const [password, setPassword] = useState('');
    const [passwordConfirmation, setPasswordConfirmation] = useState('');
    const [showPassword, setShowPassword] = useState(false);
    const [showPasswordConfirmation, setShowPasswordConfirmation] = useState(false);

    // States
    const [error, setError] = useState('');
    const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});
    const [submitting, setSubmitting] = useState(false);

    // Forgot / Reset Password Dialog States
    const [forgotOpen, setForgotOpen] = useState(false);
    const [forgotStep, setForgotStep] = useState<'request' | 'reset'>('request');
    const [forgotEmail, setForgotEmail] = useState('');
    const [resetToken, setResetToken] = useState('');
    const [newResetPassword, setNewResetPassword] = useState('');
    const [newResetPasswordConfirm, setNewResetPasswordConfirm] = useState('');
    const [showResetPassword, setShowResetPassword] = useState(false);
    const [showResetPasswordConfirm, setShowResetPasswordConfirm] = useState(false);
    const [forgotLoading, setForgotLoading] = useState(false);
    const [forgotMessage, setForgotMessage] = useState<{ text: string; severity: 'success' | 'error' | 'info' } | null>(null);

    const returnLocation = (location.state as {
        from?: { pathname?: string; search?: string; hash?: string };
    } | null)?.from;
    const returnTo = returnLocation?.pathname?.startsWith('/')
        && !returnLocation.pathname.startsWith('//')
        ? {
            pathname: returnLocation.pathname,
            search: returnLocation.search ?? '',
            hash: returnLocation.hash ?? '',
        }
        : '/account';

    async function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setError('');
        setFieldErrors({});

        if (isRegister) {
            const passwordErrors: string[] = [];

            if (password.length < 12) passwordErrors.push('Use at least 12 characters.');
            if (!/[A-Z]/.test(password)) passwordErrors.push('Add at least one uppercase letter.');
            if (!/[0-9]/.test(password)) passwordErrors.push('Add at least one number.');
            if (!/[^A-Za-z0-9]/.test(password)) passwordErrors.push('Add at least one special character.');
            if (password !== passwordConfirmation) passwordErrors.push('The passwords do not match.');

            if (passwordErrors.length) {
                setFieldErrors({ password: passwordErrors.join(' ') });
                return;
            }
        }

        setSubmitting(true);

        try {
            if (isRegister) {
                await signUp({
                    name,
                    email,
                    ...(phone ? { phone } : {}),
                    password,
                    password_confirmation: passwordConfirmation,
                });
                navigate(returnTo, { replace: true });
            } else {
                const signedInUser = await signIn(email, password);
                navigate(
                    signedInUser.role === 'admin'
                        ? '/admin'
                        : signedInUser.role === 'cinema_manager'
                            ? '/manager'
                            : signedInUser.role === 'staff'
                                ? '/staff'
                                : returnTo,
                    { replace: true },
                );
            }
        } catch (requestError) {
            setError(getApiErrorMessage(requestError));
            setFieldErrors(getApiValidationErrors(requestError));
        } finally {
            setSubmitting(false);
        }
    }

    // Handle Forgot Password Request
    async function handleRequestReset(e: React.FormEvent) {
        e.preventDefault();
        if (!forgotEmail.trim()) return;

        setForgotLoading(true);
        setForgotMessage(null);
        try {
            const res = await api.post('/auth/forgot-password', { email: forgotEmail.trim() });
            const token = res.data?.data?.reset_token;
            if (token) {
                setResetToken(token);
                setForgotStep('reset');
                setForgotMessage({
                    text: 'Reset token generated! Enter your new password below to reset your account.',
                    severity: 'success',
                });
            } else {
                setForgotStep('reset');
                setForgotMessage({
                    text: 'If an account exists, a reset code was sent. Enter the code and your new password.',
                    severity: 'info',
                });
            }
        } catch (err) {
            setForgotMessage({ text: getApiErrorMessage(err), severity: 'error' });
        } finally {
            setForgotLoading(false);
        }
    }

    // Handle Confirm Reset Password
    async function handleConfirmReset(e: React.FormEvent) {
        e.preventDefault();
        if (newResetPassword !== newResetPasswordConfirm) {
            setForgotMessage({ text: 'Passwords do not match.', severity: 'error' });
            return;
        }

        if (newResetPassword.length < 12) {
            setForgotMessage({ text: 'Password must have at least 12 characters.', severity: 'error' });
            return;
        }

        setForgotLoading(true);
        try {
            await api.post('/auth/reset-password', {
                email: forgotEmail.trim(),
                token: resetToken.trim(),
                password: newResetPassword,
                password_confirmation: newResetPasswordConfirm,
            });

            setForgotMessage({
                text: 'Password successfully reset! You can now sign in with your new password.',
                severity: 'success',
            });
            setTimeout(() => {
                setForgotOpen(false);
                setForgotStep('request');
                setPassword('');
            }, 2500);
        } catch (err) {
            setForgotMessage({ text: getApiErrorMessage(err), severity: 'error' });
        } finally {
            setForgotLoading(false);
        }
    }

    return (
        <Box className={`auth-page ${isRegister ? 'auth-page-register' : 'auth-page-login'}`}>
            <Container maxWidth="sm" className="auth-container">
                <Box className="auth-card">
                    <Typography className="eyebrow">{isRegister ? 'JOIN CINEMABOOK' : 'WELCOME BACK'}</Typography>
                    <Typography component="h1" className="auth-title">
                        {isRegister ? 'Make room for movie nights.' : 'Good to see you again.'}
                    </Typography>
                    <Typography className="auth-description">
                        {isRegister
                            ? 'Create a customer account to keep your tickets and bookings together.'
                            : 'Sign in to pick up where your next movie night begins.'}
                    </Typography>

                    {error && <Alert severity="error" className="auth-alert">{error}</Alert>}

                    <Box component="form" className="auth-form" onSubmit={handleSubmit}>
                        {isRegister && (
                            <TextField
                                label="Full name"
                                value={name}
                                onChange={(event) => setName(event.target.value)}
                                autoComplete="name"
                                required
                                error={Boolean(fieldErrors.name)}
                                helperText={fieldErrors.name}
                            />
                        )}
                        <TextField
                            label="Email address"
                            type="email"
                            value={email}
                            onChange={(event) => setEmail(event.target.value)}
                            autoComplete="email"
                            required
                            error={Boolean(fieldErrors.email)}
                            helperText={fieldErrors.email}
                        />
                        {isRegister && (
                            <TextField
                                label="Phone number (optional)"
                                type="tel"
                                value={phone}
                                onChange={(event) => setPhone(event.target.value)}
                                autoComplete="tel"
                                error={Boolean(fieldErrors.phone)}
                                helperText={fieldErrors.phone}
                            />
                        )}
                        <TextField
                            label="Password"
                            type={showPassword ? 'text' : 'password'}
                            value={password}
                            onChange={(event) => setPassword(event.target.value)}
                            autoComplete={isRegister ? 'new-password' : 'current-password'}
                            required
                            error={Boolean(fieldErrors.password)}
                            helperText={fieldErrors.password || (isRegister ? 'At least 12 characters with uppercase, number and symbol.' : undefined)}
                            InputProps={{
                                endAdornment: (
                                    <InputAdornment position="end">
                                        <IconButton
                                            aria-label={showPassword ? 'Hide password' : 'Show password'}
                                            onClick={() => setShowPassword((prev) => !prev)}
                                            edge="end"
                                        >
                                            {showPassword ? <VisibilityOffRoundedIcon /> : <VisibilityRoundedIcon />}
                                        </IconButton>
                                    </InputAdornment>
                                ),
                            }}
                        />
                        {isRegister && (
                            <TextField
                                label="Confirm password"
                                type={showPasswordConfirmation ? 'text' : 'password'}
                                value={passwordConfirmation}
                                onChange={(event) => setPasswordConfirmation(event.target.value)}
                                autoComplete="new-password"
                                required
                                error={Boolean(fieldErrors.password_confirmation)}
                                helperText={fieldErrors.password_confirmation}
                                InputProps={{
                                    endAdornment: (
                                        <InputAdornment position="end">
                                            <IconButton
                                                aria-label={showPasswordConfirmation ? 'Hide password confirmation' : 'Show password confirmation'}
                                                onClick={() => setShowPasswordConfirmation((prev) => !prev)}
                                                edge="end"
                                            >
                                                {showPasswordConfirmation ? <VisibilityOffRoundedIcon /> : <VisibilityRoundedIcon />}
                                            </IconButton>
                                        </InputAdornment>
                                    ),
                                }}
                            />
                        )}

                        {!isRegister && (
                            <Box sx={{ display: 'flex', justifyContent: 'flex-end', mt: -0.5 }}>
                                <Button
                                    variant="text"
                                    size="small"
                                    onClick={() => {
                                        setForgotEmail(email);
                                        setForgotStep('request');
                                        setForgotMessage(null);
                                        setForgotOpen(true);
                                    }}
                                    sx={{
                                        color: '#f5b942',
                                        textTransform: 'none',
                                        fontWeight: 600,
                                        fontSize: '0.82rem',
                                        p: 0,
                                        '&:hover': { background: 'transparent', textDecoration: 'underline' },
                                    }}
                                >
                                    Forgot password?
                                </Button>
                            </Box>
                        )}

                        <Button type="submit" variant="contained" disabled={submitting} className="auth-submit">
                            {submitting ? 'Please wait…' : isRegister ? 'Create customer account' : 'Sign in'}
                        </Button>
                    </Box>

                    <Typography className="auth-switch">
                        {isRegister ? 'Already have an account?' : 'New to our cinema?'}{' '}
                        <Link to={isRegister ? '/login' : '/register'} state={location.state}>
                            {isRegister ? 'Sign in' : 'Create an account'}
                        </Link>
                    </Typography>
                </Box>
            </Container>

            {/* Forgot / Reset Password Dialog */}
            <Dialog
                open={forgotOpen}
                onClose={() => setForgotOpen(false)}
                maxWidth="xs"
                fullWidth
                PaperProps={{
                    sx: {
                        bgcolor: '#191a1f',
                        color: '#f4f2ee',
                        borderRadius: 3,
                        border: '1px solid rgba(255,255,255,0.1)',
                    },
                }}
            >
                <DialogTitle sx={{ display: 'flex', alignItems: 'center', gap: 1.5, fontWeight: 800 }}>
                    <LockResetRoundedIcon sx={{ color: '#f5b942' }} />
                    Reset Password
                </DialogTitle>
                <DialogContent>
                    {forgotMessage && (
                        <Alert severity={forgotMessage.severity} sx={{ mb: 2, borderRadius: 2 }}>
                            {forgotMessage.text}
                        </Alert>
                    )}

                    {forgotStep === 'request' ? (
                        <Box component="form" id="forgot-req-form" onSubmit={handleRequestReset} sx={{ mt: 1 }}>
                            <Typography variant="body2" sx={{ color: '#a5a6ad', mb: 2 }}>
                                Enter your account email to receive your password reset token.
                            </Typography>
                            <TextField
                                fullWidth
                                label="Your Account Email"
                                type="email"
                                value={forgotEmail}
                                onChange={(e) => setForgotEmail(e.target.value)}
                                required
                                autoFocus
                            />
                        </Box>
                    ) : (
                        <Box component="form" id="forgot-confirm-form" onSubmit={handleConfirmReset} sx={{ mt: 1 }}>
                            <Typography variant="body2" sx={{ color: '#a5a6ad', mb: 2 }}>
                                Enter the reset token and choose a new secure password (min 12 chars).
                            </Typography>
                            <TextField
                                fullWidth
                                label="Reset Token / Code"
                                value={resetToken}
                                onChange={(e) => setResetToken(e.target.value)}
                                required
                                sx={{ mb: 2 }}
                            />
                            <TextField
                                fullWidth
                                label="New Password"
                                type={showResetPassword ? 'text' : 'password'}
                                value={newResetPassword}
                                onChange={(e) => setNewResetPassword(e.target.value)}
                                required
                                sx={{ mb: 2 }}
                                InputProps={{
                                    endAdornment: (
                                        <InputAdornment position="end">
                                            <IconButton
                                                aria-label="Toggle password"
                                                onClick={() => setShowResetPassword(!showResetPassword)}
                                                edge="end"
                                                sx={{ color: 'rgba(255,255,255,0.7)' }}
                                            >
                                                {showResetPassword ? <VisibilityOffRoundedIcon /> : <VisibilityRoundedIcon />}
                                            </IconButton>
                                        </InputAdornment>
                                    ),
                                }}
                            />
                            <TextField
                                fullWidth
                                label="Confirm New Password"
                                type={showResetPasswordConfirm ? 'text' : 'password'}
                                value={newResetPasswordConfirm}
                                onChange={(e) => setNewResetPasswordConfirm(e.target.value)}
                                required
                                InputProps={{
                                    endAdornment: (
                                        <InputAdornment position="end">
                                            <IconButton
                                                aria-label="Toggle password confirmation"
                                                onClick={() => setShowResetPasswordConfirm(!showResetPasswordConfirm)}
                                                edge="end"
                                                sx={{ color: 'rgba(255,255,255,0.7)' }}
                                            >
                                                {showResetPasswordConfirm ? <VisibilityOffRoundedIcon /> : <VisibilityRoundedIcon />}
                                            </IconButton>
                                        </InputAdornment>
                                    ),
                                }}
                            />
                        </Box>
                    )}
                </DialogContent>
                <DialogActions sx={{ p: 2.5, pt: 1 }}>
                    <Button onClick={() => setForgotOpen(false)} sx={{ color: '#a5a6ad' }}>
                        Cancel
                    </Button>
                    {forgotStep === 'request' ? (
                        <Button
                            type="submit"
                            form="forgot-req-form"
                            variant="contained"
                            disabled={forgotLoading || !forgotEmail.trim()}
                            sx={{ bgcolor: '#f5b942', color: '#191714', fontWeight: 700, '&:hover': { bgcolor: '#e0a32e' } }}
                        >
                            {forgotLoading ? 'Sending...' : 'Get Reset Code'}
                        </Button>
                    ) : (
                        <Button
                            type="submit"
                            form="forgot-confirm-form"
                            variant="contained"
                            disabled={forgotLoading || !newResetPassword || !newResetPasswordConfirm}
                            sx={{ bgcolor: '#f5b942', color: '#191714', fontWeight: 700, '&:hover': { bgcolor: '#e0a32e' } }}
                        >
                            {forgotLoading ? 'Saving...' : 'Set New Password'}
                        </Button>
                    )}
                </DialogActions>
            </Dialog>
        </Box>
    );
}
