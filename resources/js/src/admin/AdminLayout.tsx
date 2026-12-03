import { ReactNode, useState } from 'react';
import {
    AppBar,
    Box,
    Button,
    Drawer,
    IconButton,
    List,
    ListItemButton,
    ListItemIcon,
    ListItemText,
    Toolbar,
    Typography,
} from '@mui/material';
import DashboardRoundedIcon from '@mui/icons-material/DashboardRounded';
import MovieCreationRoundedIcon from '@mui/icons-material/MovieCreationRounded';
import LocalActivityRoundedIcon from '@mui/icons-material/LocalActivityRounded';
import TheatersRoundedIcon from '@mui/icons-material/TheatersRounded';
import PeopleAltRoundedIcon from '@mui/icons-material/PeopleAltRounded';
import BarChartRoundedIcon from '@mui/icons-material/BarChartRounded';
import WarningAmberRoundedIcon from '@mui/icons-material/WarningAmberRounded';
import RateReviewRoundedIcon from '@mui/icons-material/RateReviewRounded';
import CampaignRoundedIcon from '@mui/icons-material/CampaignRounded';
import PolicyRoundedIcon from '@mui/icons-material/PolicyRounded';
import MenuRoundedIcon from '@mui/icons-material/MenuRounded';
import LogoutRoundedIcon from '@mui/icons-material/LogoutRounded';
import { Link, NavLink, Outlet, useNavigate } from 'react-router-dom';
import { useAuth } from '../hooks/useAuth';
import { ColorModeToggle } from '../components/ColorModeToggle';
import { LanguageSelector } from '../components/LanguageSelector';
import { useLanguage } from '../hooks/useLanguage';
import projectLogo from '../assets/logo.png';
import '../../../css/admin.css';

const drawerWidth = 264;

const navigationGroups: { title: string; links: { label: string; path: string; icon: ReactNode }[] }[] = [
    {
        title: 'Overview',
        links: [{ label: 'Dashboard', path: '/admin', icon: <DashboardRoundedIcon /> }],
    },
    {
        title: 'Operations',
        links: [
            { label: 'Customers', path: '/admin/users', icon: <PeopleAltRoundedIcon /> },
            { label: 'Staff accounts', path: '/admin/staff', icon: <PeopleAltRoundedIcon /> },
            { label: 'Theaters', path: '/admin/theaters', icon: <TheatersRoundedIcon /> },
            { label: 'Auditoriums', path: '/admin/auditoriums', icon: <TheatersRoundedIcon /> },
            { label: 'Seating layouts', path: '/admin/seating-layouts', icon: <TheatersRoundedIcon /> },
            { label: 'Seats', path: '/admin/seats', icon: <TheatersRoundedIcon /> },
            { label: 'Shows', path: '/admin/shows', icon: <LocalActivityRoundedIcon /> },
            { label: 'Ticket categories', path: '/admin/ticket-types', icon: <LocalActivityRoundedIcon /> },
        ],
    },
    {
        title: 'Catalog and policies',
        links: [
            { label: 'Movies', path: '/admin/movies', icon: <MovieCreationRoundedIcon /> },
            { label: 'Promotions', path: '/admin/promotions', icon: <CampaignRoundedIcon /> },
            { label: 'Cancellation policy', path: '/admin/cancellation-policies', icon: <PolicyRoundedIcon /> },
            { label: 'Rescheduling policy', path: '/admin/rescheduling-policies', icon: <PolicyRoundedIcon /> },
        ],
    },
    {
        title: 'Monitoring',
        links: [
            { label: 'Reports', path: '/admin/reports', icon: <BarChartRoundedIcon /> },
            { label: 'Fraud review', path: '/admin/fraud', icon: <WarningAmberRoundedIcon /> },
            { label: 'Feedback', path: '/admin/feedback', icon: <RateReviewRoundedIcon /> },
        ],
    },
];

function NavigationContent({ onNavigate }: { onNavigate: () => void }) {
    const { t } = useLanguage();
    return (
        <Box className="admin-drawer-content">
            <Link to="/admin" className="admin-brand" onClick={onNavigate}>
                <img src={projectLogo} alt="" className="admin-brand-logo" />
                <span className="brand-name">
                    CinemaBookingSystem
                    <span>{t('Admin Workspace')}</span>
                </span>
            </Link>
            <Typography className="admin-nav-label">{t('ADMIN WORKSPACE')}</Typography>
            {navigationGroups.map((group) => (
                <Box key={group.title} className="admin-nav-group">
                    <Typography className="admin-nav-group-title">{t(group.title)}</Typography>
                    <List disablePadding>
                        {group.links.map((link) => (
                            <ListItemButton
                                key={link.path}
                                component={NavLink}
                                to={link.path}
                                end={link.path === '/admin'}
                                onClick={onNavigate}
                                className="admin-nav-item"
                            >
                                <ListItemIcon>{link.icon}</ListItemIcon>
                                <ListItemText primary={t(link.label)} />
                            </ListItemButton>
                        ))}
                    </List>
                </Box>
            ))}
        </Box>
    );
}

export function AdminLayout() {
    const [mobileOpen, setMobileOpen] = useState(false);
    const [signOutError, setSignOutError] = useState('');
    const { user, signOut } = useAuth();
    const { t } = useLanguage();
    const navigate = useNavigate();

    async function handleSignOut() {
        setSignOutError('');
        try {
            await signOut();
            navigate('/login', { replace: true });
        } catch {
            setSignOutError('Your browser session is closed, but the server could not confirm sign-out.');
            navigate('/login', { replace: true });
        }
    }

    return (
        <Box className="admin-shell">
            <AppBar position="fixed" elevation={0} className="admin-topbar">
                <Toolbar className="admin-toolbar">
                    <IconButton
                        className="admin-mobile-menu"
                        aria-label={t('Open admin navigation')}
                        onClick={() => setMobileOpen(true)}
                    >
                        <MenuRoundedIcon />
                    </IconButton>
                    <Box className="admin-topbar-spacer" />
                    <LanguageSelector />
                    <ColorModeToggle />
                    <Typography className="admin-user-name">{user?.name}</Typography>
                    <Button startIcon={<LogoutRoundedIcon />} onClick={handleSignOut} color="inherit">
                        {t('Sign out')}
                    </Button>
                </Toolbar>
            </AppBar>

            <Drawer
                variant="permanent"
                className="admin-sidebar admin-sidebar-desktop"
                sx={{ '& .MuiDrawer-paper': { width: drawerWidth } }}
            >
                <NavigationContent onNavigate={() => undefined} />
            </Drawer>
            <Drawer
                variant="temporary"
                open={mobileOpen}
                onClose={() => setMobileOpen(false)}
                className="admin-sidebar admin-sidebar-mobile"
                sx={{ '& .MuiDrawer-paper': { width: drawerWidth, maxWidth: '86vw' } }}
                ModalProps={{ keepMounted: true }}
            >
                <NavigationContent onNavigate={() => setMobileOpen(false)} />
            </Drawer>

            <Box component="main" className="admin-main">
                <Toolbar className="admin-main-offset" />
                {signOutError && <Box className="admin-signout-message">{t(signOutError)}</Box>}
                <Outlet />
            </Box>
        </Box>
    );
}
