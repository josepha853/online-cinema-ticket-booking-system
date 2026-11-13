import { useEffect, useState } from 'react';
import { Alert, Box, Button, CircularProgress, Paper, Typography } from '@mui/material';
import ArrowForwardRoundedIcon from '@mui/icons-material/ArrowForwardRounded';
import QrCodeScannerRoundedIcon from '@mui/icons-material/QrCodeScannerRounded';
import GroupsRoundedIcon from '@mui/icons-material/GroupsRounded';
import PaymentsRoundedIcon from '@mui/icons-material/PaymentsRounded';
import EventBusyRoundedIcon from '@mui/icons-material/EventBusyRounded';
import HistoryRoundedIcon from '@mui/icons-material/HistoryRounded';
import { Link } from 'react-router-dom';
import { getApiErrorMessage } from '../services/api';
import { getStaffDashboard, StaffDashboardData } from '../services/staff';
import { useAuth } from '../hooks/useAuth';
import { formatCurrency } from '../utils/format';

export function StaffDashboard() {
    const { user } = useAuth();
    const [data, setData] = useState<StaffDashboardData | null>(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');

    useEffect(() => {
        let active = true;
        getStaffDashboard()
            .then((result) => {
                if (active) setData(result);
            })
            .catch((requestError: unknown) => {
                if (active) setError(getApiErrorMessage(requestError));
            })
            .finally(() => {
                if (active) setLoading(false);
            });

        return () => {
            active = false;
        };
    }, []);

    return (
        <Box className="staff-content">
            <Box className="staff-page-heading">
                <Box>
                    <Typography className="staff-eyebrow">CINEMA STAFF</Typography>
                    <Typography component="h1" className="staff-page-title">Staff Dashboard</Typography>
                    <Typography className="staff-page-caption">
                        Welcome back! Manage your cinema operations.
                    </Typography>
                </Box>
                <Button component={Link} to="/staff/scan" variant="contained" startIcon={<QrCodeScannerRoundedIcon />}>
                    Scan QR Ticket
                </Button>
            </Box>

            {error && <Alert severity="error" className="staff-alert">{error}</Alert>}

            {/* 4 Metric Cards as per assignment design */}
            <Box className="staff-metric-grid">
                <Paper className="staff-metric-card" elevation={0}>
                    <Typography className="staff-metric-label">Tickets Checked</Typography>
                    {loading ? (
                        <CircularProgress size={28} />
                    ) : (
                        <Typography className="staff-metric-value">
                            {data ? String(data.tickets_checked).padStart(2, '0') : '00'}
                        </Typography>
                    )}
                    <Typography className="staff-metric-footnote">Scanned and verified by you</Typography>
                </Paper>

                <Paper className="staff-metric-card" elevation={0}>
                    <Typography className="staff-metric-label">Group Bookings</Typography>
                    {loading ? (
                        <CircularProgress size={28} />
                    ) : (
                        <Typography className="staff-metric-value">
                            {data ? String(data.group_bookings_count).padStart(2, '0') : '00'}
                        </Typography>
                    )}
                    <Typography className="staff-metric-footnote">Bulk reservations handled</Typography>
                </Paper>

                <Paper className="staff-metric-card" elevation={0}>
                    <Typography className="staff-metric-label">Pending Requests</Typography>
                    {loading ? (
                        <CircularProgress size={28} />
                    ) : (
                        <Typography className="staff-metric-value">
                            {data ? String(data.pending_requests_count).padStart(2, '0') : '00'}
                        </Typography>
                    )}
                    <Typography className="staff-metric-footnote">Cancellations awaiting review</Typography>
                </Paper>

                <Paper className="staff-metric-card" elevation={0}>
                    <Typography className="staff-metric-label">Cash Collected (RWF)</Typography>
                    {loading ? (
                        <CircularProgress size={28} />
                    ) : (
                        <Typography className="staff-metric-value">
                            {data ? Math.round(Number(data.cash_collected)).toLocaleString() : '0'}
                        </Typography>
                    )}
                    <Typography className="staff-metric-footnote">Box office cash payments</Typography>
                </Paper>
            </Box>

            {/* Quick Actions Grid */}
            <Box className="staff-section-heading">
                <Box>
                    <Typography component="h2">Staff Operations</Typography>
                    <Typography color="text.secondary">Primary cinema floor functions.</Typography>
                </Box>
            </Box>

            <Box className="staff-action-grid">
                <Paper className="staff-action-card" elevation={0}>
                    <Box className="staff-action-icon"><QrCodeScannerRoundedIcon /></Box>
                    <Typography component="h3">Scan QR Ticket</Typography>
                    <Typography color="text.secondary">
                        Validate customer mobile QR tokens or UUID ticket codes at the hall entrance.
                    </Typography>
                    <Button component={Link} to="/staff/scan" endIcon={<ArrowForwardRoundedIcon />}>
                        Open Scanner
                    </Button>
                </Paper>

                <Paper className="staff-action-card" elevation={0}>
                    <Box className="staff-action-icon"><GroupsRoundedIcon /></Box>
                    <Typography component="h3">Group Booking</Typography>
                    <Typography color="text.secondary">
                        Book batches of seats on behalf of organizations, schools, or walk-in families.
                    </Typography>
                    <Button component={Link} to="/staff/group-booking" endIcon={<ArrowForwardRoundedIcon />}>
                        Create Booking
                    </Button>
                </Paper>

                <Paper className="staff-action-card" elevation={0}>
                    <Box className="staff-action-icon"><PaymentsRoundedIcon /></Box>
                    <Typography component="h3">Cash Collection</Typography>
                    <Typography color="text.secondary">
                        Receive physical cash for unpaid reservations upon customer ticket pickup.
                    </Typography>
                    <Button component={Link} to="/staff/cash-collection" endIcon={<ArrowForwardRoundedIcon />}>
                        Collect Cash
                    </Button>
                </Paper>

                <Paper className="staff-action-card" elevation={0}>
                    <Box className="staff-action-icon"><EventBusyRoundedIcon /></Box>
                    <Typography component="h3">Cancellation Requests</Typography>
                    <Typography color="text.secondary">
                        Review exceptional cancellation requests according to theater policy guidelines.
                    </Typography>
                    <Button component={Link} to="/staff/cancellations" endIcon={<ArrowForwardRoundedIcon />}>
                        Review Requests
                    </Button>
                </Paper>
            </Box>

            {/* Recent Check-ins */}
            <Box className="staff-section-heading">
                <Box>
                    <Typography component="h2">Recent Check-ins</Typography>
                    <Typography color="text.secondary">Latest entry verifications processed under your account.</Typography>
                </Box>
                <Button component={Link} to="/staff/check-ins" endIcon={<HistoryRoundedIcon />}>
                    View All History
                </Button>
            </Box>

            {loading ? (
                <Box className="staff-loading" sx={{ py: 4, display: 'flex', justifyContent: 'center' }}>
                    <CircularProgress />
                </Box>
            ) : data?.recent_checkins && data.recent_checkins.length > 0 ? (
                <Box className="staff-checkin-list">
                    {data.recent_checkins.map((item) => {
                        const movieTitle = item.ticket?.booking_item?.booking?.show?.movie?.title ?? 'Cinema Screening';
                        const seat = item.ticket?.booking_item?.show_seat?.seat;
                        const seatLabel = seat ? `Row ${seat.row_label}-${seat.seat_number}` : 'Reserved';

                        return (
                            <Paper key={item.checkin_id} className="staff-checkin-card" elevation={0}>
                                <Box className="staff-checkin-info">
                                    <Typography component="h4">
                                        Ticket #{item.ticket?.ticket_code?.slice(0, 8)}... — {seatLabel}
                                    </Typography>
                                    <Typography className="staff-checkin-sub">
                                        Show: {movieTitle} • Checked in at {new Date(item.checked_in_at).toLocaleTimeString()}
                                    </Typography>
                                </Box>
                                <span className={`staff-status-badge ${item.result === 'accepted' ? 'valid' : 'already_used'}`}>
                                    {item.result === 'accepted' ? 'Valid' : 'Already Used'}
                                </span>
                            </Paper>
                        );
                    })}
                </Box>
            ) : (
                <Paper className="staff-glass-card" elevation={0} sx={{ textAlign: 'center', py: 5 }}>
                    <Typography color="text.secondary">No recent check-ins recorded yet today.</Typography>
                </Paper>
            )}
        </Box>
    );
}
