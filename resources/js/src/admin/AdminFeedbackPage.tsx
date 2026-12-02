import { useCallback, useEffect, useState } from 'react';
import {
    Alert,
    Box,
    Button,
    Chip,
    CircularProgress,
    MenuItem,
    Paper,
    Pagination,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableRow,
    TextField,
    Typography,
} from '@mui/material';
import { api, getApiErrorMessage } from '../services/api';

interface FeedbackRecord {
    feedback_id: number;
    rating: number;
    comment: string | null;
    status: 'pending' | 'approved' | 'rejected';
    created_at: string;
    user?: { name?: string };
    show?: { show_date?: string; movie?: { title?: string } };
}

interface FeedbackResponse {
    data: FeedbackRecord[];
    meta: { last_page: number; total: number };
}

const moderationStatuses: FeedbackRecord['status'][] = ['pending', 'approved', 'rejected'];

export function AdminFeedbackPage() {
    const [rows, setRows] = useState<FeedbackRecord[]>([]);
    const [statusFilter, setStatusFilter] = useState('');
    const [page, setPage] = useState(1);
    const [lastPage, setLastPage] = useState(1);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [savingId, setSavingId] = useState<number | null>(null);
    const [notice, setNotice] = useState('');

    const loadFeedback = useCallback(async () => {
        setLoading(true);
        setError('');
        try {
            const response = await api.get<FeedbackResponse>('/admin/feedback', {
                params: { page, per_page: 20, ...(statusFilter ? { status: statusFilter } : {}) },
            });
            setRows(response.data.data);
            setLastPage(response.data.meta.last_page);
        } catch (requestError) {
            setError(getApiErrorMessage(requestError));
        } finally {
            setLoading(false);
        }
    }, [page, statusFilter]);

    useEffect(() => {
        void loadFeedback();
    }, [loadFeedback]);

    async function updateStatus(feedback: FeedbackRecord, status: FeedbackRecord['status']) {
        setSavingId(feedback.feedback_id);
        setError('');
        try {
            const response = await api.patch(`/admin/feedback/${feedback.feedback_id}`, { status });
            setNotice(response.data.message ?? 'Feedback moderation saved.');
            await loadFeedback();
        } catch (requestError) {
            setError(getApiErrorMessage(requestError));
        } finally {
            setSavingId(null);
        }
    }

    return (
        <Box className="admin-content">
            <Box className="admin-page-heading">
                <Box>
                    <Typography className="eyebrow">CUSTOMER VOICE</Typography>
                    <Typography component="h1" className="admin-page-title">Feedback moderation</Typography>
                    <Typography className="admin-page-caption">Review ratings and publish or reject submitted feedback.</Typography>
                </Box>
            </Box>

            {error && <Alert severity="error" className="admin-alert">{error}</Alert>}
            <Paper className="admin-filter-card" elevation={0}>
                <TextField
                    select
                    label="Feedback status"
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
                    {moderationStatuses.map((status) => <MenuItem value={status} key={status}>{status}</MenuItem>)}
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
                                    <TableCell>Customer</TableCell>
                                    <TableCell>Movie / show</TableCell>
                                    <TableCell>Rating</TableCell>
                                    <TableCell>Comment</TableCell>
                                    <TableCell>Status</TableCell>
                                    <TableCell align="right">Moderate</TableCell>
                                </TableRow>
                            </TableHead>
                            <TableBody>
                                {rows.map((feedback) => (
                                    <TableRow hover key={feedback.feedback_id}>
                                        <TableCell>
                                            <Typography className="table-main-cell">{feedback.user?.name ?? 'Unknown user'}</Typography>
                                            <Typography variant="caption" color="text.secondary">#{feedback.feedback_id}</Typography>
                                        </TableCell>
                                        <TableCell>
                                            <Typography className="table-main-cell">{feedback.show?.movie?.title ?? 'Movie'}</Typography>
                                            <Typography variant="caption" color="text.secondary">{feedback.show?.show_date ?? '—'}</Typography>
                                        </TableCell>
                                        <TableCell><span className="feedback-rating">{'★'.repeat(Math.max(0, Math.min(5, feedback.rating)))}</span> {feedback.rating}/5</TableCell>
                                        <TableCell className="admin-table-value feedback-comment">{feedback.comment || 'No comment provided'}</TableCell>
                                        <TableCell><Chip size="small" label={feedback.status} className={`status-chip status-${feedback.status}`} /></TableCell>
                                        <TableCell align="right">
                                            <Box className="feedback-actions">
                                                <TextField
                                                    select
                                                    size="small"
                                                    value={feedback.status}
                                                    InputLabelProps={{ shrink: true }}
                                                    aria-label={`Set feedback ${feedback.feedback_id} status`}
                                                    onChange={(event) => void updateStatus(feedback, event.target.value as FeedbackRecord['status'])}
                                                    disabled={savingId === feedback.feedback_id}
                                                >
                                                    {moderationStatuses.map((status) => <MenuItem value={status} key={status}>{status}</MenuItem>)}
                                                </TextField>
                                                {savingId === feedback.feedback_id && <CircularProgress size={16} />}
                                            </Box>
                                        </TableCell>
                                    </TableRow>
                                ))}
                                {rows.length === 0 && <TableRow><TableCell colSpan={6}><Typography className="admin-empty-row">No feedback matches this filter.</Typography></TableCell></TableRow>}
                            </TableBody>
                        </Table>
                    </Box>
                )}
                {!loading && lastPage > 1 && <Box className="admin-pagination"><Pagination count={lastPage} page={page} onChange={(_, nextPage) => setPage(nextPage)} /></Box>}
            </Paper>
            {notice && <Alert severity="success" className="floating-admin-notice" onClose={() => setNotice('')}>{notice}</Alert>}
        </Box>
    );
}
