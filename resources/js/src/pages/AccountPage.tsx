import { useCallback, useEffect, useMemo, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import {
    Alert,
    Box,
    Button,
    Card,
    CardContent,
    Chip,
    CircularProgress,
    Container,
    Dialog,
    DialogActions,
    DialogContent,
    DialogTitle,
    Divider,
    MenuItem,
    Paper,
    Rating,
    Stack,
    TextField,
    Typography,
    IconButton,
    InputAdornment,
} from '@mui/material';
import VisibilityRoundedIcon from '@mui/icons-material/VisibilityRounded';
import VisibilityOffRoundedIcon from '@mui/icons-material/VisibilityOffRounded';
import DashboardRoundedIcon from '@mui/icons-material/DashboardRounded';
import LocalMoviesRoundedIcon from '@mui/icons-material/LocalMoviesRounded';
import EventSeatRoundedIcon from '@mui/icons-material/EventSeatRounded';
import ConfirmationNumberRoundedIcon from '@mui/icons-material/ConfirmationNumberRounded';
import PaymentsRoundedIcon from '@mui/icons-material/PaymentsRounded';
import AccountBalanceWalletRoundedIcon from '@mui/icons-material/AccountBalanceWalletRounded';
import ReplayRoundedIcon from '@mui/icons-material/ReplayRounded';
import StarsRoundedIcon from '@mui/icons-material/StarsRounded';
import NotificationsRoundedIcon from '@mui/icons-material/NotificationsRounded';
import FavoriteRoundedIcon from '@mui/icons-material/FavoriteRounded';
import RateReviewRoundedIcon from '@mui/icons-material/RateReviewRounded';
import PersonRoundedIcon from '@mui/icons-material/PersonRounded';
import LogoutRoundedIcon from '@mui/icons-material/LogoutRounded';
import { useAuth } from '../hooks/useAuth';
import { useLanguage } from '../hooks/useLanguage';
import { getApiErrorMessage } from '../services/api';
import { DiscoverPage } from './DiscoverPage';
import {
    cancelCustomerBooking,
    CustomerBooking,
    CustomerFavorite,
    CustomerFeedback,
    CustomerNotification,
    CustomerPayment,
    CustomerRefund,
    CustomerTicket,
    getCustomerBookings,
    getCustomerFavorites,
    getCustomerFeedback,
    getCustomerNotifications,
    getLoyaltySummary,
    getLoyaltyTransactions,
    getTicketQr,
    getWalletSummary,
    getWalletTransactions,
    LoyaltySummary,
    LoyaltyTransaction,
    markAllNotificationsRead,
    markNotificationRead,
    payCustomerBookingWithWallet,
    removeFavorite,
    submitCustomerFeedback,
    topUpCustomerWallet,
    updateCustomerPassword,
    updateCustomerProfile,
    WalletSummary,
    WalletTransaction,
} from '../services/customer';
import { formatShowDate, formatShowTime } from '../utils/format';
import '../../../css/customer.css';

type CustomerSection =
    | 'overview'
    | 'browse'
    | 'bookings'
    | 'tickets'
    | 'payments'
    | 'wallet'
    | 'refunds'
    | 'loyalty'
    | 'notifications'
    | 'favorites'
    | 'reviews'
    | 'profile';

interface DashboardData {
    bookings: CustomerBooking[];
    wallet: WalletSummary;
    walletTransactions: WalletTransaction[];
    loyalty: LoyaltySummary;
    loyaltyTransactions: LoyaltyTransaction[];
    notifications: CustomerNotification[];
    favorites: CustomerFavorite[];
    feedback: CustomerFeedback[];
}

const emptyData: DashboardData = {
    bookings: [],
    wallet: { balance: 0, currency: 'RWF', updated_at: null },
    walletTransactions: [],
    loyalty: { points_balance: 0, updated_at: null },
    loyaltyTransactions: [],
    notifications: [],
    favorites: [],
    feedback: [],
};

const navigation: { id: CustomerSection; label: string; icon: ReactNode }[] = [
    { id: 'overview', label: 'Dashboard Home', icon: <DashboardRoundedIcon /> },
    { id: 'browse', label: 'Browse Movies', icon: <LocalMoviesRoundedIcon /> },
    { id: 'bookings', label: 'My Bookings', icon: <EventSeatRoundedIcon /> },
    { id: 'tickets', label: 'My Tickets', icon: <ConfirmationNumberRoundedIcon /> },
    { id: 'payments', label: 'Payment History', icon: <PaymentsRoundedIcon /> },
    { id: 'wallet', label: 'My Wallet', icon: <AccountBalanceWalletRoundedIcon /> },
    { id: 'refunds', label: 'Cancellations & Refunds', icon: <ReplayRoundedIcon /> },
    { id: 'loyalty', label: 'Loyalty Points', icon: <StarsRoundedIcon /> },
    { id: 'notifications', label: 'Notifications', icon: <NotificationsRoundedIcon /> },
    { id: 'favorites', label: 'Favorites', icon: <FavoriteRoundedIcon /> },
    { id: 'reviews', label: 'Ratings & Reviews', icon: <RateReviewRoundedIcon /> },
    { id: 'profile', label: 'My Profile', icon: <PersonRoundedIcon /> },
];

const sectionTitles: Record<CustomerSection, string> = {
    overview: 'Dashboard Home',
    browse: 'Browse Movies',
    bookings: 'My Bookings',
    tickets: 'My Tickets',
    payments: 'Payment History',
    wallet: 'My Wallet',
    refunds: 'Cancellations & Refunds',
    loyalty: 'Loyalty Points',
    notifications: 'Notifications',
    favorites: 'Favorites',
    reviews: 'Ratings & Reviews',
    profile: 'My Profile',
};

export function AccountPage() {
    const { user, signOut, updateUser } = useAuth();
    const { t } = useLanguage();
    const [searchParams, setSearchParams] = useSearchParams();
    const [data, setData] = useState(emptyData);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [actionMessage, setActionMessage] = useState('');
    const [signOutError, setSignOutError] = useState('');

    const requestedSection = searchParams.get('section') as CustomerSection | null;
    const section = navigation.some((item) => item.id === requestedSection) ? requestedSection! : 'overview';

    const refreshData = useCallback(async () => {
        setLoading(true);
        setError('');

        try {
            const [
                bookings,
                wallet,
                walletTransactions,
                loyalty,
                loyaltyTransactions,
                notifications,
                favorites,
                feedback,
            ] = await Promise.all([
                getCustomerBookings(),
                getWalletSummary(),
                getWalletTransactions(),
                getLoyaltySummary(),
                getLoyaltyTransactions(),
                getCustomerNotifications(),
                getCustomerFavorites(),
                getCustomerFeedback(),
            ]);

            setData({
                bookings,
                wallet,
                walletTransactions,
                loyalty,
                loyaltyTransactions,
                notifications,
                favorites,
                feedback,
            });
        } catch (requestError) {
            setError(getApiErrorMessage(requestError));
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        void refreshData();
    }, [refreshData]);

    const unreadCount = data.notifications.filter((item) => !item.is_read).length;
    const tickets = useMemo(
        () => data.bookings.flatMap((booking) => booking.items
            .filter((item) => item.ticket)
            .map((item) => ({ booking, item, ticket: item.ticket! }))),
        [data.bookings],
    );

    function selectSection(nextSection: CustomerSection) {
        setActionMessage('');
        setSearchParams({ section: nextSection });
    }

    async function handleSignOut() {
        setSignOutError('');
        try {
            await signOut();
        } catch (requestError) {
            setSignOutError(getApiErrorMessage(requestError));
        }
    }

    async function runAction(action: () => Promise<void>, successMessage: string) {
        setActionMessage('');
        setError('');
        try {
            await action();
            setActionMessage(successMessage);
            await refreshData();
        } catch (requestError) {
            setError(getApiErrorMessage(requestError));
        }
    }

    function renderSection() {
        switch (section) {
            case 'browse':
                return <DiscoverPage embedded />;
            case 'bookings':
                return <BookingsSection bookings={data.bookings} refresh={refreshData} onError={setError} />;
            case 'tickets':
                return <TicketsSection tickets={tickets} />;
            case 'payments':
                return <PaymentsSection bookings={data.bookings} />;
            case 'wallet':
                return (
                    <WalletSection
                        wallet={data.wallet}
                        transactions={data.walletTransactions}
                        onTopUpComplete={async () => {
                            setActionMessage('Simulated wallet top-up completed.');
                            await refreshData();
                        }}
                    />
                );
            case 'refunds':
                return <RefundsSection bookings={data.bookings} />;
            case 'loyalty':
                return <LoyaltySection summary={data.loyalty} transactions={data.loyaltyTransactions} />;
            case 'notifications':
                return (
                    <NotificationsSection
                        notifications={data.notifications}
                        onMarkRead={(id) => runAction(
                            () => markNotificationRead(id),
                            'Notification marked as read.',
                        )}
                        onMarkAllRead={() => runAction(markAllNotificationsRead, 'All notifications marked as read.')}
                    />
                );
            case 'favorites':
                return (
                    <FavoritesSection
                        favorites={data.favorites}
                        onRemove={(movieId) => runAction(
                            () => removeFavorite(movieId),
                            'Movie removed from favorites.',
                        )}
                    />
                );
            case 'reviews':
                return (
                    <ReviewsSection
                        bookings={data.bookings}
                        feedback={data.feedback}
                        onSubmitted={async () => {
                            setActionMessage('Your review was submitted for moderation.');
                            await refreshData();
                        }}
                        onError={setError}
                    />
                );
            case 'profile':
                return (
                    <ProfileSection
                        name={user?.name ?? ''}
                        email={user?.email ?? ''}
                        phone={user?.phone ?? ''}
                        onUpdated={(updatedUser) => {
                            updateUser(updatedUser);
                            setActionMessage('Your profile was updated.');
                        }}
                        onError={setError}
                    />
                );
            default:
                return (
                    <OverviewSection
                        name={user?.name ?? 'Customer'}
                        bookings={data.bookings}
                        tickets={tickets.map(({ ticket }) => ticket)}
                        wallet={data.wallet}
                        loyalty={data.loyalty}
                        onNavigate={selectSection}
                    />
                );
        }
    }

    if (user?.role !== 'customer') {
        return (
            <Container maxWidth="md" className="account-container">
                <Box className="account-card">
                    <Typography className="eyebrow">{user?.role?.replace('_', ' ') ?? 'Account'}</Typography>
                    <Typography component="h1" className="auth-title">{t('Welcome')}, {user?.name}</Typography>
                    <Typography className="auth-description">{user?.email}</Typography>
                    {signOutError && <Alert severity="error" className="auth-alert">{signOutError}</Alert>}
                    <Button variant="outlined" onClick={handleSignOut} startIcon={<LogoutRoundedIcon />}>
                        {t('Sign out')}
                    </Button>
                </Box>
            </Container>
        );
    }

    return (
        <Container maxWidth="xl" className="customer-dashboard">
            <Box className="customer-dashboard-heading">
                <Box>
                    <Typography className="eyebrow">{t('CUSTOMER DASHBOARD')}</Typography>
                    <Typography component="h1" className="section-title">
                        {section === 'overview' ? `${t('Welcome')}, ${user.name}` : t(sectionTitles[section])}
                    </Typography>
                </Box>
                {section !== 'browse' && (
                    <Button onClick={() => selectSection('browse')} variant="contained" startIcon={<LocalMoviesRoundedIcon />}>
                        {t('Browse Movies')}
                    </Button>
                )}
            </Box>

            <Box className="customer-dashboard-layout">
                <Box component="nav" className="customer-sidebar" aria-label={t('Customer dashboard')}>
                    <Typography className="customer-sidebar-label">{t('YOUR ACCOUNT')}</Typography>
                    {navigation.map((item) => (
                        <Button
                            key={item.id}
                            className={`customer-nav-link ${section === item.id ? 'active' : ''}`}
                            onClick={() => selectSection(item.id)}
                            startIcon={item.icon}
                            aria-current={section === item.id ? 'page' : undefined}
                        >
                            <span>{t(item.label)}</span>
                            {item.id === 'notifications' && unreadCount > 0 && (
                                <span className="customer-nav-count">{unreadCount}</span>
                            )}
                        </Button>
                    ))}
                    <Divider className="customer-sidebar-divider" />
                    <Button className="customer-nav-link" onClick={handleSignOut} startIcon={<LogoutRoundedIcon />}>
                        {t('Sign out')}
                    </Button>
                </Box>

                <Box component="section" className="customer-dashboard-content">
                    {error && (
                        <Alert
                            severity="error"
                            className="customer-alert"
                            action={<Button color="inherit" size="small" onClick={() => void refreshData()}>{t('Retry')}</Button>}
                        >
                            {error}
                        </Alert>
                    )}
                    {actionMessage && (
                        <Alert severity="success" className="customer-alert" onClose={() => setActionMessage('')}>
                            {actionMessage}
                        </Alert>
                    )}
                    {loading && data.bookings.length === 0 ? (
                        <Box className="customer-loading" role="status" aria-label={t('Loading customer dashboard')}>
                            <CircularProgress color="primary" />
                        </Box>
                    ) : (
                        renderSection()
                    )}
                </Box>
            </Box>
        </Container>
    );
}

function OverviewSection({
    name,
    bookings,
    tickets,
    wallet,
    loyalty,
    onNavigate,
}: {
    name: string;
    bookings: CustomerBooking[];
    tickets: CustomerTicket[];
    wallet: WalletSummary;
    loyalty: LoyaltySummary;
    onNavigate: (section: CustomerSection) => void;
}) {
    const { t } = useLanguage();
    const upcoming = bookings
        .filter((booking) => booking.status === 'confirmed' && isUpcoming(booking))
        .sort((left, right) => left.show.show_date.localeCompare(right.show.show_date))[0];

    return (
        <Stack spacing={3}>
            {/* Royal Hero Banner matching uploaded design */}
            <Box className="customer-hero-banner">
                <Typography className="customer-hero-title">
                    {t('Welcome back')}, <span>{name}!</span>
                </Typography>
                <Typography className="customer-hero-sub">
                    {t('Manage cinema operations, check showtimes, and track your reservations.')}
                </Typography>
                <Box className="customer-hero-bar" />
            </Box>

            {/* 4 Metric Cards with Neon Sparkline Curves */}
            <Box className="customer-summary-grid">
                <Paper className="customer-summary-card" elevation={0}>
                    <Box className="customer-summary-icon gold">
                        <ConfirmationNumberRoundedIcon />
                    </Box>
                    <Typography className="customer-summary-label">{t('Tickets Issued')}</Typography>
                    <Typography className="customer-summary-value">
                        {String(tickets.length).padStart(2, '0')}
                    </Typography>
                    <Typography variant="caption" sx={{ color: '#34d399', fontWeight: 700, mt: 0.5, display: 'block' }}>
                        {t('↑ +12% active')}
                    </Typography>
                    <svg className="customer-summary-sparkline" viewBox="0 0 100 25" preserveAspectRatio="none">
                        <path d="M0 20 Q 25 5, 50 15 T 100 10" fill="none" stroke="#10b981" strokeWidth="2.5" />
                    </svg>
                </Paper>

                <Paper className="customer-summary-card" elevation={0}>
                    <Box className="customer-summary-icon blue">
                        <EventSeatRoundedIcon />
                    </Box>
                    <Typography className="customer-summary-label">{t('Total Bookings')}</Typography>
                    <Typography className="customer-summary-value">
                        {String(bookings.length).padStart(2, '0')}
                    </Typography>
                    <Typography variant="caption" sx={{ color: '#38bdf8', fontWeight: 700, mt: 0.5, display: 'block' }}>
                        {t('↑ +8% reservations')}
                    </Typography>
                    <svg className="customer-summary-sparkline" viewBox="0 0 100 25" preserveAspectRatio="none">
                        <path d="M0 22 Q 30 2, 60 18 T 100 8" fill="none" stroke="#38bdf8" strokeWidth="2.5" />
                    </svg>
                </Paper>

                <Paper className="customer-summary-card" elevation={0}>
                    <Box className="customer-summary-icon green">
                        <AccountBalanceWalletRoundedIcon />
                    </Box>
                    <Typography className="customer-summary-label">{t('Wallet Balance')}</Typography>
                    <Typography className="customer-summary-value" sx={{ fontSize: '1.75rem !important' }}>
                        {formatMoney(wallet.balance, wallet.currency)}
                    </Typography>
                    <Typography variant="caption" sx={{ color: '#f5b942', fontWeight: 700, mt: 0.5, display: 'block' }}>
                        {t('Available funds')}
                    </Typography>
                    <svg className="customer-summary-sparkline" viewBox="0 0 100 25" preserveAspectRatio="none">
                        <path d="M0 15 Q 35 25, 70 8 T 100 16" fill="none" stroke="#f5b942" strokeWidth="2.5" />
                    </svg>
                </Paper>

                <Paper className="customer-summary-card" elevation={0}>
                    <Box className="customer-summary-icon purple">
                        <StarsRoundedIcon />
                    </Box>
                    <Typography className="customer-summary-label">{t('Loyalty Points')}</Typography>
                    <Typography className="customer-summary-value">
                        {loyalty.points_balance.toLocaleString()}
                    </Typography>
                    <Typography variant="caption" sx={{ color: '#c084fc', fontWeight: 700, mt: 0.5, display: 'block' }}>
                        {t('Reward points')}
                    </Typography>
                    <svg className="customer-summary-sparkline" viewBox="0 0 100 25" preserveAspectRatio="none">
                        <path d="M0 18 Q 40 5, 75 20 T 100 12" fill="none" stroke="#c084fc" strokeWidth="2.5" />
                    </svg>
                </Paper>
            </Box>

            {/* Quick Actions & Recent Bookings layout like Royal Cinema */}
            <Box sx={{ display: 'grid', gridTemplateColumns: { xs: '1fr', lg: '1.4fr 1fr' }, gap: 3 }}>
                {/* Left Column: Recent Bookings Table */}
                <Paper className="customer-panel" elevation={0} sx={{ p: 2.5 }}>
                    <Box sx={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', mb: 2 }}>
                        <Typography variant="h6" sx={{ fontWeight: 800, color: 'text.primary', display: 'flex', alignItems: 'center', gap: 1 }}>
                            <Box sx={{ width: 8, height: 8, borderRadius: '50%', bgcolor: '#f5b942' }} />
                            {t('Recent Bookings')}
                        </Typography>
                        <Button size="small" onClick={() => onNavigate('bookings')} sx={{ color: '#f5b942', fontWeight: 700, textTransform: 'none' }}>
                            {t('View All')} →
                        </Button>
                    </Box>

                    {bookings.length > 0 ? (
                        <Box sx={{ display: 'flex', flexDirection: 'column', gap: 1.5 }}>
                            {bookings.slice(0, 5).map((booking, idx) => (
                                <Box
                                    key={booking.booking_id}
                                    sx={{
                                        display: 'flex',
                                        alignItems: 'center',
                                        justifyContent: 'space-between',
                                        p: 1.5,
                                        borderRadius: 2.5,
                                        bgcolor: 'rgba(255, 255, 255, 0.03)',
                                        border: '1px solid rgba(255, 255, 255, 0.06)',
                                    }}
                                >
                                    <Box sx={{ display: 'flex', alignItems: 'center', gap: 1.5 }}>
                                        <Typography sx={{ color: '#64748b', fontWeight: 700, minWidth: 20 }}>
                                            #{idx + 1}
                                        </Typography>
                                        <Box>
                                            <Typography variant="subtitle2" sx={{ fontWeight: 700, color: 'text.primary' }}>
                                                {booking.show.movie.title}
                                            </Typography>
                                            <Typography variant="caption" sx={{ color: '#94a3b8' }}>
                                                Ref: {booking.booking_reference} • {formatShowDate(booking.show.show_date)}
                                            </Typography>
                                        </Box>
                                    </Box>
                                    <Box sx={{ display: 'flex', alignItems: 'center', gap: 1.5 }}>
                                        <Typography variant="body2" sx={{ color: '#cbd5e1' }}>
                                            {formatShowTime(booking.show.show_date, booking.show.start_time)}
                                        </Typography>
                                        <span className={`customer-status-pill ${booking.status}`}>
                                            {booking.status}
                                        </span>
                                    </Box>
                                </Box>
                            ))}
                        </Box>
                    ) : (
                        <Box sx={{ textAlign: 'center', py: 4 }}>
                            <Typography color="text.secondary">{t('No bookings yet. Pick a movie to get started!')}</Typography>
                        </Box>
                    )}
                </Paper>

                {/* Right Column: Quick Action Grid & Next Screening */}
                <Box sx={{ display: 'flex', flexDirection: 'column', gap: 3 }}>
                    <Paper className="customer-panel" elevation={0} sx={{ p: 2.5 }}>
                        <Typography variant="h6" sx={{ fontWeight: 800, color: 'text.primary', mb: 2, display: 'flex', alignItems: 'center', gap: 1 }}>
                            ⚡ {t('Quick Actions')}
                        </Typography>
                        <Box className="customer-quick-action-grid">
                            <Button
                                className="customer-quick-btn primary"
                                onClick={() => onNavigate('browse')}
                            >
                                <LocalMoviesRoundedIcon sx={{ fontSize: 28 }} />
                                {t('Book Ticket')}
                            </Button>
                            <Button
                                className="customer-quick-btn"
                                onClick={() => onNavigate('tickets')}
                            >
                                <ConfirmationNumberRoundedIcon sx={{ fontSize: 28, color: '#f5b942' }} />
                                {t('My QR Tickets')}
                            </Button>
                            <Button
                                className="customer-quick-btn"
                                onClick={() => onNavigate('wallet')}
                            >
                                <AccountBalanceWalletRoundedIcon sx={{ fontSize: 28, color: '#34d399' }} />
                                {t('My Wallet')}
                            </Button>
                            <Button
                                className="customer-quick-btn"
                                onClick={() => onNavigate('loyalty')}
                            >
                                <StarsRoundedIcon sx={{ fontSize: 28, color: '#c084fc' }} />
                                {t('Rewards')}
                            </Button>
                        </Box>
                    </Paper>

                    {upcoming && (
                        <Paper className="customer-panel" elevation={0} sx={{ p: 2.5 }}>
                            <Box sx={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', mb: 1.5 }}>
                                <Typography variant="h6" sx={{ fontWeight: 800, color: 'text.primary' }}>
                                    🎬 {t('Upcoming Show')}
                                </Typography>
                                <Button size="small" onClick={() => onNavigate('tickets')} sx={{ color: '#f5b942', fontWeight: 700 }}>
                                    {t('View Seats')}
                                </Button>
                            </Box>
                            <Box sx={{ p: 2, borderRadius: 2.5, bgcolor: 'rgba(255, 255, 255, 0.04)', border: '1px solid rgba(255, 255, 255, 0.08)' }}>
                                <Typography variant="subtitle1" sx={{ fontWeight: 800, color: '#f5b942' }}>
                                    {upcoming.show.movie.title}
                                </Typography>
                                <Typography variant="body2" sx={{ color: '#cbd5e1', mt: 0.5 }}>
                                    🏛️ {upcoming.show.auditorium.theater.name} — {upcoming.show.auditorium.name}
                                </Typography>
                                <Typography variant="caption" sx={{ color: '#94a3b8', display: 'block', mt: 0.5 }}>
                                    📅 {formatShowDate(upcoming.show.show_date)} at {formatShowTime(upcoming.show.show_date, upcoming.show.start_time)}
                                </Typography>
                            </Box>
                        </Paper>
                    )}
                </Box>
            </Box>
        </Stack>
    );
}

function SummaryCard({ label, value, icon }: { label: string; value: ReactNode; icon: ReactNode }) {
    return (
        <Card className="customer-summary-card">
            <CardContent>
                <Box className="customer-summary-icon">{icon}</Box>
                <Typography color="text.secondary">{label}</Typography>
                <Typography component="p" className="customer-summary-value">{value}</Typography>
            </CardContent>
        </Card>
    );
}

function BookingsSection({
    bookings,
    refresh,
    onError,
}: {
    bookings: CustomerBooking[];
    refresh: () => Promise<void>;
    onError: (message: string) => void;
}) {
    const { t } = useLanguage();
    const [cancelBooking, setCancelBooking] = useState<CustomerBooking | null>(null);
    const [workingId, setWorkingId] = useState<number | null>(null);

    async function handlePay(booking: CustomerBooking) {
        setWorkingId(booking.booking_id);
        onError('');
        try {
            await payCustomerBookingWithWallet(booking.booking_id, `wallet-payment-${booking.booking_id}`);
            await refresh();
        } catch (requestError) {
            onError(getApiErrorMessage(requestError));
        } finally {
            setWorkingId(null);
        }
    }

    async function handleCancel() {
        if (!cancelBooking) {
            return;
        }
        setWorkingId(cancelBooking.booking_id);
        onError('');
        try {
            await cancelCustomerBooking(cancelBooking.booking_id, 'Cancelled from customer dashboard.');
            setCancelBooking(null);
            await refresh();
        } catch (requestError) {
            onError(getApiErrorMessage(requestError));
        } finally {
            setWorkingId(null);
        }
    }

    return (
        <>
            <SectionHeading title="Every booking, all in one place" />
            {bookings.length ? (
                <Stack spacing={2}>
                    {bookings.map((booking) => (
                        <BookingSummary
                            key={booking.booking_id}
                            booking={booking}
                            actions={(
                                <Stack direction="row" spacing={1} className="customer-booking-actions">
                                    {booking.status === 'pending' && (
                                        <Button size="small" onClick={() => void handlePay(booking)} disabled={workingId !== null}>
                                            {t('Pay with wallet')}
                                        </Button>
                                    )}
                                    {(booking.status === 'pending' || booking.status === 'confirmed') && (
                                        <Button size="small" color="error" onClick={() => setCancelBooking(booking)} disabled={workingId !== null}>
                                            {t('Cancel')}
                                        </Button>
                                    )}
                                </Stack>
                            )}
                        />
                    ))}
                </Stack>
            ) : (
                <EmptyState text="You have not made a booking yet." action={<Button component={Link} to="/" variant="contained">{t('Browse Movies')}</Button>} />
            )}
            <Dialog open={Boolean(cancelBooking)} onClose={() => setCancelBooking(null)}>
                <DialogTitle>{t('Cancel this booking?')}</DialogTitle>
                <DialogContent>
                    <Typography color="text.secondary">
                        {t('The cinema cancellation policy applies. Any eligible refund will be added to your wallet.')}
                    </Typography>
                </DialogContent>
                <DialogActions>
                    <Button onClick={() => setCancelBooking(null)}>{t('Keep booking')}</Button>
                    <Button color="error" onClick={() => void handleCancel()} disabled={workingId !== null}>
                        {t(workingId !== null ? 'Cancelling…' : 'Confirm cancellation')}
                    </Button>
                </DialogActions>
            </Dialog>
        </>
    );
}

function BookingSummary({ booking, actions }: { booking: CustomerBooking; actions?: ReactNode }) {
    const { t } = useLanguage();
    const seats = booking.items
        .map((item) => item.show_seat?.seat)
        .filter((seat): seat is NonNullable<typeof seat> => Boolean(seat))
        .map((seat) => `${seat.row_label}${seat.seat_number}`)
        .join(', ');

    return (
        <Card className="customer-list-card">
            <CardContent className="customer-booking-content">
                <Box>
                    <Typography className="customer-card-eyebrow">{booking.booking_reference}</Typography>
                    <Typography component="h3" className="customer-card-title">{booking.show.movie.title}</Typography>
                    <Typography color="text.secondary">
                        {booking.show.auditorium.theater.name} · {booking.show.auditorium.theater.city}
                        {' · '}
                        {formatShowDate(booking.show.show_date)} at {formatShowTime(booking.show.show_date, booking.show.start_time)}
                    </Typography>
                    <Typography color="text.secondary">
                        {booking.items.length} {t(booking.items.length === 1 ? 'ticket' : 'tickets')}
                        {seats ? ` · ${t('Seats')} ${seats}` : ''}
                    </Typography>
                    {booking.expires_at && booking.status === 'pending' && (
                        <Typography className="customer-expiry">Payment due before {formatDateTime(booking.expires_at)}</Typography>
                    )}
                </Box>
                <Box className="customer-booking-side">
                    <Chip size="small" label={booking.status} className={`customer-status customer-status-${booking.status}`} />
                    <Typography className="customer-booking-total">
                        {formatMoney(booking.total_amount, booking.currency)}
                    </Typography>
                    {actions}
                </Box>
            </CardContent>
        </Card>
    );
}

function TicketsSection({ tickets }: { tickets: { booking: CustomerBooking; item: CustomerBooking['items'][number]; ticket: CustomerTicket }[] }) {
    return (
        <>
            <SectionHeading title="Your QR tickets" />
            {tickets.length ? (
                <Box className="customer-ticket-grid">
                    {tickets.map(({ booking, item, ticket }) => (
                        <TicketCard key={ticket.ticket_id} booking={booking} item={item} ticket={ticket} />
                    ))}
                </Box>
            ) : (
                <EmptyState text="Confirmed tickets and their QR codes will appear here." />
            )}
        </>
    );
}

function TicketCard({
    booking,
    item,
    ticket,
}: {
    booking: CustomerBooking;
    item: CustomerBooking['items'][number];
    ticket: CustomerTicket;
}) {
    const { t } = useLanguage();
    const [showQr, setShowQr] = useState(false);
    const [qrUrl, setQrUrl] = useState('');
    const [error, setError] = useState('');

    useEffect(() => {
        if (!showQr || qrUrl) {
            return;
        }

        let objectUrl = '';
        let active = true;
        getTicketQr(ticket.ticket_id)
            .then((blob) => {
                objectUrl = URL.createObjectURL(blob);
                if (active) {
                    setQrUrl(objectUrl);
                }
            })
            .catch((requestError: unknown) => setError(getApiErrorMessage(requestError)));

        return () => {
            active = false;
            if (objectUrl) {
                URL.revokeObjectURL(objectUrl);
            }
        };
    }, [showQr, ticket.ticket_id]);

    return (
        <Card className="customer-ticket-card">
            <CardContent>
                <Chip size="small" label={t(ticket.checked_in ? 'Checked in' : ticket.status)} />
                <Typography component="h3" className="customer-card-title">{booking.show.movie.title}</Typography>
                <Typography color="text.secondary">
                    {formatShowDate(booking.show.show_date)} · {formatShowTime(booking.show.show_date, booking.show.start_time)}
                </Typography>
                <Typography className="customer-ticket-code">{ticket.ticket_code}</Typography>
                <Typography color="text.secondary">
                    {t('Seat')} {item.show_seat?.seat ? `${item.show_seat.seat.row_label}${item.show_seat.seat.seat_number}` : t('Assigned')}
                </Typography>
                {ticket.checked_in_at && (
                    <Typography color="text.secondary">{t('Checked in at')} {formatDateTime(ticket.checked_in_at)}</Typography>
                )}
                {error && <Alert severity="error">{error}</Alert>}
                {showQr && qrUrl && (
                    <Box className="customer-qr-wrap">
                        <img src={qrUrl} alt={`QR ticket ${ticket.ticket_code}`} />
                    </Box>
                )}
                {!ticket.checked_in && ticket.status === 'valid' && (
                    <Button onClick={() => setShowQr((visible) => !visible)}>
                        {t(showQr ? 'Hide QR code' : 'Show QR code')}
                    </Button>
                )}
            </CardContent>
        </Card>
    );
}

function PaymentsSection({ bookings }: { bookings: CustomerBooking[] }) {
    const payments = bookings.flatMap((booking) => booking.payments.map((payment) => ({ booking, payment })));

    return (
        <>
            <SectionHeading title="Payments made for your bookings" />
            {payments.length ? (
                <Stack spacing={1.5}>
                    {payments.map(({ booking, payment }) => <PaymentCard key={payment.payment_id} booking={booking} payment={payment} />)}
                </Stack>
            ) : (
                <EmptyState text="Payment records will appear here when you pay for a booking." />
            )}
        </>
    );
}

function PaymentCard({ booking, payment }: { booking: CustomerBooking; payment: CustomerPayment }) {
    return (
        <Card className="customer-list-card">
            <CardContent className="customer-row-content">
                <Box>
                    <Typography className="customer-card-eyebrow">{booking.booking_reference}</Typography>
                    <Typography component="h3" className="customer-card-title">{booking.show.movie.title}</Typography>
                    <Typography color="text.secondary">
                        {payment.method.replaceAll('_', ' ')}
                        {payment.paid_at ? ` · ${formatDateTime(payment.paid_at)}` : ''}
                    </Typography>
                </Box>
                <Box className="customer-booking-side">
                    <Chip size="small" label={payment.status} />
                    <Typography className="customer-booking-total">{formatMoney(payment.amount, payment.currency)}</Typography>
                </Box>
            </CardContent>
        </Card>
    );
}

function WalletSection({
    wallet,
    transactions,
    onTopUpComplete,
}: {
    wallet: WalletSummary;
    transactions: WalletTransaction[];
    onTopUpComplete: () => Promise<void>;
}) {
    const { t } = useLanguage();
    const [amount, setAmount] = useState('');
    const [topUpError, setTopUpError] = useState('');
    const [topUpLoading, setTopUpLoading] = useState(false);

    async function handleTopUp(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setTopUpError('');
        setTopUpLoading(true);

        try {
            await topUpCustomerWallet(Number(amount), crypto.randomUUID());
            setAmount('');
            await onTopUpComplete();
        } catch (requestError) {
            setTopUpError(getApiErrorMessage(requestError));
        } finally {
            setTopUpLoading(false);
        }
    }

    return (
        <>
            <Card className="customer-wallet-card">
                <CardContent>
                    <Typography className="eyebrow">{t('AVAILABLE BALANCE')}</Typography>
                    <Typography component="h2" className="customer-wallet-balance">
                        {formatMoney(wallet.balance, wallet.currency)}
                    </Typography>
                    <Typography color="text.secondary">
                        {t('This balance can be used to pay for bookings and receive eligible refunds.')}
                    </Typography>
                    <Box component="form" onSubmit={(event) => void handleTopUp(event)} sx={{ display: 'flex', gap: 1.5, flexWrap: 'wrap', mt: 2 }}>
                        <TextField
                            label={t('Top-up amount')}
                            type="number"
                            value={amount}
                            onChange={(event) => setAmount(event.target.value)}
                            inputProps={{ min: 1, max: 1000000, step: '0.01' }}
                            required
                            disabled={topUpLoading}
                            size="small"
                        />
                        <Button type="submit" variant="contained" disabled={topUpLoading || !amount}>
                            {t(topUpLoading ? 'Processing…' : 'Simulate top-up')}
                        </Button>
                    </Box>
                    {topUpError && <Alert severity="error" sx={{ mt: 2 }}>{topUpError}</Alert>}
                    <Alert severity="info" sx={{ mt: 2 }}>
                        {t('Top-ups are simulated for local/testing only; no real payment is processed.')}
                    </Alert>
                </CardContent>
            </Card>
            <Box className="customer-section-spacer">
                <SectionHeading title="Wallet activity" />
                {transactions.length ? (
                    <Stack spacing={1.5}>
                        {transactions.map((transaction) => (
                            <Card className="customer-list-card" key={transaction.transaction_id}>
                                <CardContent className="customer-row-content">
                                    <Box>
                                        <Typography component="h3" className="customer-card-title">
                                            {transaction.transaction_type.replaceAll('_', ' ')}
                                        </Typography>
                                        <Typography color="text.secondary">
                                            {transaction.created_at ? formatDateTime(transaction.created_at) : t('Date unavailable')}
                                            {transaction.booking ? ` · ${transaction.booking.booking_reference}` : ''}
                                        </Typography>
                                    </Box>
                                    <Box className="customer-booking-side">
                                        <Chip size="small" label={transaction.status} />
                                        <Typography className="customer-booking-total">{formatMoney(transaction.amount, wallet.currency)}</Typography>
                                    </Box>
                                </CardContent>
                            </Card>
                        ))}
                    </Stack>
                ) : (
                    <EmptyState text="Wallet credits and payments will appear here." />
                )}
            </Box>
        </>
    );
}

function RefundsSection({ bookings }: { bookings: CustomerBooking[] }) {
    const { t } = useLanguage();
    const rows = bookings.flatMap((booking) => [
        ...booking.cancellations.map((cancellation) => ({ booking, cancellation })),
    ]);
    const refunds = bookings.flatMap((booking) => booking.refunds.map((refund) => ({ booking, refund })));

    return (
        <>
            <SectionHeading title="Cancellations" />
            {rows.length ? (
                <Stack spacing={1.5}>
                    {rows.map(({ booking, cancellation }) => (
                        <Card className="customer-list-card" key={cancellation.cancellation_id}>
                            <CardContent className="customer-row-content">
                                <Box>
                                    <Typography component="h3" className="customer-card-title">{booking.show.movie.title}</Typography>
                                    <Typography color="text.secondary">{booking.booking_reference} · {t(cancellation.reason || 'No reason provided')}</Typography>
                                </Box>
                                <Box className="customer-booking-side">
                                    <Chip size="small" label={cancellation.status} />
                                    <Typography className="customer-booking-total">
                                        {t('Refund')} {formatMoney(cancellation.refund_amount, booking.currency)}
                                    </Typography>
                                </Box>
                            </CardContent>
                        </Card>
                    ))}
                </Stack>
            ) : (
                <EmptyState text="You have not cancelled any bookings." />
            )}
            <Box className="customer-section-spacer">
                <SectionHeading title="Refund history" />
                {refunds.length ? (
                    <Stack spacing={1.5}>
                        {refunds.map(({ booking, refund }) => <RefundCard key={refund.refund_id} booking={booking} refund={refund} />)}
                    </Stack>
                ) : (
                    <EmptyState text="Processed refunds will appear here." />
                )}
            </Box>
        </>
    );
}

function RefundCard({ booking, refund }: { booking: CustomerBooking; refund: CustomerRefund }) {
    const { t } = useLanguage();
    return (
        <Card className="customer-list-card">
            <CardContent className="customer-row-content">
                <Box>
                    <Typography component="h3" className="customer-card-title">{booking.booking_reference}</Typography>
                    <Typography color="text.secondary">{t(refund.reason || 'Booking refund')}</Typography>
                </Box>
                <Box className="customer-booking-side">
                    <Chip size="small" label={refund.status} />
                    <Typography className="customer-booking-total">{formatMoney(refund.amount, booking.currency)}</Typography>
                </Box>
            </CardContent>
        </Card>
    );
}

function LoyaltySection({ summary, transactions }: { summary: LoyaltySummary; transactions: LoyaltyTransaction[] }) {
    const { t } = useLanguage();
    return (
        <>
            <Card className="customer-loyalty-card">
                <CardContent>
                    <Typography className="eyebrow">{t('YOUR POINTS BALANCE')}</Typography>
                    <Typography component="h2" className="customer-wallet-balance">{summary.points_balance}</Typography>
                    <Typography color="text.secondary">{t('Points used at checkout are shown as redemptions in your activity.')}</Typography>
                </CardContent>
            </Card>
            <Box className="customer-section-spacer">
                <SectionHeading title="Points activity" />
                {transactions.length ? (
                    <Stack spacing={1.5}>
                        {transactions.map((transaction) => (
                            <Card className="customer-list-card" key={transaction.loyalty_transaction_id}>
                                <CardContent className="customer-row-content">
                                    <Box>
                                        <Typography component="h3" className="customer-card-title">
                                            {transaction.transaction_type.replaceAll('_', ' ')}
                                        </Typography>
                                        <Typography color="text.secondary">
                                            {formatDateTime(transaction.created_at)}
                                            {transaction.booking ? ` · ${transaction.booking.booking_reference}` : ''}
                                        </Typography>
                                    </Box>
                                    <Typography className="customer-booking-total">
                                        {transaction.points > 0 ? '+' : ''}{transaction.points} pts
                                    </Typography>
                                </CardContent>
                            </Card>
                        ))}
                    </Stack>
                ) : (
                    <EmptyState text="Points earned or used through bookings will appear here." />
                )}
            </Box>
        </>
    );
}

function NotificationsSection({
    notifications,
    onMarkRead,
    onMarkAllRead,
}: {
    notifications: CustomerNotification[];
    onMarkRead: (notificationId: number) => void;
    onMarkAllRead: () => void;
}) {
    const { t } = useLanguage();
    const unreadCount = notifications.filter((notification) => !notification.is_read).length;

    return (
        <>
            <Box className="customer-section-heading">
                <SectionHeading title="Booking and account updates" />
                {unreadCount > 0 && <Button onClick={onMarkAllRead}>{t('Mark all as read')}</Button>}
            </Box>
            {notifications.length ? (
                <Stack spacing={1.5}>
                    {notifications.map((notification) => (
                        <Card className={`customer-list-card ${notification.is_read ? '' : 'is-unread'}`} key={notification.notification_id}>
                            <CardContent className="customer-row-content">
                                <Box>
                                    <Typography component="h3" className="customer-card-title">
                                        {notification.type.replaceAll('_', ' ')}
                                    </Typography>
                                    <Typography>{notification.message}</Typography>
                                    {notification.sent_at && <Typography color="text.secondary">{formatDateTime(notification.sent_at)}</Typography>}
                                </Box>
                                {!notification.is_read && (
                                    <Button size="small" onClick={() => onMarkRead(notification.notification_id)}>
                                        {t('Mark read')}
                                    </Button>
                                )}
                            </CardContent>
                        </Card>
                    ))}
                </Stack>
            ) : (
                <EmptyState text="New booking and account updates will appear here." />
            )}
        </>
    );
}

function FavoritesSection({
    favorites,
    onRemove,
}: {
    favorites: CustomerFavorite[];
    onRemove: (movieId: number) => void;
}) {
    const { t } = useLanguage();
    return (
        <>
            <SectionHeading title="Movies you saved" />
            {favorites.length ? (
                <Box className="customer-favorite-grid">
                    {favorites.map((favorite) => (
                        <Card className="customer-favorite-card" key={favorite.favorite_id}>
                            <CardContent>
                                <Typography className="customer-card-eyebrow">{t(favorite.movie.genre || 'Movie')}</Typography>
                                <Typography component="h3" className="customer-card-title">{favorite.movie.title}</Typography>
                                <Typography color="text.secondary">{favorite.movie.language} · {favorite.movie.duration} min</Typography>
                                <Button component={Link} to="/" size="small">{t('Browse showtimes')}</Button>
                                <Button size="small" color="error" onClick={() => onRemove(favorite.movie_id)}>{t('Remove')}</Button>
                            </CardContent>
                        </Card>
                    ))}
                </Box>
            ) : (
                <EmptyState text="Save movies you like from Browse Movies and they will show up here." action={<Button component={Link} to="/" variant="contained">{t('Browse Movies')}</Button>} />
            )}
        </>
    );
}

function ReviewsSection({
    bookings,
    feedback,
    onSubmitted,
    onError,
}: {
    bookings: CustomerBooking[];
    feedback: CustomerFeedback[];
    onSubmitted: () => Promise<void>;
    onError: (message: string) => void;
}) {
    const { t } = useLanguage();
    const completedShows = bookings.filter((booking) =>
        booking.status === 'confirmed'
        && new Date(`${booking.show.show_date.slice(0, 10)}T${booking.show.end_time}`).getTime() < Date.now(),
    );
    const [showId, setShowId] = useState('');
    const [rating, setRating] = useState<number | null>(5);
    const [comment, setComment] = useState('');
    const [submitting, setSubmitting] = useState(false);

    async function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!showId || !rating) {
            onError(t('Choose a completed show and rating before submitting.'));
            return;
        }

        setSubmitting(true);
        onError('');
        try {
            await submitCustomerFeedback({ show_id: Number(showId), rating, comment });
            setComment('');
            await onSubmitted();
        } catch (requestError) {
            onError(getApiErrorMessage(requestError));
        } finally {
            setSubmitting(false);
        }
    }

    return (
        <>
            <SectionHeading title="Rate a movie you have watched" />
            {completedShows.length > 0 && (
                <Box component="form" className="customer-review-form" onSubmit={(event) => void handleSubmit(event)}>
                    <TextField
                        select
                        fullWidth
                        label={t('Completed show')}
                        value={showId}
                        InputLabelProps={{ shrink: true }}
                        onChange={(event) => setShowId(event.target.value)}
                    >
                        {completedShows.map((booking) => (
                            <MenuItem key={booking.show_id} value={booking.show_id}>
                                {booking.show.movie.title} · {formatShowDate(booking.show.show_date)}
                            </MenuItem>
                        ))}
                    </TextField>
                    <Rating value={rating} onChange={(_, value) => setRating(value)} aria-label={t('Rating')} />
                    <TextField
                        multiline
                        minRows={3}
                        label={t('Your comments')}
                        value={comment}
                        onChange={(event) => setComment(event.target.value)}
                        inputProps={{ maxLength: 2000 }}
                    />
                    <Button type="submit" variant="contained" disabled={submitting}>
                        {t(submitting ? 'Submitting…' : 'Submit review')}
                    </Button>
                    <Typography color="text.secondary" variant="body2">
                        {t('Reviews are checked by the cinema team before they are published.')}
                    </Typography>
                </Box>
            )}
            {feedback.length ? (
                <Stack spacing={1.5} className="customer-section-spacer">
                    {feedback.map((review) => (
                        <Card className="customer-list-card" key={review.feedback_id}>
                            <CardContent>
                                <Typography component="h3" className="customer-card-title">{review.show.movie.title}</Typography>
                                <Rating value={review.rating} readOnly size="small" />
                                <Typography>{t(review.comment || 'No written comment.')}</Typography>
                                <Chip size="small" label={review.status} />
                            </CardContent>
                        </Card>
                    ))}
                </Stack>
            ) : completedShows.length === 0 ? (
                <EmptyState text="After you attend a show, you can leave a rating and review here." />
            ) : null}
        </>
    );
}

function ProfileSection({
    name,
    email,
    phone,
    onUpdated,
    onError,
}: {
    name: string;
    email: string;
    phone: string;
    onUpdated: (user: Awaited<ReturnType<typeof updateCustomerProfile>>) => void;
    onError: (message: string) => void;
}) {
    const { t } = useLanguage();
    const [profile, setProfile] = useState({ name, email, phone });
    const [password, setPassword] = useState({ current_password: '', password: '', password_confirmation: '' });
    const [working, setWorking] = useState(false);
    const [message, setMessage] = useState('');
    const [showCurrentPassword, setShowCurrentPassword] = useState(false);
    const [showNewPassword, setShowNewPassword] = useState(false);
    const [showConfirmPassword, setShowConfirmPassword] = useState(false);

    useEffect(() => {
        setProfile({ name, email, phone });
    }, [name, email, phone]);

    async function saveProfile(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        onError('');
        setMessage('');
        setWorking(true);
        try {
            const updatedUser = await updateCustomerProfile(profile);
            onUpdated(updatedUser);
            setMessage('Profile details saved.');
        } catch (requestError) {
            onError(getApiErrorMessage(requestError));
        } finally {
            setWorking(false);
        }
    }

    async function savePassword(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        onError('');
        setMessage('');
        setWorking(true);
        try {
            await updateCustomerPassword(password);
            setPassword({ current_password: '', password: '', password_confirmation: '' });
            setMessage('Password updated. Your other sessions have been signed out.');
        } catch (requestError) {
            onError(getApiErrorMessage(requestError));
        } finally {
            setWorking(false);
        }
    }

    return (
        <Stack spacing={3}>
            <Box component="form" className="customer-form-card" onSubmit={(event) => void saveProfile(event)}>
                <SectionHeading title="Personal information" />
                <TextField label={t('Full name')} value={profile.name} onChange={(event) => setProfile({ ...profile, name: event.target.value })} required />
                <TextField label={t('Email address')} type="email" value={profile.email} onChange={(event) => setProfile({ ...profile, email: event.target.value })} required />
                <TextField label={t('Phone number')} value={profile.phone} onChange={(event) => setProfile({ ...profile, phone: event.target.value })} />
                <Button type="submit" variant="contained" disabled={working}>{t('Save profile')}</Button>
            </Box>
            <Box component="form" className="customer-form-card" onSubmit={(event) => void savePassword(event)}>
                <SectionHeading title="Change password" />
                <TextField
                    label={t('Current password')}
                    type={showCurrentPassword ? 'text' : 'password'}
                    autoComplete="current-password"
                    value={password.current_password}
                    onChange={(event) => setPassword({ ...password, current_password: event.target.value })}
                    required
                    InputProps={{
                        endAdornment: (
                            <InputAdornment position="end">
                                <IconButton
                                    aria-label={t(showCurrentPassword ? 'Hide password' : 'Show password')}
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
                    label={t('New password')}
                    type={showNewPassword ? 'text' : 'password'}
                    autoComplete="new-password"
                    value={password.password}
                    onChange={(event) => setPassword({ ...password, password: event.target.value })}
                    required
                    InputProps={{
                        endAdornment: (
                            <InputAdornment position="end">
                                <IconButton
                                    aria-label={t(showNewPassword ? 'Hide password' : 'Show password')}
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
                    label={t('Confirm new password')}
                    type={showConfirmPassword ? 'text' : 'password'}
                    autoComplete="new-password"
                    value={password.password_confirmation}
                    onChange={(event) => setPassword({ ...password, password_confirmation: event.target.value })}
                    required
                    InputProps={{
                        endAdornment: (
                            <InputAdornment position="end">
                                <IconButton
                                    aria-label={t(showConfirmPassword ? 'Hide password' : 'Show password')}
                                    onClick={() => setShowConfirmPassword((prev) => !prev)}
                                    edge="end"
                                >
                                    {showConfirmPassword ? <VisibilityOffRoundedIcon /> : <VisibilityRoundedIcon />}
                                </IconButton>
                            </InputAdornment>
                        ),
                    }}
                />
                <Button type="submit" variant="outlined" disabled={working}>{t('Update password')}</Button>
            </Box>
            {message && <Alert severity="success">{message}</Alert>}
        </Stack>
    );
}

function SectionHeading({ title }: { title: string }) {
    const { t } = useLanguage();
    return <Typography component="h2" className="customer-panel-title">{t(title)}</Typography>;
}

function EmptyState({ text, action }: { text: string; action?: ReactNode }) {
    const { t } = useLanguage();
    return (
        <Box className="customer-empty">
            <Typography color="text.secondary">{t(text)}</Typography>
            {action}
        </Box>
    );
}

function isUpcoming(booking: CustomerBooking): boolean {
    return new Date(`${booking.show.show_date.slice(0, 10)}T${booking.show.start_time}`).getTime() > Date.now();
}

function formatMoney(value: string | number, currency: string): string {
    return new Intl.NumberFormat('en-RW', {
        style: 'currency',
        currency: currency || 'RWF',
        maximumFractionDigits: 0,
    }).format(Number(value));
}

function formatDateTime(value: string): string {
    return new Date(value).toLocaleString(undefined, {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    });
}
