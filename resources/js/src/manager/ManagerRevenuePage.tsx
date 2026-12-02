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
import PaymentsRoundedIcon from '@mui/icons-material/PaymentsRounded';
import RefreshRoundedIcon from '@mui/icons-material/RefreshRounded';
import { getManagerRevenue } from '../services/manager';
import { getApiErrorMessage } from '../services/api';
import { formatCurrency, formatShowDate, formatShowTime } from '../utils/format';

export function ManagerRevenuePage() {
    const [payments, setPayments] = useState<any[]>([]);
    const [page, setPage] = useState(1);
    const [totalPages, setTotalPages] = useState(1);
    const [totalItems, setTotalItems] = useState(0);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');

    async function loadData(currentPage = 1) {
        setLoading(true);
        setError('');
        try {
            const res = await getManagerRevenue(currentPage);
            setPayments(res.data);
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
                    <Typography className="manager-eyebrow">FINANCIAL AUDIT</Typography>
                    <Typography component="h1" className="manager-page-title">Revenue Reports</Typography>
                    <Typography className="manager-page-caption">
                        Review customer admissions payments, payment channels, and transaction settlements.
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
                ) : payments.length === 0 ? (
                    <Box sx={{ textAlign: 'center', py: 6 }}>
                        <PaymentsRoundedIcon sx={{ fontSize: 48, color: '#64748b', mb: 1 }} />
                        <Typography variant="h6" color="text.secondary">No revenue transactions found</Typography>
                    </Box>
                ) : (
                    <>
                        <TableContainer>
                            <Table sx={{ minWidth: 650 }}>
                                <TableHead>
                                    <TableRow>
                                        <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>DATE</TableCell>
                                        <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>REFERENCE</TableCell>
                                        <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>CUSTOMER</TableCell>
                                        <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>MOVIE SCREENING</TableCell>
                                        <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>METHOD</TableCell>
                                        <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }} align="right">AMOUNT</TableCell>
                                    </TableRow>
                                </TableHead>
                                <TableBody>
                                    {payments.map((pmt) => (
                                        <TableRow key={pmt.payment_id} hover>
                                            <TableCell sx={{ color: '#e2e8f0' }}>
                                                {new Date(pmt.paid_at || pmt.created_at).toLocaleString()}
                                            </TableCell>
                                            <TableCell sx={{ color: 'text.primary', fontWeight: 700, fontFamily: 'monospace' }}>
                                                {pmt.payment_reference || `#${pmt.payment_id}`}
                                            </TableCell>
                                            <TableCell sx={{ color: '#cbd5e1' }}>
                                                {pmt.booking?.user?.name || 'Walk-in'}
                                            </TableCell>
                                            <TableCell sx={{ color: '#cbd5e1' }}>
                                                {pmt.booking?.show?.movie?.title || 'Admission'}
                                            </TableCell>
                                            <TableCell>
                                                <Chip
                                                    label={pmt.method}
                                                    size="small"
                                                    sx={{
                                                        textTransform: 'uppercase',
                                                        fontWeight: 700,
                                                        bgcolor: 'rgba(56, 189, 248, 0.15)',
                                                        color: '#38bdf8',
                                                    }}
                                                />
                                            </TableCell>
                                            <TableCell sx={{ color: '#34d399', fontWeight: 800, fontSize: '1.05rem' }} align="right">
                                                {formatCurrency(Number(pmt.amount))}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </TableContainer>

                        {totalPages > 1 && (
                            <Box sx={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', mt: 3, pt: 2, borderTop: '1px solid rgba(255,255,255,0.08)' }}>
                                <Typography variant="body2" sx={{ color: '#94a3b8' }}>
                                    Showing page {page} of {totalPages} ({totalItems} transactions)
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

