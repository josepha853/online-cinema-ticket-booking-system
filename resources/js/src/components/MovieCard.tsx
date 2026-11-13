import { useState } from 'react';
import { Link } from 'react-router-dom';
import {
    Box,
    Button,
    Card,
    CardContent,
    Chip,
    Collapse,
    Dialog,
    DialogActions,
    DialogContent,
    DialogTitle,
    Divider,
    IconButton,
    Stack,
    Typography,
} from '@mui/material';
import AccessTimeRoundedIcon from '@mui/icons-material/AccessTimeRounded';
import FavoriteBorderRoundedIcon from '@mui/icons-material/FavoriteBorderRounded';
import FavoriteRoundedIcon from '@mui/icons-material/FavoriteRounded';
import StarRoundedIcon from '@mui/icons-material/StarRounded';
import { Movie } from '../services/catalog';
import { formatShowTime } from '../utils/format';
import dunePoster from '../assets/dune.png';
import hungerGamesPoster from '../assets/TheHungerGames.png';
import nightPulsePoster from '../assets/Night Pulse.png';

interface MovieCardProps {
    movie: Movie;
    isFavorite?: boolean;
    onFavoriteToggle?: (movieId: number) => void;
}

function posterUrl(path: string | null): string | undefined {
    if (!path) {
        return undefined;
    }

    if (/^https?:\/\//i.test(path) || path.startsWith('/')) {
        return path;
    }

    return `/${path.startsWith('storage/') ? path : `storage/${path}`}`;
}

function moviePosterUrl(movie: Movie): string | undefined {
    const uploadedPoster = posterUrl(movie.poster_path);

    if (uploadedPoster) {
        return uploadedPoster;
    }

    const title = movie.title.toLowerCase();

    if (title.includes('dune')) {
        return dunePoster;
    }

    if (title.includes('hunger games')) {
        return hungerGamesPoster;
    }

    if (title.includes('night pulse')) {
        return nightPulsePoster;
    }

    return undefined;
}

export function MovieCard({ movie, isFavorite = false, onFavoriteToggle }: MovieCardProps) {
    const [showTimesOpen, setShowTimesOpen] = useState(false);
    const [detailsOpen, setDetailsOpen] = useState(false);
    const poster = moviePosterUrl(movie);
    const trailerUrl = safeTrailerUrl(movie.trailer_url);

    return (
        <Card className="movie-card" variant="outlined">
            <Box className="movie-poster-wrap">
                {poster ? (
                    <Box
                        component="img"
                        src={poster}
                        alt={`${movie.title} poster`}
                        className="movie-poster"
                        loading="lazy"
                    />
                ) : (
                    <Box className="poster-placeholder">
                        <span>{movie.shows && movie.shows.length > 0 ? 'NOW SHOWING' : 'COMING SOON'}</span>
                        <strong>{movie.title}</strong>
                        <small>{movie.genre}</small>
                    </Box>
                )}
                <Chip className="rating-chip" icon={<StarRoundedIcon />} label={movie.rating || 'NR'} />
            </Box>
            <CardContent className="movie-card-content">
                <Stack direction="row" spacing={1} className="movie-meta">
                    <span>{movie.genre || 'Movie'}</span>
                    <span className="meta-dot" />
                    <span><AccessTimeRoundedIcon /> {movie.duration} min</span>
                </Stack>
                <Box className="movie-title-row">
                    <Typography component="h3" className="movie-title">{movie.title}</Typography>
                    {onFavoriteToggle && (
                        <IconButton
                            className="movie-favorite-toggle"
                            aria-label={isFavorite ? `Remove ${movie.title} from favorites` : `Add ${movie.title} to favorites`}
                            aria-pressed={isFavorite}
                            onClick={() => onFavoriteToggle(movie.movie_id)}
                        >
                            {isFavorite ? <FavoriteRoundedIcon /> : <FavoriteBorderRoundedIcon />}
                        </IconButton>
                    )}
                </Box>
                <Typography className="movie-language">{movie.language || 'Language not listed'}</Typography>
                <Typography className="movie-description">
                    {movie.description || 'Find a showtime and enjoy it on the big screen.'}
                </Typography>
                {movie.shows.length === 1 ? (
                    <Button
                        component={Link}
                        to={`/shows/${movie.shows[0].show_id}/book`}
                        fullWidth
                        variant="contained"
                        className="movie-booking-button"
                    >
                        Book tickets
                    </Button>
                ) : (
                    <Button
                        fullWidth
                        variant="contained"
                        className="movie-booking-button"
                        disabled={movie.shows.length === 0}
                        onClick={() => setShowTimesOpen(true)}
                    >
                        {movie.shows.length === 0 ? 'No showtimes available' : 'Choose a showtime'}
                    </Button>
                )}
                <Button className="movie-details-button" onClick={() => setDetailsOpen(true)}>
                    Movie details
                </Button>
                <Button
                    className="showtimes-toggle"
                    fullWidth
                    onClick={() => setShowTimesOpen((open) => !open)}
                    aria-expanded={showTimesOpen}
                >
                    {showTimesOpen ? 'Hide showtimes' : `View showtimes (${movie.shows.length})`}
                    <span aria-hidden="true">{showTimesOpen ? '−' : '+'}</span>
                </Button>
                <Collapse in={showTimesOpen}>
                    <Divider className="showtime-divider" />
                    <Stack spacing={1.2} className="showtime-list">
                        {movie.shows.map((show) => (
                            <Box className="showtime-item" key={show.show_id}>
                                <Box>
                                    <Typography className="showtime-theater">
                                        {show.auditorium.theater.name}
                                    </Typography>
                                    <Typography className="showtime-location">
                                        {show.auditorium.theater.city} · {show.auditorium.name}
                                    </Typography>
                                </Box>
                                <Button
                                    component={Link}
                                    to={`/shows/${show.show_id}/book`}
                                    size="small"
                                    variant="outlined"
                                >
                                    {formatShowTime(show.show_date, show.start_time)}
                                </Button>
                            </Box>
                        ))}
                    </Stack>
                    <Typography className="booking-next-step">
                        Choose a showtime to select seats and continue to checkout.
                    </Typography>
                </Collapse>
            </CardContent>
            <Dialog
                open={detailsOpen}
                onClose={() => setDetailsOpen(false)}
                fullWidth
                maxWidth="md"
                aria-labelledby={`movie-details-${movie.movie_id}`}
            >
                <DialogTitle id={`movie-details-${movie.movie_id}`}>{movie.title}</DialogTitle>
                <DialogContent className="movie-details-content">
                    {poster && (
                        <Box
                            component="img"
                            src={poster}
                            alt={`${movie.title} poster`}
                            className="movie-details-poster"
                        />
                    )}
                    <Box className="movie-details-copy">
                        <Stack direction="row" spacing={1} className="movie-meta">
                            <span>{movie.genre || 'Movie'}</span>
                            <span className="meta-dot" />
                            <span>{movie.duration} min</span>
                            <span className="meta-dot" />
                            <span>{movie.rating || 'NR'}</span>
                        </Stack>
                        <Typography>{movie.description || 'Movie description is not available.'}</Typography>
                        <Typography><strong>Language:</strong> {movie.language || 'Not listed'}</Typography>
                        <Typography><strong>Cast:</strong> {movie.cast || 'Cast information is not available.'}</Typography>
                        {trailerUrl && (
                            <Button
                                component="a"
                                href={trailerUrl}
                                target="_blank"
                                rel="noopener noreferrer"
                                variant="outlined"
                                className="movie-trailer-link"
                            >
                                Watch trailer
                            </Button>
                        )}
                        <Typography component="h3" className="movie-details-showtimes-title">Available showtimes</Typography>
                        <Stack spacing={1} className="movie-details-showtimes">
                            {movie.shows.map((show) => (
                                <Box className="showtime-item" key={show.show_id}>
                                    <Box>
                                        <Typography className="showtime-theater">{show.auditorium.theater.name}</Typography>
                                        <Typography className="showtime-location">
                                            {show.auditorium.theater.city} · {formatShowTime(show.show_date, show.start_time)}
                                        </Typography>
                                    </Box>
                                    <Button
                                        component={Link}
                                        to={`/shows/${show.show_id}/book`}
                                        size="small"
                                        variant="contained"
                                        onClick={() => setDetailsOpen(false)}
                                    >
                                        Choose seats
                                    </Button>
                                </Box>
                            ))}
                        </Stack>
                    </Box>
                </DialogContent>
                <DialogActions>
                    <Button onClick={() => setDetailsOpen(false)}>Close</Button>
                </DialogActions>
            </Dialog>
        </Card>
    );
}

function safeTrailerUrl(value: string | null): string | null {
    if (!value) {
        return null;
    }

    try {
        const url = new URL(value);
        return url.protocol === 'https:' ? url.toString() : null;
    } catch {
        return null;
    }
}
