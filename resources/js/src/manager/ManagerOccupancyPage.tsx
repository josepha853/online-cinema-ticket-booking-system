import { useEffect, useState } from 'react';
import {
    Alert,
    Box,
    Button,
    CircularProgress,
    LinearProgress,
    Pagination,
    Paper,
    Table,
    TableBody,
    TableCell,
    TableContainer,
    TableHead,
    TableRow,
    Typography,
} from '@mui/material';
import EventSeatRoundedIcon from '@mui/icons-material/EventSeatRounded';
import RefreshRoundedIcon from '@mui/icons-material/RefreshRounded';
import { getManagerOccupancy } from '../services/manager';
import { getApiErrorMessage } from '../services/api';
import { formatShowDate, formatShowTime } from '../utils/format';

export function ManagerOccupancyPage() {
    const [shows, setShows] = useState<any[]>([]);
    const [page, setPage] = useState(1);
    const [totalPages, setTotalPages] = useState(1);
    const [totalItems, setTotalItems] = useState(0);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');

    async function loadData(currentPage = 1) {
        setLoading(true);
        setError('');
        try {
            const res = await getManagerOccupancy(currentPage);
            setShows(res.data);
            setTotalPages(res.meta.last_page);
            setTotalItems(res.meta.total);
            setPage(res.meta.current_page);
        } catch (err) {
            setError(getApiErrorMessage(err));
        } finally {
            setLoading(false);
        }
    }

    useEffect(() => {
        loadData(page);
    }, [page]);

    return (
        <Box className="manager-content">
            <Box className="manager-page-heading">
                <Box>
                    <Typography className="manager-eyebrow">CAPACITY UTILIZATION</Typography>
                    <Typography component="h1" className="manager-page-title">Auditorium Occupancy Reports</Typography>
                    <Typography className="manager-page-caption">
                        Monitor seat occupancy saturation, booked seats, and remaining capacity per screening.
                    </Typography>
                </Box>
                <Button variant="outlined" startIcon={<RefreshRoundedIcon />} onClick={() => loadData(page)}>
                    Refresh
                </Button>
            </Box>

            {error && <Alert severity="error" sx={{ mb: 3 }}>{error}</Alert>}

            <Paper className="manager-glass-card" elevation={0}>
                {loading ? (
                    <Box sx={{ display: 'flex', justifyContent: 'center', py: 6 }}>
                        <CircularProgress />
                    </Box>
                ) : shows.length === 0 ? (
                    <Box sx={{ textAlign: 'center', py: 6 }}>
                        <EventSeatRoundedIcon sx={{ fontSize: 48, color: '#64748b', mb: 1 }} />
                        <Typography variant="h6" color="text.secondary">No auditorium screenings found</Typography>
                    </Box>
                ) : (
                    <>
                        <TableContainer>
                            <Table sx={{ minWidth: 650 }}>
                                <TableHead>
                                    <TableRow>
                                        <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>MOVIE & SCREENING</TableCell>
                                        <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>AUDITORIUM</TableCell>
                                        <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>BOOKED SEATS</TableCell>
                                        <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>AVAILABLE SEATS</TableCell>
                                        <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>OCCUPANCY RATE</TableCell>
                                    </TableRow>
                                </TableHead>
                                <TableBody>
                                    {shows.map((show) => {
                                        const booked = Number(show.booked_seats || 0);
                                        const available = Number(show.available_seats || 0);
                                        const total = booked + available || Number(show.total_seats || 1);
                                        const rate = Math.round((booked / total) * 100);

                                        return (
                                            <TableRow key={show.show_id} hover>
                                                <TableCell sx={{ color: 'text.primary', fontWeight: 700 }}>
                                                    {show.movie?.title}
                                                    <Typography variant="caption" display="block" sx={{ color: '#94a3b8' }}>
                                                        {formatShowDate(show.show_date)} at {formatShowTime(show.start_time)}
                                                    </Typography>
                                                </TableCell>
                                                <TableCell sx={{ color: '#cbd5e1' }}>
                                                    {show.auditorium?.name || 'Main Hall'}
                                                </TableCell>
                                                <TableCell sx={{ color: '#38bdf8', fontWeight: 700 }}>
                                                    {booked} seats
                                                </TableCell>
                                                <TableCell sx={{ color: '#94a3b8' }}>
                                                    {available} seats
                                                </TableCell>
                                                <TableCell sx={{ minWidth: 160 }}>
                                                    <Box sx={{ display: 'flex', alignItems: 'center', gap: 1.5 }}>
                                                        <LinearProgress
                                                            variant="determinate"
                                                            value={rate}
                                                            sx={{
                                                                flexGrow: 1,
                                                                height: 8,
                                                                borderRadius: 4,
                                                                bgcolor: 'rgba(255,255,255,0.08)',
                                                                '& .MuiLinearProgress-bar': {
                                                                    bgcolor: rate > 75 ? '#ef4444' : rate > 40 ? '#f59e0b' : '#10b981',
                                                                },
                                                            }}
                                                        />
                                                        <Typography variant="body2" sx={{ fontWeight: 800, color: 'text.primary', minWidth: 36 }}>
                                                            {rate}%
                                                        </Typography>
                                                    </Box>
                                                </TableCell>
                                            </TableRow>
                                        );
                                    })}
                                </TableBody>
                            </Table>
                        </TableContainer>

                        {totalPages > 1 && (
                            <Box sx={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', mt: 3, pt: 2, borderTop: '1px solid rgba(255,255,255,0.08)' }}>
                                <Typography variant="body2" sx={{ color: '#94a3b8' }}>
                                    Showing page {page} of {totalPages} ({totalItems} shows)
                                </Typography>
                                <Pagination
                                    count={totalPages}
                                    page={page}
                                    onChange={(_, newPage) => setPage(newPage)}
                                    color="primary"
                                />
                            </Box>
                        )}
                    </>
                )}
            </Paper>
        </Box>
    );
}

