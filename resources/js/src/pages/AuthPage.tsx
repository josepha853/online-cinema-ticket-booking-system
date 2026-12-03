import { FormEvent, useEffect, useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import axios from 'axios';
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
import { useLanguage } from '../hooks/useLanguage';
import { api, getApiErrorMessage, getApiValidationErrors } from '../services/api';

interface AuthPageProps {
    mode: 'login' | 'register';
}

export function AuthPage({ mode }: AuthPageProps) {
    const isRegister = mode === 'register';
    const { signIn, signUp, verifyEmail } = useAuth();
    const { t } = useLanguage();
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
    const [otpOpen, setOtpOpen] = useState(false);
    const [otpEmail, setOtpEmail] = useState('');
    const [otp, setOtp] = useState('');
    const [otpLoading, setOtpLoading] = useState(false);
    const [otpMessage, setOtpMessage] = useState<{ text: string; severity: 'success' | 'error' | 'info' } | null>(null);
    const [verificationRequired, setVerificationRequired] = useState(false);
    const [resendingVerification, setResendingVerification] = useState(false);
    const [verificationResendMessage, setVerificationResendMessage] = useState('');

    useEffect(() => {
        if (isRegister) return;

        const verificationState = location.state as {
            verifyEmail?: boolean;
            email?: string;
        } | null;

        if (verificationState?.verifyEmail && verificationState.email) {
            setEmail(verificationState.email);
            setOtpEmail(verificationState.email);
            setOtp('');
            setOtpMessage({
                text: 'A 6-digit verification code was sent to your email.',
                severity: 'success',
            });
            setOtpOpen(true);
            navigate('/login', { replace: true, state: null });
        }
    }, [isRegister, location.state, navigate]);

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
        setVerificationRequired(false);
        setVerificationResendMessage('');

        if (isRegister) {
            const passwordErrors: string[] = [];

            if (password.length < 8) passwordErrors.push(t('Use at least 8 characters.'));
            if (!/[A-Z]/.test(password)) passwordErrors.push(t('Add at least one uppercase letter.'));
            if (!/[0-9]/.test(password)) passwordErrors.push(t('Add at least one number.'));
            if (!/[^A-Za-z0-9]/.test(password)) passwordErrors.push(t('Add at least one special character.'));
            if (password !== passwordConfirmation) passwordErrors.push(t('The passwords do not match.'));

            if (passwordErrors.length) {
                setFieldErrors({ password: passwordErrors.join(' ') });
                return;
            }
        }

        setSubmitting(true);

        try {
            if (isRegister) {
                const result = await signUp({
                    name,
                    email,
                    ...(phone ? { phone } : {}),
                    password,
                    password_confirmation: passwordConfirmation,
                });
                navigate('/login', {
                    replace: true,
                    state: {
                        verifyEmail: true,
                        email: result.email,
                    },
                });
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
            const apiMessage = getApiErrorMessage(requestError);
            const isInactiveAccount = axios.isAxiosError(requestError)
                && requestError.response?.status === 403
                && apiMessage === 'Your account is currently inactive. Please check your email to verify and activate your account.';
            const isVerificationRequired = axios.isAxiosError(requestError)
                && (requestError.response?.status === 403
                    || requestError.response?.status === 401)
                && (apiMessage.toLowerCase().includes('not verified')
                    || apiMessage.toLowerCase().includes('otp'));

            if (isInactiveAccount) {
                setVerificationRequired(true);
            } else if (isVerificationRequired) {
                setOtpEmail(email);
                setOtp('');
                setOtpMessage({
                    text: 'Enter the 6-digit verification code sent to your email.',
                    severity: 'info',
                });
                setOtpOpen(true);
                setError('');
                void api.post('/auth/resend-otp', { email })
                    .then(() => {
                        setOtpMessage({
                            text: 'A 6-digit verification code was sent to your email.',
                            severity: 'info',
                        });
                    })
                    .catch((resendError: unknown) => {
                        setOtpMessage({
                            text: getApiErrorMessage(resendError),
                            severity: 'error',
                        });
                    });
            } else {
                setError(apiMessage);
            }
            setFieldErrors(getApiValidationErrors(requestError));
        } finally {
            setSubmitting(false);
        }
    }

    async function handleResendVerification(): Promise<void> {
        if (!email.trim()) {
            setVerificationResendMessage('Enter the account email address first.');
            return;
        }

        setResendingVerification(true);
        setVerificationResendMessage('');

        try {
            const response = await api.post<{ message: string }>('/auth/resend-otp', { email: email.trim() });
            setVerificationResendMessage(response.data.message);
            setOtpEmail(email.trim());
            setOtp('');
            setOtpMessage({ text: response.data.message, severity: 'success' });
            setOtpOpen(true);
        } catch (requestError) {
            setVerificationResendMessage(getApiErrorMessage(requestError));
        } finally {
            setResendingVerification(false);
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

        if (newResetPassword.length < 8
            || !/[A-Z]/.test(newResetPassword)
            || !/[0-9]/.test(newResetPassword)
            || !/[^A-Za-z0-9]/.test(newResetPassword)) {
            setForgotMessage({
                text: 'Use at least 8 characters, including an uppercase letter, a number, and a special character.',
                severity: 'error',
            });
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

    async function handleVerifyOtp(e: React.FormEvent) {
        e.preventDefault();
        setOtpLoading(true);
        setOtpMessage(null);
        try {
            const verifiedUser = await verifyEmail(otpEmail, otp);
            setOtpMessage({ text: 'Email verified successfully. Signing you in…', severity: 'success' });
            setTimeout(() => {
                navigate(
                    verifiedUser.role === 'admin'
                        ? '/admin'
                        : verifiedUser.role === 'cinema_manager'
                            ? '/manager'
                            : verifiedUser.role === 'staff'
                                ? '/staff'
                                : returnTo,
                    { replace: true },
                );
            }, 800);
        } catch (err) {
            setOtpMessage({ text: getApiErrorMessage(err), severity: 'error' });
            setFieldErrors(getApiValidationErrors(err));
        } finally {
            setOtpLoading(false);
        }
    }

    async function handleResendOtp() {
        setOtpLoading(true);
        setOtpMessage(null);
        try {
            await api.post('/auth/resend-otp', { email: otpEmail });
            setOtpMessage({
                text: 'A new 6-digit verification code was sent to your email.',
                severity: 'success',
            });
        } catch (err) {
            setOtpMessage({ text: getApiErrorMessage(err), severity: 'error' });
        } finally {
            setOtpLoading(false);
        }
    }

    return (
        <Box className={`auth-page ${isRegister ? 'auth-page-register' : 'auth-page-login'}`}>
            <Container maxWidth="sm" className="auth-container">
                <Box className="auth-card">
                    <Typography className="eyebrow">{t(isRegister ? 'JOIN CINEMABOOK' : 'WELCOME BACK')}</Typography>
                    <Typography component="h1" className="auth-title">
                        {t(isRegister ? 'Make room for movie nights.' : 'Good to see you again.')}
                    </Typography>
                    <Typography className="auth-description">
                        {t(isRegister
                            ? 'Create a customer account to keep your tickets and bookings together.'
                            : 'Sign in to pick up where your next movie night begins.')}
                    </Typography>

                    {verificationRequired && (
                        <Alert
                            severity="warning"
                            className="auth-alert"
                            action={
                                <Button
                                    color="inherit"
                                    size="small"
                                    disabled={resendingVerification}
                                    onClick={() => void handleResendVerification()}
                                >
                                    {t(resendingVerification ? 'Sending…' : 'Resend verification code')}
                                </Button>
                            }
                        >
                            <Box>
                                {t('Your account is currently inactive. Please verify your email to activate it.')}
                                {verificationResendMessage && (
                                    <Typography component="div" variant="body2" sx={{ mt: 1 }}>
                                        {verificationResendMessage}
                                    </Typography>
                                )}
                            </Box>
                        </Alert>
                    )}

                    {error && (
                        <Alert
                            severity="error"
                            className="auth-alert"
                            action={email && error.toLowerCase().includes('otp') ? (
                                <Button
                                    color="inherit"
                                    size="small"
                                    onClick={() => {
                                        setOtpEmail(email);
                                        setOtpOpen(true);
                                        setOtpMessage({
                                            text: 'Enter the 6-digit verification code sent to your email.',
                                            severity: 'info',
                                        });
                                    }}
                                >
                                    {t('Verify email')}
                                </Button>
                            ) : undefined}
                        >
                            {error}
                        </Alert>
                    )}

                    <Box component="form" className="auth-form" onSubmit={handleSubmit}>
                        {isRegister && (
                            <TextField
                                label={t('Full name')}
                                value={name}
                                onChange={(event) => setName(event.target.value)}
                                autoComplete="name"
                                required
                                error={Boolean(fieldErrors.name)}
                                helperText={fieldErrors.name}
                            />
                        )}
                        <TextField
                            label={t('Email address')}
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
                                label={t('Phone number (optional)')}
                                type="tel"
                                value={phone}
                                onChange={(event) => setPhone(event.target.value.replace(/\D/g, '').slice(0, 10))}
                                autoComplete="tel"
                                inputProps={{ inputMode: 'numeric', maxLength: 10, pattern: '(078|079|073)[0-9]{7}' }}
                                placeholder="0781234567"
                                error={Boolean(fieldErrors.phone)}
                                helperText={fieldErrors.phone ? t(fieldErrors.phone) : t('Enter 10 digits starting with 078, 079, or 073.')}
                            />
                        )}
                        <TextField
                            label={t('Password')}
                            type={showPassword ? 'text' : 'password'}
                            value={password}
                            onChange={(event) => setPassword(event.target.value)}
                            autoComplete={isRegister ? 'new-password' : 'current-password'}
                            required
                            error={Boolean(fieldErrors.password)}
                            helperText={fieldErrors.password ? t(fieldErrors.password) : (isRegister ? t('At least 12 characters with uppercase, number and symbol.') : undefined)}
                            InputProps={{
                                endAdornment: (
                                    <InputAdornment position="end">
                                        <IconButton
                                            aria-label={t(showPassword ? 'Hide password' : 'Show password')}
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
                                label={t('Confirm password')}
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
                                                aria-label={t(showPasswordConfirmation ? 'Hide password confirmation' : 'Show password confirmation')}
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
                                    {t('Forgot password?')}
                                </Button>
                            </Box>
                        )}

                        <Button type="submit" variant="contained" disabled={submitting} className="auth-submit">
                            {t(submitting ? 'Please wait…' : isRegister ? 'Create customer account' : 'Sign in')}
                        </Button>
                    </Box>

                    <Typography className="auth-switch">
                        {t(isRegister ? 'Already have an account?' : 'New to our cinema?')}{' '}
                        <Link to={isRegister ? '/login' : '/register'} state={location.state}>
                            {t(isRegister ? 'Sign in' : 'Create an account')}
                        </Link>
                    </Typography>
                </Box>
            </Container>

            <Dialog
                open={otpOpen}
                onClose={() => !otpLoading && setOtpOpen(false)}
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
                    <CheckCircleRoundedIcon sx={{ color: '#f5b942' }} />
                    {t('Verify Your Email')}
                </DialogTitle>
                <DialogContent>
                    {otpMessage && (
                        <Alert severity={otpMessage.severity} sx={{ mb: 2, borderRadius: 2 }}>
                            {otpMessage.text}
                        </Alert>
                    )}
                    <Typography variant="body2" sx={{ color: '#a5a6ad', mb: 2 }}>
                        {t('Enter the 6-digit code sent to')} <strong>{otpEmail}</strong>.
                    </Typography>
                    <Box component="form" id="verify-otp-form" onSubmit={handleVerifyOtp}>
                        <TextField
                            fullWidth
                            label={t('Verification Code')}
                            value={otp}
                            onChange={(event) => setOtp(event.target.value.replace(/\D/g, '').slice(0, 6))}
                            inputProps={{ inputMode: 'numeric', maxLength: 6 }}
                            required
                            autoFocus
                            error={Boolean(fieldErrors.otp)}
                            helperText={fieldErrors.otp}
                        />
                    </Box>
                </DialogContent>
                <DialogActions sx={{ px: 3, pb: 3 }}>
                    <Button onClick={handleResendOtp} disabled={otpLoading} sx={{ color: '#f5b942' }}>
                        {t('Resend OTP')}
                    </Button>
                    <Button
                        type="submit"
                        form="verify-otp-form"
                        variant="contained"
                        disabled={otpLoading || otp.length !== 6}
                        className="auth-submit"
                    >
                        {t(otpLoading ? 'Please wait…' : 'Verify & Sign In')}
                    </Button>
                </DialogActions>
            </Dialog>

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
                    {t('Reset Password')}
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
                                {t('Enter your account email to receive your password reset token.')}
                            </Typography>
                            <TextField
                                fullWidth
                                label={t('Your Account Email')}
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
                                {t('Enter the reset token and choose a new secure password (min 12 chars).')}
                            </Typography>
                            <TextField
                                fullWidth
                                label={t('Reset Token / Code')}
                                value={resetToken}
                                onChange={(e) => setResetToken(e.target.value)}
                                required
                                sx={{ mb: 2 }}
                            />
                            <TextField
                                fullWidth
                                label={t('New Password')}
                                type={showResetPassword ? 'text' : 'password'}
                                value={newResetPassword}
                                onChange={(e) => setNewResetPassword(e.target.value)}
                                required
                                sx={{ mb: 2 }}
                                InputProps={{
                                    endAdornment: (
                                        <InputAdornment position="end">
                                            <IconButton
                                                aria-label={t('Toggle password')}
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
                                label={t('Confirm New Password')}
                                type={showResetPasswordConfirm ? 'text' : 'password'}
                                value={newResetPasswordConfirm}
                                onChange={(e) => setNewResetPasswordConfirm(e.target.value)}
                                required
                                InputProps={{
                                    endAdornment: (
                                        <InputAdornment position="end">
                                            <IconButton
                                                aria-label={t('Toggle password confirmation')}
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
                        {t('Cancel')}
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
