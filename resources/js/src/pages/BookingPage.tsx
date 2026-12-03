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
import { useLanguage } from '../hooks/useLanguage';
import {
    createCustomerBooking,
    CheckoutQuote,
    CustomerBooking,
    CustomerPaymentOptions,
    getCustomerPaymentOptions,
    getCustomerBookingDetails,
    getShowDetails,
    getShowSeats,
    getTicketQr,
    getWalletSummary,
    holdShowSeats,
    payCustomerBookingWithCard,
    payCustomerBookingWithWallet,
    quoteCustomerBooking,
    reserveCustomerBookingForCash,
    releaseShowSeats,
    ShowSeatAvailability,
    WalletSummary,
} from '../services/customer';
import { formatShowDate, formatShowTime } from '../utils/format';
import '../../../css/customer.css';

type BookingStep = 'seats' | 'checkout' | 'payment' | 'complete';
type PaymentMethod = 'wallet' | 'card' | 'cash';

export function BookingPage() {
    const { showId: showIdParam } = useParams();
    const navigate = useNavigate();
    const { t } = useLanguage();
    const showId = Number(showIdParam);
    const [show, setShow] = useState<Awaited<ReturnType<typeof getShowDetails>> | null>(null);
    const [seats, setSeats] = useState<ShowSeatAvailability[]>([]);
    const [wallet, setWallet] = useState<WalletSummary | null>(null);
    const [selectedSeatIds, setSelectedSeatIds] = useState<number[]>([]);
    const [seatTicketTypeIds, setSeatTicketTypeIds] = useState<Record<number, number>>({});
    const [holdExpiresAt, setHoldExpiresAt] = useState<string | null>(null);
    const [holdSecondsRemaining, setHoldSecondsRemaining] = useState<number | null>(null);
    const [booking, setBooking] = useState<CustomerBooking | null>(null);
    const [paymentMethod, setPaymentMethod] = useState<PaymentMethod>('wallet');
    const [paymentOptions, setPaymentOptions] = useState<CustomerPaymentOptions>({
        card_enabled: false,
        cash_enabled: false,
    });
    const [promotionCode, setPromotionCode] = useState('');
    const [appliedPromotionCode, setAppliedPromotionCode] = useState('');
    const [checkoutQuote, setCheckoutQuote] = useState<CheckoutQuote | null>(null);
    const [cardholderName, setCardholderName] = useState('');
    const [cardNumber, setCardNumber] = useState('');
    const [cardExpiry, setCardExpiry] = useState('');
    const [cardCvv, setCardCvv] = useState('');
    const [ticketQrUrls, setTicketQrUrls] = useState<{ ticketId: number; url: string }[]>([]);
    const [step, setStep] = useState<BookingStep>('seats');
    const [loading, setLoading] = useState(true);
    const [working, setWorking] = useState(false);
    const [error, setError] = useState('');
    const bookingKey = useRef<string | null>(null);
    const paymentKey = useRef<string | null>(null);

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
                    getCustomerPaymentOptions(showId),
                ]);
                if (active) {
                    if (!showDetails.auditorium.active_layout) {
                        throw new Error('This auditorium does not have an active seating layout.');
                    }
                    setShow(showDetails);
                    setSeats(showSeats);
                    setWallet(walletSummary);
                    setPaymentOptions(availablePaymentOptions);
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
        if (step !== 'complete' || !booking) {
            return;
        }

        const completedBookingId = booking.booking_id;
        let active = true;
        let objectUrls: string[] = [];
        setTicketQrUrls([]);

        async function loadReceipt() {
            try {
                const latestBooking = await getCustomerBookingDetails(completedBookingId);
                if (!active) {
                    return;
                }
                setBooking(latestBooking);
                if (latestBooking.status !== 'confirmed') {
                    return;
                }

                const tickets = latestBooking.items
                    .map((item) => item.ticket?.ticket_id)
                    .filter((ticketId): ticketId is number => typeof ticketId === 'number');
                const blobs = await Promise.all(tickets.map((ticketId) => getTicketQr(ticketId)));
                if (!active) {
                    return;
                }
                objectUrls = blobs.map((blob) => URL.createObjectURL(blob));
                setTicketQrUrls(tickets.map((ticketId, index) => ({ ticketId, url: objectUrls[index] })));
            } catch (requestError) {
                if (active) {
                    setError(getApiErrorMessage(requestError));
                }
            }
        }

        void loadReceipt();
        return () => {
            active = false;
            objectUrls.forEach((url) => URL.revokeObjectURL(url));
        };
    }, [booking?.booking_id, booking?.status, step]);

    useEffect(() => {
        if (step !== 'complete' || paymentMethod !== 'cash' || booking?.status !== 'pending') {
            return;
        }

        const cashBookingId = booking.booking_id;
        let active = true;
        const pollReservation = async () => {
            try {
                const latestBooking = await getCustomerBookingDetails(cashBookingId);
                if (active) {
                    setBooking(latestBooking);
                    setHoldExpiresAt(latestBooking.expires_at);
                }
            } catch (requestError) {
                if (active) {
                    setError(getApiErrorMessage(requestError));
                }
            }
        };
        const interval = window.setInterval(() => void pollReservation(), 10000);

        return () => {
            active = false;
            window.clearInterval(interval);
        };
    }, [booking?.booking_id, booking?.status, paymentMethod, step]);

    useEffect(() => {
        const holdIsActive = step === 'checkout'
            || (step === 'payment' && booking?.status === 'pending')
            || (step === 'complete' && paymentMethod === 'cash' && booking?.status === 'pending');
        if (!holdExpiresAt || !holdIsActive) {
            setHoldSecondsRemaining(null);
            return;
        }

        let expirationStarted = false;
        const updateCountdown = () => {
            const secondsRemaining = Math.max(
                0,
                Math.ceil((new Date(holdExpiresAt).getTime() - Date.now()) / 1000),
            );
            setHoldSecondsRemaining(secondsRemaining);
            if (secondsRemaining > 0 || expirationStarted) {
                return;
            }

            expirationStarted = true;
            void (async () => {
                setWorking(true);
                try {
                    if (step === 'checkout') {
                        await releaseShowSeats(showId);
                    }
                    const refreshedSeats = await getShowSeats(showId);
                    setSeats(refreshedSeats);
                    if (step === 'complete' && paymentMethod === 'cash' && booking) {
                        setBooking(await getCustomerBookingDetails(booking.booking_id));
                        setHoldExpiresAt(null);
                        setError('Your cash reservation expired before payment. The seats have been released.');
                        return;
                    }
                    setSelectedSeatIds([]);
                    setSeatTicketTypeIds({});
                    setHoldExpiresAt(null);
                    setBooking(null);
                    setStep('seats');
                    setError('Your seat hold expired. Select seats again to continue.');
                } catch (requestError) {
                    setError(getApiErrorMessage(requestError));
                } finally {
                    setWorking(false);
                }
            })();
        };

        updateCountdown();
        const interval = window.setInterval(updateCountdown, 1000);
        return () => window.clearInterval(interval);
    }, [booking?.booking_id, booking?.status, holdExpiresAt, paymentMethod, showId, step]);

    const availableTicketTypes = useMemo(
        () => show?.ticket_types.filter((type) => Number(type.quantity_remaining) > 0) ?? [],
        [show],
    );
    const showHasTicketTypes = (show?.ticket_types.length ?? 0) > 0;
    const ticketTypeCounts = useMemo(() => {
        const counts = new Map<number, number>();
        selectedSeatIds.forEach((seatId) => {
            const ticketTypeId = seatTicketTypeIds[seatId];
            if (ticketTypeId) {
                counts.set(ticketTypeId, (counts.get(ticketTypeId) ?? 0) + 1);
            }
        });
        return counts;
    }, [seatTicketTypeIds, selectedSeatIds]);
    const ticketBreakdown = useMemo(
        () => (show?.ticket_types ?? [])
            .map((type) => ({ type, quantity: ticketTypeCounts.get(type.type_id) ?? 0 }))
            .filter((entry) => entry.quantity > 0),
        [show, ticketTypeCounts],
    );
    const unassignedSeatCount = selectedSeatIds.filter(
        (seatId) => !show?.ticket_types.some((type) => type.type_id === seatTicketTypeIds[seatId]),
    ).length;
    const overLimitTicketType = show?.ticket_types.find(
        (type) => (ticketTypeCounts.get(type.type_id) ?? 0) > Number(type.quantity_remaining),
    );
    const hasEnoughTicketInventory = selectedSeatIds.length > 0
        && unassignedSeatCount === 0
        && !overLimitTicketType;
    const totalPrice = ticketBreakdown.reduce(
        (total, entry) => total + Number(entry.type.price) * entry.quantity,
        0,
    );
    const seatRows = useMemo(() => {
        const availabilityByPosition = new Map(
            seats.map((showSeat) => [`${showSeat.seat.row_label}:${showSeat.seat.seat_number}`, showSeat]),
        );
        return (show?.auditorium.active_layout?.layout_data.rows ?? []).map((row) => [
            row.label,
            row.seats
                .map((number) => availabilityByPosition.get(`${row.label}:${number}`))
                .filter((seat): seat is ShowSeatAvailability => Boolean(seat)),
        ] as const);
    }, [seats, show]);

    function toggleSeat(seat: ShowSeatAvailability) {
        const alreadySelected = selectedSeatIds.includes(seat.seat_id);
        if (seat.status !== 'available' && !alreadySelected) {
            return;
        }
        setSelectedSeatIds((current) => alreadySelected
            ? current.filter((id) => id !== seat.seat_id)
            : [...current, seat.seat_id]);
        setSeatTicketTypeIds((current) => {
            if (alreadySelected) {
                const next = { ...current };
                delete next[seat.seat_id];
                return next;
            }

            const assignedCounts = new Map<number, number>();
            Object.values(current).forEach((ticketTypeId) => {
                assignedCounts.set(ticketTypeId, (assignedCounts.get(ticketTypeId) ?? 0) + 1);
            });
            const nextTicketType = availableTicketTypes.find(
                (type) => (assignedCounts.get(type.type_id) ?? 0) < Number(type.quantity_remaining),
            );
            return nextTicketType
                ? { ...current, [seat.seat_id]: nextTicketType.type_id }
                : current;
        });
        setError('');
    }

    function assignTicketType(seatId: number, value: string) {
        const ticketTypeId = Number(value);
        const ticketType = show?.ticket_types.find((type) => type.type_id === ticketTypeId);
        if (!ticketType) {
            return;
        }

        const alreadyAssignedElsewhere = selectedSeatIds.filter(
            (selectedId) => selectedId !== seatId && seatTicketTypeIds[selectedId] === ticketTypeId,
        ).length;
        if (alreadyAssignedElsewhere >= Number(ticketType.quantity_remaining)) {
            setError(`Only ${ticketType.quantity_remaining} ${ticketType.name} ticket(s) remain.`);
            return;
        }

        setSeatTicketTypeIds((current) => ({ ...current, [seatId]: ticketTypeId }));
        setError('');
    }

    async function holdSeats() {
        if (selectedSeatIds.length === 0) {
            setError('Select at least one available seat to continue.');
            return;
        }
        if (unassignedSeatCount > 0) {
            setError('Assign a ticket category to every selected seat.');
            return;
        }
        if (overLimitTicketType) {
            setError(`Only ${overLimitTicketType.quantity_remaining} ${overLimitTicketType.name} ticket(s) remain.`);
            return;
        }
        if (availableTicketTypes.length === 0) {
            setError('There are no tickets currently available for this show.');
            return;
        }

        setWorking(true);
        setError('');
        try {
            await holdShowSeats(showId, selectedSeatIds);
            const refreshedSeats = await getShowSeats(showId);
            setSeats(refreshedSeats);
            const quote = await quoteCustomerBooking(
                showId,
                selectedSeatIds.map((seat_id) => ({ seat_id, ticket_type_id: seatTicketTypeIds[seat_id] })),
                '',
            );
            const selectedSeats = refreshedSeats.filter((seat) => selectedSeatIds.includes(seat.seat_id));
            const expiryValues = selectedSeats
                .map((seat) => seat.hold_expires_at)
                .filter((expiry): expiry is string => Boolean(expiry))
                .sort();
            setPromotionCode('');
            setAppliedPromotionCode('');
            setCheckoutQuote(quote);
            setHoldExpiresAt(expiryValues[0] ?? null);
            setHoldSecondsRemaining(null);
            setStep('checkout');
        } catch (requestError) {
            setError(getApiErrorMessage(requestError));
            try {
                await releaseShowSeats(showId);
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
            setSeatTicketTypeIds({});
            setHoldExpiresAt(null);
            setHoldSecondsRemaining(null);
            setCheckoutQuote(null);
            setPromotionCode('');
            setAppliedPromotionCode('');
            setStep('seats');
        } catch (requestError) {
            setError(getApiErrorMessage(requestError));
        } finally {
            setWorking(false);
        }
    }

    async function createBooking() {
        if (!show || !checkoutQuote || selectedSeatIds.length === 0 || unassignedSeatCount > 0) {
            setError('Select seats and assign a ticket category to each seat before continuing.');
            return;
        }
        if (overLimitTicketType) {
            setError(`Only ${overLimitTicketType.quantity_remaining} ${overLimitTicketType.name} ticket(s) remain.`);
            return;
        }

        setWorking(true);
        setError('');
        bookingKey.current ??= crypto.randomUUID();
        try {
            const createdBooking = await createCustomerBooking(
                showId,
                selectedSeatIds.map((seat_id) => ({ seat_id, ticket_type_id: seatTicketTypeIds[seat_id] })),
                appliedPromotionCode,
                0,
                bookingKey.current,
            );
            bookingKey.current = null;
            setBooking(createdBooking);
            setHoldExpiresAt(createdBooking.expires_at);
            setStep('payment');
        } catch (requestError) {
            setError(getApiErrorMessage(requestError));
            try {
                setShow(await getShowDetails(showId));
            } catch (refreshError) {
                setError(`${getApiErrorMessage(requestError)} ${getApiErrorMessage(refreshError)}`);
            }
        } finally {
            setWorking(false);
        }
    }

    async function applyPromotion() {
        if (selectedSeatIds.length === 0 || unassignedSeatCount > 0) {
            setError('Assign a ticket category to each selected seat before applying a promotion.');
            return;
        }

        setWorking(true);
        setError('');
        try {
            const code = promotionCode.trim().toUpperCase();
            const quote = await quoteCustomerBooking(
                showId,
                selectedSeatIds.map((seat_id) => ({ seat_id, ticket_type_id: seatTicketTypeIds[seat_id] })),
                code,
            );
            setCheckoutQuote(quote);
            setPromotionCode(code);
            setAppliedPromotionCode(code);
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
        if (paymentMethod === 'card') {
            const validationError = validateSimulatedCard(cardholderName, cardNumber, cardExpiry, cardCvv);
            if (validationError) {
                setError(validationError);
                return;
            }
        }
        setWorking(true);
        setError('');
        paymentKey.current ??= crypto.randomUUID();
        try {
            if (paymentMethod === 'wallet') {
                const paidBooking = await payCustomerBookingWithWallet(booking.booking_id, paymentKey.current);
                paymentKey.current = null;
                setBooking(paidBooking);
                setStep('complete');
                return;
            }

            if (paymentMethod === 'card') {
                const paidBooking = await payCustomerBookingWithCard(booking.booking_id, paymentKey.current);
                paymentKey.current = null;
                setCardholderName('');
                setCardNumber('');
                setCardExpiry('');
                setCardCvv('');
                setBooking(paidBooking);
                setStep('complete');
                return;
            }

            if (paymentMethod === 'cash') {
                const reservedBooking = await reserveCustomerBookingForCash(booking.booking_id, paymentKey.current);
                paymentKey.current = null;
                setBooking(reservedBooking);
                setHoldExpiresAt(reservedBooking.expires_at);
                setStep('complete');
                return;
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
                <Box className="customer-loading" role="status" aria-label={t('Loading show and seat availability')}>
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
                    {t('Browse Movies')}
                </Button>
            </Container>
        );
    }

    const currency = booking?.currency ?? wallet?.currency ?? 'RWF';

    return (
        <Container maxWidth="lg" className="customer-booking-page">
            <Button component={Link} to="/" startIcon={<ArrowBackRoundedIcon />} className="customer-back-link">
                {t('Back to movies')}
            </Button>
            <Box className="customer-booking-heading">
                <Box>
                    <Typography className="eyebrow">{t('BOOK YOUR MOVIE NIGHT')}</Typography>
                    <Typography component="h1" className="section-title">{show.movie.title}</Typography>
                    <Typography color="text.secondary">
                        {show.auditorium.theater.name} · {show.auditorium.theater.city} · {show.auditorium.name}
                        {' · '}{formatShowDate(show.show_date)} at {formatShowTime(show.show_date, show.start_time)}
                    </Typography>
                </Box>
                <Chip label={t(step === 'seats' ? 'Choose seats' : step === 'checkout' ? '1. Review booking' : step === 'payment' ? '2. Payment method' : '3. Confirmation')} />
            </Box>

            {error && <Alert severity="error" className="customer-alert">{error}</Alert>}

            {step === 'seats' && (
                <Box className="customer-booking-layout">
                    <Card className="customer-seat-panel">
                        <CardContent>
                            <SectionHeading title="Choose your seats" subtitle="Select available seats. They are held for a short time when you continue." />
                            <Box className="customer-screen">{t('SCREEN')}</Box>
                            <Box className="customer-seat-map" role="group" aria-label={t('Auditorium seating map')}>
                                {seatRows.map(([rowLabel, rowSeats]) => (
                                    <Box className="customer-seat-row" key={rowLabel} role="group" aria-label={`Row ${rowLabel}`}>
                                        <Typography className="customer-seat-row-label">{rowLabel}</Typography>
                                        <Box className="customer-seat-row-buttons">
                                            {rowSeats.map((seat) => {
                                                const selected = selectedSeatIds.includes(seat.seat_id);
                                                const status = seat.status === 'booked' || seat.status === 'sold'
                                                    ? 'sold'
                                                    : seat.status === 'held'
                                                        ? 'held'
                                                        : seat.status === 'reserved'
                                                            ? 'reserved'
                                                            : seat.status === 'available'
                                                                ? 'available'
                                                                : 'reserved';
                                                const statusLabel = status === 'held'
                                                    ? 'temporarily held'
                                                    : status;
                                                const available = availableTicketTypes.length > 0 && seat.status === 'available';
                                                return (
                                                    <Button
                                                        key={seat.seat_id}
                                                        className={`customer-seat ${selected ? 'selected' : status}`}
                                                        disabled={!available || working}
                                                        onClick={() => toggleSeat(seat)}
                                                        aria-label={`${t('Seat')} ${seat.seat.row_label}${seat.seat.seat_number}, ${t(selected ? 'selected' : statusLabel)}`}
                                                        aria-pressed={selected}
                                                        title={`${t(seat.seat.seat_type)} ${t('seat')} · ${t(selected ? 'selected' : statusLabel)}`}
                                                    >
                                                        {seat.seat.seat_number}
                                                    </Button>
                                                );
                                            })}
                                        </Box>
                                    </Box>
                                ))}
                            </Box>
                            <Stack direction="row" spacing={2} className="customer-seat-legend">
                                <span><i className="available" />{t('Available')}</span>
                                <span><i className="held" />{t('Temporarily held')}</span>
                                <span><i className="reserved" />{t('Reserved')}</span>
                                <span><i className="sold" />{t('Sold')}</span>
                                <span><i className="selected" />{t('Selected')}</span>
                            </Stack>
                        </CardContent>
                    </Card>
                    <Card className="customer-booking-summary">
                        <CardContent>
                            <Typography className="customer-panel-title">{t('Your selection')}</Typography>
                            <Typography color="text.secondary">
                                {selectedSeatIds.length} {t(selectedSeatIds.length === 1 ? 'seat' : 'seats')} {t('selected')}
                            </Typography>
                            <Stack spacing={1} className="customer-seat-ticket-list">
                                {selectedSeatIds.map((seatId) => {
                                    const seat = seats.find((item) => item.seat_id === seatId);
                                    if (!seat) {
                                        return null;
                                    }
                                    const seatLabel = `${seat.seat.row_label}${seat.seat.seat_number}`;
                                    return (
                                        <Box className="customer-seat-ticket-row" key={seatId}>
                                            <Typography className="customer-seat-ticket-label">{seatLabel}</Typography>
                                            <TextField
                                                select
                                                size="small"
                                                fullWidth
                                                label={t('Ticket category')}
                                                value={seatTicketTypeIds[seatId] ?? ''}
                                                InputLabelProps={{ shrink: true }}
                                                onChange={(event) => assignTicketType(seatId, event.target.value)}
                                            >
                                                <MenuItem value="" disabled>{t('Choose a category')}</MenuItem>
                                                {(show?.ticket_types ?? []).map((ticketType) => {
                                                    const assignedElsewhere = selectedSeatIds.filter(
                                                        (selectedId) => selectedId !== seatId
                                                            && seatTicketTypeIds[selectedId] === ticketType.type_id,
                                                    ).length;
                                                    const unavailable = assignedElsewhere >= Number(ticketType.quantity_remaining)
                                                        && seatTicketTypeIds[seatId] !== ticketType.type_id;
                                                    return (
                                                        <MenuItem
                                                            key={ticketType.type_id}
                                                            value={ticketType.type_id}
                                                            disabled={unavailable}
                                                        >
                                                            {ticketType.name} — {formatMoney(Number(ticketType.price), currency)}
                                                            {' '}({ticketType.quantity_remaining} left)
                                                        </MenuItem>
                                                    );
                                                })}
                                            </TextField>
                                        </Box>
                                    );
                                })}
                            </Stack>
                            {availableTicketTypes.length === 0 ? (
                                <Alert severity="warning" className="customer-ticket-inventory-message">
                                    {showHasTicketTypes
                                        ? t('Tickets for this show are sold out. Please choose another show.')
                                        : t('No ticket types are configured for this show yet. Please ask the cinema to add ticket categories.')}
                                </Alert>
                            ) : unassignedSeatCount > 0 ? (
                                <Alert severity="info" className="customer-ticket-inventory-message">
                                    {t('Assign a ticket category to each selected seat.')}
                                </Alert>
                            ) : overLimitTicketType ? (
                                <Alert severity="info" className="customer-ticket-inventory-message">
                                    {t('Only')} {overLimitTicketType.quantity_remaining} {t(overLimitTicketType.name)} {t('ticket(s) remain.')}
                                </Alert>
                            ) : null}
                            {ticketBreakdown.map(({ type, quantity }) => (
                                <Typography className="customer-ticket-breakdown" key={type.type_id}>
                                    {quantity} × {type.name} · {formatMoney(Number(type.price), currency)} each
                                </Typography>
                            ))}
                            <Box className="customer-checkout-line">
                                <Typography className="customer-card-title">{t('Estimated total')}</Typography>
                                <Typography className="customer-booking-total">{formatMoney(totalPrice, currency)}</Typography>
                            </Box>
                            <Button
                                variant="contained"
                                disabled={working || selectedSeatIds.length === 0 || !hasEnoughTicketInventory}
                                onClick={() => void holdSeats()}
                            >
                                {working
                                    ? t('Holding seats…')
                                    : availableTicketTypes.length === 0
                                        ? t('Tickets unavailable')
                                        : t('Continue to checkout')}
                            </Button>
                        </CardContent>
                    </Card>
                </Box>
            )}

            {step === 'checkout' && (
                <Card className="customer-checkout-card">
                    <CardContent>
                        <SectionHeading title={t('Step 1: Review your booking')} subtitle={t('Confirm the show, seats, ticket categories, and promotion before continuing.')} />
                        <HoldCountdown secondsRemaining={holdSecondsRemaining} />
                        <Typography color="text.secondary">
                            {show.auditorium.theater.name} · {show.auditorium.theater.city} · {show.auditorium.name}
                            {' · '}{formatShowDate(show.show_date)} at {formatShowTime(show.show_date, show.start_time)}
                        </Typography>
                        <Box className="customer-checkout-line">
                            <Box>
                                <Typography className="customer-card-title">{selectedSeatIds.length} {t('selected seats')}</Typography>
                                <Typography color="text.secondary">
                                    {t('Seats')}: {seats.filter((seat) => selectedSeatIds.includes(seat.seat_id))
                                        .map((seat) => `${seat.seat.row_label}${seat.seat.seat_number}`)
                                        .join(', ')}
                                </Typography>
                            </Box>
                            <Typography className="customer-booking-total">
                                {formatMoney(Number(checkoutQuote?.total ?? totalPrice), checkoutQuote?.currency ?? currency)}
                            </Typography>
                        </Box>
                        <Stack spacing={0.75} className="customer-ticket-breakdown-list">
                            {ticketBreakdown.map(({ type, quantity }) => (
                                <Typography className="customer-ticket-breakdown" key={type.type_id}>
                                    {quantity} × {type.name} · {formatMoney(Number(type.price), currency)} each
                                </Typography>
                            ))}
                        </Stack>
                        <TextField
                            fullWidth
                            label={t('Promotion code')}
                            placeholder={t('Enter code')}
                            value={promotionCode}
                            onChange={(event) => setPromotionCode(event.target.value)}
                            disabled={working}
                            inputProps={{ autoComplete: 'off' }}
                        />
                        <Button onClick={() => void applyPromotion()} disabled={working || !checkoutQuote}>
                            {t(working ? 'Updating total…' : appliedPromotionCode ? 'Apply another code' : 'Apply promotion')}
                        </Button>
                        {checkoutQuote && (
                            <Stack spacing={0.5} className="customer-ticket-breakdown-list">
                                <Typography className="customer-ticket-breakdown">
                                    {t('Subtotal')}: {formatMoney(Number(checkoutQuote.subtotal), checkoutQuote.currency)}
                                </Typography>
                                {Number(checkoutQuote.promotion_discount) > 0 && (
                                    <Typography className="customer-ticket-breakdown">
                                        {t('Promotion')} {appliedPromotionCode ? `(${appliedPromotionCode})` : ''}: −
                                        {formatMoney(Number(checkoutQuote.promotion_discount), checkoutQuote.currency)}
                                    </Typography>
                                )}
                                <Typography className="customer-ticket-breakdown">
                                    {t('Booking fee')}: {formatMoney(Number(checkoutQuote.booking_fee), checkoutQuote.currency)}
                                </Typography>
                            </Stack>
                        )}
                        <Typography className="customer-checkout-total">
                            {appliedPromotionCode ? `${t('Code')} ${appliedPromotionCode} ${t('applied')} · ` : ''}
                            {t('Total')}: {formatMoney(Number(checkoutQuote?.total ?? totalPrice), checkoutQuote?.currency ?? currency)}
                        </Typography>
                        <Box className="customer-checkout-actions">
                            <Button onClick={() => void editSeats()} disabled={working}>{t('Change seats')}</Button>
                            <Button variant="contained" onClick={() => void createBooking()} disabled={working || !checkoutQuote || !hasEnoughTicketInventory}>
                                {t(working ? 'Preparing checkout…' : 'Continue to payment')}
                            </Button>
                        </Box>
                    </CardContent>
                </Card>
            )}

            {step === 'payment' && booking && (
                <Card className="customer-checkout-card">
                    <CardContent>
                        <SectionHeading title={t('Step 2: Choose a payment method')} subtitle={t('Pay now to confirm these seats, or reserve eligible seats for payment at the counter.')} />
                        <HoldCountdown secondsRemaining={holdSecondsRemaining} />
                        <Box className="customer-checkout-line">
                            <Box>
                                <Typography className="customer-card-title">{t('Booking')} {booking.booking_reference}</Typography>
                                {paymentMethod === 'wallet' && (
                                    <Typography color="text.secondary">{t('Wallet balance')}: {formatMoney(Number(wallet?.balance ?? 0), wallet?.currency ?? currency)}</Typography>
                                )}
                            </Box>
                            <Typography className="customer-booking-total">{formatMoney(Number(booking.total_amount), currency)}</Typography>
                        </Box>
                        <TextField
                            select
                            fullWidth
                            label={t('Payment method')}
                            value={paymentMethod}
                            InputLabelProps={{ shrink: true }}
                            onChange={(event) => {
                                const value = event.target.value;
                                if (isAvailablePaymentMethod(value, paymentOptions)) {
                                    setPaymentMethod(value);
                                    paymentKey.current = null;
                                    setError('');
                                }
                            }}
                        >
                            <MenuItem value="wallet">{t('CinemaBook wallet')}</MenuItem>
                            {paymentOptions.card_enabled && <MenuItem value="card">{t('Credit/debit card (simulation)')}</MenuItem>}
                            {paymentOptions.cash_enabled && <MenuItem value="cash">{t('Pay in person at the counter')}</MenuItem>}
                        </TextField>
                        {paymentMethod === 'card' && (
                            <Stack spacing={1.5}>
                                <Alert severity="info">
                                    {t('Simulated approval for local/testing only. No real charge will be made; card details stay in this browser and are never sent to or stored by the server.')}
                                </Alert>
                                <TextField
                                    fullWidth
                                    label={t('Cardholder name')}
                                    autoComplete="cc-name"
                                    value={cardholderName}
                                    onChange={(event) => setCardholderName(event.target.value)}
                                    disabled={working}
                                />
                                <TextField
                                    fullWidth
                                    label={t('Card number')}
                                    autoComplete="cc-number"
                                    value={cardNumber}
                                    onChange={(event) => setCardNumber(event.target.value.replace(/[^\d -]/g, '').slice(0, 23))}
                                    disabled={working}
                                    inputProps={{ inputMode: 'numeric', maxLength: 23 }}
                                />
                                <Stack direction={{ xs: 'column', sm: 'row' }} spacing={1.5}>
                                    <TextField
                                        fullWidth
                                        label={t('Expiry (MM/YY)')}
                                        placeholder="MM/YY"
                                        autoComplete="cc-exp"
                                        value={cardExpiry}
                                        onChange={(event) => setCardExpiry(event.target.value.slice(0, 5))}
                                        disabled={working}
                                    />
                                    <TextField
                                        fullWidth
                                        label={t('CVV')}
                                        autoComplete="cc-csc"
                                        value={cardCvv}
                                        onChange={(event) => setCardCvv(event.target.value.replace(/\D/g, '').slice(0, 4))}
                                        disabled={working}
                                        inputProps={{ inputMode: 'numeric', maxLength: 4 }}
                                    />
                                </Stack>
                            </Stack>
                        )}
                        {paymentMethod === 'cash' && (
                            <Alert severity="warning">
                                {t('Your seats will be reserved until 30 minutes before the show. Pay')}
                                {' '}{formatMoney(Number(booking.total_amount), currency)} at the theater counter before the reservation expires.
                            </Alert>
                        )}
                        {paymentMethod === 'wallet' && Number(wallet?.balance ?? 0) < Number(booking.total_amount) && (
                            <Alert severity="warning">
                                {t('Your wallet balance is not enough to pay for this booking.')}
                            </Alert>
                        )}
                        <Box className="customer-checkout-actions">
                            <Button
                                onClick={() => navigate('/account?section=bookings')}
                            >
                                {t('Pay later')}
                            </Button>
                            <Button
                                variant="contained"
                                onClick={() => void payForBooking()}
                                disabled={working || (
                                    paymentMethod === 'wallet' && Number(wallet?.balance ?? 0) < Number(booking.total_amount)
                                )}
                            >
                                {working
                                    ? paymentMethod === 'cash' ? t('Reserving seats…') : t('Processing payment…')
                                    : paymentMethod === 'wallet'
                                        ? t('Pay with wallet')
                                        : paymentMethod === 'cash'
                                            ? t('Reserve and pay at counter')
                                            : t('Approve simulated card payment')}
                            </Button>
                        </Box>
                    </CardContent>
                </Card>
            )}

            {step === 'complete' && booking && (
                <Card className="customer-booking-complete">
                    <CardContent>
                        {booking.status === 'confirmed' ? (
                            <>
                                <Box className="customer-complete-icon"><EventSeatRoundedIcon /></Box>
                                <Typography component="h2" className="section-title">{t('Your booking is confirmed.')}</Typography>
                                <Typography color="text.secondary">
                                    {t('Booking reference:')} {booking.booking_reference}. {t('Present your ticket QR code at the theater.')}
                                </Typography>
                                {ticketQrUrls.map(({ ticketId, url }) => (
                                    <Box className="customer-ticket-qr" key={ticketId}>
                                        <Typography className="customer-card-title">Ticket #{ticketId}</Typography>
                                        <img src={url} alt={`QR code for ticket ${ticketId}`} />
                                    </Box>
                                ))}
                                <Button variant="contained" onClick={() => navigate('/account?section=tickets')}>
                                    {t('View my tickets')}
                                </Button>
                            </>
                        ) : booking.status === 'pending' && paymentMethod === 'cash' ? (
                            <>
                                <Box className="customer-complete-icon"><EventSeatRoundedIcon /></Box>
                                <Typography component="h2" className="section-title">{t('Your seats are reserved.')}</Typography>
                                <Typography color="text.secondary">
                                    {t('Booking reference:')} {booking.booking_reference}. {t('Pay')}
                                    {' '}{formatMoney(Number(booking.total_amount), currency)} at the theater counter before this reservation expires.
                                    {t('Tickets and QR codes will be issued after staff records your payment.')}
                                </Typography>
                                <HoldCountdown secondsRemaining={holdSecondsRemaining} label={t('Cash reservation expires in')} />
                                <Button onClick={() => navigate('/account?section=bookings')}>
                                    {t('View my booking')}
                                </Button>
                            </>
                        ) : booking.status === 'pending' ? (
                            <>
                                <CircularProgress color="primary" />
                                <Typography component="h2" className="section-title">{t('Confirming your booking.')}</Typography>
                                <Typography color="text.secondary">
                                    {t('Payment was accepted. Your booking reference is')} {booking.booking_reference}; {t('tickets are being issued.')}
                                </Typography>
                            </>
                        ) : (
                            <>
                                <Box className="customer-complete-icon"><EventSeatRoundedIcon /></Box>
                                <Typography component="h2" className="section-title">{t('This reservation is no longer active.')}</Typography>
                                <Typography color="text.secondary">
                                    {t('Booking')} {booking.booking_reference} {t('expired or was cancelled. Please choose another showtime to book.')}
                                </Typography>
                                <Button variant="contained" onClick={() => navigate('/')}>
                                    {t('Browse Movies')}
                                </Button>
                            </>
                        )}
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

function HoldCountdown({
    secondsRemaining,
    label = 'Seat hold expires in',
}: {
    secondsRemaining: number | null;
    label?: string;
}) {
    if (secondsRemaining === null) {
        return null;
    }

    const minutes = Math.floor(secondsRemaining / 60).toString().padStart(2, '0');
    const seconds = (secondsRemaining % 60).toString().padStart(2, '0');

    return (
        <Alert severity={secondsRemaining <= 60 ? 'warning' : 'info'} className="customer-hold-notice">
            {label} {minutes}:{seconds}.
        </Alert>
    );
}

function isAvailablePaymentMethod(value: string, options: CustomerPaymentOptions): value is PaymentMethod {
    return value === 'wallet'
        || (value === 'card' && options.card_enabled)
        || (value === 'cash' && options.cash_enabled);
}

function validateSimulatedCard(name: string, number: string, expiry: string, cvv: string): string | null {
    if (name.trim().length < 2) {
        return 'Enter the name shown on the card.';
    }

    const digits = number.replace(/\D/g, '');
    if (digits.length < 12 || digits.length > 19 || !passesLuhnCheck(digits)) {
        return 'Enter a valid card number.';
    }

    const expiryMatch = expiry.match(/^(0[1-9]|1[0-2])\/(\d{2})$/);
    if (!expiryMatch) {
        return 'Enter the card expiry as MM/YY.';
    }
    const month = Number(expiryMatch[1]);
    const year = 2000 + Number(expiryMatch[2]);
    const currentDate = new Date();
    if (year < currentDate.getFullYear() || (year === currentDate.getFullYear() && month < currentDate.getMonth() + 1)) {
        return 'The card expiry date has passed.';
    }

    if (!/^\d{3,4}$/.test(cvv)) {
        return 'Enter a valid 3- or 4-digit CVV.';
    }

    return null;
}

function passesLuhnCheck(digits: string): boolean {
    let sum = 0;
    let doubleNext = false;
    for (let index = digits.length - 1; index >= 0; index -= 1) {
        let digit = Number(digits[index]);
        if (doubleNext) {
            digit *= 2;
            if (digit > 9) {
                digit -= 9;
            }
        }
        sum += digit;
        doubleNext = !doubleNext;
    }

    return sum % 10 === 0;
}

function formatMoney(amount: number, currency: string): string {
    return new Intl.NumberFormat(undefined, { style: 'currency', currency }).format(amount);
}
