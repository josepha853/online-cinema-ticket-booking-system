import { FormEvent, useCallback, useEffect, useState } from 'react';
import {
    Alert,
    Box,
    Button,
    CircularProgress,
    Container,
    InputAdornment,
    Pagination,
    TextField,
    Typography,
} from '@mui/material';
import SearchRoundedIcon from '@mui/icons-material/SearchRounded';
import LocationOnOutlinedIcon from '@mui/icons-material/LocationOnOutlined';
import EventOutlinedIcon from '@mui/icons-material/EventOutlined';
import { MovieCard } from '../components/MovieCard';
import { getApiErrorMessage } from '../services/api';
import { getMovies, Movie, MovieFilters } from '../services/catalog';
import { useAuth } from '../hooks/useAuth';
import { addFavorite, getCustomerFavorites, removeFavorite } from '../services/customer';
import cinemaPhotoOne from '../assets/photo1.png';
import cinemaPhotoTwo from '../assets/photo2.png';
import cinemaPhotoThree from '../assets/photo3.png';
import cinemaPhotoFour from '../assets/photo4.png';

const initialFilters: MovieFilters = {
    q: '',
    city: '',
    genre: '',
    language: '',
    date: '',
};

export function DiscoverPage({ embedded = false }: { embedded?: boolean }) {
    const { user } = useAuth();
    const [filters, setFilters] = useState(initialFilters);
    const [movies, setMovies] = useState<Movie[]>([]);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [totalPages, setTotalPages] = useState(1);
    const [totalMovies, setTotalMovies] = useState(0);
    const [page, setPage] = useState(1);
    const [favoriteMovieIds, setFavoriteMovieIds] = useState<Set<number>>(() => new Set());

    const loadMovies = useCallback(async (activeFilters: MovieFilters, currentPage: number) => {
        setLoading(true);
        setError('');

        try {
            const response = await getMovies(activeFilters, currentPage);
            setMovies(response.data);
            setTotalPages(response.meta.last_page);
            setTotalMovies(response.meta.total);
        } catch (requestError) {
            setMovies([]);
            setTotalPages(1);
            setTotalMovies(0);
            setError(getApiErrorMessage(requestError));
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        void loadMovies(initialFilters, 1);
    }, [loadMovies]);

    useEffect(() => {
        let active = true;

        if (user?.role !== 'customer') {
            setFavoriteMovieIds(new Set());
            return () => {
                active = false;
            };
        }

        getCustomerFavorites()
            .then((favorites) => {
                if (active) {
                    setFavoriteMovieIds(new Set(favorites.map((favorite) => favorite.movie_id)));
                }
            })
            .catch((requestError: unknown) => {
                if (active) {
                    setError(getApiErrorMessage(requestError));
                }
            });

        return () => {
            active = false;
        };
    }, [user?.role, user?.user_id]);

    function handleSearch(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setPage(1);
        void loadMovies(filters, 1);
    }

    function updateFilter(field: keyof MovieFilters, value: string) {
        setFilters((current) => ({ ...current, [field]: value }));
    }

    async function toggleFavorite(movieId: number) {
        const currentlyFavorite = favoriteMovieIds.has(movieId);
        try {
            if (currentlyFavorite) {
                await removeFavorite(movieId);
            } else {
                await addFavorite(movieId);
            }
            setFavoriteMovieIds((current) => {
                const next = new Set(current);
                if (currentlyFavorite) {
                    next.delete(movieId);
                } else {
                    next.add(movieId);
                }
                return next;
            });
        } catch (requestError) {
            setError(getApiErrorMessage(requestError));
        }
    }

    return (
        <main className={embedded ? 'customer-browse-page' : undefined}>
            {!embedded && (
            <Box className="hero-section">
                <Container maxWidth="xl" className="hero-container">
                    <Box className="hero-copy">
                        <ChipLabel />
                        <Typography component="h1" className="hero-title">
                            The big screen<br />
                            <span>is calling.</span>
                        </Typography>
                        <Typography className="hero-subtitle">
                            Find your next favorite movie and book a seat for a night worth remembering.
                        </Typography>
                        <Box className="hero-proof">
                            <span className="proof-star">★★★★★</span>
                            <span>Great stories. Better seats. All in one place.</span>
                        </Box>
                    </Box>
                    <Box className="hero-art" aria-hidden="true">
                        <Box className="hero-reel reel-one" />
                        <Box className="hero-reel reel-two" />
                        <Box className="hero-ticket">
                            <span className="ticket-kicker">TONIGHT'S PLAN</span>
                            <span className="ticket-screen">CINEMA</span>
                            <span className="ticket-line" />
                            <span className="ticket-details">GOOD FILM · GOOD COMPANY</span>
                            <span className="ticket-stub">ADMIT ONE</span>
                        </Box>
                        <span className="hero-spark spark-one">✦</span>
                        <span className="hero-spark spark-two">✦</span>
                    </Box>
                    <MovieSearchForm filters={filters} onFilterChange={updateFilter} onSearch={handleSearch} />
                </Container>
            </Box>
            )}

            {embedded && (
                <Container maxWidth="xl" className="customer-browse-search">
                    <Typography className="eyebrow">SEARCH &amp; FILTER</Typography>
                    <Typography component="h2" className="customer-browse-search-title">
                        Find movies by title, genre, city or date
                    </Typography>
                    <MovieSearchForm filters={filters} onFilterChange={updateFilter} onSearch={handleSearch} />
                </Container>
            )}

            <Container maxWidth="xl" className={`catalog-section ${embedded ? 'customer-catalog-section' : ''}`} id="movies">
                <Box className="section-heading">
                    <Box>
                        <Typography className="eyebrow">YOUR NEXT MOVIE NIGHT</Typography>
                        <Typography component="h2" className="section-title">Now showing</Typography>
                    </Box>
                    <Typography className="catalog-count" aria-live="polite">
                        {loading ? 'Finding movies…' : `${totalMovies} ${totalMovies === 1 ? 'movie' : 'movies'}`}
                    </Typography>
                </Box>

                {error && <Alert severity="error" className="catalog-alert">{error}</Alert>}
                {loading ? (
                    <Box className="loading-state" role="status" aria-label="Loading movies">
                        <CircularProgress color="primary" />
                    </Box>
                ) : movies.length > 0 ? (
                    <Box className="movie-grid">
                        {movies.map((movie) => (
                            <MovieCard
                                key={movie.movie_id}
                                movie={movie}
                                isFavorite={favoriteMovieIds.has(movie.movie_id)}
                                onFavoriteToggle={user?.role === 'customer' ? toggleFavorite : undefined}
                            />
                        ))}
                    </Box>
                ) : !error ? (
                    <Box className="empty-state">
                        <span className="empty-icon">✦</span>
                        <Typography component="h3">No movies found just yet</Typography>
                        <Typography color="text.secondary">
                            Try another city, date, or search term. New showtimes are added regularly.
                        </Typography>
                        <Button
                            variant="outlined"
                            onClick={() => {
                                setFilters(initialFilters);
                                setPage(1);
                                void loadMovies(initialFilters, 1);
                            }}
                        >
                            Clear filters
                        </Button>
                    </Box>
                ) : null}
                {!loading && totalPages > 1 && (
                    <Box className="catalog-pagination">
                        <Pagination
                            count={totalPages}
                            page={page}
                            onChange={(_, nextPage) => {
                                setPage(nextPage);
                                void loadMovies(filters, nextPage);
                            }}
                            color="primary"
                            aria-label="Movie pages"
                        />
                    </Box>
                )}
            </Container>

            {!embedded && <Box component="section" className="how-it-works" id="how-it-works">
                <Container maxWidth="xl" className="how-content">
                    <Box>
                        <Typography className="eyebrow">EASY AS 1, 2, SCREEN</Typography>
                        <Typography component="h2" className="section-title">Your movie night,<br />made simple.</Typography>
                    </Box>
                    <Box className="steps-grid">
                        <Step number="01" title="Find your film" text="Explore what's showing near you." />
                        <Step number="02" title="Pick your seats" text="Choose the seats that feel just right." />
                        <Step number="03" title="Enjoy the show" text="Your tickets are ready when you are." />
                    </Box>
                </Container>
            </Box>}

            {!embedded && <Box component="section" className="cinema-gallery-section">
                <Container maxWidth="xl">
                    <Box className="cinema-gallery-heading">
                        <Box>
                            <Typography className="eyebrow">MORE THAN A MOVIE</Typography>
                            <Typography component="h2" className="section-title">
                                Make it a night to remember.
                            </Typography>
                        </Box>
                        <Typography className="cinema-gallery-intro">
                            From the first preview to the final scene, there is nothing like sharing a film on the big screen.
                        </Typography>
                    </Box>
                    <Box className="cinema-photo-grid">
                        <CinemaPhoto image={cinemaPhotoOne} alt="Warmly lit cinema auditorium ready for a screening" caption="Settle into your seat" />
                        <CinemaPhoto image={cinemaPhotoTwo} alt="Immersive movie scene lighting up the theater screen" caption="Feel every moment" />
                        <CinemaPhoto image={cinemaPhotoThree} alt="Friends enjoying a movie together" caption="Share a great story" />
                        <CinemaPhoto image={cinemaPhotoFour} alt="Audience watching a film in a full cinema" caption="Make a night of it" />
                    </Box>
                </Container>
            </Box>}
        </main>
    );
}

function MovieSearchForm({
    filters,
    onFilterChange,
    onSearch,
}: {
    filters: MovieFilters;
    onFilterChange: (field: keyof MovieFilters, value: string) => void;
    onSearch: (event: FormEvent<HTMLFormElement>) => void;
}) {
    return (
        <Box component="form" className="search-panel" onSubmit={onSearch}>
            <TextField
                label="Search movies"
                placeholder="Title, genre or cast"
                value={filters.q}
                onChange={(event) => onFilterChange('q', event.target.value)}
                InputProps={{
                    startAdornment: <InputAdornment position="start"><SearchRoundedIcon /></InputAdornment>,
                }}
            />
            <TextField
                label="City"
                placeholder="Any city"
                value={filters.city}
                onChange={(event) => onFilterChange('city', event.target.value)}
                InputProps={{
                    startAdornment: <InputAdornment position="start"><LocationOnOutlinedIcon /></InputAdornment>,
                }}
            />
            <TextField
                label="Genre"
                placeholder="Any genre"
                value={filters.genre}
                onChange={(event) => onFilterChange('genre', event.target.value)}
            />
            <TextField
                label="Language"
                placeholder="Any language"
                value={filters.language}
                onChange={(event) => onFilterChange('language', event.target.value)}
            />
            <TextField
                label="Show date"
                type="date"
                value={filters.date}
                onChange={(event) => onFilterChange('date', event.target.value)}
                InputLabelProps={{ shrink: true }}
                inputProps={{ min: new Date().toISOString().slice(0, 10) }}
                InputProps={{
                    startAdornment: <InputAdornment position="start"><EventOutlinedIcon /></InputAdornment>,
                }}
            />
            <Button type="submit" variant="contained" className="search-button" startIcon={<SearchRoundedIcon />}>
                Find a movie
            </Button>
        </Box>
    );
}

function ChipLabel() {
    return <span className="hero-label"><span /> THE CINEMA EXPERIENCE, REIMAGINED</span>;
}

function Step({ number, title, text }: { number: string; title: string; text: string }) {
    return (
        <Box className="step-card">
            <span className="step-number">{number}</span>
            <Typography component="h3">{title}</Typography>
            <Typography color="text.secondary">{text}</Typography>
        </Box>
    );
}

function CinemaPhoto({ image, alt, caption }: { image: string; alt: string; caption: string }) {
    return (
        <Box component="figure" className="cinema-photo-card">
            <Box component="img" src={image} alt={alt} className="cinema-photo-image" loading="lazy" />
            <Box component="figcaption" className="cinema-photo-caption">
                <Typography component="h3">{caption}</Typography>
            </Box>
        </Box>
    );
}
