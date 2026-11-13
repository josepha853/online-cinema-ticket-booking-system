import { useState } from 'react';
import { Link, Outlet } from 'react-router-dom';
import {
    AppBar,
    Box,
    Button,
    Container,
    IconButton,
    Toolbar,
    Typography,
} from '@mui/material';
import MenuRoundedIcon from '@mui/icons-material/MenuRounded';
import { useAuth } from '../hooks/useAuth';
import projectLogo from '../assets/logo.png';
import { ColorModeToggle } from '../components/ColorModeToggle';

export function PublicLayout() {
    const [menuOpen, setMenuOpen] = useState(false);
    const { user } = useAuth();

    return (
        <Box className="app-shell">
            <AppBar position="sticky" elevation={0} className="site-header">
                <Container maxWidth="xl">
                    <Toolbar disableGutters className="site-toolbar">
                        <Link
                            className="brand-link"
                            to="/"
                            aria-label="Online Cinema Ticket Booking & Management System"
                        >
                            <img src={projectLogo} alt="" className="brand-logo" />
                            <span className="brand-name">
                                Online Cinema
                                <span>Ticket Booking &amp; Management System</span>
                            </span>
                        </Link>
                        <Box className={`main-nav ${menuOpen ? 'is-open' : ''}`}>
                            <Button component={Link} to="/" color="inherit">Movies</Button>
                            <a href="#how-it-works">How it works</a>
                            <a href="#about">About</a>
                        </Box>
                        <Box className="header-actions">
                            <ColorModeToggle />
                            {user ? (
                                <Button component={Link} to={user.role === 'admin' ? '/admin' : user.role === 'staff' ? '/staff' : '/account'} className="sign-in-button" color="inherit">
                                    {user.role === 'admin' ? 'Admin workspace' : user.role === 'staff' ? 'Staff dashboard' : 'My account'}
                                </Button>
                            ) : (
                                <>
                                    <Button component={Link} to="/login" className="sign-in-button" color="inherit">
                                        Sign in
                                    </Button>
                                    <Button component={Link} to="/register" className="join-button" variant="contained">
                                        Create account
                                    </Button>
                                </>
                            )}
                        </Box>
                        <IconButton
                            className="mobile-menu-button"
                            aria-label="Toggle navigation"
                            aria-expanded={menuOpen}
                            onClick={() => setMenuOpen((open) => !open)}
                        >
                            <MenuRoundedIcon />
                        </IconButton>
                    </Toolbar>
                </Container>
            </AppBar>

            <Outlet />

            <Box component="footer" className="site-footer" id="about">
                <Container maxWidth="xl" className="footer-content">
                    <Typography className="footer-brand">
                        Online Cinema Ticket Booking &amp; Management System
                    </Typography>
                    <Typography variant="body2" color="text.secondary">
                        Your next great movie night starts here.
                    </Typography>
                    <Typography variant="caption" color="text.secondary">
                        © {new Date().getFullYear()} Online Cinema Ticket Booking &amp; Management System
                    </Typography>
                </Container>
            </Box>
        </Box>
    );
}
