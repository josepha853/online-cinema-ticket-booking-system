import { ReactNode, useState } from 'react';
import { Link, NavLink, Outlet, useNavigate } from 'react-router-dom';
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
import ConfirmationNumberRoundedIcon from '@mui/icons-material/ConfirmationNumberRounded';
import PaymentsRoundedIcon from '@mui/icons-material/PaymentsRounded';
import EventSeatRoundedIcon from '@mui/icons-material/EventSeatRounded';
import MovieCreationRoundedIcon from '@mui/icons-material/MovieCreationRounded';
import AssessmentRoundedIcon from '@mui/icons-material/AssessmentRounded';
import BadgeRoundedIcon from '@mui/icons-material/BadgeRounded';
import PersonRoundedIcon from '@mui/icons-material/PersonRounded';
import MenuRoundedIcon from '@mui/icons-material/MenuRounded';
import LogoutRoundedIcon from '@mui/icons-material/LogoutRounded';
import { useAuth } from '../hooks/useAuth';
import { ColorModeToggle } from '../components/ColorModeToggle';
import { LanguageSelector } from '../components/LanguageSelector';
import { useLanguage } from '../hooks/useLanguage';
import projectLogo from '../assets/logo.png';
import '../../../css/manager.css';

const drawerWidth = 270;

const navigation: { label: string; path: string; icon: ReactNode }[] = [
    { label: 'Dashboard', path: '/manager', icon: <DashboardRoundedIcon /> },
    { label: 'Ticket Sales', path: '/manager/sales', icon: <ConfirmationNumberRoundedIcon /> },
    { label: 'Revenue Reports', path: '/manager/revenue', icon: <PaymentsRoundedIcon /> },
    { label: 'Occupancy Reports', path: '/manager/occupancy', icon: <EventSeatRoundedIcon /> },
    { label: 'Staff Activity', path: '/manager/staff-activity', icon: <BadgeRoundedIcon /> },
    { label: 'Export Reports (PDF/CSV)', path: '/manager/reports', icon: <AssessmentRoundedIcon /> },
    { label: 'My Profile', path: '/manager/profile', icon: <PersonRoundedIcon /> },
];

function NavigationContent({ onNavigate }: { onNavigate: () => void }) {
    const { t } = useLanguage();
    return (
        <Box className="manager-drawer-content">
            <Link to="/manager" className="manager-brand" onClick={onNavigate}>
                <img src={projectLogo} alt="" className="manager-brand-logo" />
                <span className="brand-name">
                    CinemaBookingSystem
                    <span>{t('Manager Operations')}</span>
                </span>
            </Link>
            <Typography className="manager-nav-label">{t('MANAGER OPERATIONS')}</Typography>
            <List disablePadding>
                {navigation.map((item) => (
                    <ListItemButton
                        key={item.path}
                        component={NavLink}
                        to={item.path}
                        end={item.path === '/manager'}
                        onClick={onNavigate}
                        className="manager-nav-item"
                    >
                        <ListItemIcon>{item.icon}</ListItemIcon>
                        <ListItemText primary={t(item.label)} />
                    </ListItemButton>
                ))}
            </List>
        </Box>
    );
}

export function ManagerLayout() {
    const [mobileOpen, setMobileOpen] = useState(false);
    const { user, signOut } = useAuth();
    const { t } = useLanguage();
    const navigate = useNavigate();

    async function handleSignOut() {
        try {
            await signOut();
            navigate('/login', { replace: true });
        } catch {
            navigate('/login', { replace: true });
        }
    }

    return (
        <Box className="manager-shell">
            <AppBar position="fixed" elevation={0} className="manager-topbar">
                <Toolbar className="manager-toolbar">
                    <IconButton
                        aria-label={t('Open navigation')}
                        onClick={() => setMobileOpen(true)}
                        sx={{ display: { md: 'none' }, color: 'text.primary' }}
                    >
                        <MenuRoundedIcon />
                    </IconButton>
                    <Box className="manager-topbar-spacer" />
                    <LanguageSelector />
                    <ColorModeToggle />
                    <Typography className="manager-user-name" sx={{ ml: 1, mr: 2 }}>
                        {user?.name} ({t('Cinema Manager')})
                    </Typography>
                    <Button startIcon={<LogoutRoundedIcon />} onClick={handleSignOut} color="inherit">
                        {t('Sign out')}
                    </Button>
                </Toolbar>
            </AppBar>

            {/* Desktop Drawer */}
            <Drawer
                variant="permanent"
                sx={{
                    display: { xs: 'none', md: 'block' },
                    width: drawerWidth,
                    flexShrink: 0,
                    '& .MuiDrawer-paper': {
                        width: drawerWidth,
                        boxSizing: 'border-box',
                        borderRight: '1px solid rgba(255, 255, 255, 0.08)',
                    },
                }}
                open
            >
                <NavigationContent onNavigate={() => {}} />
            </Drawer>

            {/* Mobile Drawer */}
            <Drawer
                variant="temporary"
                open={mobileOpen}
                onClose={() => setMobileOpen(false)}
                ModalProps={{ keepMounted: true }}
                sx={{
                    display: { xs: 'block', md: 'none' },
                    '& .MuiDrawer-paper': { width: drawerWidth },
                }}
            >
                <NavigationContent onNavigate={() => setMobileOpen(false)} />
            </Drawer>

            <Box component="main" sx={{ flexGrow: 1, pt: 8, minHeight: '100vh', display: 'flex', flexDirection: 'column' }}>
                <Outlet />
            </Box>
        </Box>
    );
}

