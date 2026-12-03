import { FormEvent, useCallback, useEffect, useState } from 'react';
import {
    Alert,
    Box,
    Button,
    Chip,
    CircularProgress,
    Container,
    InputAdornment,
    MenuItem,
    Pagination,
    Paper,
    Stack,
    TextField,
    Typography,
} from '@mui/material';
import SearchRoundedIcon from '@mui/icons-material/SearchRounded';
import LocationOnOutlinedIcon from '@mui/icons-material/LocationOnOutlined';
import EventOutlinedIcon from '@mui/icons-material/EventOutlined';
import TheatersRoundedIcon from '@mui/icons-material/TheatersRounded';
import LocalOfferRoundedIcon from '@mui/icons-material/LocalOfferRounded';
import PlaceRoundedIcon from '@mui/icons-material/PlaceRounded';
import ContentCopyRoundedIcon from '@mui/icons-material/ContentCopyRounded';
import CheckRoundedIcon from '@mui/icons-material/CheckRounded';
import { CINEMA_THEATERS, CINEMA_PROMOTIONS } from '../components/Navbar';
import { MovieCard } from '../components/MovieCard';
import { getApiErrorMessage } from '../services/api';
import { CatalogFilters, getCatalogFilters, getMovies, Movie, MovieFilters } from '../services/catalog';
import { useAuth } from '../hooks/useAuth';
import { useLanguage } from '../hooks/useLanguage';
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
    theater_id: '',
    time: '',
};

const emptyCatalogFilters: CatalogFilters = {
    cities: [],
    theaters: [],
    genres: [],
    languages: [],
    showtimes: [],
};

export function DiscoverPage({ embedded = false }: { embedded?: boolean }) {
    const { user } = useAuth();
    const { t } = useLanguage();
    const [filters, setFilters] = useState(initialFilters);
    const [movies, setMovies] = useState<Movie[]>([]);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [totalPages, setTotalPages] = useState(1);
    const [totalMovies, setTotalMovies] = useState(0);
    const [page, setPage] = useState(1);
    const [favoriteMovieIds, setFavoriteMovieIds] = useState<Set<number>>(() => new Set());
    const [catalogFilters, setCatalogFilters] = useState(emptyCatalogFilters);
    const [copiedPromo, setCopiedPromo] = useState<string | null>(null);

    useEffect(() => {
        if (window.location.hash) {
            const id = window.location.hash.substring(1);
            const el = document.getElementById(id);
            if (el) {
                setTimeout(() => {
                    el.scrollIntoView({ behavior: 'smooth' });
                }, 150);
            }
        }
    }, []);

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
        getCatalogFilters()
            .then(setCatalogFilters)
            .catch((requestError: unknown) => setError(getApiErrorMessage(requestError)));
    }, []);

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
        setFilters((current) => ({
            ...current,
            [field]: value,
            ...(field === 'city' ? { theater_id: '' } : {}),
        }));
    }

    function resetFilters() {
        setFilters(initialFilters);
        setPage(1);
        void loadMovies(initialFilters, 1);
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
                            {t('The big screen')}<br />
                            <span>{t('is calling.')}</span>
                        </Typography>
                        <Typography className="hero-subtitle">
                            {t('Find your next favorite movie and book a seat for a night worth remembering.')}
                        </Typography>
                        <Box className="hero-proof">
                            <span className="proof-star">★★★★★</span>
                            <span>{t('Great stories. Better seats. All in one place.')}</span>
                        </Box>
                    </Box>
                    <Box className="hero-art" aria-hidden="true">
                        <Box className="hero-reel reel-one" />
                        <Box className="hero-reel reel-two" />
                        <Box className="hero-ticket">
                            <span className="ticket-kicker">{t("TONIGHT'S PLAN")}</span>
                            <span className="ticket-screen">{t('CINEMA')}</span>
                            <span className="ticket-line" />
                            <span className="ticket-details">{t('GOOD FILM · GOOD COMPANY')}</span>
                            <span className="ticket-stub">{t('ADMIT ONE')}</span>
                        </Box>
                        <span className="hero-spark spark-one">✦</span>
                        <span className="hero-spark spark-two">✦</span>
                    </Box>
                    <MovieSearchForm
                        filters={filters}
                        options={catalogFilters}
                        onFilterChange={updateFilter}
                        onSearch={handleSearch}
                        onReset={resetFilters}
                    />
                </Container>
            </Box>
            )}

            {embedded && (
                <Container maxWidth="xl" className="customer-browse-search">
                    <Typography className="eyebrow">{t('SEARCH & FILTER')}</Typography>
                    <Typography component="h2" className="customer-browse-search-title">
                        {t('Find movies by title, genre, city or date')}
                    </Typography>
                    <MovieSearchForm
                        filters={filters}
                        options={catalogFilters}
                        onFilterChange={updateFilter}
                        onSearch={handleSearch}
                        onReset={resetFilters}
                    />
                </Container>
            )}

            <Container maxWidth="xl" className={`catalog-section ${embedded ? 'customer-catalog-section' : ''}`} id="movies">
                <Box className="section-heading">
                    <Box>
                        <Typography className="eyebrow">{t('YOUR NEXT MOVIE NIGHT')}</Typography>
                        <Typography component="h2" className="section-title">{t('Now showing')}</Typography>
                    </Box>
                    <Typography className="catalog-count" aria-live="polite">
                        {loading ? t('Finding movies…') : `${totalMovies} ${t(totalMovies === 1 ? 'movie' : 'movies')}`}
                    </Typography>
                </Box>

                {error && <Alert severity="error" className="catalog-alert">{error}</Alert>}
                {loading ? (
                    <Box className="loading-state" role="status" aria-label={t('Loading movies')}>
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
                        <Typography component="h3">{t('No movies found just yet')}</Typography>
                        <Typography color="text.secondary">
                            {t('Try another city, date, or search term. New showtimes are added regularly.')}
                        </Typography>
                        <Button variant="outlined" onClick={resetFilters}>{t('Reset Filters')}</Button>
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
                            aria-label={t('Movie pages')}
                        />
                    </Box>
                )}
            </Container>

            {!embedded && <Box component="section" className="how-it-works" id="how-it-works">
                <Container maxWidth="xl" className="how-content">
                    <Box>
                        <Typography className="eyebrow">{t('EASY AS 1, 2, SCREEN')}</Typography>
                        <Typography component="h2" className="section-title">{t('Your movie night,')}<br />{t('made simple.')}</Typography>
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
                            <Typography className="eyebrow">{t('MORE THAN A MOVIE')}</Typography>
                            <Typography component="h2" className="section-title">
                                {t('Make it a night to remember.')}
                            </Typography>
                        </Box>
                        <Typography className="cinema-gallery-intro">
                            {t('From the first preview to the final scene, there is nothing like sharing a film on the big screen.')}
                        </Typography>
                    </Box>
                    <Box className="cinema-photo-grid">
                        <CinemaPhoto image={cinemaPhotoOne} alt={t('Warmly lit cinema auditorium ready for a screening')} caption="Settle into your seat" />
                        <CinemaPhoto image={cinemaPhotoTwo} alt={t('Immersive movie scene lighting up the theater screen')} caption="Feel every moment" />
                        <CinemaPhoto image={cinemaPhotoThree} alt={t('Friends enjoying a movie together')} caption="Share a great story" />
                        <CinemaPhoto image={cinemaPhotoFour} alt={t('Audience watching a film in a full cinema')} caption="Make a night of it" />
                    </Box>
                </Container>
            </Box>}

            {!embedded && (
                <Box component="section" className="theaters-section" id="theaters" sx={{ py: 8, bgcolor: 'background.paper', borderTop: '1px solid', borderColor: 'divider' }}>
                    <Container maxWidth="xl">
                        <Box sx={{ mb: 4, display: 'flex', flexDirection: 'column', gap: 1 }}>
                            <Box sx={{ display: 'flex', alignItems: 'center', gap: 1, color: 'primary.main' }}>
                                <TheatersRoundedIcon />
                                <Typography className="eyebrow" sx={{ mb: 0 }}>{t('OUR CINEMA LOCATIONS')}</Typography>
                            </Box>
                            <Typography component="h2" className="section-title">
                                {t('Modern Theaters Across Rwanda')}
                            </Typography>
                            <Typography color="text.secondary" sx={{ maxWidth: 680, fontSize: '15px' }}>
                                {t('State-of-the-art auditoriums with Dolby Atmos surround sound, 4K laser projection, and luxury recliner seating.')}
                            </Typography>
                        </Box>

                        <Box sx={{ display: 'grid', gridTemplateColumns: { xs: '1fr', md: '1fr 1fr' }, gap: 3 }}>
                            {CINEMA_THEATERS.map((theater) => (
                                <Paper
                                    key={theater.name}
                                    elevation={0}
                                    sx={{
                                        p: 3,
                                        borderRadius: '16px',
                                        border: '1px solid',
                                        borderColor: 'divider',
                                        bgcolor: 'background.default',
                                        display: 'flex',
                                        flexDirection: 'column',
                                        justifyContent: 'space-between',
                                        transition: 'transform 0.2s ease, box-shadow 0.2s ease',
                                        '&:hover': {
                                            transform: 'translateY(-3px)',
                                            boxShadow: '0 8px 24px rgba(0,0,0,0.15)',
                                        },
                                    }}
                                >
                                    <Box sx={{ mb: 2 }}>
                                        <Box sx={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', mb: 1.5 }}>
                                            <Typography variant="h6" sx={{ fontWeight: 800 }}>
                                                {t(theater.name)}
                                            </Typography>
                                            <Chip
                                                icon={<PlaceRoundedIcon sx={{ fontSize: '14px !important' }} />}
                                                label={t(theater.city)}
                                                size="small"
                                                color="primary"
                                                variant="outlined"
                                                sx={{ fontWeight: 700 }}
                                            />
                                        </Box>
                                        <Typography variant="body2" color="text.secondary" sx={{ mb: 1 }}>
                                            📍 {t(theater.address)}
                                        </Typography>
                                        <Typography variant="body2" sx={{ fontWeight: 600, mb: 1.5 }}>
                                            🎬 {t(theater.screens)}
                                        </Typography>
                                        <Stack direction="row" spacing={0.75} flexWrap="wrap" useFlexGap>
                                            {theater.features.map((feature) => (
                                                <Chip
                                                    key={feature}
                                                    label={t(feature)}
                                                    size="small"
                                                    sx={{ fontSize: '11px', fontWeight: 600 }}
                                                />
                                            ))}
                                        </Stack>
                                    </Box>
                                    <Button
                                        variant="contained"
                                        color="primary"
                                        size="medium"
                                        onClick={() => {
                                            updateFilter('city', theater.city);
                                            const moviesEl = document.getElementById('movies');
                                            if (moviesEl) moviesEl.scrollIntoView({ behavior: 'smooth' });
                                        }}
                                        sx={{ fontWeight: 700, mt: 1 }}
                                    >
                                        {t('View Movies in')} {t(theater.city)}
                                    </Button>
                                </Paper>
                            ))}
                        </Box>
                    </Container>
                </Box>
            )}

            {!embedded && (
                <Box component="section" className="promotions-section" id="promotions" sx={{ py: 8, bgcolor: 'background.default', borderTop: '1px solid', borderColor: 'divider' }}>
                    <Container maxWidth="xl">
                        <Box sx={{ mb: 4, display: 'flex', flexDirection: 'column', gap: 1 }}>
                            <Box sx={{ display: 'flex', alignItems: 'center', gap: 1, color: 'primary.main' }}>
                                <LocalOfferRoundedIcon />
                                <Typography className="eyebrow" sx={{ mb: 0 }}>{t('SPECIAL OFFERS & DEALS')}</Typography>
                            </Box>
                            <Typography component="h2" className="section-title">
                                {t('Cinema Promotions & Discounts')}
                            </Typography>
                            <Typography color="text.secondary" sx={{ maxWidth: 680, fontSize: '15px' }}>
                                {t('Take advantage of our active coupon codes to enjoy significant discounts on your movie tickets!')}
                            </Typography>
                        </Box>

                        <Box sx={{ display: 'grid', gridTemplateColumns: { xs: '1fr', sm: '1fr 1fr', lg: '1fr 1fr 1fr 1fr' }, gap: 2.5 }}>
                            {CINEMA_PROMOTIONS.map((promo) => (
                                <Paper
                                    key={promo.code}
                                    elevation={0}
                                    sx={{
                                        p: 2.5,
                                        borderRadius: '16px',
                                        border: '1px solid',
                                        borderColor: 'divider',
                                        bgcolor: 'background.paper',
                                        display: 'flex',
                                        flexDirection: 'column',
                                        justifyContent: 'space-between',
                                    }}
                                >
                                    <Box sx={{ mb: 2 }}>
                                        <Box sx={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', mb: 1 }}>
                                            <Chip
                                                label={t(promo.badge)}
                                                size="small"
                                                color="primary"
                                                sx={{ fontWeight: 800, fontSize: '10.5px' }}
                                            />
                                            <Typography variant="h6" sx={{ fontWeight: 900, color: promo.color }}>
                                                {promo.discount}
                                            </Typography>
                                        </Box>
                                        <Typography variant="subtitle1" sx={{ fontWeight: 800, mb: 0.5 }}>
                                            {t(promo.title)}
                                        </Typography>
                                        <Typography variant="body2" color="text.secondary" sx={{ fontSize: '13px' }}>
                                            {t(promo.description)}
                                        </Typography>
                                    </Box>

                                    <Box sx={{ pt: 1.5, borderTop: '1px dashed', borderColor: 'divider' }}>
                                        <Typography variant="caption" color="text.secondary" sx={{ display: 'block', mb: 1 }}>
                                            {t(promo.validUntil)}
                                        </Typography>
                                        <Box sx={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', p: '6px 10px', bgcolor: 'action.hover', borderRadius: '10px' }}>
                                            <Typography variant="body2" sx={{ fontWeight: 800, fontFamily: 'monospace', color: 'primary.main', letterSpacing: 1 }}>
                                                {promo.code}
                                            </Typography>
                                            <Button
                                                size="small"
                                                variant={copiedPromo === promo.code ? 'contained' : 'outlined'}
                                                color={copiedPromo === promo.code ? 'success' : 'primary'}
                                                startIcon={copiedPromo === promo.code ? <CheckRoundedIcon /> : <ContentCopyRoundedIcon sx={{ fontSize: 14 }} />}
                                                onClick={() => {
                                                    if (navigator.clipboard) {
                                                        navigator.clipboard.writeText(promo.code).catch(() => {});
                                                    }
                                                    setCopiedPromo(promo.code);
                                                    setTimeout(() => setCopiedPromo(null), 2500);
                                                }}
                                                sx={{ fontSize: '11px', py: 0.2, px: 1 }}
                                            >
                                                {copiedPromo === promo.code ? 'Copied' : 'Copy'}
                                            </Button>
                                        </Box>
                                    </Box>
                                </Paper>
                            ))}
                        </Box>
                    </Container>
                </Box>
            )}
        </main>
    );
}

function MovieSearchForm({
    filters,
    options,
    onFilterChange,
    onSearch,
    onReset,
}: {
    filters: MovieFilters;
    options: CatalogFilters;
    onFilterChange: (field: keyof MovieFilters, value: string) => void;
    onSearch: (event: FormEvent<HTMLFormElement>) => void;
    onReset: () => void;
}) {
    const { t } = useLanguage();
    const availableTheaters = options.theaters.filter((theater) => !filters.city || theater.city === filters.city);

    return (
        <Box component="form" className="search-panel" onSubmit={onSearch}>
            <TextField
                label={t('Search movies')}
                placeholder={t('Movie title')}
                className="search-query"
                value={filters.q}
                onChange={(event) => onFilterChange('q', event.target.value)}
                InputProps={{
                    startAdornment: <InputAdornment position="start"><SearchRoundedIcon /></InputAdornment>,
                }}
            />
            <TextField
                label={t('City')}
                select
                value={filters.city}
                InputLabelProps={{ shrink: true }}
                onChange={(event) => onFilterChange('city', event.target.value)}
                InputProps={{
                    startAdornment: <InputAdornment position="start"><LocationOnOutlinedIcon /></InputAdornment>,
                }}
            >
                <MenuItem value="">{t('Any city')}</MenuItem>
                {options.cities.map((city) => <MenuItem key={city} value={city}>{city}</MenuItem>)}
            </TextField>
            <TextField
                label={t('Theater')}
                select
                value={filters.theater_id}
                InputLabelProps={{ shrink: true }}
                onChange={(event) => onFilterChange('theater_id', event.target.value)}
            >
                <MenuItem value="">{t('Any theater')}</MenuItem>
                {availableTheaters.map((theater) => (
                    <MenuItem key={theater.theater_id} value={String(theater.theater_id)}>
                        {theater.name}
                    </MenuItem>
                ))}
            </TextField>
            <TextField
                label={t('Genre')}
                select
                value={filters.genre}
                InputLabelProps={{ shrink: true }}
                onChange={(event) => onFilterChange('genre', event.target.value)}
            >
                <MenuItem value="">{t('Any genre')}</MenuItem>
                {options.genres.map((genre) => <MenuItem key={genre} value={genre}>{genre}</MenuItem>)}
            </TextField>
            <TextField
                label={t('Language')}
                select
                value={filters.language}
                InputLabelProps={{ shrink: true }}
                onChange={(event) => onFilterChange('language', event.target.value)}
            >
                <MenuItem value="">{t('Any language')}</MenuItem>
                {options.languages.map((language) => <MenuItem key={language} value={language}>{language}</MenuItem>)}
            </TextField>
            <TextField
                label={t('Show date')}
                type="date"
                value={filters.date}
                onChange={(event) => onFilterChange('date', event.target.value)}
                InputLabelProps={{ shrink: true }}
                inputProps={{ min: new Date().toISOString().slice(0, 10) }}
                InputProps={{
                    startAdornment: <InputAdornment position="start"><EventOutlinedIcon /></InputAdornment>,
                }}
            />
            <TextField
                label={t('Showtime')}
                select
                value={filters.time}
                InputLabelProps={{ shrink: true }}
                onChange={(event) => onFilterChange('time', event.target.value)}
            >
                <MenuItem value="">{t('Any time')}</MenuItem>
                {options.showtimes.map((time) => (
                    <MenuItem key={time} value={time}>{new Date(`2000-01-01T${time}`).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' })}</MenuItem>
                ))}
            </TextField>
            <Button type="submit" variant="contained" className="search-button" startIcon={<SearchRoundedIcon />}>
                {t('Search')}
            </Button>
            <Button type="button" variant="outlined" className="reset-button" onClick={onReset}>
                {t('Reset Filters')}
            </Button>
        </Box>
    );
}

function ChipLabel() {
    const { t } = useLanguage();
    return <span className="hero-label"><span /> {t('THE CINEMA EXPERIENCE, REIMAGINED')}</span>;
}

function Step({ number, title, text }: { number: string; title: string; text: string }) {
    const { t } = useLanguage();
    return (
        <Box className="step-card">
            <span className="step-number">{number}</span>
            <Typography component="h3">{t(title)}</Typography>
            <Typography color="text.secondary">{t(text)}</Typography>
        </Box>
    );
}

function CinemaPhoto({ image, alt, caption }: { image: string; alt: string; caption: string }) {
    const { t } = useLanguage();
    return (
        <Box component="figure" className="cinema-photo-card">
            <Box component="img" src={image} alt={t(alt)} className="cinema-photo-image" loading="lazy" />
            <Box component="figcaption" className="cinema-photo-caption">
                <Typography component="h3">{t(caption)}</Typography>
            </Box>
        </Box>
    );
}
