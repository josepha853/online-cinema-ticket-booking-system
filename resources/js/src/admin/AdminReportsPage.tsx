import { useCallback, useEffect, useMemo, useState } from 'react';
import {
    Alert,
    Box,
    Button,
    CircularProgress,
    MenuItem,
    Paper,
    Pagination,
    Stack,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableRow,
    TextField,
    Typography,
} from '@mui/material';
import DownloadRoundedIcon from '@mui/icons-material/DownloadRounded';
import { api, getApiErrorMessage } from '../services/api';

const reports = [
    ['daily-ticket-sales', 'Daily ticket sales'],
    ['revenue-analysis', 'Revenue analysis'],
    ['theater-performance', 'Theater performance'],
    ['show-occupancy', 'Show occupancy'],
    ['movie-ranking', 'Movie ranking'],
    ['ticket-category-analysis', 'Ticket category analysis'],
    ['cancellation-analysis', 'Cancellation analysis'],
    ['refund-summary', 'Refund summary'],
    ['loyalty-program', 'Loyalty program'],
    ['feedback-ratings', 'Feedback ratings'],
    ['staff-check-in-activity', 'Staff check-in activity'],
    ['fraud-monitoring', 'Fraud monitoring'],
    ['audit-trail', 'Audit trail'],
];

type ReportRow = Record<string, unknown>;

interface ReportResponse {
    data: ReportRow[];
    meta: { current_page: number; last_page: number; total: number };
}

function labelFor(column: string) {
    return column.replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());
}

function valueFor(value: unknown) {
    if (value === null || value === undefined || value === '') {
        return '—';
    }
    if (typeof value === 'object') {
        return JSON.stringify(value);
    }
    return String(value);
}

export function AdminReportsPage() {
    const [report, setReport] = useState('daily-ticket-sales');
    const [filters, setFilters] = useState({ from: '', to: '', city: '' });
    const [page, setPage] = useState(1);
    const [rows, setRows] = useState<ReportRow[]>([]);
    const [columns, setColumns] = useState<string[]>([]);
    const [lastPage, setLastPage] = useState(1);
    const [total, setTotal] = useState(0);
    const [loading, setLoading] = useState(false);
    const [exporting, setExporting] = useState<'csv' | 'pdf' | null>(null);
    const [error, setError] = useState('');

    const queryParams = useMemo(() => ({
        ...Object.fromEntries(Object.entries(filters).filter(([, value]) => value !== '')),
        per_page: 25,
        page,
    }), [filters, page]);

    const loadReport = useCallback(async () => {
        setLoading(true);
        setError('');
        try {
            const response = await api.get<ReportResponse>(`/admin/reports/${report}`, { params: queryParams });
            setRows(response.data.data);
            setColumns(response.data.data.length > 0 ? Object.keys(response.data.data[0]) : []);
            setLastPage(response.data.meta.last_page);
            setTotal(response.data.meta.total);
        } catch (requestError) {
            setRows([]);
            setColumns([]);
            setError(getApiErrorMessage(requestError));
        } finally {
            setLoading(false);
        }
    }, [queryParams, report]);

    useEffect(() => {
        void loadReport();
    }, [loadReport]);

    function updateFilter(name: keyof typeof filters, value: string) {
        setFilters((current) => ({ ...current, [name]: value }));
        setPage(1);
    }

    async function exportReport(format: 'csv' | 'pdf') {
        setExporting(format);
        setError('');
        try {
            const response = await api.get(`/admin/reports/${report}/export`, {
                params: { ...queryParams, format },
                responseType: 'blob',
            });
            const blobUrl = URL.createObjectURL(new Blob([response.data]));
            const link = document.createElement('a');
            link.href = blobUrl;
            link.download = `${report}.${format}`;
            document.body.appendChild(link);
            link.click();
            link.remove();
            URL.revokeObjectURL(blobUrl);
        } catch (requestError) {
            setError(getApiErrorMessage(requestError));
        } finally {
            setExporting(null);
        }
    }

    const selectedReport = reports.find(([value]) => value === report)?.[1] ?? 'Report';

    return (
        <Box className="admin-content">
            <Box className="admin-page-heading">
                <Box>
                    <Typography className="eyebrow">INSIGHTS AND ACTIVITY</Typography>
                    <Typography component="h1" className="admin-page-title">Reports</Typography>
                    <Typography className="admin-page-caption">Review operational data or export a filtered report.</Typography>
                </Box>
            </Box>

            {error && <Alert severity="error" className="admin-alert">{error}</Alert>}

            <Paper className="admin-filter-card" elevation={0}>
                <Box className="admin-filter-grid">
                    <TextField
                        select
                        label="Report"
                        value={report}
                        InputLabelProps={{ shrink: true }}
                        onChange={(event) => {
                            setReport(event.target.value);
                            setPage(1);
                        }}
                    >
                        {reports.map(([value, label]) => <MenuItem key={value} value={value}>{label}</MenuItem>)}
                    </TextField>
                    <TextField
                        label="From"
                        type="date"
                        value={filters.from}
                        onChange={(event) => updateFilter('from', event.target.value)}
                        InputLabelProps={{ shrink: true }}
                    />
                    <TextField
                        label="To"
                        type="date"
                        value={filters.to}
                        onChange={(event) => updateFilter('to', event.target.value)}
                        InputLabelProps={{ shrink: true }}
                    />
                    <TextField
                        label="City"
                        value={filters.city}
                        onChange={(event) => updateFilter('city', event.target.value)}
                    />
                    <Button variant="contained" onClick={() => void loadReport()} disabled={loading}>
                        {loading ? 'Loading…' : 'Apply filters'}
                    </Button>
                </Box>
                <Stack direction="row" spacing={1} className="report-export-actions">
                    <Button variant="outlined" startIcon={<DownloadRoundedIcon />} onClick={() => void exportReport('csv')} disabled={Boolean(exporting)}>
                        {exporting === 'csv' ? 'Preparing…' : 'Export CSV'}
                    </Button>
                    <Button variant="outlined" startIcon={<DownloadRoundedIcon />} onClick={() => void exportReport('pdf')} disabled={Boolean(exporting)}>
                        {exporting === 'pdf' ? 'Preparing…' : 'Export PDF'}
                    </Button>
                </Stack>
            </Paper>

            <Paper className="admin-table-card" elevation={0}>
                <Box className="admin-table-toolbar">
                    <Box>
                        <Typography className="admin-table-title">{selectedReport}</Typography>
                        <Typography variant="body2" color="text.secondary">{total.toLocaleString()} matching records</Typography>
                    </Box>
                    {loading && <CircularProgress size={22} />}
                </Box>
                {!loading && (
                    <Box className="admin-table-scroll">
                        <Table size="small">
                            <TableHead>
                                <TableRow>{columns.map((column) => <TableCell key={column}>{labelFor(column)}</TableCell>)}</TableRow>
                            </TableHead>
                            <TableBody>
                                {rows.map((row, index) => (
                                    <TableRow hover key={`${index}-${String(row.id ?? row.booking_id ?? row.show_id ?? '')}`}>
                                        {columns.map((column) => <TableCell className="admin-table-value" key={column}>{valueFor(row[column])}</TableCell>)}
                                    </TableRow>
                                ))}
                                {rows.length === 0 && (
                                    <TableRow>
                                        <TableCell colSpan={Math.max(columns.length, 1)}>
                                            <Typography className="admin-empty-row">No report data matches these filters.</Typography>
                                        </TableCell>
                                    </TableRow>
                                )}
                            </TableBody>
                        </Table>
                    </Box>
                )}
                {!loading && lastPage > 1 && (
                    <Box className="admin-pagination">
                        <Pagination count={lastPage} page={page} onChange={(_, nextPage) => setPage(nextPage)} />
                    </Box>
                )}
            </Paper>
        </Box>
    );
}
