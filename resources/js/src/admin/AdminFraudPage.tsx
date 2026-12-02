import { useCallback, useEffect, useState } from 'react';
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
    MenuItem,
    Pagination,
    Paper,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableRow,
    TextField,
    Typography,
} from '@mui/material';
import { api, getApiErrorMessage, getApiValidationErrors } from '../services/api';

interface FraudRecord {
    flag_id: number;
    user_id: number;
    booking_id: number | null;
    flag_type: string;
    description: string;
    status: 'open' | 'investigating' | 'resolved' | 'dismissed';
    review_notes?: string | null;
    created_at: string;
    user?: { name?: string; email?: string };
    booking?: { booking_reference?: string };
}

interface FraudResponse {
    data: FraudRecord[];
    meta: { last_page: number; total: number };
}

const statuses = [
    ['open', 'Open'],
    ['investigating', 'Investigating'],
    ['resolved', 'Resolved'],
    ['dismissed', 'Dismissed'],
];

export function AdminFraudPage() {
    const [rows, setRows] = useState<FraudRecord[]>([]);
    const [statusFilter, setStatusFilter] = useState('');
    const [page, setPage] = useState(1);
    const [lastPage, setLastPage] = useState(1);
    const [total, setTotal] = useState(0);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [review, setReview] = useState<FraudRecord | null>(null);
    const [reviewStatus, setReviewStatus] = useState<FraudRecord['status']>('investigating');
    const [reviewNotes, setReviewNotes] = useState('');
    const [fieldError, setFieldError] = useState('');
    const [saving, setSaving] = useState(false);
    const [notice, setNotice] = useState('');

    const loadFlags = useCallback(async () => {
        setLoading(true);
        setError('');
        try {
            const response = await api.get<FraudResponse>('/admin/fraud-flags', {
                params: { page, per_page: 20, ...(statusFilter ? { status: statusFilter } : {}) },
            });
            setRows(response.data.data);
            setLastPage(response.data.meta.last_page);
            setTotal(response.data.meta.total);
        } catch (requestError) {
            setError(getApiErrorMessage(requestError));
        } finally {
            setLoading(false);
        }
    }, [page, statusFilter]);

    useEffect(() => {
        void loadFlags();
    }, [loadFlags]);

    function openReview(flag: FraudRecord) {
        setReview(flag);
        setReviewStatus(flag.status === 'open' ? 'investigating' : flag.status);
        setReviewNotes(flag.review_notes ?? '');
        setFieldError('');
    }

    async function saveReview() {
        if (!review) {
            return;
        }
        setSaving(true);
        setError('');
        setFieldError('');
        try {
            const response = await api.patch(`/admin/fraud-flags/${review.flag_id}`, {
                status: reviewStatus,
                review_notes: reviewNotes,
            });
            setNotice(response.data.message ?? 'Fraud signal review saved.');
            setReview(null);
            await loadFlags();
        } catch (requestError) {
            setFieldError(getApiValidationErrors(requestError).review_notes ?? getApiErrorMessage(requestError));
        } finally {
            setSaving(false);
        }
    }

    return (
        <Box className="admin-content">
            <Box className="admin-page-heading">
                <Box>
                    <Typography className="eyebrow">RISK AND TRUST</Typography>
                    <Typography component="h1" className="admin-page-title">Fraud review</Typography>
                    <Typography className="admin-page-caption">Investigate flagged activity and record a review decision.</Typography>
                </Box>
                <Chip label={`${total} signals`} className="review-total-chip" />
            </Box>

            {error && <Alert severity="error" className="admin-alert">{error}</Alert>}
            <Paper className="admin-filter-card" elevation={0}>
                <TextField
                    select
                    label="Signal status"
                    size="small"
                    value={statusFilter}
                    InputLabelProps={{ shrink: true }}
                    onChange={(event) => {
                        setStatusFilter(event.target.value);
                        setPage(1);
                    }}
                    className="fraud-status-filter"
                >
                    <MenuItem value="">All statuses</MenuItem>
                    {statuses.map(([value, label]) => <MenuItem value={value} key={value}>{label}</MenuItem>)}
                </TextField>
            </Paper>

            <Paper className="admin-table-card" elevation={0}>
                {loading ? (
                    <Box className="admin-loading"><CircularProgress /></Box>
                ) : (
                    <Box className="admin-table-scroll">
                        <Table size="small">
                            <TableHead>
                                <TableRow>
                                    <TableCell>Signal</TableCell>
                                    <TableCell>Customer / booking</TableCell>
                                    <TableCell>Description</TableCell>
                                    <TableCell>Status</TableCell>
                                    <TableCell>Created</TableCell>
                                    <TableCell align="right">Review</TableCell>
                                </TableRow>
                            </TableHead>
                            <TableBody>
                                {rows.map((flag) => (
                                    <TableRow hover key={flag.flag_id}>
                                        <TableCell>
                                            <Typography className="table-main-cell">{flag.flag_type}</Typography>
                                            <Typography variant="caption" color="text.secondary">#{flag.flag_id}</Typography>
                                        </TableCell>
                                        <TableCell>
                                            <Typography className="table-main-cell">{flag.user?.name ?? `User ${flag.user_id}`}</Typography>
                                            <Typography variant="caption" color="text.secondary">
                                                {flag.booking?.booking_reference ?? (flag.booking_id ? `Booking ${flag.booking_id}` : 'No booking')}
                                            </Typography>
                                        </TableCell>
                                        <TableCell className="admin-table-value">{flag.description}</TableCell>
                                        <TableCell><Chip size="small" label={flag.status} className={`status-chip status-${flag.status}`} /></TableCell>
                                        <TableCell>{new Date(flag.created_at).toLocaleDateString()}</TableCell>
                                        <TableCell align="right">
                                            <Button size="small" variant="outlined" onClick={() => openReview(flag)}>Review</Button>
                                        </TableCell>
                                    </TableRow>
                                ))}
                                {rows.length === 0 && (
                                    <TableRow><TableCell colSpan={6}><Typography className="admin-empty-row">No fraud signals match this filter.</Typography></TableCell></TableRow>
                                )}
                            </TableBody>
                        </Table>
                    </Box>
                )}
                {!loading && lastPage > 1 && <Box className="admin-pagination"><Pagination count={lastPage} page={page} onChange={(_, nextPage) => setPage(nextPage)} /></Box>}
            </Paper>

            <Dialog open={Boolean(review)} onClose={() => !saving && setReview(null)} fullWidth maxWidth="sm">
                <DialogTitle>Review fraud signal #{review?.flag_id}</DialogTitle>
                <DialogContent className="review-dialog-content">
                    {review && <Alert severity="info">{review.description}</Alert>}
                    <TextField select label="Decision" value={reviewStatus} onChange={(event) => setReviewStatus(event.target.value as FraudRecord['status'])}>
                        {statuses.map(([value, label]) => <MenuItem value={value} key={value}>{label}</MenuItem>)}
                    </TextField>
                    <TextField
                        label="Review notes"
                        multiline
                        minRows={4}
                        value={reviewNotes}
                        onChange={(event) => setReviewNotes(event.target.value)}
                        required
                        error={Boolean(fieldError)}
                        helperText={fieldError || 'Required, 3 to 2,000 characters.'}
                    />
                </DialogContent>
                <DialogActions>
                    <Button onClick={() => setReview(null)} disabled={saving}>Cancel</Button>
                    <Button variant="contained" onClick={() => void saveReview()} disabled={saving}>
                        {saving ? 'Saving…' : 'Save review'}
                    </Button>
                </DialogActions>
            </Dialog>
            {notice && <Alert severity="success" className="floating-admin-notice" onClose={() => setNotice('')}>{notice}</Alert>}
        </Box>
    );
}
