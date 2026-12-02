import { useEffect, useState } from 'react';
import {
    Alert,
    Box,
    Button,
    Chip,
    CircularProgress,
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
import HistoryRoundedIcon from '@mui/icons-material/HistoryRounded';
import RefreshRoundedIcon from '@mui/icons-material/RefreshRounded';
import { getStaffCheckIns, StaffCheckIn } from '../services/staff';
import { getApiErrorMessage } from '../services/api';
import { formatShowDate, formatShowTime } from '../utils/format';

export function StaffCheckInHistoryPage() {
    const [checkins, setCheckins] = useState<StaffCheckIn[]>([]);
    const [page, setPage] = useState(1);
    const [totalPages, setTotalPages] = useState(1);
    const [totalItems, setTotalItems] = useState(0);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');

    async function loadData(currentPage = 1) {
        setLoading(true);
        setError('');
        try {
            const res = await getStaffCheckIns(currentPage);
            setCheckins(res.data);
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
        <Box className="staff-content">
            <Box className="staff-page-heading">
                <Box>
                    <Typography className="staff-eyebrow">AUDIT & RECORDS</Typography>
                    <Typography component="h1" className="staff-page-title">Check-in History</Typography>
                    <Typography className="staff-page-caption">
                        Review all ticket scans and verify entry logs processed under your staff credentials.
                    </Typography>
                </Box>
                <Button
                    variant="outlined"
                    startIcon={<RefreshRoundedIcon />}
                    onClick={() => loadData(page)}
                    disabled={loading}
                >
                    Refresh
                </Button>
            </Box>

            {error && <Alert severity="error" className="staff-alert">{error}</Alert>}

            <Paper className="staff-glass-card" elevation={0}>
                {loading ? (
                    <Box sx={{ display: 'flex', justifyContent: 'center', py: 6 }}>
                        <CircularProgress />
                    </Box>
                ) : checkins.length === 0 ? (
                    <Box sx={{ textAlign: 'center', py: 6 }}>
                        <HistoryRoundedIcon sx={{ fontSize: 48, color: '#64748b', mb: 1 }} />
                        <Typography variant="h6" color="text.secondary">No check-in records found</Typography>
                        <Typography variant="body2" color="text.secondary">
                            Tickets you verify and check in will appear here.
                        </Typography>
                    </Box>
                ) : (
                    <>
                        <TableContainer>
                            <Table sx={{ minWidth: 650 }}>
                                <TableHead>
                                    <TableRow>
                                        <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>CHECK-IN TIME</TableCell>
                                        <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>MOVIE / SHOW</TableCell>
                                        <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>TICKET CODE</TableCell>
                                        <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>SEAT</TableCell>
                                        <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>STATUS</TableCell>
                                    </TableRow>
                                </TableHead>
                                <TableBody>
                                    {checkins.map((item) => {
                                        const movie = item.ticket?.booking_item?.booking?.show?.movie?.title ?? 'Cinema Feature';
                                        const seat = item.ticket?.booking_item?.show_seat?.seat;
                                        const seatLabel = seat ? `Row ${seat.row_label}-${seat.seat_number}` : 'Unreserved';

                                        return (
                                            <TableRow key={item.checkin_id} hover>
                                                <TableCell sx={{ color: '#e2e8f0' }}>
                                                    {new Date(item.checked_in_at).toLocaleString()}
                                                </TableCell>
                                                <TableCell sx={{ color: 'text.primary', fontWeight: 600 }}>
                                                    {movie}
                                                </TableCell>
                                                <TableCell sx={{ color: '#94a3b8', fontFamily: 'monospace' }}>
                                                    {item.ticket?.ticket_code?.slice(0, 8)}...
                                                </TableCell>
                                                <TableCell sx={{ color: '#cbd5e1' }}>
                                                    {seatLabel}
                                                </TableCell>
                                                <TableCell>
                                                    <Chip
                                                        label={item.result}
                                                        size="small"
                                                        color={item.result === 'accepted' ? 'success' : 'error'}
                                                        sx={{ fontWeight: 700, textTransform: 'capitalize' }}
                                                    />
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
                                    Showing page {page} of {totalPages} ({totalItems} records)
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

