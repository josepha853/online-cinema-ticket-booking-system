import { FormEvent, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import {
    Alert,
    Box,
    Button,
    CircularProgress,
    Container,
    Paper,
    Stack,
    TextField,
    Typography,
} from '@mui/material';
import CheckCircleRoundedIcon from '@mui/icons-material/CheckCircleRounded';
import { useAuth } from '../hooks/useAuth';
import { api, getApiErrorMessage, getApiValidationErrors } from '../services/api';

type VerificationStatus = 'form' | 'verifying' | 'success';

export function VerifyEmailPage() {
    const [searchParams] = useSearchParams();
    const { verifyEmail } = useAuth();
    const [email, setEmail] = useState(() => searchParams.get('email') ?? '');
    const [otp, setOtp] = useState('');
    const [status, setStatus] = useState<VerificationStatus>('form');
    const [error, setError] = useState('');
    const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});
    const [resending, setResending] = useState(false);
    const [resendMessage, setResendMessage] = useState('');

    async function submitVerification(event: FormEvent<HTMLFormElement>): Promise<void> {
        event.preventDefault();
        setStatus('verifying');
        setError('');
        setFieldErrors({});

        try {
            await verifyEmail(email.trim(), otp);
            setStatus('success');
        } catch (requestError) {
            setError(getApiErrorMessage(requestError));
            setFieldErrors(getApiValidationErrors(requestError));
            setStatus('form');
        }
    }

    async function resendCode(): Promise<void> {
        if (!email.trim()) {
            setResendMessage('Enter your email address to receive a new code.');
            return;
        }

        setResending(true);
        setResendMessage('');
        try {
            const response = await api.post<{ message: string }>('/auth/resend-otp', {
                email: email.trim(),
            });
            setResendMessage(response.data.message);
        } catch (requestError) {
            setResendMessage(getApiErrorMessage(requestError));
        } finally {
            setResending(false);
        }
    }

    return (
        <Container maxWidth="sm" sx={{ py: { xs: 6, md: 10 } }}>
            <Paper
                elevation={0}
                sx={{
                    p: { xs: 3, sm: 5 },
                    border: '1px solid var(--app-border)',
                    borderRadius: 4,
                    bgcolor: 'var(--app-surface)',
                }}
            >
                {status === 'verifying' ? (
                    <Stack alignItems="center" spacing={2} role="status" aria-label="Verifying email code">
                        <CircularProgress color="primary" />
                        <Typography color="text.secondary">Verifying your email code…</Typography>
                    </Stack>
                ) : status === 'success' ? (
                    <Stack alignItems="center" spacing={2} textAlign="center">
                        <CheckCircleRoundedIcon color="success" sx={{ fontSize: 56 }} />
                        <Typography component="h1" variant="h4" fontWeight={800}>
                            Account Activated!
                        </Typography>
                        <Typography color="text.secondary">
                            Your account is active. You can now sign in.
                        </Typography>
                        <Button component={Link} to="/login" variant="contained">
                            Go to Sign In
                        </Button>
                    </Stack>
                ) : (
                    <Stack spacing={2}>
                        <Typography component="h1" variant="h4" fontWeight={800}>
                            Verify your email
                        </Typography>
                        <Typography color="text.secondary">
                            Enter the 6-digit code sent to your email to activate your account.
                        </Typography>
                        {error && <Alert severity="error">{error}</Alert>}
                        {resendMessage && <Alert severity="info">{resendMessage}</Alert>}
                        <Box component="form" onSubmit={(event) => void submitVerification(event)}>
                            <Stack spacing={2}>
                                <TextField
                                    fullWidth
                                    type="email"
                                    label="Email address"
                                    value={email}
                                    onChange={(event) => setEmail(event.target.value)}
                                    error={Boolean(fieldErrors.email)}
                                    helperText={fieldErrors.email}
                                    required
                                    autoComplete="email"
                                />
                                <TextField
                                    fullWidth
                                    label="6-digit verification code"
                                    value={otp}
                                    onChange={(event) => setOtp(event.target.value.replace(/\D/g, '').slice(0, 6))}
                                    error={Boolean(fieldErrors.otp)}
                                    helperText={fieldErrors.otp}
                                    inputProps={{ inputMode: 'numeric', maxLength: 6 }}
                                    required
                                />
                                <Button type="submit" variant="contained" disabled={otp.length !== 6}>
                                    Verify &amp; Activate Account
                                </Button>
                                <Button type="button" onClick={() => void resendCode()} disabled={resending}>
                                    {resending ? 'Sending code…' : 'Resend verification code'}
                                </Button>
                            </Stack>
                        </Box>
                    </Stack>
                )}
            </Paper>
        </Container>
    );
}
