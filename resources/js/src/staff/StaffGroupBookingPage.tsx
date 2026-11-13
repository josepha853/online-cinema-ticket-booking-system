import { useEffect, useState } from 'react';
import {
    Alert,
    Box,
    Button,
    Card,
    CardContent,
    Chip,
    CircularProgress,
    FormControl,
    InputLabel,
    MenuItem,
    Paper,
    Select,
    TextField,
    Typography,
} from '@mui/material';
import GroupsRoundedIcon from '@mui/icons-material/GroupsRounded';
import CheckCircleRoundedIcon from '@mui/icons-material/CheckCircleRounded';
import EventSeatRoundedIcon from '@mui/icons-material/EventSeatRounded';
import { createStaffGroupBooking, getShowSeatsForStaff, getStaffShows, StaffShow } from '../services/staff';
import { getApiErrorMessage } from '../services/api';
import { formatCurrency, formatShowDate, formatShowTime } from '../utils/format';

interface SeatItem {
    show_seat_id: number;
    seat_id: number;
    row_label: string;
    seat_number: number;
    seat_type: string;
    status: 'available' | 'booked' | 'held';
}

export function StaffGroupBookingPage() {
    const [shows, setShows] = useState<StaffShow[]>([]);
    const [selectedShowId, setSelectedShowId] = useState<number | ''>('');
    const [seats, setSeats] = useState<SeatItem[]>([]);
    const [selectedSeatIds, setSelectedSeatIds] = useState<number[]>([]);
    const [selectedTicketTypeId, setSelectedTicketTypeId] = useState<number | ''>('');
    const [paymentMethod, setPaymentMethod] = useState<'cash' | 'demo' | 'mtn_momo' | 'airtel_money'>('cash');

    const [customerName, setCustomerName] = useState('');
    const [customerEmail, setCustomerEmail] = useState('');
    const [customerPhone, setCustomerPhone] = useState('');
    const [organizationName, setOrganizationName] = useState('');

    const [loadingShows, setLoadingShows] = useState(true);
    const [loadingSeats, setLoadingSeats] = useState(false);
    const [submitting, setSubmitting] = useState(false);
    const [errorMessage, setErrorMessage] = useState('');
    const [successBooking, setSuccessBooking] = useState<any | null>(null);

    useEffect(() => {
        let active = true;
        getStaffShows()
            .then((data) => {
                if (active) {
                    setShows(data);
                    if (data.length > 0) {
                        setSelectedShowId(data[0].show_id);
                        if (data[0].ticket_types && data[0].ticket_types.length > 0) {
                            setSelectedTicketTypeId(data[0].ticket_types[0].type_id);
                        }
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

    useEffect(() => {
        if (!selectedShowId) {
            setSeats([]);
            setSelectedSeatIds([]);
            return;
        }

        let active = true;
        setLoadingSeats(true);
        setSelectedSeatIds([]);
        getShowSeatsForStaff(Number(selectedShowId))
            .then((data) => {
                if (active) {
                    setSeats(data.seats || []);
                }
            })
            .catch((err) => {
                if (active) setErrorMessage(getApiErrorMessage(err));
            })
            .finally(() => {
                if (active) setLoadingSeats(false);
            });

        return () => {
            active = false;
        };
    }, [selectedShowId]);

    const selectedShow = shows.find((s) => s.show_id === selectedShowId);
    const selectedTicketType = selectedShow?.ticket_types?.find((t) => t.type_id === selectedTicketTypeId);
    const ticketPrice = selectedTicketType ? Number(selectedTicketType.price) : 0;
    const totalAmount = ticketPrice * selectedSeatIds.length;

    function toggleSeat(seatId: number, status: string) {
        if (status !== 'available') return;
        if (selectedSeatIds.includes(seatId)) {
            setSelectedSeatIds(selectedSeatIds.filter((id) => id !== seatId));
        } else {
            setSelectedSeatIds([...selectedSeatIds, seatId]);
        }
    }

    async function handleSubmit(e: React.FormEvent) {
        e.preventDefault();
        if (!selectedShowId || !selectedTicketTypeId || selectedSeatIds.length === 0 || !customerName.trim()) {
            return;
        }

        setSubmitting(true);
        setErrorMessage('');
        setSuccessBooking(null);

        try {
            const booking = await createStaffGroupBooking({
                customer_name: customerName.trim(),
                customer_email: customerEmail.trim() || undefined,
                customer_phone: customerPhone.trim() || undefined,
                organization_name: organizationName.trim() || undefined,
                show_id: Number(selectedShowId),
                seat_ids: selectedSeatIds,
                ticket_type_id: Number(selectedTicketTypeId),
                payment_method: paymentMethod,
            });

            setSuccessBooking(booking);
            // Refresh seats
            if (selectedShowId) {
                const updated = await getShowSeatsForStaff(Number(selectedShowId));
                setSeats(updated.seats || []);
            }
            setSelectedSeatIds([]);
            setCustomerName('');
            setOrganizationName('');
            setCustomerEmail('');
            setCustomerPhone('');
        } catch (err) {
            setErrorMessage(getApiErrorMessage(err));
        } finally {
            setSubmitting(false);
        }
    }

    return (
        <Box className="staff-content">
            <Box className="staff-page-heading">
                <Box>
                    <Typography className="staff-eyebrow">CUSTOMER ASSISTANCE</Typography>
                    <Typography component="h1" className="staff-page-title">Group Booking</Typography>
                    <Typography className="staff-page-caption">
                        Book multiple tickets and seats on behalf of families, schools, or organizations.
                    </Typography>
                </Box>
            </Box>

            {errorMessage && <Alert severity="error" className="staff-alert">{errorMessage}</Alert>}

            {successBooking && (
                <Alert severity="success" icon={<CheckCircleRoundedIcon fontSize="inherit" />} className="staff-alert" sx={{ mb: 3 }}>
                    <Typography variant="subtitle1" sx={{ fontWeight: 800 }}>
                        🎉 Group Booking Successful!
                    </Typography>
                    <Typography variant="body2">
                        Booking Reference: <strong>{successBooking.booking_reference}</strong> ({successBooking.items?.length || 0} tickets reserved)
                    </Typography>
                    <Typography variant="body2" sx={{ color: '#a7f3d0' }}>
                        Customer: {successBooking.user?.name || customerName} — Total: {formatCurrency(Number(successBooking.total_amount))}
                    </Typography>
                </Alert>
            )}

            {loadingShows ? (
                <Box sx={{ display: 'flex', justifyContent: 'center', py: 6 }}>
                    <CircularProgress />
                </Box>
            ) : (
                <Box sx={{ display: 'grid', gridTemplateColumns: { xs: '1fr', lg: '1.2fr 0.8fr' }, gap: 3 }}>
                    {/* Left: Show, Ticket Type, and Interactive Seat Map */}
                    <Paper className="staff-glass-card" elevation={0}>
                        <Typography variant="h6" sx={{ mb: 2, fontWeight: 700, color: '#fff' }}>
                            1. Select Screening & Ticket Tier
                        </Typography>
                        <Box sx={{ display: 'grid', gridTemplateColumns: { xs: '1fr', md: '1fr 1fr' }, gap: 2, mb: 3 }}>
                            <FormControl fullWidth>
                                <InputLabel id="show-select-label">Screening Show</InputLabel>
                                <Select
                                    labelId="show-select-label"
                                    value={selectedShowId}
                                    label="Screening Show"
                                    onChange={(e) => {
                                        setSelectedShowId(Number(e.target.value));
                                        const found = shows.find((s) => s.show_id === Number(e.target.value));
                                        if (found?.ticket_types && found.ticket_types.length > 0) {
                                            setSelectedTicketTypeId(found.ticket_types[0].type_id);
                                        }
                                    }}
                                >
                                    {shows.map((s) => (
                                        <MenuItem key={s.show_id} value={s.show_id}>
                                            {s.movie?.title} — {formatShowDate(s.show_date)} {formatShowTime(s.start_time)}
                                        </MenuItem>
                                    ))}
                                </Select>
                            </FormControl>

                            <FormControl fullWidth>
                                <InputLabel id="tier-select-label">Ticket Type</InputLabel>
                                <Select
                                    labelId="tier-select-label"
                                    value={selectedTicketTypeId}
                                    label="Ticket Type"
                                    onChange={(e) => setSelectedTicketTypeId(Number(e.target.value))}
                                >
                                    {selectedShow?.ticket_types?.map((t) => (
                                        <MenuItem key={t.type_id} value={t.type_id}>
                                            {t.name} ({formatCurrency(Number(t.price))}) — {t.quantity_remaining} left
                                        </MenuItem>
                                    ))}
                                </Select>
                            </FormControl>
                        </Box>

                        <Box sx={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', mb: 2 }}>
                            <Typography variant="h6" sx={{ fontWeight: 700, color: '#fff' }}>
                                2. Pick Seats ({selectedSeatIds.length} selected)
                            </Typography>
                            <Box sx={{ display: 'flex', gap: 1.5 }}>
                                <Chip size="small" label="Available" sx={{ bgcolor: 'rgba(255,255,255,0.1)', color: '#fff' }} />
                                <Chip size="small" label="Selected" sx={{ bgcolor: '#e11d48', color: '#fff' }} />
                                <Chip size="small" label="Occupied" sx={{ bgcolor: 'rgba(239,68,68,0.2)', color: '#f87171' }} />
                            </Box>
                        </Box>

                        {loadingSeats ? (
                            <Box sx={{ display: 'flex', justifyContent: 'center', py: 4 }}>
                                <CircularProgress />
                            </Box>
                        ) : seats.length === 0 ? (
                            <Typography color="text.secondary">No seats found for this auditorium.</Typography>
                        ) : (
                            <Box
                                sx={{
                                    p: 2,
                                    borderRadius: 3,
                                    bgcolor: 'rgba(15, 23, 42, 0.6)',
                                    display: 'flex',
                                    flexWrap: 'wrap',
                                    gap: 1,
                                    maxHeight: 320,
                                    overflowY: 'auto',
                                    border: '1px solid rgba(255, 255, 255, 0.08)',
                                }}
                            >
                                {seats.map((seat) => {
                                    const isSelected = selectedSeatIds.includes(seat.seat_id);
                                    const isBooked = seat.status !== 'available';

                                    return (
                                        <Button
                                            key={seat.seat_id}
                                            size="small"
                                            variant={isSelected ? 'contained' : 'outlined'}
                                            color={isSelected ? 'secondary' : 'inherit'}
                                            disabled={isBooked}
                                            onClick={() => toggleSeat(seat.seat_id, seat.status)}
                                            sx={{
                                                minWidth: '42px',
                                                height: '36px',
                                                p: 0,
                                                fontSize: '0.75rem',
                                                fontWeight: 700,
                                                bgcolor: isSelected
                                                    ? '#e11d48 !important'
                                                    : isBooked
                                                    ? 'rgba(239,68,68,0.15)'
                                                    : 'rgba(255,255,255,0.04)',
                                                color: isSelected ? '#fff' : isBooked ? '#64748b' : '#cbd5e1',
                                                borderColor: isSelected ? '#e11d48' : 'rgba(255,255,255,0.1)',
                                            }}
                                        >
                                            {seat.row_label}{seat.seat_number}
                                        </Button>
                                    );
                                })}
                            </Box>
                        )}
                    </Paper>

                    {/* Right: Customer & Organization Details, Payment */}
                    <Paper className="staff-glass-card" elevation={0}>
                        <Typography variant="h6" sx={{ mb: 2, fontWeight: 700, color: '#fff' }}>
                            3. Customer or Group Details
                        </Typography>
                        <form onSubmit={handleSubmit}>
                            <TextField
                                fullWidth
                                label="Primary Contact / Customer Name"
                                value={customerName}
                                onChange={(e) => setCustomerName(e.target.value)}
                                required
                                sx={{ mb: 2 }}
                            />
                            <TextField
                                fullWidth
                                label="Organization / School / Family Name (Optional)"
                                value={organizationName}
                                onChange={(e) => setOrganizationName(e.target.value)}
                                sx={{ mb: 2 }}
                            />
                            <Box sx={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 2, mb: 2 }}>
                                <TextField
                                    label="Customer Email (Optional)"
                                    type="email"
                                    value={customerEmail}
                                    onChange={(e) => setCustomerEmail(e.target.value)}
                                />
                                <TextField
                                    label="Phone Number (e.g. 078...)"
                                    value={customerPhone}
                                    onChange={(e) => setCustomerPhone(e.target.value)}
                                />
                            </Box>

                            <FormControl fullWidth sx={{ mb: 3 }}>
                                <InputLabel id="payment-method-label">Payment Collection</InputLabel>
                                <Select
                                    labelId="payment-method-label"
                                    value={paymentMethod}
                                    label="Payment Collection"
                                    onChange={(e) => setPaymentMethod(e.target.value as any)}
                                >
                                    <MenuItem value="cash">Cash Collected at Counter (Paid Now)</MenuItem>
                                    <MenuItem value="demo">Demo / Voucher Payment</MenuItem>
                                    <MenuItem value="mtn_momo">MTN Mobile Money</MenuItem>
                                    <MenuItem value="airtel_money">Airtel Money</MenuItem>
                                </Select>
                            </FormControl>

                            <Card sx={{ bgcolor: 'rgba(255,255,255,0.04)', borderRadius: 3, mb: 3, border: '1px solid rgba(255,255,255,0.08)' }}>
                                <CardContent>
                                    <Typography variant="body2" color="text.secondary">Total Summary:</Typography>
                                    <Typography variant="h4" sx={{ fontWeight: 800, color: '#f43f5e', mt: 0.5 }}>
                                        {formatCurrency(totalAmount)}
                                    </Typography>
                                    <Typography variant="caption" color="text.secondary">
                                        {selectedSeatIds.length} seat(s) × {formatCurrency(ticketPrice)}
                                    </Typography>
                                </CardContent>
                            </Card>

                            <Button
                                type="submit"
                                variant="contained"
                                size="large"
                                fullWidth
                                disabled={submitting || selectedSeatIds.length === 0 || !customerName.trim()}
                                startIcon={submitting ? <CircularProgress size={20} color="inherit" /> : <GroupsRoundedIcon />}
                                sx={{ py: 1.5, fontWeight: 700 }}
                            >
                                {submitting ? 'Confirming Group Booking...' : `Confirm Group Booking (${selectedSeatIds.length} Seats)`}
                            </Button>
                        </form>
                    </Paper>
                </Box>
            )}
        </Box>
    );
}

