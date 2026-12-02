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
import { formatCurrency, formatShowDate, formatShowTime } from '../utils/format';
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
    const trailer = safeTrailerUrl(movie.trailer_url);
    const genres = (movie.genre ?? '').split(/[,|]/).map((genre) => genre.trim()).filter(Boolean);
    const castMembers = (movie.cast ?? '').split(/[,;|]/).map((member) => member.trim()).filter(Boolean);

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
                    <ShowtimeGroups shows={movie.shows} />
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
                        {genres.length > 0 && (
                            <Stack direction="row" spacing={1} useFlexGap flexWrap="wrap" aria-label="Movie genres">
                                {genres.map((genre) => <Chip key={genre} size="small" label={genre} />)}
                            </Stack>
                        )}
                        <Typography><strong>Language:</strong> {movie.language || 'Not listed'}</Typography>
                        <Typography><strong>Duration:</strong> {movie.duration} minutes</Typography>
                        <Typography><strong>Age rating:</strong> {movie.rating || 'Not rated'}</Typography>
                        <Box>
                            <Typography component="span"><strong>Cast:</strong></Typography>
                            {castMembers.length > 0 ? (
                                <Stack direction="row" spacing={1} useFlexGap flexWrap="wrap" sx={{ mt: 1 }}>
                                    {castMembers.map((member) => <Chip key={member} size="small" label={member} />)}
                                </Stack>
                            ) : (
                                <Typography>Cast information is not available.</Typography>
                            )}
                        </Box>
                        {trailer && (
                            <>
                                <Button
                                    component="a"
                                    href={trailer.watchUrl}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    variant="outlined"
                                    className="movie-trailer-link"
                                >
                                    Watch trailer on YouTube
                                </Button>
                                <Box
                                    component="iframe"
                                    className="movie-trailer-embed"
                                    src={trailer.embedUrl}
                                    title={`${movie.title} trailer`}
                                    loading="lazy"
                                    allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                                    allowFullScreen
                                    referrerPolicy="strict-origin-when-cross-origin"
                                />
                            </>
                        )}
                        <Typography component="h3" className="movie-details-showtimes-title">Showtimes by theater &amp; date</Typography>
                        <ShowtimeGroups shows={movie.shows} onChoose={() => setDetailsOpen(false)} />
                    </Box>
                </DialogContent>
                <DialogActions>
                    <Button onClick={() => setDetailsOpen(false)}>Close</Button>
                </DialogActions>
            </Dialog>
        </Card>
    );
}

function ShowtimeGroups({
    shows,
    onChoose,
}: {
    shows: Movie['shows'];
    onChoose?: () => void;
}) {
    const groupedShows = new Map<string, Movie['shows']>();

    [...shows]
        .sort((first, second) =>
            first.show_date.localeCompare(second.show_date) || first.start_time.localeCompare(second.start_time),
        )
        .forEach((show) => {
            const key = `${show.auditorium.theater.theater_id}-${show.show_date}`;
            groupedShows.set(key, [...(groupedShows.get(key) ?? []), show]);
        });

    return (
        <Stack spacing={1.5} className="showtime-groups">
            {[...groupedShows.entries()].map(([key, groupShows]) => {
                const firstShow = groupShows[0];
                const theater = firstShow.auditorium.theater;

                return (
                    <Box className="showtime-group" key={key}>
                        <Box className="showtime-group-heading">
                            <Box>
                                <Typography className="showtime-theater">{theater.name}</Typography>
                                <Typography className="showtime-location">
                                    {theater.city} · {theater.address}
                                </Typography>
                            </Box>
                            <Typography className="showtime-group-date">{formatShowDate(firstShow.show_date)}</Typography>
                        </Box>
                        <Stack spacing={1} className="showtime-group-list">
                            {groupShows.map((show) => {
                                const availableTickets = show.ticket_types.filter(
                                    (ticketType) => Number(ticketType.quantity_remaining) > 0,
                                );

                                return (
                                    <Box className="showtime-option" key={show.show_id}>
                                        <Box className="showtime-option-details">
                                            <Typography className="showtime-option-time">
                                                {formatShowTime(show.show_date, show.start_time)}
                                                <span>{show.show_type}</span>
                                            </Typography>
                                            <Typography className="showtime-location">
                                                {show.auditorium.name} auditorium
                                            </Typography>
                                            <Box className="ticket-tier-prices">
                                                {availableTickets.length > 0 ? availableTickets.map((ticketType) => (
                                                    <Typography className="ticket-tier-price" key={ticketType.type_id}>
                                                        {ticketType.name} from {formatCurrency(Number(ticketType.price))}
                                                    </Typography>
                                                )) : (
                                                    <Typography className="ticket-tier-price">Tickets unavailable</Typography>
                                                )}
                                            </Box>
                                        </Box>
                                        <Button
                                            component={Link}
                                            to={`/shows/${show.show_id}/book`}
                                            size="small"
                                            variant="outlined"
                                            onClick={onChoose}
                                        >
                                            Choose seats
                                        </Button>
                                    </Box>
                                );
                            })}
                        </Stack>
                    </Box>
                );
            })}
        </Stack>
    );
}

function safeTrailerUrl(value: string | null): { watchUrl: string; embedUrl: string } | null {
    if (!value) {
        return null;
    }

    try {
        const url = new URL(value);
        if (url.protocol !== 'https:') {
            return null;
        }

        const host = url.hostname.toLowerCase();
        let videoId: string | undefined;

        if (host === 'youtu.be') {
            videoId = url.pathname.split('/').filter(Boolean)[0];
        } else if (['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com'].includes(host)) {
            const pathParts = url.pathname.split('/').filter(Boolean);
            videoId = url.pathname === '/watch' ? url.searchParams.get('v') ?? undefined : pathParts[1];
        }

        if (!videoId || !/^[\w-]{11}$/.test(videoId)) {
            return null;
        }

        return {
            watchUrl: `https://www.youtube.com/watch?v=${videoId}`,
            embedUrl: `https://www.youtube-nocookie.com/embed/${videoId}`,
        };
    } catch {
        return null;
    }
}
