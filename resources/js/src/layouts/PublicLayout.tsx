import { Outlet } from 'react-router-dom';
import { Box, Container, Typography } from '@mui/material';
import { Navbar } from '../components/Navbar';

export function PublicLayout() {
    return (
        <Box className="app-shell">
            <Navbar />

            <Outlet />

            <Box component="footer" className="site-footer" id="about">
                <Container maxWidth="xl" className="footer-content">
                    <Typography className="footer-brand">
                        CinemaBookingSystem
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
