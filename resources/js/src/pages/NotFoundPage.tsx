import { Box, Button, Container, Typography } from '@mui/material';
import { Link } from 'react-router-dom';

export function NotFoundPage() {
    return (
        <Container maxWidth="md">
            <Box className="not-found-page">
                <Typography className="eyebrow">404 · LOST IN THE LOBBY</Typography>
                <Typography component="h1" className="section-title">This page is not on the schedule.</Typography>
                <Button component={Link} to="/" variant="contained">Back to movies</Button>
            </Box>
        </Container>
    );
}
