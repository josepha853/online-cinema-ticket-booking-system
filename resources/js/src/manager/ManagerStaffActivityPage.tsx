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
import BadgeRoundedIcon from '@mui/icons-material/BadgeRounded';
import RefreshRoundedIcon from '@mui/icons-material/RefreshRounded';
import { getManagerStaffActivity } from '../services/manager';
import { getApiErrorMessage } from '../services/api';

export function ManagerStaffActivityPage() {
    const [checkins, setCheckins] = useState<any[]>([]);
    const [page, setPage] = useState(1);
    const [totalPages, setTotalPages] = useState(1);
    const [totalItems, setTotalItems] = useState(0);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');

    async function loadData(currentPage = 1) {
        setLoading(true);
        setError('');
        try {
            const res = await getManagerStaffActivity(currentPage);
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
        <Box className="manager-content">
            <Box className="manager-page-heading">
                <Box>
                    <Typography className="manager-eyebrow">OPERATIONAL AUDIT</Typography>
                    <Typography component="h1" className="manager-page-title">Staff Activity Logs</Typography>
                    <Typography className="manager-page-caption">
                        Review tickets verified and check-in verifications handled by each cinema staff employee.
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
                ) : checkins.length === 0 ? (
                    <Box sx={{ textAlign: 'center', py: 6 }}>
                        <BadgeRoundedIcon sx={{ fontSize: 48, color: '#64748b', mb: 1 }} />
                        <Typography variant="h6" color="text.secondary">No staff check-in activity recorded</Typography>
                    </Box>
                ) : (
                    <>
                        <TableContainer>
                            <Table sx={{ minWidth: 650 }}>
                                <TableHead>
                                    <TableRow>
                                        <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>TIMESTAMP</TableCell>
                                        <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>STAFF MEMBER</TableCell>
                                        <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>MOVIE SCREENING</TableCell>
                                        <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>TICKET CODE</TableCell>
                                        <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>RESULT</TableCell>
                                    </TableRow>
                                </TableHead>
                                <TableBody>
                                    {checkins.map((item) => (
                                        <TableRow key={item.checkin_id} hover>
                                            <TableCell sx={{ color: '#e2e8f0' }}>
                                                {new Date(item.checked_in_at).toLocaleString()}
                                            </TableCell>
                                            <TableCell sx={{ color: 'text.primary', fontWeight: 700 }}>
                                                {item.staff?.name || 'Staff User'}
                                                <Typography variant="caption" display="block" sx={{ color: '#94a3b8' }}>
                                                    {item.staff?.email}
                                                </Typography>
                                            </TableCell>
                                            <TableCell sx={{ color: '#cbd5e1' }}>
                                                {item.ticket?.booking_item?.booking?.show?.movie?.title || 'Screening'}
                                            </TableCell>
                                            <TableCell sx={{ color: '#94a3b8', fontFamily: 'monospace' }}>
                                                {item.ticket?.ticket_code?.slice(0, 8)}...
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
                                    ))}
                                </TableBody>
                            </Table>
                        </TableContainer>

                        {totalPages > 1 && (
                            <Box sx={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', mt: 3, pt: 2, borderTop: '1px solid rgba(255,255,255,0.08)' }}>
                                <Typography variant="body2" sx={{ color: '#94a3b8' }}>
                                    Showing page {page} of {totalPages} ({totalItems} logs)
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

