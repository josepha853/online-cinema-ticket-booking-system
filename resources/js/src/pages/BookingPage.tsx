import { useEffect, useMemo, useRef, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import {
    Alert,
    Box,
    Button,
    Card,
    CardContent,
    Chip,
    CircularProgress,
    Container,
    MenuItem,
    Stack,
    TextField,
    Typography,
} from '@mui/material';
import ArrowBackRoundedIcon from '@mui/icons-material/ArrowBackRounded';
import EventSeatRoundedIcon from '@mui/icons-material/EventSeatRounded';
import { getApiErrorMessage } from '../services/api';
import {
    createCustomerBooking,
    CustomerBooking,
    CustomerPaymentOptions,
    CustomerPayment,
    getCustomerPaymentOptions,
    getShowDetails,
    getCustomerPaymentStatus,
    getShowSeats,
    getWalletSummary,
    holdShowSeats,
    payCustomerBookingWithMobileMoney,
    payCustomerBookingWithDemo,
    payCustomerBookingWithWallet,
    releaseShowSeats,
    ShowSeatAvailability,
    WalletSummary,
} from '../services/customer';
import { formatShowDate, formatShowTime } from '../utils/format';
import '../../../css/customer.css';

type BookingStep = 'seats' | 'checkout' | 'payment' | 'complete';

export function BookingPage() {
    const { showId: showIdParam } = useParams();
    const navigate = useNavigate();
    const showId = Number(showIdParam);
    const [show, setShow] = useState<Awaited<ReturnType<typeof getShowDetails>> | null>(null);
    const [seats, setSeats] = useState<ShowSeatAvailability[]>([]);
    const [wallet, setWallet] = useState<WalletSummary | null>(null);
    const [selectedSeatIds, setSelectedSeatIds] = useState<number[]>([]);
    const [ticketTypeId, setTicketTypeId] = useState('');
    const [holdExpiresAt, setHoldExpiresAt] = useState<string | null>(null);
    const [booking, setBooking] = useState<CustomerBooking | null>(null);
    const [paymentMethod, setPaymentMethod] = useState<'wallet' | 'mtn_momo' | 'airtel_money' | 'demo'>('wallet');
    const [paymentOptions, setPaymentOptions] = useState<CustomerPaymentOptions>({ demo_enabled: false });
    const [payerPhone, setPayerPhone] = useState('');
    const [mobilePayment, setMobilePayment] = useState<CustomerPayment | null>(null);
    const [step, setStep] = useState<BookingStep>('seats');
    const [loading, setLoading] = useState(true);
    const [working, setWorking] = useState(false);
    const [error, setError] = useState('');
    const bookingKey = useRef<string | null>(null);
    const paymentKey = useRef<string | null>(null);
    const paymentPollCount = useRef(0);

    useEffect(() => {
        let active = true;

        async function loadBookingData() {
            setLoading(true);
            setError('');
            try {
                if (!Number.isSafeInteger(showId) || showId <= 0) {
                    throw new Error('This show is not available.');
                }
                const [showDetails, showSeats, walletSummary, availablePaymentOptions] = await Promise.all([
                    getShowDetails(showId),
                    getShowSeats(showId),
                    getWalletSummary(),
                    getCustomerPaymentOptions(),
                ]);
                if (active) {
                    setShow(showDetails);
                    setSeats(showSeats);
                    setWallet(walletSummary);
                    setPaymentOptions(availablePaymentOptions);
                    const firstTicketType = showDetails.ticket_types.find((type) => Number(type.quantity_remaining) > 0);
                    setTicketTypeId(firstTicketType ? String(firstTicketType.type_id) : '');
                }
            } catch (requestError) {
                if (active) {
                    setError(requestError instanceof Error && !('response' in requestError)
                        ? requestError.message
                        : getApiErrorMessage(requestError));
                }
            } finally {
                if (active) {
                    setLoading(false);
                }
            }
        }

        void loadBookingData();
        return () => {
            active = false;
        };
    }, [showId]);

    useEffect(() => {
        if (!mobilePayment || mobilePayment.status !== 'pending' || step !== 'payment') {
            return;
        }

        let active = true;
        let timeout: number;
        const pollStatus = async () => {
            if (paymentPollCount.current >= 45) {
                return;
            }
            paymentPollCount.current += 1;

            try {
                const paymentStatus = await getCustomerPaymentStatus(mobilePayment.payment_id);
                if (!active) {
                    return;
                }
                setMobilePayment(paymentStatus);
                if (paymentStatus.status === 'paid') {
                    setStep('complete');
                } else if (paymentStatus.status === 'pending') {
                    timeout = window.setTimeout(pollStatus, 4000);
                }
            } catch (requestError) {
                if (active) {
                    setError(getApiErrorMessage(requestError));
                    timeout = window.setTimeout(pollStatus, 6000);
                }
            }
        };

        timeout = window.setTimeout(pollStatus, 3500);
        return () => {
            active = false;
            window.clearTimeout(timeout);
        };
    }, [mobilePayment?.payment_id, mobilePayment?.status, step]);

    const availableTicketTypes = useMemo(
        () => show?.ticket_types.filter((type) => Number(type.quantity_remaining) > 0) ?? [],
        [show],
    );
    const selectedTicketType = availableTicketTypes.find((type) => String(type.type_id) === ticketTypeId);
    const totalPrice = selectedTicketType ? Number(selectedTicketType.price) * selectedSeatIds.length : 0;
    const seatRows = useMemo(() => {
        const rows = new Map<string, ShowSeatAvailability[]>();
        seats.forEach((showSeat) => {
            const row = rows.get(showSeat.seat.row_label) ?? [];
            row.push(showSeat);
            rows.set(showSeat.seat.row_label, row);
        });
        return Array.from(rows.entries()).map(([label, rowSeats]) => [
            label,
            rowSeats.sort((first, second) => first.seat.seat_number - second.seat.seat_number),
        ] as const);
    }, [seats]);

    function toggleSeat(seat: ShowSeatAvailability) {
        if (seat.status !== 'available' && !selectedSeatIds.includes(seat.seat_id)) {
            return;
        }
        setSelectedSeatIds((current) => current.includes(seat.seat_id)
            ? current.filter((id) => id !== seat.seat_id)
            : [...current, seat.seat_id]);
    }

    async function holdSeats() {
        if (selectedSeatIds.length === 0) {
            setError('Select at least one available seat to continue.');
            return;
        }
        if (!ticketTypeId) {
            setError('There are no ticket types available for this show.');
            return;
        }

        setWorking(true);
        setError('');
        try {
            await holdShowSeats(showId, selectedSeatIds);
            const refreshedSeats = await getShowSeats(showId);
            setSeats(refreshedSeats);
            const selectedSeats = refreshedSeats.filter((seat) => selectedSeatIds.includes(seat.seat_id));
            const expiryValues = selectedSeats
                .map((seat) => seat.hold_expires_at)
                .filter((expiry): expiry is string => Boolean(expiry))
                .sort();
            setHoldExpiresAt(expiryValues[0] ?? null);
            setStep('checkout');
        } catch (requestError) {
            setError(getApiErrorMessage(requestError));
            try {
                setSeats(await getShowSeats(showId));
            } catch (refreshError) {
                setError(`${getApiErrorMessage(requestError)} ${getApiErrorMessage(refreshError)}`);
            }
        } finally {
            setWorking(false);
        }
    }

    async function editSeats() {
        setWorking(true);
        setError('');
        try {
            await releaseShowSeats(showId);
            setSeats(await getShowSeats(showId));
            setSelectedSeatIds([]);
            setHoldExpiresAt(null);
            setStep('seats');
        } catch (requestError) {
            setError(getApiErrorMessage(requestError));
        } finally {
            setWorking(false);
        }
    }

    async function createBooking() {
        if (!show || selectedSeatIds.length === 0 || !ticketTypeId) {
            setError('Select seats and a ticket type before continuing.');
            return;
        }

        setWorking(true);
        setError('');
        bookingKey.current ??= crypto.randomUUID();
        try {
            const createdBooking = await createCustomerBooking(
                showId,
                selectedSeatIds.map((seat_id) => ({ seat_id, ticket_type_id: Number(ticketTypeId) })),
                '',
                0,
                bookingKey.current,
            );
            bookingKey.current = null;
            setBooking(createdBooking);
            setStep('payment');
        } catch (requestError) {
            setError(getApiErrorMessage(requestError));
        } finally {
            setWorking(false);
        }
    }

    async function payForBooking() {
        if (!booking) {
            return;
        }
        if (
            (paymentMethod === 'mtn_momo' || paymentMethod === 'airtel_money')
            && !/^(?:0|(?:\+?250))7\d{8}$/.test(payerPhone.replace(/[\s()-]/g, ''))
        ) {
            setError('Enter a valid Rwanda mobile number, such as 0781234567 or +250781234567.');
            return;
        }
        setWorking(true);
        setError('');
        paymentKey.current ??= crypto.randomUUID();
        try {
            if (paymentMethod === 'wallet') {
                await payCustomerBookingWithWallet(booking.booking_id, paymentKey.current);
                paymentKey.current = null;
                setStep('complete');
                return;
            }

            if (paymentMethod === 'demo') {
                await payCustomerBookingWithDemo(booking.booking_id, paymentKey.current);
                paymentKey.current = null;
                setStep('complete');
                return;
            }

            const payment = await payCustomerBookingWithMobileMoney(
                booking.booking_id,
                paymentMethod,
                payerPhone,
                paymentKey.current,
            );
            paymentKey.current = null;
            paymentPollCount.current = 0;
            setMobilePayment(payment);
            if (payment.status === 'paid') {
                setStep('complete');
            }
        } catch (requestError) {
            setError(getApiErrorMessage(requestError));
        } finally {
            setWorking(false);
        }
    }

    async function checkMobilePaymentStatus() {
        if (!mobilePayment) {
            return;
        }

        setWorking(true);
        setError('');
        try {
            const paymentStatus = await getCustomerPaymentStatus(mobilePayment.payment_id);
            setMobilePayment(paymentStatus);
            if (paymentStatus.status === 'paid') {
                setStep('complete');
            }
        } catch (requestError) {
            setError(getApiErrorMessage(requestError));
        } finally {
            setWorking(false);
        }
    }

    if (loading) {
        return (
            <Container maxWidth="md" className="customer-booking-page">
                <Box className="customer-loading" role="status" aria-label="Loading show and seat availability">
                    <CircularProgress color="primary" />
                </Box>
            </Container>
        );
    }

    if (!show) {
        return (
            <Container maxWidth="md" className="customer-booking-page">
                <Alert severity="error">{error || 'This show is not available.'}</Alert>
                <Button component={Link} to="/" startIcon={<ArrowBackRoundedIcon />} sx={{ mt: 2 }}>
                    Browse movies
                </Button>
            </Container>
        );
    }

    const currency = booking?.currency ?? wallet?.currency ?? 'USD';

    return (
        <Container maxWidth="lg" className="customer-booking-page">
            <Button component={Link} to="/" startIcon={<ArrowBackRoundedIcon />} className="customer-back-link">
                Back to movies
            </Button>
            <Box className="customer-booking-heading">
                <Box>
                    <Typography className="eyebrow">BOOK YOUR MOVIE NIGHT</Typography>
                    <Typography component="h1" className="section-title">{show.movie.title}</Typography>
                    <Typography color="text.secondary">
                        {show.auditorium.theater.name} · {show.auditorium.theater.city} · {show.auditorium.name}
                        {' · '}{formatShowDate(show.show_date)} at {formatShowTime(show.show_date, show.start_time)}
                    </Typography>
                </Box>
                <Chip label={step === 'seats' ? '1. Choose seats' : step === 'checkout' ? '2. Checkout' : step === 'payment' ? '3. Payment' : 'Complete'} />
            </Box>

            {error && <Alert severity="error" className="customer-alert">{error}</Alert>}

            {step === 'seats' && (
                <Box className="customer-booking-layout">
                    <Card className="customer-seat-panel">
                        <CardContent>
                            <SectionHeading title="Choose your seats" subtitle="Select available seats. They are held for a short time when you continue." />
                            <Box className="customer-screen">SCREEN</Box>
                            <Box className="customer-seat-map" role="group" aria-label="Available seats">
                                {seatRows.map(([rowLabel, rowSeats]) => (
                                    <Box className="customer-seat-row" key={rowLabel}>
                                        <Typography className="customer-seat-row-label">{rowLabel}</Typography>
                                        <Box className="customer-seat-row-buttons">
                                            {rowSeats.map((seat) => {
                                                const selected = selectedSeatIds.includes(seat.seat_id);
                                                const available = seat.status === 'available' || selected;
                                                return (
                                                    <Button
                                                        key={seat.seat_id}
                                                        className={`customer-seat ${selected ? 'selected' : ''} ${available ? '' : 'unavailable'}`}
                                                        disabled={!available || working}
                                                        onClick={() => toggleSeat(seat)}
                                                        aria-label={`Row ${seat.seat.row_label}, seat ${seat.seat.seat_number}${selected ? ', selected' : available ? ', available' : ', unavailable'}`}
                                                        aria-pressed={selected}
                                                        title={`${seat.seat.seat_type} seat`}
                                                    >
                                                        {seat.seat.seat_number}
                                                    </Button>
                                                );
                                            })}
                                        </Box>
                                        <Typography className="customer-seat-row-label">{rowLabel}</Typography>
                                    </Box>
                                ))}
                            </Box>
                            <Stack direction="row" spacing={2} className="customer-seat-legend">
                                <span><i className="available" />Available</span>
                                <span><i className="selected" />Selected</span>
                                <span><i className="unavailable" />Unavailable</span>
                            </Stack>
                        </CardContent>
                    </Card>
                    <Card className="customer-booking-summary">
                        <CardContent>
                            <Typography className="customer-panel-title">Your selection</Typography>
                            <Typography color="text.secondary">
                                {selectedSeatIds.length} {selectedSeatIds.length === 1 ? 'seat' : 'seats'} selected
                            </Typography>
                            <Button
                                variant="contained"
                                disabled={working || selectedSeatIds.length === 0 || availableTicketTypes.length === 0}
                                onClick={() => void holdSeats()}
                            >
                                {working ? 'Holding seats…' : 'Continue to checkout'}
                            </Button>
                        </CardContent>
                    </Card>
                </Box>
            )}

            {step === 'checkout' && (
                <Card className="customer-checkout-card">
                    <CardContent>
                        <SectionHeading title="Review your booking" subtitle="Your selected seats are temporarily held while you complete checkout." />
                        {holdExpiresAt && (
                            <Alert severity="info" className="customer-hold-notice">
                                Seat hold expires at {new Date(holdExpiresAt).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' })}.
                            </Alert>
                        )}
                        <Box className="customer-checkout-line">
                            <Box>
                                <Typography className="customer-card-title">{selectedSeatIds.length} × {selectedTicketType?.name ?? 'Ticket'}</Typography>
                                <Typography color="text.secondary">
                                    Seats: {seats.filter((seat) => selectedSeatIds.includes(seat.seat_id))
                                        .map((seat) => `${seat.seat.row_label}${seat.seat.seat_number}`)
                                        .join(', ')}
                                </Typography>
                            </Box>
                            <Typography className="customer-booking-total">{formatMoney(totalPrice, currency)}</Typography>
                        </Box>
                        <TextField
                            select
                            fullWidth
                            label="Ticket type"
                            value={ticketTypeId}
                            onChange={(event) => setTicketTypeId(event.target.value)}
                        >
                            {availableTicketTypes.map((ticketType) => (
                                <MenuItem key={ticketType.type_id} value={ticketType.type_id}>
                                    {ticketType.name} — {formatMoney(Number(ticketType.price), currency)} ({ticketType.quantity_remaining} left)
                                </MenuItem>
                            ))}
                        </TextField>
                        <Typography className="customer-checkout-total">Estimated total: {formatMoney(totalPrice, currency)}</Typography>
                        <Box className="customer-checkout-actions">
                            <Button onClick={() => void editSeats()} disabled={working}>Change seats</Button>
                            <Button variant="contained" onClick={() => void createBooking()} disabled={working || !ticketTypeId}>
                                {working ? 'Creating booking…' : 'Create booking'}
                            </Button>
                        </Box>
                    </CardContent>
                </Card>
            )}

            {step === 'payment' && booking && (
                <Card className="customer-checkout-card">
                    <CardContent>
                        <SectionHeading title="Pay for your booking" subtitle="Choose a payment method to confirm these seats and issue your tickets." />
                        <Box className="customer-checkout-line">
                            <Box>
                                <Typography className="customer-card-title">Booking {booking.booking_reference}</Typography>
                                {paymentMethod === 'wallet' && (
                                    <Typography color="text.secondary">Wallet balance: {formatMoney(Number(wallet?.balance ?? 0), wallet?.currency ?? currency)}</Typography>
                                )}
                            </Box>
                            <Typography className="customer-booking-total">{formatMoney(Number(booking.total_amount), currency)}</Typography>
                        </Box>
                        <TextField
                            select
                            fullWidth
                            label="Payment method"
                            value={paymentMethod}
                            onChange={(event) => {
                                const value = event.target.value;
                                if (
                                    value === 'wallet'
                                    || value === 'mtn_momo'
                                    || value === 'airtel_money'
                                    || (value === 'demo' && paymentOptions.demo_enabled)
                                ) {
                                    setPaymentMethod(value);
                                    setError('');
                                }
                                setMobilePayment(null);
                                paymentPollCount.current = 0;
                            }}
                            disabled={mobilePayment?.status === 'pending'}
                        >
                            <MenuItem value="wallet">CinemaBook wallet</MenuItem>
                            <MenuItem value="mtn_momo">MTN MoMo Rwanda</MenuItem>
                            <MenuItem value="airtel_money">Airtel Money Rwanda</MenuItem>
                            {paymentOptions.demo_enabled && (
                                <MenuItem value="demo">Demo payment (no real money)</MenuItem>
                            )}
                        </TextField>
                        {(paymentMethod === 'mtn_momo' || paymentMethod === 'airtel_money') && (
                            <TextField
                                fullWidth
                                label="Rwanda mobile number"
                                placeholder="0781234567"
                                helperText="Enter the number linked to your mobile-money account."
                                value={payerPhone}
                                onChange={(event) => setPayerPhone(event.target.value)}
                                disabled={mobilePayment?.status === 'pending'}
                                inputProps={{ inputMode: 'tel', autoComplete: 'tel' }}
                            />
                        )}
                        {paymentMethod === 'wallet' && Number(wallet?.balance ?? 0) < Number(booking.total_amount) && (
                            <Alert severity="warning">
                                Your wallet balance is not enough to pay for this booking.
                            </Alert>
                        )}
                        {paymentMethod === 'demo' && (
                            <Alert severity="info">
                                Assignment/demo payment only. No real money will be charged.
                            </Alert>
                        )}
                        {mobilePayment?.status === 'pending' && (
                            <Alert severity="info">
                                Payment request sent. Approve it on your phone. The page checks automatically, and you can also check manually.
                            </Alert>
                        )}
                        {mobilePayment?.status === 'failed' && (
                            <Alert severity="error">
                                The payment was declined. Check your mobile-money balance and number, then try again.
                            </Alert>
                        )}
                        <Box className="customer-checkout-actions">
                            <Button
                                onClick={() => navigate('/account?section=bookings')}
                                disabled={mobilePayment?.status === 'pending'}
                            >
                                Pay later
                            </Button>
                            {mobilePayment?.status === 'pending' && (
                                <Button onClick={() => void checkMobilePaymentStatus()} disabled={working}>
                                    Check payment status
                                </Button>
                            )}
                            <Button
                                variant="contained"
                                onClick={() => void payForBooking()}
                                disabled={working || mobilePayment?.status === 'pending' || (
                                    paymentMethod === 'wallet' && Number(wallet?.balance ?? 0) < Number(booking.total_amount)
                                )}
                            >
                                {working
                                    ? 'Processing payment…'
                                    : paymentMethod === 'wallet'
                                        ? 'Pay with wallet'
                                        : paymentMethod === 'demo'
                                            ? 'Complete demo payment'
                                            : `Pay with ${paymentMethod === 'mtn_momo' ? 'MTN MoMo' : 'Airtel Money'}`}
                            </Button>
                        </Box>
                    </CardContent>
                </Card>
            )}

            {step === 'complete' && booking && (
                <Card className="customer-booking-complete">
                    <CardContent>
                        <Box className="customer-complete-icon"><EventSeatRoundedIcon /></Box>
                        <Typography component="h2" className="section-title">Your tickets are ready.</Typography>
                        <Typography color="text.secondary">
                            Booking {booking.booking_reference} is confirmed. Your ticket QR codes are available in your account.
                        </Typography>
                        <Button variant="contained" onClick={() => navigate('/account?section=tickets')}>
                            View my tickets
                        </Button>
                    </CardContent>
                </Card>
            )}
        </Container>
    );
}

function SectionHeading({ title, subtitle }: { title: string; subtitle: string }) {
    return (
        <Box className="customer-section-heading">
            <Box>
                <Typography component="h2" className="customer-panel-title">{title}</Typography>
                <Typography color="text.secondary">{subtitle}</Typography>
            </Box>
        </Box>
    );
}

function formatMoney(amount: number, currency: string): string {
    return new Intl.NumberFormat(undefined, { style: 'currency', currency }).format(amount);
}
