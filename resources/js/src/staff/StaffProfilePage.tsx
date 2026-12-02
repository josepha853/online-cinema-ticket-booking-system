import { useState } from 'react';
import {
    Alert,
    Box,
    Button,
    Card,
    CardContent,
    Divider,
    IconButton,
    InputAdornment,
    Paper,
    TextField,
    Typography,
} from '@mui/material';
import PersonRoundedIcon from '@mui/icons-material/PersonRounded';
import BadgeRoundedIcon from '@mui/icons-material/BadgeRounded';
import SecurityRoundedIcon from '@mui/icons-material/SecurityRounded';
import VisibilityRoundedIcon from '@mui/icons-material/VisibilityRounded';
import VisibilityOffRoundedIcon from '@mui/icons-material/VisibilityOffRounded';
import { useAuth } from '../hooks/useAuth';
import { api } from '../services/api';

export function StaffProfilePage() {
    const { user } = useAuth();
    const [currentPassword, setCurrentPassword] = useState('');
    const [newPassword, setNewPassword] = useState('');
    const [newPasswordConfirmation, setNewPasswordConfirmation] = useState('');
    const [showCurrentPassword, setShowCurrentPassword] = useState(false);
    const [showNewPassword, setShowNewPassword] = useState(false);
    const [showConfirmPassword, setShowConfirmPassword] = useState(false);
    const [updatingPassword, setUpdatingPassword] = useState(false);
    const [passwordFeedback, setPasswordFeedback] = useState<{ text: string; severity: 'success' | 'error' } | null>(null);

    async function handlePasswordUpdate(e: React.FormEvent) {
        e.preventDefault();
        if (newPassword !== newPasswordConfirmation) {
            setPasswordFeedback({ text: 'New passwords do not match.', severity: 'error' });
            return;
        }

        setUpdatingPassword(true);
        setPasswordFeedback(null);
        try {
            await api.put('/auth/password', {
                current_password: currentPassword,
                password: newPassword,
                password_confirmation: newPasswordConfirmation,
            });
            setPasswordFeedback({ text: 'Password successfully updated!', severity: 'success' });
            setCurrentPassword('');
            setNewPassword('');
            setNewPasswordConfirmation('');
        } catch (err: any) {
            setPasswordFeedback({
                text: err.response?.data?.message || 'Failed to update password. Verify current password.',
                severity: 'error',
            });
        } finally {
            setUpdatingPassword(false);
        }
    }

    return (
        <Box className="staff-content">
            <Box className="staff-page-heading">
                <Box>
                    <Typography className="staff-eyebrow">STAFF ACCOUNT</Typography>
                    <Typography component="h1" className="staff-page-title">My Profile</Typography>
                    <Typography className="staff-page-caption">
                        Review your assigned cinema staff information and credentials.
                    </Typography>
                </Box>
            </Box>

            <Box sx={{ display: 'grid', gridTemplateColumns: { xs: '1fr', md: '1fr 1fr' }, gap: 3 }}>
                <Paper className="staff-glass-card" elevation={0}>
                    <Box sx={{ display: 'flex', alignItems: 'center', gap: 2, mb: 3 }}>
                        <Box sx={{ p: 1.5, borderRadius: 3, bgcolor: 'rgba(244, 63, 94, 0.15)', color: '#f43f5e' }}>
                            <PersonRoundedIcon sx={{ fontSize: 32 }} />
                        </Box>
                        <Box>
                            <Typography variant="h6" sx={{ fontWeight: 800, color: 'text.primary' }}>
                                {user?.name}
                            </Typography>
                            <Typography variant="body2" sx={{ color: '#94a3b8' }}>
                                Cinema Ticketing & Operations Staff
                            </Typography>
                        </Box>
                    </Box>

                    <Divider sx={{ my: 2, borderColor: 'rgba(255,255,255,0.08)' }} />

                    <Box sx={{ display: 'flex', flexDirection: 'column', gap: 2 }}>
                        <Box>
                            <Typography variant="caption" sx={{ color: '#64748b', textTransform: 'uppercase', fontWeight: 700 }}>
                                Official Email Address
                            </Typography>
                            <Typography variant="body1" sx={{ color: '#e2e8f0', fontWeight: 600 }}>
                                {user?.email}
                            </Typography>
                        </Box>

                        <Box>
                            <Typography variant="caption" sx={{ color: '#64748b', textTransform: 'uppercase', fontWeight: 700 }}>
                                System Role & Clearance
                            </Typography>
                            <Box sx={{ mt: 0.5 }}>
                                <Typography
                                    component="span"
                                    sx={{
                                        px: 1.5,
                                        py: 0.5,
                                        borderRadius: 2,
                                        fontSize: '0.8rem',
                                        fontWeight: 800,
                                        bgcolor: 'rgba(56, 189, 248, 0.15)',
                                        color: '#38bdf8',
                                        textTransform: 'uppercase',
                                    }}
                                >
                                    {user?.role}
                                </Typography>
                            </Box>
                        </Box>

                        <Box>
                            <Typography variant="caption" sx={{ color: '#64748b', textTransform: 'uppercase', fontWeight: 700 }}>
                                Account Status
                            </Typography>
                            <Typography variant="body1" sx={{ color: '#34d399', fontWeight: 600 }}>
                                Active
                            </Typography>
                        </Box>
                    </Box>
                </Paper>

                <Paper className="staff-glass-card" elevation={0}>
                    <Box sx={{ display: 'flex', alignItems: 'center', gap: 1.5, mb: 3 }}>
                        <SecurityRoundedIcon sx={{ color: '#f43f5e' }} />
                        <Typography variant="h6" sx={{ fontWeight: 800, color: 'text.primary' }}>
                            Update Password
                        </Typography>
                    </Box>

                    {passwordFeedback && (
                        <Alert severity={passwordFeedback.severity} sx={{ mb: 2, borderRadius: 2 }}>
                            {passwordFeedback.text}
                        </Alert>
                    )}

                    <form onSubmit={handlePasswordUpdate}>
                        <TextField
                            fullWidth
                            label="Current Password"
                            type={showCurrentPassword ? 'text' : 'password'}
                            value={currentPassword}
                            onChange={(e) => setCurrentPassword(e.target.value)}
                            required
                            sx={{ mb: 2 }}
                            InputProps={{
                                endAdornment: (
                                    <InputAdornment position="end">
                                        <IconButton
                                            aria-label={showCurrentPassword ? 'Hide current password' : 'Show current password'}
                                            onClick={() => setShowCurrentPassword((prev) => !prev)}
                                            edge="end"
                                        >
                                            {showCurrentPassword ? <VisibilityOffRoundedIcon /> : <VisibilityRoundedIcon />}
                                        </IconButton>
                                    </InputAdornment>
                                ),
                            }}
                        />
                        <TextField
                            fullWidth
                            label="New Password"
                            type={showNewPassword ? 'text' : 'password'}
                            value={newPassword}
                            onChange={(e) => setNewPassword(e.target.value)}
                            required
                            sx={{ mb: 2 }}
                            InputProps={{
                                endAdornment: (
                                    <InputAdornment position="end">
                                        <IconButton
                                            aria-label={showNewPassword ? 'Hide new password' : 'Show new password'}
                                            onClick={() => setShowNewPassword((prev) => !prev)}
                                            edge="end"
                                        >
                                            {showNewPassword ? <VisibilityOffRoundedIcon /> : <VisibilityRoundedIcon />}
                                        </IconButton>
                                    </InputAdornment>
                                ),
                            }}
                        />
                        <TextField
                            fullWidth
                            label="Confirm New Password"
                            type={showConfirmPassword ? 'text' : 'password'}
                            value={newPasswordConfirmation}
                            onChange={(e) => setNewPasswordConfirmation(e.target.value)}
                            required
                            sx={{ mb: 3 }}
                            InputProps={{
                                endAdornment: (
                                    <InputAdornment position="end">
                                        <IconButton
                                            aria-label={showConfirmPassword ? 'Hide confirmed password' : 'Show confirmed password'}
                                            onClick={() => setShowConfirmPassword((prev) => !prev)}
                                            edge="end"
                                        >
                                            {showConfirmPassword ? <VisibilityOffRoundedIcon /> : <VisibilityRoundedIcon />}
                                        </IconButton>
                                    </InputAdornment>
                                ),
                            }}
                        />
                        <Button
                            type="submit"
                            variant="contained"
                            disabled={updatingPassword}
                            sx={{ fontWeight: 700 }}
                        >
                            {updatingPassword ? 'Updating...' : 'Change Password'}
                        </Button>
                    </form>
                </Paper>
            </Box>
        </Box>
    );
}

