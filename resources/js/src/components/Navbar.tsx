import React, { useState, useEffect, useMemo, FormEvent } from 'react';
import { Link, useLocation, useNavigate, useSearchParams } from 'react-router-dom';
import {
    AppBar,
    Toolbar,
    Box,
    Container,
    Typography,
    Button,
    IconButton,
    OutlinedInput,
    InputAdornment,
    Select,
    MenuItem,
    FormControl,
    Menu,
    Drawer,
    List,
    ListItemButton,
    ListItemIcon,
    ListItemText,
    Divider,
    Badge,
    Chip,
    Avatar,
    Tooltip,
    Popover,
    Stack,
    Dialog,
    DialogTitle,
    DialogContent,
    DialogActions,
    useTheme,
    useMediaQuery,
    Paper,
    Snackbar,
    Alert,
} from '@mui/material';

// Icons
import SearchRoundedIcon from '@mui/icons-material/SearchRounded';
import PlaceRoundedIcon from '@mui/icons-material/PlaceRounded';
import DarkModeRoundedIcon from '@mui/icons-material/DarkModeRounded';
import LightModeRoundedIcon from '@mui/icons-material/LightModeRounded';
import TranslateRoundedIcon from '@mui/icons-material/TranslateRounded';
import NotificationsRoundedIcon from '@mui/icons-material/NotificationsRounded';
import AccountBalanceWalletRoundedIcon from '@mui/icons-material/AccountBalanceWalletRounded';
import StarsRoundedIcon from '@mui/icons-material/StarsRounded';
import PersonRoundedIcon from '@mui/icons-material/PersonRounded';
import MenuRoundedIcon from '@mui/icons-material/MenuRounded';
import CloseRoundedIcon from '@mui/icons-material/CloseRounded';
import LogoutRoundedIcon from '@mui/icons-material/LogoutRounded';
import LockResetRoundedIcon from '@mui/icons-material/LockResetRounded';
import ConfirmationNumberRoundedIcon from '@mui/icons-material/ConfirmationNumberRounded';
import QrCodeScannerRoundedIcon from '@mui/icons-material/QrCodeScannerRounded';
import GroupsRoundedIcon from '@mui/icons-material/GroupsRounded';
import AssessmentRoundedIcon from '@mui/icons-material/AssessmentRounded';
import DashboardRoundedIcon from '@mui/icons-material/DashboardRounded';
import TheatersRoundedIcon from '@mui/icons-material/TheatersRounded';
import PeopleAltRoundedIcon from '@mui/icons-material/PeopleAltRounded';
import PolicyRoundedIcon from '@mui/icons-material/PolicyRounded';
import MovieRoundedIcon from '@mui/icons-material/MovieRounded';
import LocalOfferRoundedIcon from '@mui/icons-material/LocalOfferRounded';
import HomeRoundedIcon from '@mui/icons-material/HomeRounded';
import ExpandMoreRoundedIcon from '@mui/icons-material/ExpandMoreRounded';
import CheckCircleRoundedIcon from '@mui/icons-material/CheckCircleRounded';
import ClearRoundedIcon from '@mui/icons-material/ClearRounded';
import ContentCopyRoundedIcon from '@mui/icons-material/ContentCopyRounded';
import CelebrationRoundedIcon from '@mui/icons-material/CelebrationRounded';
import CheckRoundedIcon from '@mui/icons-material/CheckRounded';

// Hooks & Services
import { useAuth } from '../hooks/useAuth';
import { useColorMode } from '../hooks/useColorMode';
import projectLogo from '../assets/logo.png';
import {
    getCustomerNotifications,
    getWalletSummary,
    getLoyaltySummary,
    markAllNotificationsRead,
    CustomerNotification,
    WalletSummary,
    LoyaltySummary,
} from '../services/customer';

// Supported cities
export const CITIES = [
    { value: 'all', label: 'All Cities' },
    { value: 'Kigali', label: 'Kigali' },
    { value: 'Karongi', label: 'Karongi' },
    { value: 'Rubavu', label: 'Rubavu' },
    { value: 'Musanze', label: 'Musanze' },
] as const;

// Supported languages
export const LANGUAGES = [
    { code: 'EN', label: 'English', flag: '🇬🇧' },
    { code: 'RW', label: 'Kinyarwanda', flag: '🇷🇼' },
    { code: 'FR', label: 'Français', flag: '🇫🇷' },
] as const;

// Active Promotions Data
export const CINEMA_PROMOTIONS = [
    {
        code: 'WELCOME20',
        title: 'New Member Welcome Offer',
        discount: '20% OFF',
        description: 'Get 20% discount on your first online cinema ticket booking across all theaters.',
        badge: 'Most Popular',
        validUntil: 'Valid on any regular or 3D screening',
        color: '#f5b942',
    },
    {
        code: 'WEEKENDVIP',
        title: 'Weekend Blockbuster Deal',
        discount: '15% OFF',
        description: 'Enjoy 15% discount on all VIP & Standard Friday, Saturday & Sunday showtimes.',
        badge: 'Weekend Special',
        validUntil: 'Fridays to Sundays',
        color: '#f56767',
    },
    {
        code: 'STUDENTDEAL',
        title: 'Student Discount Voucher',
        discount: '30% OFF',
        description: 'Special ticket price for students. Present student ID at cinema QR check-in.',
        badge: 'Student Special',
        validUntil: 'Available Monday to Thursday',
        color: '#4fc3f7',
    },
    {
        code: 'GROUPSAVE',
        title: 'Family & Group Booking',
        discount: '25% OFF',
        description: 'Save 25% instantly when reserving 4 or more seats together in a single order.',
        badge: 'Group Deal',
        validUntil: 'Requires 4+ tickets in cart',
        color: '#81c784',
    },
];

// Active Theaters Data
export const CINEMA_THEATERS = [
    {
        name: 'Kigali Cinema Demo',
        city: 'Kigali',
        address: '1 Demo Avenue, City Center, Kigali',
        screens: '3 Auditoriums (Main Hall, Screen 2, VIP Lounge)',
        features: ['Dolby Atmos', '4K Laser Projection', 'Recliner Seats'],
    },
    {
        name: 'Karongi CineStar',
        city: 'Karongi',
        address: 'Lakeside Boulevard, Karongi',
        screens: '2 Auditoriums (Hall A, Hall B)',
        features: ['Lake View Lounge', 'Standard & VIP Seating'],
    },
    {
        name: 'Rubavu Waterfront Cinema',
        city: 'Rubavu',
        address: 'Lake Kivu Promenade, Rubavu',
        screens: '2 Auditoriums (Main Hall, Screening Hall)',
        features: ['Surround Sound', 'Popcorn & Snack Bar'],
    },
    {
        name: 'Musanze Volcano Screens',
        city: 'Musanze',
        address: 'Downtown Musanze Center',
        screens: '2 Auditoriums (Screen 1, 3D Hall)',
        features: ['RealD 3D Screen', 'Comfort Seating'],
    },
];

export type SupportedLanguage = (typeof LANGUAGES)[number]['code'];

export interface NavbarProps {
    className?: string;
}

export function Navbar({ className = '' }: NavbarProps) {
    const { user, signOut } = useAuth();
    const { mode, toggleColorMode } = useColorMode();
    const location = useLocation();
    const navigate = useNavigate();
    const [searchParams, setSearchParams] = useSearchParams();
    const theme = useTheme();
    const isMobile = useMediaQuery(theme.breakpoints.down('lg'));

    // Drawer state
    const [drawerOpen, setDrawerOpen] = useState(false);

    // Interactive Modals for Promotions & Theaters
    const [promotionsOpen, setPromotionsOpen] = useState(false);
    const [theatersOpen, setTheatersOpen] = useState(false);
    const [copiedCode, setCopiedCode] = useState<string | null>(null);
    const [copySnackbar, setCopySnackbar] = useState(false);

    // Search and city state synchronized with query params
    const initialQuery = searchParams.get('q') || '';
    const initialCity = searchParams.get('city') || 'all';
    const [searchQuery, setSearchQuery] = useState(initialQuery);
    const [selectedCity, setSelectedCity] = useState(initialCity);

    // Sync state when query params change externally
    useEffect(() => {
        setSearchQuery(searchParams.get('q') || '');
        setSelectedCity(searchParams.get('city') || 'all');
    }, [searchParams]);

    // Language state
    const [language, setLanguage] = useState<SupportedLanguage>(() => {
        const saved = window.localStorage.getItem('cinema_language') as SupportedLanguage | null;
        return saved && LANGUAGES.some((l) => l.code === saved) ? saved : 'EN';
    });

    const handleLanguageChange = (lang: SupportedLanguage) => {
        setLanguage(lang);
        window.localStorage.setItem('cinema_language', lang);
    };

    // User Profile Menu anchor
    const [profileAnchorEl, setProfileAnchorEl] = useState<null | HTMLElement>(null);
    const isProfileMenuOpen = Boolean(profileAnchorEl);

    // Notifications state
    const [notifAnchorEl, setNotifAnchorEl] = useState<null | HTMLElement>(null);
    const isNotifOpen = Boolean(notifAnchorEl);
    const [notifications, setNotifications] = useState<CustomerNotification[]>([]);
    const [unreadCount, setUnreadCount] = useState(0);

    // Wallet & Loyalty summaries for customer
    const [wallet, setWallet] = useState<WalletSummary | null>(null);
    const [loyalty, setLoyalty] = useState<LoyaltySummary | null>(null);

    // Load customer data if authenticated
    useEffect(() => {
        if (!user) {
            setNotifications([]);
            setUnreadCount(0);
            setWallet(null);
            setLoyalty(null);
            return;
        }

        let isMounted = true;

        if (user.role === 'customer') {
            getCustomerNotifications()
                .then((data) => {
                    if (isMounted) {
                        setNotifications(data);
                        setUnreadCount(data.filter((n) => !n.is_read).length);
                    }
                })
                .catch(() => {});

            getWalletSummary()
                .then((summary) => {
                    if (isMounted) setWallet(summary);
                })
                .catch(() => {});

            getLoyaltySummary()
                .then((summary) => {
                    if (isMounted) setLoyalty(summary);
                })
                .catch(() => {});
        }

        return () => {
            isMounted = false;
        };
    }, [user]);

    // Search and city submission
    const handleSearchSubmit = (e?: FormEvent) => {
        if (e) e.preventDefault();
        const nextParams = new URLSearchParams(searchParams);

        if (searchQuery.trim()) {
            nextParams.set('q', searchQuery.trim());
        } else {
            nextParams.delete('q');
        }

        if (selectedCity && selectedCity !== 'all') {
            nextParams.set('city', selectedCity);
        } else {
            nextParams.delete('city');
        }

        if (location.pathname === '/') {
            setSearchParams(nextParams);
            const moviesElement = document.getElementById('movies');
            if (moviesElement) {
                moviesElement.scrollIntoView({ behavior: 'smooth' });
            }
        } else {
            navigate(`/?${nextParams.toString()}#movies`);
        }

        if (drawerOpen) {
            setDrawerOpen(false);
        }
    };

    const handleCityChange = (newCity: string) => {
        setSelectedCity(newCity);
        const nextParams = new URLSearchParams(searchParams);

        if (newCity && newCity !== 'all') {
            nextParams.set('city', newCity);
        } else {
            nextParams.delete('city');
        }

        if (searchQuery.trim()) {
            nextParams.set('q', searchQuery.trim());
        }

        if (location.pathname === '/') {
            setSearchParams(nextParams);
            const moviesElement = document.getElementById('movies');
            if (moviesElement) {
                moviesElement.scrollIntoView({ behavior: 'smooth' });
            }
        } else {
            navigate(`/?${nextParams.toString()}#movies`);
        }
    };

    const handleMarkAllRead = async () => {
        try {
            await markAllNotificationsRead();
            setNotifications((prev) => prev.map((n) => ({ ...n, is_read: true })));
            setUnreadCount(0);
        } catch {
            setNotifications((prev) => prev.map((n) => ({ ...n, is_read: true })));
            setUnreadCount(0);
        }
    };

    const handleLogout = async () => {
        setProfileAnchorEl(null);
        setDrawerOpen(false);
        try {
            await signOut();
            navigate('/login');
        } catch {
            navigate('/login');
        }
    };

    // Copy promo code to clipboard
    const handleCopyPromoCode = (code: string) => {
        if (navigator.clipboard) {
            navigator.clipboard.writeText(code).catch(() => {});
        }
        setCopiedCode(code);
        setCopySnackbar(true);
    };

    // Handle navigation links click
    const handleNavLinkClick = (
        link: { label: string; to: string },
        e?: React.MouseEvent
    ) => {
        if (link.label === 'Promotions') {
            if (e) e.preventDefault();
            setPromotionsOpen(true);
            if (drawerOpen) setDrawerOpen(false);
            return;
        }

        if (link.label === 'Theaters') {
            if (e) e.preventDefault();
            setTheatersOpen(true);
            if (drawerOpen) setDrawerOpen(false);
            return;
        }

        if (link.to.startsWith('/#')) {
            const id = link.to.substring(2);
            const el = document.getElementById(id);
            if (el) {
                if (e) e.preventDefault();
                el.scrollIntoView({ behavior: 'smooth' });
            }
        }

        if (drawerOpen) {
            setDrawerOpen(false);
        }
    };

    // Determine navigation links based on user role
    const navLinks = useMemo(() => {
        const publicLinks: { label: string; to: string; icon: React.ReactNode }[] = [
            { label: 'Home', to: '/', icon: <HomeRoundedIcon fontSize="small" /> },
            { label: 'Movies & Shows', to: '/#movies', icon: <MovieRoundedIcon fontSize="small" /> },
            { label: 'Theaters', to: '/#theaters', icon: <TheatersRoundedIcon fontSize="small" /> },
            { label: 'Promotions', to: '/#promotions', icon: <LocalOfferRoundedIcon fontSize="small" /> },
        ];

        if (user && user.role === 'customer') {
            publicLinks.push({
                label: 'My Bookings',
                to: '/account?section=bookings',
                icon: <ConfirmationNumberRoundedIcon fontSize="small" />,
            });
        }

        if (user?.role === 'staff') {
            return [
                { label: 'Home', to: '/', icon: <HomeRoundedIcon fontSize="small" /> },
                { label: 'QR Check-In', to: '/staff/scan', icon: <QrCodeScannerRoundedIcon fontSize="small" /> },
                { label: 'Group Bookings', to: '/staff/group-booking', icon: <GroupsRoundedIcon fontSize="small" /> },
                { label: 'Staff Dashboard', to: '/staff', icon: <DashboardRoundedIcon fontSize="small" /> },
            ];
        }

        if (user?.role === 'cinema_manager') {
            return [
                { label: 'Home', to: '/', icon: <HomeRoundedIcon fontSize="small" /> },
                { label: 'Movies & Shows', to: '/#movies', icon: <MovieRoundedIcon fontSize="small" /> },
                { label: 'Reports & Analytics', to: '/manager/reports', icon: <AssessmentRoundedIcon fontSize="small" /> },
                { label: 'Manager Workspace', to: '/manager', icon: <DashboardRoundedIcon fontSize="small" /> },
            ];
        }

        if (user?.role === 'admin') {
            return [
                { label: 'Home', to: '/', icon: <HomeRoundedIcon fontSize="small" /> },
                { label: 'Dashboard', to: '/admin', icon: <DashboardRoundedIcon fontSize="small" /> },
                { label: 'Theaters & Shows', to: '/admin/theaters', icon: <TheatersRoundedIcon fontSize="small" /> },
                { label: 'Users', to: '/admin/users', icon: <PeopleAltRoundedIcon fontSize="small" /> },
                { label: 'Audit Logs', to: '/admin/fraud', icon: <PolicyRoundedIcon fontSize="small" /> },
            ];
        }

        return publicLinks;
    }, [user]);

    // Target route for user profile
    const profileRoute = useMemo(() => {
        if (!user) return '/login';
        if (user.role === 'admin') return '/admin';
        if (user.role === 'cinema_manager') return '/manager/profile';
        if (user.role === 'staff') return '/staff/profile';
        return '/account?section=profile';
    }, [user]);

    const walletRoute = user?.role === 'customer' ? '/account?section=wallet' : profileRoute;
    const passwordRoute = user?.role === 'customer' ? '/account?section=profile' : profileRoute;

    const isLinkActive = (to: string) => {
        if (to === '/') {
            return location.pathname === '/' && !location.hash && !location.search.includes('section=');
        }
        if (to.startsWith('/#')) {
            return location.pathname === '/' && location.hash === to.substring(1);
        }
        if (to.includes('?')) {
            const [path, search] = to.split('?');
            return location.pathname === path && location.search.includes(search);
        }
        return location.pathname.startsWith(to);
    };

    return (
        <>
            <AppBar
                position="sticky"
                elevation={0}
                className={`site-header ${className}`}
                sx={{
                    bgcolor: mode === 'dark' ? 'rgba(16, 17, 20, 0.92)' : 'rgba(255, 255, 255, 0.94)',
                    color: 'text.primary',
                    borderBottom: '1px solid',
                    borderColor: mode === 'dark' ? 'rgba(255, 255, 255, 0.08)' : 'rgba(0, 0, 0, 0.08)',
                    backdropFilter: 'blur(20px)',
                    zIndex: (th) => th.zIndex.appBar,
                    transition: 'background-color 0.25s ease, border-color 0.25s ease',
                }}
            >
                <Container maxWidth="xl">
                    <Toolbar
                        disableGutters
                        sx={{
                            minHeight: { xs: 68, md: 74 },
                            display: 'flex',
                            alignItems: 'center',
                            justifyContent: 'space-between',
                            gap: { xs: 1, sm: 2 },
                        }}
                    >
                        {/* ================= LEFT: Brand & Desktop Nav ================= */}
                        <Box sx={{ display: 'flex', alignItems: 'center', gap: { xs: 1.5, lg: 3 }, flexShrink: 0 }}>
                            <Link
                                to="/"
                                className="brand-link"
                                style={{
                                    display: 'inline-flex',
                                    alignItems: 'center',
                                    gap: '10px',
                                    textDecoration: 'none',
                                    color: 'inherit',
                                }}
                            >
                                <Box
                                    component="img"
                                    src={projectLogo}
                                    alt="Cinema Logo"
                                    sx={{
                                        width: { xs: 42, sm: 48 },
                                        height: { xs: 42, sm: 48 },
                                        borderRadius: '10px',
                                        objectFit: 'cover',
                                        border: '1px solid',
                                        borderColor: 'primary.main',
                                        boxShadow: '0 2px 8px rgba(0,0,0,0.15)',
                                    }}
                                />
                                <Box sx={{ display: 'flex', flexDirection: 'column' }}>
                                    <Typography
                                        variant="subtitle1"
                                        sx={{
                                            fontWeight: 800,
                                            fontSize: { xs: '14px', sm: '15px' },
                                            lineHeight: 1.1,
                                            letterSpacing: '-0.3px',
                                            color: 'text.primary',
                                        }}
                                    >
                                        CinemaBookingSystem
                                    </Typography>
                                    <Typography
                                        variant="caption"
                                        sx={{
                                            fontSize: '9.5px',
                                            fontWeight: 700,
                                            textTransform: 'uppercase',
                                            letterSpacing: '0.4px',
                                            color: 'primary.main',
                                        }}
                                    >
                                        Online Ticket Booking &amp; Management
                                    </Typography>
                                </Box>
                            </Link>

                            {/* Desktop Navigation Links */}
                            {!isMobile && (
                                <Box
                                    component="nav"
                                    aria-label="Main Navigation"
                                    sx={{
                                        display: 'flex',
                                        alignItems: 'center',
                                        gap: 0.5,
                                        ml: { lg: 1.5 },
                                    }}
                                >
                                    {navLinks.map((link) => {
                                        const active = isLinkActive(link.to);
                                        const isActionLink = link.label === 'Promotions' || link.label === 'Theaters';
                                        return (
                                            <Button
                                                key={link.to}
                                                component={isActionLink ? 'button' : (link.to.startsWith('/#') ? 'a' : Link)}
                                                to={isActionLink || link.to.startsWith('/#') ? undefined : link.to}
                                                href={!isActionLink && link.to.startsWith('/#') ? link.to : undefined}
                                                onClick={(e: React.MouseEvent) => handleNavLinkClick(link, e)}
                                                size="small"
                                                startIcon={link.icon}
                                                sx={{
                                                    fontSize: '13px',
                                                    fontWeight: active ? 700 : 600,
                                                    color: active ? 'primary.main' : 'text.secondary',
                                                    bgcolor: active ? (mode === 'dark' ? 'rgba(245, 185, 66, 0.08)' : 'rgba(147, 96, 0, 0.06)') : 'transparent',
                                                    borderRadius: '8px',
                                                    px: 1.5,
                                                    py: 0.7,
                                                    transition: 'all 0.15s ease',
                                                    '&:hover': {
                                                        color: 'text.primary',
                                                        bgcolor: mode === 'dark' ? 'rgba(255,255,255,0.05)' : 'rgba(0,0,0,0.04)',
                                                    },
                                                }}
                                            >
                                                {link.label}
                                            </Button>
                                        );
                                    })}
                                </Box>
                            )}
                        </Box>

                        {/* ================= CENTER: Search & City Filter ================= */}
                        {!isMobile && (
                            <Box
                                component="form"
                                onSubmit={handleSearchSubmit}
                                sx={{
                                    display: 'flex',
                                    alignItems: 'center',
                                    gap: 1,
                                    flex: 1,
                                    maxWidth: 460,
                                    mx: 2,
                                    bgcolor: mode === 'dark' ? 'rgba(255, 255, 255, 0.05)' : 'rgba(0, 0, 0, 0.03)',
                                    border: '1px solid',
                                    borderColor: mode === 'dark' ? 'rgba(255, 255, 255, 0.12)' : 'rgba(0, 0, 0, 0.12)',
                                    borderRadius: '12px',
                                    p: '3px 6px',
                                    transition: 'border-color 0.2s ease, box-shadow 0.2s ease',
                                    '&:focus-within': {
                                        borderColor: 'primary.main',
                                        boxShadow: '0 0 0 2px rgba(245, 185, 66, 0.2)',
                                    },
                                }}
                            >
                                {/* City Dropdown */}
                                <FormControl size="small" variant="standard" sx={{ minWidth: 110 }}>
                                    <Select
                                        value={selectedCity}
                                        onChange={(e) => handleCityChange(e.target.value)}
                                        displayEmpty
                                        disableUnderline
                                        renderValue={(val) => {
                                            const found = CITIES.find((c) => c.value === val);
                                            return (
                                                <Box sx={{ display: 'flex', alignItems: 'center', gap: 0.5, fontSize: '12.5px', fontWeight: 600 }}>
                                                    <PlaceRoundedIcon sx={{ fontSize: 16, color: 'primary.main' }} />
                                                    <Typography sx={{ fontSize: '12.5px', fontWeight: 600 }} noWrap>
                                                        {found ? found.label : 'All Cities'}
                                                    </Typography>
                                                </Box>
                                            );
                                        }}
                                        sx={{
                                            fontSize: '12.5px',
                                            px: 0.5,
                                            '& .MuiSelect-select': {
                                                py: 0.5,
                                                pr: '20px !important',
                                            },
                                            '& .MuiSelect-icon': {
                                                fontSize: 18,
                                            },
                                        }}
                                    >
                                        {CITIES.map((city) => (
                                            <MenuItem key={city.value} value={city.value} sx={{ fontSize: '13px' }}>
                                                {city.label}
                                            </MenuItem>
                                        ))}
                                    </Select>
                                </FormControl>

                                <Divider orientation="vertical" flexItem sx={{ my: 0.5 }} />

                                {/* Search Input */}
                                <OutlinedInput
                                    value={searchQuery}
                                    onChange={(e) => setSearchQuery(e.target.value)}
                                    placeholder="Search movies, genres, theaters..."
                                    size="small"
                                    sx={{
                                        flex: 1,
                                        fontSize: '13px',
                                        '& fieldset': { border: 'none' },
                                        '& .MuiOutlinedInput-input': {
                                            p: '4px 6px',
                                        },
                                    }}
                                    endAdornment={
                                        <InputAdornment position="end">
                                            {searchQuery && (
                                                <IconButton
                                                    size="small"
                                                    onClick={() => {
                                                        setSearchQuery('');
                                                        const nextParams = new URLSearchParams(searchParams);
                                                        nextParams.delete('q');
                                                        if (location.pathname === '/') {
                                                            setSearchParams(nextParams);
                                                        }
                                                    }}
                                                    aria-label="Clear search"
                                                    sx={{ p: 0.5 }}
                                                >
                                                    <ClearRoundedIcon sx={{ fontSize: 16 }} />
                                                </IconButton>
                                            )}
                                            <IconButton
                                                type="submit"
                                                size="small"
                                                color="primary"
                                                aria-label="Perform search"
                                                sx={{ p: 0.5 }}
                                            >
                                                <SearchRoundedIcon sx={{ fontSize: 19 }} />
                                            </IconButton>
                                        </InputAdornment>
                                    }
                                />
                            </Box>
                        )}

                        {/* ================= RIGHT: Controls, Alerts & Auth ================= */}
                        <Box sx={{ display: 'flex', alignItems: 'center', gap: { xs: 0.75, sm: 1.25 } }}>
                            {/* Dark / Light Mode Toggle */}
                            <Tooltip title={mode === 'dark' ? 'Switch to Light mode' : 'Switch to Dark mode'}>
                                <IconButton
                                    onClick={toggleColorMode}
                                    color="inherit"
                                    size="small"
                                    aria-label="Toggle color mode"
                                    sx={{
                                        border: '1px solid',
                                        borderColor: mode === 'dark' ? 'rgba(255, 255, 255, 0.12)' : 'rgba(0, 0, 0, 0.12)',
                                        borderRadius: '10px',
                                        p: 0.8,
                                        transition: 'all 0.2s',
                                        '&:hover': {
                                            borderColor: 'primary.main',
                                            color: 'primary.main',
                                        },
                                    }}
                                >
                                    {mode === 'dark' ? (
                                        <LightModeRoundedIcon sx={{ fontSize: 19 }} />
                                    ) : (
                                        <DarkModeRoundedIcon sx={{ fontSize: 19 }} />
                                    )}
                                </IconButton>
                            </Tooltip>

                            {/* Language Switcher */}
                            <FormControl size="small" variant="standard">
                                <Select
                                    value={language}
                                    onChange={(e) => handleLanguageChange(e.target.value as SupportedLanguage)}
                                    disableUnderline
                                    renderValue={(code) => {
                                        const item = LANGUAGES.find((l) => l.code === code);
                                        return (
                                            <Box
                                                sx={{
                                                    display: 'flex',
                                                    alignItems: 'center',
                                                    gap: 0.5,
                                                    fontSize: '12px',
                                                    fontWeight: 700,
                                                    border: '1px solid',
                                                    borderColor: mode === 'dark' ? 'rgba(255, 255, 255, 0.12)' : 'rgba(0, 0, 0, 0.12)',
                                                    borderRadius: '10px',
                                                    px: 1,
                                                    py: 0.4,
                                                }}
                                            >
                                                <TranslateRoundedIcon sx={{ fontSize: 15, color: 'text.secondary' }} />
                                                <span>{item?.code || 'EN'}</span>
                                            </Box>
                                        );
                                    }}
                                    sx={{
                                        '& .MuiSelect-select': {
                                            py: 0,
                                            pr: '0 !important',
                                        },
                                        '& .MuiSelect-icon': {
                                            display: 'none',
                                        },
                                    }}
                                >
                                    {LANGUAGES.map((lang) => (
                                        <MenuItem key={lang.code} value={lang.code} sx={{ fontSize: '13px', gap: 1 }}>
                                            <span>{lang.flag}</span>
                                            <Typography sx={{ fontSize: '13px', fontWeight: 600 }}>{lang.label}</Typography>
                                            <Typography variant="caption" sx={{ color: 'text.secondary', ml: 'auto' }}>
                                                ({lang.code})
                                            </Typography>
                                        </MenuItem>
                                    ))}
                                </Select>
                            </FormControl>

                            {/* ---------------- LOGGED IN CONTROLS ---------------- */}
                            {user ? (
                                <>
                                    {/* Notification Bell */}
                                    <Tooltip title="Notifications">
                                        <IconButton
                                            onClick={(e) => setNotifAnchorEl(e.currentTarget)}
                                            size="small"
                                            color="inherit"
                                            aria-label="View notifications"
                                            sx={{
                                                border: '1px solid',
                                                borderColor: mode === 'dark' ? 'rgba(255, 255, 255, 0.12)' : 'rgba(0, 0, 0, 0.12)',
                                                borderRadius: '10px',
                                                p: 0.8,
                                                position: 'relative',
                                            }}
                                        >
                                            <Badge badgeContent={unreadCount} color="error" max={99}>
                                                <NotificationsRoundedIcon sx={{ fontSize: 19 }} />
                                            </Badge>
                                        </IconButton>
                                    </Tooltip>

                                    {/* Notification Dropdown Popover */}
                                    <Popover
                                        open={isNotifOpen}
                                        anchorEl={notifAnchorEl}
                                        onClose={() => setNotifAnchorEl(null)}
                                        anchorOrigin={{ vertical: 'bottom', horizontal: 'right' }}
                                        transformOrigin={{ vertical: 'top', horizontal: 'right' }}
                                        slotProps={{
                                            paper: {
                                                sx: {
                                                    width: 320,
                                                    maxHeight: 420,
                                                    borderRadius: '14px',
                                                    p: 1.5,
                                                    boxShadow: '0 8px 32px rgba(0,0,0,0.25)',
                                                    bgcolor: 'background.paper',
                                                },
                                            },
                                        }}
                                    >
                                        <Box sx={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', pb: 1 }}>
                                            <Typography variant="subtitle2" sx={{ fontWeight: 700 }}>
                                                Notifications
                                            </Typography>
                                            {unreadCount > 0 && (
                                                <Button
                                                    size="small"
                                                    onClick={handleMarkAllRead}
                                                    sx={{ fontSize: '11px', p: '2px 6px' }}
                                                >
                                                    Mark all read
                                                </Button>
                                            )}
                                        </Box>
                                        <Divider sx={{ mb: 1 }} />
                                        {notifications.length === 0 ? (
                                            <Box sx={{ py: 3, textAlign: 'center' }}>
                                                <Typography variant="body2" color="text.secondary">
                                                    No notifications at this time
                                                </Typography>
                                            </Box>
                                        ) : (
                                            <List disablePadding sx={{ maxHeight: 250, overflowY: 'auto' }}>
                                                {notifications.slice(0, 5).map((notif) => (
                                                    <ListItemButton
                                                        key={notif.notification_id}
                                                        component={Link}
                                                        to="/account?section=notifications"
                                                        onClick={() => setNotifAnchorEl(null)}
                                                        sx={{
                                                            borderRadius: '8px',
                                                            mb: 0.5,
                                                            p: 1,
                                                            bgcolor: notif.is_read ? 'transparent' : (mode === 'dark' ? 'rgba(245, 185, 66, 0.08)' : 'rgba(147, 96, 0, 0.06)'),
                                                        }}
                                                    >
                                                        <Box sx={{ width: '100%' }}>
                                                            <Box sx={{ display: 'flex', alignItems: 'center', gap: 0.5, mb: 0.3 }}>
                                                                {!notif.is_read && (
                                                                    <Box
                                                                        sx={{
                                                                            width: 6,
                                                                            height: 6,
                                                                            borderRadius: '50%',
                                                                            bgcolor: 'primary.main',
                                                                        }}
                                                                    />
                                                                )}
                                                                <Typography variant="body2" sx={{ fontWeight: notif.is_read ? 500 : 700, fontSize: '12.5px' }}>
                                                                    {notif.type.replace(/_/g, ' ').toUpperCase()}
                                                                </Typography>
                                                            </Box>
                                                            <Typography variant="caption" color="text.secondary" sx={{ display: 'block', fontSize: '11.5px' }}>
                                                                {notif.message}
                                                            </Typography>
                                                        </Box>
                                                    </ListItemButton>
                                                ))}
                                            </List>
                                        )}
                                        <Divider sx={{ my: 1 }} />
                                        <Button
                                            fullWidth
                                            size="small"
                                            component={Link}
                                            to="/account?section=notifications"
                                            onClick={() => setNotifAnchorEl(null)}
                                            sx={{ fontSize: '12px' }}
                                        >
                                            View all notifications
                                        </Button>
                                    </Popover>

                                    {/* Customer Quick Wallet & Loyalty Chip (Desktop) */}
                                    {!isMobile && user.role === 'customer' && (
                                        <Stack direction="row" spacing={1} sx={{ alignItems: 'center' }}>
                                            <Tooltip title="Wallet balance - Click to view">
                                                <Chip
                                                    icon={<AccountBalanceWalletRoundedIcon sx={{ fontSize: '15px !important', color: 'primary.main' }} />}
                                                    label={`${Number(wallet?.balance || 0).toLocaleString()} ${wallet?.currency || 'RWF'}`}
                                                    component={Link}
                                                    to={walletRoute}
                                                    size="small"
                                                    clickable
                                                    sx={{
                                                        height: 32,
                                                        fontWeight: 700,
                                                        fontSize: '12px',
                                                        bgcolor: mode === 'dark' ? 'rgba(255,255,255,0.06)' : 'rgba(0,0,0,0.04)',
                                                        border: '1px solid',
                                                        borderColor: mode === 'dark' ? 'rgba(255,255,255,0.1)' : 'rgba(0,0,0,0.08)',
                                                        borderRadius: '8px',
                                                    }}
                                                />
                                            </Tooltip>

                                            <Tooltip title="Loyalty Points - Click to view">
                                                <Chip
                                                    icon={<StarsRoundedIcon sx={{ fontSize: '15px !important', color: '#ffb300' }} />}
                                                    label={`${loyalty?.points_balance || 0} pts`}
                                                    component={Link}
                                                    to="/account?section=loyalty"
                                                    size="small"
                                                    clickable
                                                    sx={{
                                                        height: 32,
                                                        fontWeight: 700,
                                                        fontSize: '12px',
                                                        bgcolor: mode === 'dark' ? 'rgba(255,255,255,0.06)' : 'rgba(0,0,0,0.04)',
                                                        border: '1px solid',
                                                        borderColor: mode === 'dark' ? 'rgba(255,255,255,0.1)' : 'rgba(0,0,0,0.08)',
                                                        borderRadius: '8px',
                                                    }}
                                                />
                                            </Tooltip>
                                        </Stack>
                                    )}

                                    {/* Profile Avatar and Dropdown Trigger */}
                                    <Button
                                        onClick={(e) => setProfileAnchorEl(e.currentTarget)}
                                        color="inherit"
                                        size="small"
                                        aria-label="User account menu"
                                        endIcon={<ExpandMoreRoundedIcon sx={{ fontSize: '18px !important' }} />}
                                        sx={{
                                            p: '4px 8px',
                                            borderRadius: '10px',
                                            border: '1px solid',
                                            borderColor: mode === 'dark' ? 'rgba(255, 255, 255, 0.12)' : 'rgba(0, 0, 0, 0.12)',
                                            textTransform: 'none',
                                        }}
                                    >
                                        <Avatar
                                            sx={{
                                                width: 28,
                                                height: 28,
                                                mr: 0.75,
                                                bgcolor: 'primary.main',
                                                color: '#101114',
                                                fontSize: '13px',
                                                fontWeight: 800,
                                            }}
                                        >
                                            {user.name.charAt(0).toUpperCase()}
                                        </Avatar>
                                        <Typography
                                            variant="body2"
                                            sx={{
                                                fontWeight: 700,
                                                fontSize: '13px',
                                                maxWidth: { xs: 80, sm: 120 },
                                                overflow: 'hidden',
                                                textOverflow: 'ellipsis',
                                                whiteSpace: 'nowrap',
                                                textAlign: 'left',
                                            }}
                                        >
                                            {user.name.split(' ')[0]}
                                        </Typography>
                                    </Button>

                                    {/* Profile Dropdown Menu */}
                                    <Menu
                                        anchorEl={profileAnchorEl}
                                        open={isProfileMenuOpen}
                                        onClose={() => setProfileAnchorEl(null)}
                                        anchorOrigin={{ vertical: 'bottom', horizontal: 'right' }}
                                        transformOrigin={{ vertical: 'top', horizontal: 'right' }}
                                        slotProps={{
                                            paper: {
                                                sx: {
                                                    width: 250,
                                                    borderRadius: '14px',
                                                    p: 0.5,
                                                    mt: 0.5,
                                                    boxShadow: '0 8px 30px rgba(0,0,0,0.25)',
                                                },
                                            },
                                        }}
                                    >
                                        {/* User Info Header */}
                                        <Box sx={{ px: 2, py: 1.5 }}>
                                            <Typography variant="subtitle2" sx={{ fontWeight: 800 }} noWrap>
                                                {user.name}
                                            </Typography>
                                            <Typography variant="caption" color="text.secondary" sx={{ display: 'block', mb: 0.5 }} noWrap>
                                                {user.email}
                                            </Typography>
                                            <Chip
                                                label={user.role.replace(/_/g, ' ').toUpperCase()}
                                                size="small"
                                                color={user.role === 'admin' ? 'secondary' : 'primary'}
                                                sx={{ height: 20, fontSize: '10px', fontWeight: 800 }}
                                            />
                                        </Box>
                                        <Divider sx={{ my: 0.5 }} />

                                        {/* Menu Action: My Profile */}
                                        <MenuItem
                                            component={Link}
                                            to={profileRoute}
                                            onClick={() => setProfileAnchorEl(null)}
                                            sx={{ gap: 1.5, py: 1, borderRadius: '8px', fontSize: '13px' }}
                                        >
                                            <PersonRoundedIcon fontSize="small" sx={{ color: 'text.secondary' }} />
                                            <span>My Profile</span>
                                        </MenuItem>

                                        {/* Menu Action: Wallet & Loyalty */}
                                        <MenuItem
                                            component={Link}
                                            to={walletRoute}
                                            onClick={() => setProfileAnchorEl(null)}
                                            sx={{ gap: 1.5, py: 1, borderRadius: '8px', fontSize: '13px' }}
                                        >
                                            <AccountBalanceWalletRoundedIcon fontSize="small" sx={{ color: 'text.secondary' }} />
                                            <span>Wallet &amp; Loyalty</span>
                                        </MenuItem>

                                        {/* Menu Action: Update Password */}
                                        <MenuItem
                                            component={Link}
                                            to={passwordRoute}
                                            onClick={() => setProfileAnchorEl(null)}
                                            sx={{ gap: 1.5, py: 1, borderRadius: '8px', fontSize: '13px' }}
                                        >
                                            <LockResetRoundedIcon fontSize="small" sx={{ color: 'text.secondary' }} />
                                            <span>Update Password</span>
                                        </MenuItem>

                                        <Divider sx={{ my: 0.5 }} />

                                        {/* Menu Action: Logout */}
                                        <MenuItem
                                            onClick={handleLogout}
                                            sx={{
                                                gap: 1.5,
                                                py: 1,
                                                borderRadius: '8px',
                                                fontSize: '13px',
                                                color: 'error.main',
                                                '&:hover': {
                                                    bgcolor: 'error.light',
                                                    color: 'error.contrastText',
                                                },
                                            }}
                                        >
                                            <LogoutRoundedIcon fontSize="small" />
                                            <span>Logout</span>
                                        </MenuItem>
                                    </Menu>
                                </>
                            ) : (
                                /* ---------------- LOGGED OUT ACTIONS ---------------- */
                                <Stack direction="row" spacing={1} sx={{ alignItems: 'center' }}>
                                    <Button
                                        component={Link}
                                        to="/login"
                                        color="inherit"
                                        size="small"
                                        sx={{
                                            fontSize: '13px',
                                            fontWeight: 700,
                                            px: { xs: 1.25, sm: 2 },
                                        }}
                                    >
                                        Login
                                    </Button>
                                    <Button
                                        component={Link}
                                        to="/register"
                                        variant="contained"
                                        color="primary"
                                        size="small"
                                        sx={{
                                            fontSize: '13px',
                                            fontWeight: 800,
                                            px: { xs: 1.5, sm: 2.25 },
                                            boxShadow: 'none',
                                            '&:hover': {
                                                boxShadow: '0 4px 12px rgba(245, 185, 66, 0.35)',
                                            },
                                        }}
                                    >
                                        Register
                                    </Button>
                                </Stack>
                            )}

                            {/* Hamburger Button for Mobile/Tablet */}
                            {isMobile && (
                                <IconButton
                                    onClick={() => setDrawerOpen(true)}
                                    size="small"
                                    color="inherit"
                                    aria-label="Open mobile menu"
                                    sx={{
                                        border: '1px solid',
                                        borderColor: mode === 'dark' ? 'rgba(255, 255, 255, 0.12)' : 'rgba(0, 0, 0, 0.12)',
                                        borderRadius: '10px',
                                        p: 0.8,
                                    }}
                                >
                                    <MenuRoundedIcon sx={{ fontSize: 22 }} />
                                </IconButton>
                            )}
                        </Box>
                    </Toolbar>
                </Container>

                {/* ================= MOBILE / TABLET DRAWER ================= */}
                <Drawer
                    anchor="right"
                    open={drawerOpen}
                    onClose={() => setDrawerOpen(false)}
                    slotProps={{
                        paper: {
                            sx: {
                                width: { xs: '85vw', sm: 360 },
                                maxWidth: 380,
                                bgcolor: 'background.paper',
                                backgroundImage: 'none',
                                p: 2.5,
                                display: 'flex',
                                flexDirection: 'column',
                                gap: 2,
                            },
                        },
                    }}
                >
                    {/* Drawer Header */}
                    <Box sx={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between' }}>
                        <Box sx={{ display: 'flex', alignItems: 'center', gap: 1 }}>
                            <Box
                                component="img"
                                src={projectLogo}
                                alt=""
                                sx={{ width: 36, height: 36, borderRadius: '8px' }}
                            />
                            <Box>
                                <Typography variant="subtitle2" sx={{ fontWeight: 800, lineHeight: 1.1 }}>
                                    CinemaBooking
                                </Typography>
                                <Typography variant="caption" sx={{ fontSize: '9px', color: 'primary.main', fontWeight: 700 }}>
                                    Navigation Menu
                                </Typography>
                            </Box>
                        </Box>
                        <IconButton
                            size="small"
                            onClick={() => setDrawerOpen(false)}
                            aria-label="Close menu"
                            sx={{
                                border: '1px solid',
                                borderColor: mode === 'dark' ? 'rgba(255,255,255,0.1)' : 'rgba(0,0,0,0.1)',
                            }}
                        >
                            <CloseRoundedIcon fontSize="small" />
                        </IconButton>
                    </Box>

                    <Divider />

                    {/* Mobile Quick Search & City Selection */}
                    <Box component="form" onSubmit={handleSearchSubmit} sx={{ display: 'flex', flexDirection: 'column', gap: 1.5 }}>
                        <Typography variant="caption" sx={{ fontWeight: 700, color: 'text.secondary', textTransform: 'uppercase', letterSpacing: 0.5 }}>
                            Search &amp; Location
                        </Typography>

                        <OutlinedInput
                            value={searchQuery}
                            onChange={(e) => setSearchQuery(e.target.value)}
                            placeholder="Search movies & shows..."
                            size="small"
                            fullWidth
                            sx={{ fontSize: '13px', borderRadius: '10px' }}
                            startAdornment={
                                <InputAdornment position="start">
                                    <SearchRoundedIcon sx={{ fontSize: 18, color: 'text.secondary' }} />
                                </InputAdornment>
                            }
                        />

                        <FormControl size="small" fullWidth>
                            <Select
                                value={selectedCity}
                                onChange={(e) => handleCityChange(e.target.value)}
                                sx={{ fontSize: '13px', borderRadius: '10px' }}
                                startAdornment={
                                    <InputAdornment position="start">
                                        <PlaceRoundedIcon sx={{ fontSize: 18, color: 'primary.main' }} />
                                    </InputAdornment>
                                }
                            >
                                {CITIES.map((city) => (
                                    <MenuItem key={city.value} value={city.value} sx={{ fontSize: '13px' }}>
                                        {city.label}
                                    </MenuItem>
                                ))}
                            </Select>
                        </FormControl>

                        <Button
                            type="submit"
                            variant="contained"
                            color="primary"
                            size="small"
                            fullWidth
                            sx={{ fontWeight: 700, fontSize: '13px', py: 0.8 }}
                        >
                            Apply Filter
                        </Button>
                    </Box>

                    <Divider />

                    {/* Mobile Navigation Links */}
                    <Box sx={{ flex: 1, overflowY: 'auto' }}>
                        <Typography
                            variant="caption"
                            sx={{
                                fontWeight: 700,
                                color: 'text.secondary',
                                textTransform: 'uppercase',
                                letterSpacing: 0.5,
                                display: 'block',
                                mb: 1,
                            }}
                        >
                            {user ? `${user.role.replace(/_/g, ' ')} Navigation` : 'Explore'}
                        </Typography>

                        <List disablePadding sx={{ display: 'flex', flexDirection: 'column', gap: 0.5 }}>
                            {navLinks.map((link) => {
                                const active = isLinkActive(link.to);
                                const isActionLink = link.label === 'Promotions' || link.label === 'Theaters';
                                return (
                                    <ListItemButton
                                        key={link.to}
                                        component={isActionLink ? 'div' : (link.to.startsWith('/#') ? 'a' : Link)}
                                        to={isActionLink || link.to.startsWith('/#') ? undefined : link.to}
                                        href={!isActionLink && link.to.startsWith('/#') ? link.to : undefined}
                                        onClick={(e: React.MouseEvent) => handleNavLinkClick(link, e)}
                                        sx={{
                                            borderRadius: '10px',
                                            py: 1,
                                            cursor: 'pointer',
                                            bgcolor: active
                                                ? (mode === 'dark' ? 'rgba(245, 185, 66, 0.12)' : 'rgba(147, 96, 0, 0.08)')
                                                : 'transparent',
                                            color: active ? 'primary.main' : 'text.primary',
                                        }}
                                    >
                                        <ListItemIcon sx={{ color: active ? 'primary.main' : 'text.secondary', minWidth: 36 }}>
                                            {link.icon}
                                        </ListItemIcon>
                                        <ListItemText
                                            primary={link.label}
                                            primaryTypographyProps={{
                                                fontSize: '13.5px',
                                                fontWeight: active ? 700 : 500,
                                            }}
                                        />
                                        {active && <CheckCircleRoundedIcon sx={{ fontSize: 16, color: 'primary.main' }} />}
                                    </ListItemButton>
                                );
                            })}
                        </List>
                    </Box>

                    <Divider />

                    {/* Mobile User / Auth Section */}
                    <Box sx={{ display: 'flex', flexDirection: 'column', gap: 1.5 }}>
                        {user ? (
                            <>
                                <Box sx={{ display: 'flex', alignItems: 'center', gap: 1.5, p: 1, bgcolor: 'action.hover', borderRadius: '10px' }}>
                                    <Avatar sx={{ bgcolor: 'primary.main', color: '#101114', fontWeight: 800, width: 38, height: 38 }}>
                                        {user.name.charAt(0).toUpperCase()}
                                    </Avatar>
                                    <Box sx={{ flex: 1, minWidth: 0 }}>
                                        <Typography variant="body2" sx={{ fontWeight: 700 }} noWrap>
                                            {user.name}
                                        </Typography>
                                        <Typography variant="caption" color="text.secondary" sx={{ display: 'block' }} noWrap>
                                            {user.email}
                                        </Typography>
                                    </Box>
                                    <Chip
                                        label={user.role.toUpperCase()}
                                        size="small"
                                        color="primary"
                                        sx={{ height: 20, fontSize: '9px', fontWeight: 800 }}
                                    />
                                </Box>

                                {user.role === 'customer' && (
                                    <Stack direction="row" spacing={1}>
                                        <Chip
                                            icon={<AccountBalanceWalletRoundedIcon sx={{ fontSize: '14px !important' }} />}
                                            label={`${Number(wallet?.balance || 0).toLocaleString()} ${wallet?.currency || 'RWF'}`}
                                            component={Link}
                                            to={walletRoute}
                                            onClick={() => setDrawerOpen(false)}
                                            size="small"
                                            clickable
                                            sx={{ flex: 1, fontWeight: 700, fontSize: '11.5px' }}
                                        />
                                        <Chip
                                            icon={<StarsRoundedIcon sx={{ fontSize: '14px !important', color: '#ffb300' }} />}
                                            label={`${loyalty?.points_balance || 0} pts`}
                                            component={Link}
                                            to="/account?section=loyalty"
                                            onClick={() => setDrawerOpen(false)}
                                            size="small"
                                            clickable
                                            sx={{ flex: 1, fontWeight: 700, fontSize: '11.5px' }}
                                        />
                                    </Stack>
                                )}

                                <Stack direction="row" spacing={1}>
                                    <Button
                                        component={Link}
                                        to={profileRoute}
                                        onClick={() => setDrawerOpen(false)}
                                        variant="outlined"
                                        size="small"
                                        fullWidth
                                        sx={{ fontSize: '12px' }}
                                    >
                                        Profile
                                    </Button>
                                    <Button
                                        onClick={handleLogout}
                                        color="error"
                                        variant="outlined"
                                        size="small"
                                        fullWidth
                                        startIcon={<LogoutRoundedIcon />}
                                        sx={{ fontSize: '12px' }}
                                    >
                                        Logout
                                    </Button>
                                </Stack>
                            </>
                        ) : (
                            <Stack spacing={1}>
                                <Button
                                    component={Link}
                                    to="/login"
                                    onClick={() => setDrawerOpen(false)}
                                    variant="outlined"
                                    fullWidth
                                    sx={{ fontWeight: 700 }}
                                >
                                    Login
                                </Button>
                                <Button
                                    component={Link}
                                    to="/register"
                                    onClick={() => setDrawerOpen(false)}
                                    variant="contained"
                                    color="primary"
                                    fullWidth
                                    sx={{ fontWeight: 800 }}
                                >
                                    Create Account
                                </Button>
                            </Stack>
                        )}
                    </Box>
                </Drawer>
            </AppBar>

            {/* ================= PROMOTIONS & DEALS DIALOG ================= */}
            <Dialog
                open={promotionsOpen}
                onClose={() => setPromotionsOpen(false)}
                maxWidth="md"
                fullWidth
                slotProps={{
                    paper: {
                        sx: {
                            borderRadius: '16px',
                            bgcolor: 'background.paper',
                            p: { xs: 1, sm: 2 },
                        },
                    },
                }}
            >
                <DialogTitle sx={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', pb: 1 }}>
                    <Box sx={{ display: 'flex', alignItems: 'center', gap: 1.5 }}>
                        <Box
                            sx={{
                                width: 40,
                                height: 40,
                                borderRadius: '10px',
                                bgcolor: mode === 'dark' ? 'rgba(245, 185, 66, 0.15)' : 'rgba(147, 96, 0, 0.12)',
                                display: 'flex',
                                alignItems: 'center',
                                justifyContent: 'center',
                                color: 'primary.main',
                            }}
                        >
                            <CelebrationRoundedIcon />
                        </Box>
                        <Box>
                            <Typography variant="h6" sx={{ fontWeight: 800, lineHeight: 1.2 }}>
                                Cinema Promotions &amp; Special Offers
                            </Typography>
                            <Typography variant="caption" color="text.secondary">
                                Copy coupon codes below and apply them during booking checkout to save!
                            </Typography>
                        </Box>
                    </Box>
                    <IconButton size="small" onClick={() => setPromotionsOpen(false)} aria-label="Close dialog">
                        <CloseRoundedIcon />
                    </IconButton>
                </DialogTitle>

                <DialogContent dividers sx={{ py: 2.5 }}>
                    <Box
                        sx={{
                            display: 'grid',
                            gridTemplateColumns: { xs: '1fr', sm: '1fr 1fr' },
                            gap: 2,
                        }}
                    >
                        {CINEMA_PROMOTIONS.map((promo) => (
                            <Paper
                                key={promo.code}
                                elevation={0}
                                sx={{
                                    p: 2,
                                    borderRadius: '14px',
                                    border: '1px solid',
                                    borderColor: mode === 'dark' ? 'rgba(255,255,255,0.1)' : 'rgba(0,0,0,0.1)',
                                    bgcolor: mode === 'dark' ? 'rgba(255,255,255,0.03)' : 'rgba(0,0,0,0.02)',
                                    display: 'flex',
                                    flexDirection: 'column',
                                    justifyContent: 'space-between',
                                    position: 'relative',
                                    overflow: 'hidden',
                                }}
                            >
                                <Box sx={{ mb: 1.5 }}>
                                    <Box sx={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', mb: 1 }}>
                                        <Chip
                                            label={promo.badge}
                                            size="small"
                                            sx={{
                                                fontSize: '11px',
                                                fontWeight: 800,
                                                bgcolor: mode === 'dark' ? 'rgba(245, 185, 66, 0.15)' : 'rgba(147, 96, 0, 0.12)',
                                                color: 'primary.main',
                                                border: '1px solid',
                                                borderColor: 'primary.main',
                                            }}
                                        />
                                        <Typography variant="h6" sx={{ fontWeight: 900, color: promo.color }}>
                                            {promo.discount}
                                        </Typography>
                                    </Box>
                                    <Typography variant="subtitle2" sx={{ fontWeight: 800, mb: 0.5 }}>
                                        {promo.title}
                                    </Typography>
                                    <Typography variant="body2" color="text.secondary" sx={{ fontSize: '12.5px', lineHeight: 1.4 }}>
                                        {promo.description}
                                    </Typography>
                                </Box>

                                <Box sx={{ pt: 1, borderTop: '1px dashed', borderColor: 'divider' }}>
                                    <Typography variant="caption" color="text.secondary" sx={{ display: 'block', mb: 1, fontSize: '11px' }}>
                                        {promo.validUntil}
                                    </Typography>

                                    <Box
                                        sx={{
                                            display: 'flex',
                                            alignItems: 'center',
                                            justifyContent: 'space-between',
                                            p: '4px 8px',
                                            borderRadius: '8px',
                                            bgcolor: mode === 'dark' ? 'rgba(0,0,0,0.3)' : 'rgba(255,255,255,0.8)',
                                            border: '1px solid',
                                            borderColor: 'primary.main',
                                        }}
                                    >
                                        <Typography
                                            variant="body2"
                                            sx={{
                                                fontWeight: 800,
                                                fontFamily: 'monospace',
                                                letterSpacing: 1,
                                                color: 'primary.main',
                                            }}
                                        >
                                            {promo.code}
                                        </Typography>

                                        <Button
                                            size="small"
                                            onClick={() => handleCopyPromoCode(promo.code)}
                                            startIcon={copiedCode === promo.code ? <CheckRoundedIcon /> : <ContentCopyRoundedIcon sx={{ fontSize: 15 }} />}
                                            color={copiedCode === promo.code ? 'success' : 'primary'}
                                            variant={copiedCode === promo.code ? 'contained' : 'outlined'}
                                            sx={{
                                                fontSize: '11px',
                                                fontWeight: 700,
                                                py: 0.3,
                                                px: 1,
                                                minWidth: 80,
                                            }}
                                        >
                                            {copiedCode === promo.code ? 'Copied' : 'Copy'}
                                        </Button>
                                    </Box>
                                </Box>
                            </Paper>
                        ))}
                    </Box>
                </DialogContent>

                <DialogActions sx={{ p: 2, justifyContent: 'space-between' }}>
                    <Typography variant="caption" color="text.secondary">
                        Enter any code above on the <strong>Booking Checkout</strong> screen.
                    </Typography>
                    <Button
                        variant="contained"
                        color="primary"
                        onClick={() => {
                            setPromotionsOpen(false);
                            if (location.pathname === '/') {
                                const moviesElement = document.getElementById('movies');
                                if (moviesElement) moviesElement.scrollIntoView({ behavior: 'smooth' });
                            } else {
                                navigate('/#movies');
                            }
                        }}
                        sx={{ fontWeight: 800 }}
                    >
                        Browse Movies &amp; Book
                    </Button>
                </DialogActions>
            </Dialog>

            {/* ================= THEATERS & LOCATIONS DIALOG ================= */}
            <Dialog
                open={theatersOpen}
                onClose={() => setTheatersOpen(false)}
                maxWidth="md"
                fullWidth
                slotProps={{
                    paper: {
                        sx: {
                            borderRadius: '16px',
                            bgcolor: 'background.paper',
                            p: { xs: 1, sm: 2 },
                        },
                    },
                }}
            >
                <DialogTitle sx={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', pb: 1 }}>
                    <Box sx={{ display: 'flex', alignItems: 'center', gap: 1.5 }}>
                        <Box
                            sx={{
                                width: 40,
                                height: 40,
                                borderRadius: '10px',
                                bgcolor: mode === 'dark' ? 'rgba(245, 185, 66, 0.15)' : 'rgba(147, 96, 0, 0.12)',
                                display: 'flex',
                                alignItems: 'center',
                                justifyContent: 'center',
                                color: 'primary.main',
                            }}
                        >
                            <TheatersRoundedIcon />
                        </Box>
                        <Box>
                            <Typography variant="h6" sx={{ fontWeight: 800, lineHeight: 1.2 }}>
                                Cinema Theaters &amp; Locations
                            </Typography>
                            <Typography variant="caption" color="text.secondary">
                                Discover all modern cinema complexes and auditoriums across Rwanda
                            </Typography>
                        </Box>
                    </Box>
                    <IconButton size="small" onClick={() => setTheatersOpen(false)} aria-label="Close dialog">
                        <CloseRoundedIcon />
                    </IconButton>
                </DialogTitle>

                <DialogContent dividers sx={{ py: 2.5 }}>
                    <Box
                        sx={{
                            display: 'grid',
                            gridTemplateColumns: { xs: '1fr', sm: '1fr 1fr' },
                            gap: 2,
                        }}
                    >
                        {CINEMA_THEATERS.map((theater) => (
                            <Paper
                                key={theater.name}
                                elevation={0}
                                sx={{
                                    p: 2,
                                    borderRadius: '14px',
                                    border: '1px solid',
                                    borderColor: mode === 'dark' ? 'rgba(255,255,255,0.1)' : 'rgba(0,0,0,0.1)',
                                    bgcolor: mode === 'dark' ? 'rgba(255,255,255,0.03)' : 'rgba(0,0,0,0.02)',
                                    display: 'flex',
                                    flexDirection: 'column',
                                    justifyContent: 'space-between',
                                }}
                            >
                                <Box sx={{ mb: 1.5 }}>
                                    <Box sx={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', mb: 1 }}>
                                        <Typography variant="subtitle1" sx={{ fontWeight: 800 }}>
                                            {theater.name}
                                        </Typography>
                                        <Chip
                                            icon={<PlaceRoundedIcon sx={{ fontSize: '13px !important' }} />}
                                            label={theater.city}
                                            size="small"
                                            color="primary"
                                            variant="outlined"
                                            sx={{ fontWeight: 700, fontSize: '11px' }}
                                        />
                                    </Box>

                                    <Typography variant="body2" color="text.secondary" sx={{ fontSize: '12.5px', mb: 1 }}>
                                        📍 {theater.address}
                                    </Typography>
                                    <Typography variant="caption" sx={{ fontWeight: 600, display: 'block', mb: 1 }}>
                                        🎬 {theater.screens}
                                    </Typography>

                                    <Box sx={{ display: 'flex', flexWrap: 'wrap', gap: 0.5 }}>
                                        {theater.features.map((feat) => (
                                            <Chip
                                                key={feat}
                                                label={feat}
                                                size="small"
                                                sx={{
                                                    fontSize: '10px',
                                                    height: 20,
                                                    bgcolor: mode === 'dark' ? 'rgba(255,255,255,0.06)' : 'rgba(0,0,0,0.04)',
                                                }}
                                            />
                                        ))}
                                    </Box>
                                </Box>

                                <Button
                                    variant="outlined"
                                    color="primary"
                                    size="small"
                                    onClick={() => {
                                        setTheatersOpen(false);
                                        handleCityChange(theater.city);
                                    }}
                                    sx={{ fontWeight: 700, fontSize: '12px', mt: 1 }}
                                >
                                    View Shows in {theater.city}
                                </Button>
                            </Paper>
                        ))}
                    </Box>
                </DialogContent>

                <DialogActions sx={{ p: 2 }}>
                    <Button onClick={() => setTheatersOpen(false)} color="inherit">
                        Close
                    </Button>
                </DialogActions>
            </Dialog>

            {/* Notification Toast for Copied Code */}
            <Snackbar
                open={copySnackbar}
                autoHideDuration={2500}
                onClose={() => setCopySnackbar(false)}
                anchorOrigin={{ vertical: 'bottom', horizontal: 'center' }}
            >
                <Alert
                    onClose={() => setCopySnackbar(false)}
                    severity="success"
                    variant="filled"
                    sx={{ width: '100%', fontWeight: 700, borderRadius: '10px' }}
                >
                    Promo code &quot;{copiedCode}&quot; copied to clipboard! Paste it during checkout.
                </Alert>
            </Snackbar>
        </>
    );
}

export default Navbar;
