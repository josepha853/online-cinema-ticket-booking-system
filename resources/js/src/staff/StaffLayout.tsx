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
import QrCodeScannerRoundedIcon from '@mui/icons-material/QrCodeScannerRounded';
import GroupsRoundedIcon from '@mui/icons-material/GroupsRounded';
import PaymentsRoundedIcon from '@mui/icons-material/PaymentsRounded';
import EventBusyRoundedIcon from '@mui/icons-material/EventBusyRounded';
import HistoryRoundedIcon from '@mui/icons-material/HistoryRounded';
import PersonRoundedIcon from '@mui/icons-material/PersonRounded';
import MenuRoundedIcon from '@mui/icons-material/MenuRounded';
import LogoutRoundedIcon from '@mui/icons-material/LogoutRounded';
import { useAuth } from '../hooks/useAuth';
import { ColorModeToggle } from '../components/ColorModeToggle';
import { LanguageSelector } from '../components/LanguageSelector';
import { useLanguage } from '../hooks/useLanguage';
import projectLogo from '../assets/logo.png';
import '../../../css/staff.css';

const drawerWidth = 260;

const navigation: { label: string; path: string; icon: ReactNode }[] = [
    { label: 'Dashboard', path: '/staff', icon: <DashboardRoundedIcon /> },
    { label: 'Scan QR Ticket', path: '/staff/scan', icon: <QrCodeScannerRoundedIcon /> },
    { label: 'Group Booking', path: '/staff/group-booking', icon: <GroupsRoundedIcon /> },
    { label: 'Cash Collection', path: '/staff/cash-collection', icon: <PaymentsRoundedIcon /> },
    { label: 'Cancellation Requests', path: '/staff/cancellations', icon: <EventBusyRoundedIcon /> },
    { label: 'Check-in History', path: '/staff/check-ins', icon: <HistoryRoundedIcon /> },
    { label: 'My Profile', path: '/staff/profile', icon: <PersonRoundedIcon /> },
];

function NavigationContent({ onNavigate }: { onNavigate: () => void }) {
    const { t } = useLanguage();
    return (
        <Box className="staff-drawer-content">
            <Link to="/staff" className="staff-brand" onClick={onNavigate}>
                <img src={projectLogo} alt="" className="staff-brand-logo" />
                <span className="brand-name">
                    CinemaBookingSystem
                    <span>{t('Staff Operations')}</span>
                </span>
            </Link>
            <Typography className="staff-nav-label">{t('STAFF MENU')}</Typography>
            <List disablePadding>
                {navigation.map((item) => (
                    <ListItemButton
                        key={item.path}
                        component={NavLink}
                        to={item.path}
                        end={item.path === '/staff'}
                        onClick={onNavigate}
                        className="staff-nav-item"
                    >
                        <ListItemIcon>{item.icon}</ListItemIcon>
                        <ListItemText primary={t(item.label)} />
                    </ListItemButton>
                ))}
            </List>
        </Box>
    );
}

export function StaffLayout() {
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
        <Box className="staff-shell">
            <AppBar position="fixed" elevation={0} className="staff-topbar">
                <Toolbar className="staff-toolbar">
                    <IconButton
                        className="staff-mobile-menu"
                        aria-label={t('Open staff navigation')}
                        onClick={() => setMobileOpen(true)}
                        sx={{ display: { md: 'none' }, color: 'text.primary' }}
                    >
                        <MenuRoundedIcon />
                    </IconButton>
                    <Box className="staff-topbar-spacer" />
                    <LanguageSelector />
                    <ColorModeToggle />
                    <Typography className="staff-user-name" sx={{ ml: 1, mr: 2 }}>
                        {user?.name} ({t('Staff')})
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
