import { useEffect, useState } from 'react';
import {
    Alert,
    Box,
    Button,
    Chip,
    CircularProgress,
    Dialog,
    DialogActions,
    DialogContent,
    DialogTitle,
    Paper,
    Table,
    TableBody,
    TableCell,
    TableContainer,
    TableHead,
    TableRow,
    TextField,
    Typography,
} from '@mui/material';
import EventBusyRoundedIcon from '@mui/icons-material/EventBusyRounded';
import CheckCircleRoundedIcon from '@mui/icons-material/CheckCircleRounded';
import CancelRoundedIcon from '@mui/icons-material/CancelRounded';
import RefreshRoundedIcon from '@mui/icons-material/RefreshRounded';
import { getStaffCancellations, reviewStaffCancellation, StaffCancellationRequest } from '../services/staff';
import { getApiErrorMessage } from '../services/api';
import { formatCurrency, formatShowDate, formatShowTime } from '../utils/format';

export function StaffCancellationPage() {
    const [cancellations, setCancellations] = useState<StaffCancellationRequest[]>([]);
    const [loading, setLoading] = useState(true);
    const [dialogOpen, setDialogOpen] = useState(false);
    const [activeCancellation, setActiveCancellation] = useState<StaffCancellationRequest | null>(null);
    const [actionType, setActionType] = useState<'approve' | 'reject'>('approve');
    const [staffNote, setStaffNote] = useState('');
    const [submitting, setSubmitting] = useState(false);
    const [message, setMessage] = useState<{ text: string; severity: 'success' | 'error' } | null>(null);

    async function loadData() {
        setLoading(true);
        setMessage(null);
        try {
            const res = await getStaffCancellations();
            setCancellations(res.data);
        } catch (err) {
            setMessage({ text: getApiErrorMessage(err), severity: 'error' });
        } finally {
            setLoading(false);
        }
    }

    useEffect(() => {
        loadData();
    }, []);

    function openReviewModal(cancellation: StaffCancellationRequest, type: 'approve' | 'reject') {
        setActiveCancellation(cancellation);
        setActionType(type);
        setStaffNote('');
        setDialogOpen(true);
    }

    async function handleConfirmReview() {
        if (!activeCancellation) return;

        setSubmitting(true);
        try {
            await reviewStaffCancellation(activeCancellation.cancellation_id, actionType, staffNote);
            setMessage({
                text: `Cancellation #${activeCancellation.cancellation_id} successfully ${actionType === 'approve' ? 'approved' : 'rejected'}.`,
                severity: 'success',
            });
            setDialogOpen(false);
            loadData();
        } catch (err) {
            setMessage({ text: getApiErrorMessage(err), severity: 'error' });
        } finally {
            setSubmitting(false);
        }
    }

    return (
        <Box className="staff-content">
            <Box className="staff-page-heading">
                <Box>
                    <Typography className="staff-eyebrow">CUSTOMER EXCEPTIONS</Typography>
                    <Typography component="h1" className="staff-page-title">Cancellation Requests</Typography>
                    <Typography className="staff-page-caption">
                        Review customer cancellation requests, check policies, and approve seat release.
                    </Typography>
                </Box>
                <Button variant="outlined" startIcon={<RefreshRoundedIcon />} onClick={loadData}>
                    Refresh
                </Button>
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
                ) : cancellations.length === 0 ? (
                    <Box sx={{ textAlign: 'center', py: 6 }}>
                        <EventBusyRoundedIcon sx={{ fontSize: 48, color: '#64748b', mb: 1 }} />
                        <Typography variant="h6" color="text.secondary">No cancellation requests pending</Typography>
                        <Typography variant="body2" color="text.secondary">
                            When customers file exceptional cancellation requests, they will show up here for review.
                        </Typography>
                    </Box>
                ) : (
                    <TableContainer>
                        <Table sx={{ minWidth: 700 }}>
                            <TableHead>
                                <TableRow>
                                    <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>REQ #</TableCell>
                                    <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>BOOKING</TableCell>
                                    <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>CUSTOMER / SHOW</TableCell>
                                    <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>REASON</TableCell>
                                    <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>FEE & REFUND</TableCell>
                                    <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>STATUS</TableCell>
                                    <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }} align="right">ACTION</TableCell>
                                </TableRow>
                            </TableHead>
                            <TableBody>
                                {cancellations.map((item) => {
                                    const isPending = item.status === 'pending';

                                    return (
                                        <TableRow key={item.cancellation_id} hover>
                                            <TableCell sx={{ color: '#94a3b8', fontWeight: 700 }}>
                                                #{item.cancellation_id}
                                            </TableCell>
                                            <TableCell sx={{ color: 'text.primary', fontWeight: 700, fontFamily: 'monospace' }}>
                                                {item.booking?.booking_reference || `#${item.booking_id}`}
                                            </TableCell>
                                            <TableCell sx={{ color: '#e2e8f0' }}>
                                                <Typography variant="body2" sx={{ fontWeight: 600 }}>
                                                    {item.booking?.user?.name || 'Customer'}
                                                </Typography>
                                                <Typography variant="caption" sx={{ color: '#94a3b8' }}>
                                                    {item.booking?.show?.movie?.title || 'Screening'}
                                                </Typography>
                                            </TableCell>
                                            <TableCell sx={{ color: '#cbd5e1', maxWidth: 220 }}>
                                                <Typography variant="body2" noWrap title={item.reason || 'No reason provided'}>
                                                    {item.reason || 'No reason provided'}
                                                </Typography>
                                                <Typography variant="caption" sx={{ color: '#64748b' }}>
                                                    {new Date(item.created_at).toLocaleString()}
                                                </Typography>
                                            </TableCell>
                                            <TableCell sx={{ color: '#cbd5e1' }}>
                                                <Typography variant="body2">
                                                    Fee: {formatCurrency(Number(item.fee_amount))}
                                                </Typography>
                                                <Typography variant="body2" sx={{ color: '#34d399', fontWeight: 700 }}>
                                                    Refund: {formatCurrency(Number(item.refund_amount))}
                                                </Typography>
                                            </TableCell>
                                            <TableCell>
                                                <Chip
                                                    label={item.status}
                                                    size="small"
                                                    color={
                                                        item.status === 'processed'
                                                            ? 'success'
                                                            : item.status === 'rejected'
                                                            ? 'error'
                                                            : 'warning'
                                                    }
                                                    sx={{ fontWeight: 700, textTransform: 'capitalize' }}
                                                />
                                            </TableCell>
                                            <TableCell align="right">
                                                {isPending ? (
                                                    <Box sx={{ display: 'flex', gap: 1, justifyContent: 'flex-end' }}>
                                                        <Button
                                                            size="small"
                                                            variant="contained"
                                                            color="success"
                                                            onClick={() => openReviewModal(item, 'approve')}
                                                            startIcon={<CheckCircleRoundedIcon />}
                                                        >
                                                            Approve
                                                        </Button>
                                                        <Button
                                                            size="small"
                                                            variant="outlined"
                                                            color="error"
                                                            onClick={() => openReviewModal(item, 'reject')}
                                                            startIcon={<CancelRoundedIcon />}
                                                        >
                                                            Reject
                                                        </Button>
                                                    </Box>
                                                ) : (
                                                    <Typography variant="caption" sx={{ color: '#64748b' }}>
                                                        Closed
                                                    </Typography>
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

            {/* Review Dialog */}
            <Dialog open={dialogOpen} onClose={() => setDialogOpen(false)} maxWidth="sm" fullWidth>
                <DialogTitle sx={{ fontWeight: 800 }}>
                    {actionType === 'approve' ? 'Approve Cancellation Request' : 'Reject Cancellation Request'}
                </DialogTitle>
                <DialogContent>
                    <Typography variant="body2" sx={{ mb: 2, color: 'text.secondary' }}>
                        {actionType === 'approve'
                            ? `Approving will cancel Booking #${activeCancellation?.booking?.booking_reference}, release assigned auditorium seats back to available inventory, and issue policy refund.`
                            : 'Rejecting will maintain the customer booking and keep seats booked.'}
                    </Typography>
                    <TextField
                        fullWidth
                        label="Staff Review Note / Explanation"
                        multiline
                        rows={3}
                        value={staffNote}
                        onChange={(e) => setStaffNote(e.target.value)}
                        placeholder="Optional remarks regarding this exceptional decision..."
                    />
                </DialogContent>
                <DialogActions sx={{ p: 2.5 }}>
                    <Button onClick={() => setDialogOpen(false)} disabled={submitting}>
                        Cancel
                    </Button>
                    <Button
                        variant="contained"
                        color={actionType === 'approve' ? 'success' : 'error'}
                        onClick={handleConfirmReview}
                        disabled={submitting}
                        startIcon={submitting ? <CircularProgress size={16} color="inherit" /> : null}
                    >
                        {submitting ? 'Processing...' : actionType === 'approve' ? 'Confirm Approval' : 'Confirm Rejection'}
                    </Button>
                </DialogActions>
            </Dialog>
        </Box>
    );
}

