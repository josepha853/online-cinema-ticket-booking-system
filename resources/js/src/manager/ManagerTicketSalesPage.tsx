import { useEffect, useState } from 'react';
import {
    Alert,
    Box,
    Button,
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
import ConfirmationNumberRoundedIcon from '@mui/icons-material/ConfirmationNumberRounded';
import RefreshRoundedIcon from '@mui/icons-material/RefreshRounded';
import { getManagerTicketSales } from '../services/manager';
import { getApiErrorMessage } from '../services/api';
import { formatCurrency, formatShowDate, formatShowTime } from '../utils/format';

export function ManagerTicketSalesPage() {
    const [sales, setSales] = useState<any[]>([]);
    const [page, setPage] = useState(1);
    const [totalPages, setTotalPages] = useState(1);
    const [totalItems, setTotalItems] = useState(0);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');

    async function loadData(currentPage = 1) {
        setLoading(true);
        setError('');
        try {
            const res = await getManagerTicketSales(currentPage);
            setSales(res.data);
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
                    <Typography className="manager-eyebrow">TICKETING PERFORMANCE</Typography>
                    <Typography component="h1" className="manager-page-title">Ticket Sales Report</Typography>
                    <Typography className="manager-page-caption">
                        Detailed breakdown of ticket sales volume and gross admission by movie screening.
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
                ) : sales.length === 0 ? (
                    <Box sx={{ textAlign: 'center', py: 6 }}>
                        <ConfirmationNumberRoundedIcon sx={{ fontSize: 48, color: '#64748b', mb: 1 }} />
                        <Typography variant="h6" color="text.secondary">No ticket sales records found</Typography>
                    </Box>
                ) : (
                    <>
                        <TableContainer>
                            <Table sx={{ minWidth: 650 }}>
                                <TableHead>
                                    <TableRow>
                                        <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>MOVIE TITLE</TableCell>
                                        <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>SCREENING TIME</TableCell>
                                        <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>AUDITORIUM</TableCell>
                                        <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>TICKETS SOLD</TableCell>
                                        <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }} align="right">GROSS SALES</TableCell>
                                    </TableRow>
                                </TableHead>
                                <TableBody>
                                    {sales.map((row, idx) => (
                                        <TableRow key={idx} hover>
                                            <TableCell sx={{ color: 'text.primary', fontWeight: 700 }}>
                                                {row.movie_title}
                                            </TableCell>
                                            <TableCell sx={{ color: '#e2e8f0' }}>
                                                {formatShowDate(row.show_date)} at {formatShowTime(row.start_time)}
                                            </TableCell>
                                            <TableCell sx={{ color: '#cbd5e1' }}>
                                                {row.auditorium_name}
                                            </TableCell>
                                            <TableCell sx={{ color: '#38bdf8', fontWeight: 700 }}>
                                                {row.tickets_sold} tickets
                                            </TableCell>
                                            <TableCell sx={{ color: '#34d399', fontWeight: 800 }} align="right">
                                                {formatCurrency(Number(row.total_sales))}
                                            </TableCell>
                                        </TableRow>
                                    ))}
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

