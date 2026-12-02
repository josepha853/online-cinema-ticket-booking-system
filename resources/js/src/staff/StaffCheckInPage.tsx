import { useEffect, useState } from 'react';
import {
    Alert,
    Box,
    Button,
    Card,
    CardContent,
    CircularProgress,
    FormControl,
    InputLabel,
    MenuItem,
    Paper,
    Select,
    TextField,
    Typography,
} from '@mui/material';
import QrCodeScannerRoundedIcon from '@mui/icons-material/QrCodeScannerRounded';
import CheckCircleRoundedIcon from '@mui/icons-material/CheckCircleRounded';
import ErrorOutlineRoundedIcon from '@mui/icons-material/ErrorOutlineRounded';
import SearchRoundedIcon from '@mui/icons-material/SearchRounded';
import { checkInStaffTicket, getStaffShows, StaffShow } from '../services/staff';
import { getApiErrorMessage } from '../services/api';
import { formatShowDate, formatShowTime } from '../utils/format';

export function StaffCheckInPage() {
    const [shows, setShows] = useState<StaffShow[]>([]);
    const [selectedShowId, setSelectedShowId] = useState<number | ''>('');
    const [credentialType, setCredentialType] = useState<'qr_payload' | 'ticket_code'>('qr_payload');
    const [credential, setCredential] = useState('');
    const [loadingShows, setLoadingShows] = useState(true);
    const [processing, setProcessing] = useState(false);
    const [errorMessage, setErrorMessage] = useState('');
    const [successData, setSuccessData] = useState<{
        ticket: any;
        checkin: any;
    } | null>(null);

    useEffect(() => {
        let active = true;
        getStaffShows()
            .then((data) => {
                if (active) {
                    setShows(data);
                    if (data.length > 0) {
                        setSelectedShowId(data[0].show_id);
                    }
                }
            })
            .catch((err) => {
                if (active) setErrorMessage(getApiErrorMessage(err));
            })
            .finally(() => {
                if (active) setLoadingShows(false);
            });

        return () => {
            active = false;
        };
    }, []);

    async function handleCheckIn(e: React.FormEvent) {
        e.preventDefault();
        if (!selectedShowId || !credential.trim()) return;

        setProcessing(true);
        setErrorMessage('');
        setSuccessData(null);

        try {
            const payload = credentialType === 'qr_payload'
                ? { show_id: Number(selectedShowId), qr_payload: credential.trim() }
                : { show_id: Number(selectedShowId), ticket_code: credential.trim() };

            const res = await checkInStaffTicket(payload);
            setSuccessData(res);
            setCredential('');
        } catch (err) {
            setErrorMessage(getApiErrorMessage(err));
        } finally {
            setProcessing(false);
        }
    }

    const selectedShow = shows.find((s) => s.show_id === selectedShowId);

    return (
        <Box className="staff-content">
            <Box className="staff-page-heading">
                <Box>
                    <Typography className="staff-eyebrow">TICKET VERIFICATION</Typography>
                    <Typography component="h1" className="staff-page-title">Scan QR Ticket</Typography>
                    <Typography className="staff-page-caption">
                        Scan customer QR code or enter ticket code to verify payment, showtime, and check in.
                    </Typography>
                </Box>
            </Box>

            {loadingShows ? (
                <Box className="staff-loading" sx={{ py: 6, display: 'flex', justifyContent: 'center' }}>
                    <CircularProgress />
                </Box>
            ) : shows.length === 0 ? (
                <Alert severity="info" className="staff-alert">
                    No scheduled shows found for today or upcoming days.
                </Alert>
            ) : (
                <Box sx={{ display: 'grid', gridTemplateColumns: { xs: '1fr', md: '1.2fr 1fr' }, gap: 3 }}>
                    <Paper className="staff-glass-card" elevation={0}>
                        <form onSubmit={handleCheckIn}>
                            <Typography variant="h6" sx={{ mb: 2, fontWeight: 700, color: 'text.primary' }}>
                                1. Select Scheduled Show
                            </Typography>
                            <FormControl fullWidth sx={{ mb: 3 }}>
                                <InputLabel id="select-show-label" shrink>Active Cinema Show</InputLabel>
                                <Select
                                    labelId="select-show-label"
                                    value={selectedShowId}
                                    label="Active Cinema Show"
                                    onChange={(e) => {
                                        setSelectedShowId(Number(e.target.value));
                                        setSuccessData(null);
                                        setErrorMessage('');
                                    }}
                                >
                                    {shows.map((s) => (
                                        <MenuItem key={s.show_id} value={s.show_id}>
                                            {s.movie?.title} — {formatShowDate(s.show_date)} at {formatShowTime(s.start_time)} ({s.auditorium?.name})
                                        </MenuItem>
                                    ))}
                                </Select>
                            </FormControl>

                            <Typography variant="h6" sx={{ mb: 2, fontWeight: 700, color: 'text.primary' }}>
                                2. Verification Method
                            </Typography>
                            <Box sx={{ display: 'flex', gap: 2, mb: 3 }}>
                                <Button
                                    variant={credentialType === 'qr_payload' ? 'contained' : 'outlined'}
                                    onClick={() => setCredentialType('qr_payload')}
                                    startIcon={<QrCodeScannerRoundedIcon />}
                                    sx={{ flex: 1 }}
                                >
                                    QR Token Scan
                                </Button>
                                <Button
                                    variant={credentialType === 'ticket_code' ? 'contained' : 'outlined'}
                                    onClick={() => setCredentialType('ticket_code')}
                                    startIcon={<SearchRoundedIcon />}
                                    sx={{ flex: 1 }}
                                >
                                    Ticket Code
                                </Button>
                            </Box>

                            <TextField
                                fullWidth
                                label={credentialType === 'qr_payload' ? 'Scan/Paste QR Code (cinema-ticket:v1:...)' : 'Enter Ticket UUID Code'}
                                placeholder={credentialType === 'qr_payload' ? 'cinema-ticket:v1:...' : 'e.g. 123e4567-e89b-12d3-a456-426614174000'}
                                value={credential}
                                onChange={(e) => setCredential(e.target.value)}
                                autoFocus
                                required
                                sx={{ mb: 3 }}
                            />

                            <Button
                                type="submit"
                                variant="contained"
                                size="large"
                                fullWidth
                                disabled={processing || !credential.trim()}
                                startIcon={processing ? <CircularProgress size={20} color="inherit" /> : <QrCodeScannerRoundedIcon />}
                                sx={{ py: 1.5, fontWeight: 700 }}
                            >
                                {processing ? 'Verifying Ticket with Laravel...' : 'Verify & Check In'}
                            </Button>
                        </form>
                    </Paper>

                    <Box>
                        {selectedShow && (
                            <Paper className="staff-glass-card" elevation={0} sx={{ mb: 3 }}>
                                <Typography variant="subtitle2" sx={{ color: '#94a3b8', textTransform: 'uppercase', mb: 1 }}>
                                    Selected Screening Details
                                </Typography>
                                <Typography variant="h5" sx={{ fontWeight: 800, color: 'text.primary', mb: 1 }}>
                                    {selectedShow.movie?.title}
                                </Typography>
                                <Typography sx={{ color: '#cbd5e1', fontSize: '0.9rem' }}>
                                    📅 {formatShowDate(selectedShow.show_date)} at {formatShowTime(selectedShow.start_time)}
                                </Typography>
                                <Typography sx={{ color: '#94a3b8', fontSize: '0.9rem', mt: 0.5 }}>
                                    🏛️ {selectedShow.auditorium?.theater?.name} — {selectedShow.auditorium?.name}
                                </Typography>
                            </Paper>
                        )}

                        {errorMessage && (
                            <Alert
                                severity="error"
                                icon={<ErrorOutlineRoundedIcon fontSize="inherit" />}
                                className="staff-alert"
                                sx={{ borderRadius: 3 }}
                            >
                                <Typography variant="subtitle2" sx={{ fontWeight: 700 }}>
                                    Check-In Rejected
                                </Typography>
                                {errorMessage}
                            </Alert>
                        )}

                        {successData && (
                            <Alert
                                severity="success"
                                icon={<CheckCircleRoundedIcon fontSize="inherit" />}
                                className="staff-alert"
                                sx={{ borderRadius: 3 }}
                            >
                                <Typography variant="subtitle2" sx={{ fontWeight: 800, fontSize: '1.05rem', mb: 0.5 }}>
                                    ✅ Ticket Validated & Checked In!
                                </Typography>
                                <Typography variant="body2">
                                    <strong>Ticket Code:</strong> {successData.ticket?.ticket_code}
                                </Typography>
                                {successData.ticket?.booking_item?.show_seat?.seat && (
                                    <Typography variant="body2">
                                        <strong>Seat:</strong> Row {successData.ticket.booking_item.show_seat.seat.row_label}, Seat #{successData.ticket.booking_item.show_seat.seat.seat_number}
                                    </Typography>
                                )}
                                <Typography variant="body2" sx={{ mt: 0.5, color: '#6ee7b7' }}>
                                    Status: Accepted at {new Date().toLocaleTimeString()}
                                </Typography>
                            </Alert>
                        )}
                    </Box>
                </Box>
            )}
        </Box>
    );
}

