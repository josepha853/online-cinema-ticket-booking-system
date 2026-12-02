import { useEffect, useState } from 'react';
import {
    Alert,
    Box,
    Button,
    Chip,
    CircularProgress,
    FormControl,
    InputLabel,
    MenuItem,
    Paper,
    Select,
    Table,
    TableBody,
    TableCell,
    TableContainer,
    TableHead,
    TableRow,
    Typography,
} from '@mui/material';
import PaymentsRoundedIcon from '@mui/icons-material/PaymentsRounded';
import CheckCircleRoundedIcon from '@mui/icons-material/CheckCircleRounded';
import RefreshRoundedIcon from '@mui/icons-material/RefreshRounded';
import { collectStaffCash, getStaffCashCollections, StaffCashPayment } from '../services/staff';
import { getApiErrorMessage } from '../services/api';
import { formatCurrency, formatShowDate, formatShowTime } from '../utils/format';

export function StaffCashCollectionPage() {
    const [payments, setPayments] = useState<StaffCashPayment[]>([]);
    const [filterStatus, setFilterStatus] = useState<string>('pending');
    const [loading, setLoading] = useState(true);
    const [actionId, setActionId] = useState<number | null>(null);
    const [message, setMessage] = useState<{ text: string; severity: 'success' | 'error' } | null>(null);

    async function loadData(status = filterStatus) {
        setLoading(true);
        setMessage(null);
        try {
            const res = await getStaffCashCollections(status || undefined);
            setPayments(res.data);
        } catch (err) {
            setMessage({ text: getApiErrorMessage(err), severity: 'error' });
        } finally {
            setLoading(false);
        }
    }

    useEffect(() => {
        loadData(filterStatus);
    }, [filterStatus]);

    async function handleCollect(paymentId: number) {
        setActionId(paymentId);
        setMessage(null);
        try {
            const updated = await collectStaffCash(paymentId);
            setMessage({
                text: `Successfully collected cash of ${formatCurrency(Number(updated.amount))} for booking #${updated.booking?.booking_reference || updated.booking_id}!`,
                severity: 'success',
            });
            // Update local list
            setPayments((prev) =>
                prev.map((p) => (p.payment_id === paymentId ? { ...p, status: 'paid', paid_at: new Date().toISOString() } : p))
            );
        } catch (err) {
            setMessage({ text: getApiErrorMessage(err), severity: 'error' });
        } finally {
            setActionId(null);
        }
    }

    return (
        <Box className="staff-content">
            <Box className="staff-page-heading">
                <Box>
                    <Typography className="staff-eyebrow">COUNTER OPERATIONS</Typography>
                    <Typography component="h1" className="staff-page-title">Cash Payment Collection</Typography>
                    <Typography className="staff-page-caption">
                        Collect physical cash for orders set as cash-on-pickup and issue ticket confirmation.
                    </Typography>
                </Box>
                <Box sx={{ display: 'flex', gap: 2, alignItems: 'center' }}>
                    <FormControl size="small" sx={{ minWidth: 150 }}>
                        <InputLabel id="filter-status-label" shrink>Payment Status</InputLabel>
                        <Select
                            labelId="filter-status-label"
                            value={filterStatus}
                            label="Payment Status"
                            onChange={(e) => setFilterStatus(e.target.value)}
                        >
                            <MenuItem value="">All Cash Orders</MenuItem>
                            <MenuItem value="pending">Pending Collection</MenuItem>
                            <MenuItem value="paid">Already Collected</MenuItem>
                        </Select>
                    </FormControl>
                    <Button variant="outlined" startIcon={<RefreshRoundedIcon />} onClick={() => loadData()}>
                        Refresh
                    </Button>
                </Box>
            </Box>

            {message && (
                <Alert severity={message.severity} className="staff-alert" sx={{ borderRadius: 3 }}>
                    {message.text}
                </Alert>
            )}

            <Paper className="staff-glass-card" elevation={0}>
                {loading ? (
                    <Box sx={{ display: 'flex', justifyContent: 'center', py: 6 }}>
                        <CircularProgress />
                    </Box>
                ) : payments.length === 0 ? (
                    <Box sx={{ textAlign: 'center', py: 6 }}>
                        <PaymentsRoundedIcon sx={{ fontSize: 48, color: '#64748b', mb: 1 }} />
                        <Typography variant="h6" color="text.secondary">No cash payments found</Typography>
                        <Typography variant="body2" color="text.secondary">
                            Customers who choose Cash on Pickup at the box office will appear here.
                        </Typography>
                    </Box>
                ) : (
                    <TableContainer>
                        <Table sx={{ minWidth: 700 }}>
                            <TableHead>
                                <TableRow>
                                    <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>REFERENCE</TableCell>
                                    <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>CUSTOMER</TableCell>
                                    <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>SCREENING</TableCell>
                                    <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>AMOUNT</TableCell>
                                    <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>STATUS</TableCell>
                                    <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }} align="right">ACTION</TableCell>
                                </TableRow>
                            </TableHead>
                            <TableBody>
                                {payments.map((pmt) => {
                                    const isPaid = pmt.status === 'paid';
                                    const isActioning = actionId === pmt.payment_id;

                                    return (
                                        <TableRow key={pmt.payment_id} hover>
                                            <TableCell sx={{ color: 'text.primary', fontWeight: 700, fontFamily: 'monospace' }}>
                                                {pmt.booking?.booking_reference || `#${pmt.booking_id}`}
                                            </TableCell>
                                            <TableCell sx={{ color: '#e2e8f0' }}>
                                                <Typography variant="body2" sx={{ fontWeight: 600 }}>
                                                    {pmt.booking?.user?.name || 'Walk-in Customer'}
                                                </Typography>
                                                <Typography variant="caption" sx={{ color: '#94a3b8' }}>
                                                    {pmt.booking?.user?.phone || pmt.booking?.user?.email || '—'}
                                                </Typography>
                                            </TableCell>
                                            <TableCell sx={{ color: '#cbd5e1' }}>
                                                {pmt.booking?.show?.movie?.title ? (
                                                    <>
                                                        <Typography variant="body2" sx={{ fontWeight: 600 }}>
                                                            {pmt.booking.show.movie.title}
                                                        </Typography>
                                                        <Typography variant="caption" sx={{ color: '#94a3b8' }}>
                                                            {formatShowDate(pmt.booking.show.show_date)} {formatShowTime(pmt.booking.show.start_time)}
                                                        </Typography>
                                                    </>
                                                ) : 'General Admission'}
                                            </TableCell>
                                            <TableCell sx={{ color: '#f43f5e', fontWeight: 800, fontSize: '1.05rem' }}>
                                                {formatCurrency(Number(pmt.amount))}
                                            </TableCell>
                                            <TableCell>
                                                <Chip
                                                    label={isPaid ? 'Collected' : 'Pending Payment'}
                                                    size="small"
                                                    color={isPaid ? 'success' : 'warning'}
                                                    sx={{ fontWeight: 700 }}
                                                />
                                            </TableCell>
                                            <TableCell align="right">
                                                {isPaid ? (
                                                    <Box sx={{ display: 'inline-flex', alignItems: 'center', gap: 0.5, color: '#10b981' }}>
                                                        <CheckCircleRoundedIcon fontSize="small" />
                                                        <Typography variant="caption" sx={{ fontWeight: 700 }}>Received</Typography>
                                                    </Box>
                                                ) : (
                                                    <Button
                                                        variant="contained"
                                                        size="small"
                                                        color="success"
                                                        disabled={isActioning}
                                                        onClick={() => handleCollect(pmt.payment_id)}
                                                        startIcon={isActioning ? <CircularProgress size={16} color="inherit" /> : <PaymentsRoundedIcon />}
                                                        sx={{ fontWeight: 700 }}
                                                    >
                                                        {isActioning ? 'Recording...' : 'Collect Cash'}
                                                    </Button>
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    );
                                })}
                            </TableBody>
                        </Table>
                    </TableContainer>
                )}
            </Paper>
        </Box>
    );
}

