import { useEffect, useState } from 'react';
import {
    Alert,
    Box,
    Button,
    CircularProgress,
    Paper,
    Stack,
    Typography,
} from '@mui/material';
import ArrowForwardRoundedIcon from '@mui/icons-material/ArrowForwardRounded';
import BarChartRoundedIcon from '@mui/icons-material/BarChartRounded';
import LocalActivityRoundedIcon from '@mui/icons-material/LocalActivityRounded';
import MovieCreationRoundedIcon from '@mui/icons-material/MovieCreationRounded';
import PeopleAltRoundedIcon from '@mui/icons-material/PeopleAltRounded';
import TheatersRoundedIcon from '@mui/icons-material/TheatersRounded';
import WarningAmberRoundedIcon from '@mui/icons-material/WarningAmberRounded';
import { Link } from 'react-router-dom';
import { api, getApiErrorMessage } from '../services/api';

interface CountResponse {
    data: unknown[];
    meta?: { total?: number };
}

interface DashboardMetric {
    label: string;
    count: number;
}

const metricRequests = [
    { label: 'Customers', endpoint: '/admin/users', icon: <PeopleAltRoundedIcon />, color: 'gold' },
    { label: 'Movies', endpoint: '/admin/movies', icon: <MovieCreationRoundedIcon />, color: 'violet' },
    { label: 'Shows', endpoint: '/admin/shows', icon: <LocalActivityRoundedIcon />, color: 'blue' },
    { label: 'Open fraud signals', endpoint: '/admin/fraud-flags', icon: <WarningAmberRoundedIcon />, color: 'red' },
];

export function AdminDashboard() {
    const [metrics, setMetrics] = useState<DashboardMetric[]>([]);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');

    useEffect(() => {
        let isCurrent = true;
        Promise.all(metricRequests.map(async (metric) => {
            const response = await api.get<CountResponse>(metric.endpoint, {
                params: metric.endpoint.endsWith('fraud-flags') ? { status: 'open', per_page: 1 } : { per_page: 1 },
            });
            return { label: metric.label, count: response.data.meta?.total ?? response.data.data.length };
        }))
            .then((results) => {
                if (isCurrent) {
                    setMetrics(results);
                }
            })
            .catch((requestError: unknown) => {
                if (isCurrent) {
                    setError(getApiErrorMessage(requestError));
                }
            })
            .finally(() => {
                if (isCurrent) {
                    setLoading(false);
                }
            });

        return () => {
            isCurrent = false;
        };
    }, []);

    return (
        <Box className="admin-content">
            <Box className="admin-page-heading">
                <Box>
                    <Typography className="eyebrow">CINEMABOOK CONTROL CENTER</Typography>
                    <Typography component="h1" className="admin-page-title">Dashboard</Typography>
                    <Typography className="admin-page-caption">
                        Manage cinema operations, review activity, and monitor platform health.
                    </Typography>
                </Box>
                <Button component={Link} to="/admin/reports" variant="outlined" endIcon={<BarChartRoundedIcon />}>
                    Open reports
                </Button>
            </Box>

            {error && <Alert severity="error" className="admin-alert">{error}</Alert>}
            <Box className="admin-metric-grid">
                {metricRequests.map((metric, index) => {
                    const value = metrics.find((item) => item.label === metric.label)?.count;
                    return (
                        <Paper className="admin-metric-card" elevation={0} key={metric.label}>
                            <Box className={`admin-metric-icon metric-${metric.color}`}>{metric.icon}</Box>
                            <Typography className="admin-metric-label">{metric.label}</Typography>
                            {loading
                                ? <CircularProgress size={24} className="metric-progress" />
                                : <Typography className="admin-metric-value">{value?.toLocaleString() ?? '—'}</Typography>}
                            <Typography className="admin-metric-footnote">
                                {metric.label === 'Open fraud signals' ? 'Awaiting administrator review' : 'Total records'}
                            </Typography>
                        </Paper>
                    );
                })}
            </Box>

            <Typography component="h2" className="admin-section-heading">Administration shortcuts</Typography>
            <Box className="admin-shortcut-grid">
                {[
                    { title: 'Manage shows', description: 'Schedule screenings, edit details, and update show status.', path: '/admin/shows', icon: <LocalActivityRoundedIcon /> },
                    { title: 'Manage locations', description: 'Maintain theaters, auditoriums, seats, and their layouts.', path: '/admin/theaters', icon: <TheatersRoundedIcon /> },
                    { title: 'Review activity', description: 'Inspect fraud signals and moderate customer feedback.', path: '/admin/fraud', icon: <WarningAmberRoundedIcon /> },
                    { title: 'View reports', description: 'Filter operational, sales, occupancy, and audit reports.', path: '/admin/reports', icon: <BarChartRoundedIcon /> },
                ].map((shortcut) => (
                    <Paper className="admin-shortcut-card" elevation={0} key={shortcut.title}>
                        <Box className="shortcut-icon">{shortcut.icon}</Box>
                        <Typography className="shortcut-title">{shortcut.title}</Typography>
                        <Typography className="shortcut-description">{shortcut.description}</Typography>
                        <Button component={Link} to={shortcut.path} endIcon={<ArrowForwardRoundedIcon />} size="small">
                            Open section
                        </Button>
                    </Paper>
                ))}
            </Box>

            <Paper className="admin-note-card" elevation={0}>
                <Box>
                    <Typography className="admin-note-title">Administrator access</Typography>
                    <Typography color="text.secondary">
                        Changes are protected by the administrator role and validated by the API. Account, booking, and audit history are retained according to each resource’s server-side rules.
                    </Typography>
                </Box>
                <Stack direction="row" spacing={1} alignItems="center" className="admin-note-badge">
                    <Box className="online-dot" />
                    <Typography variant="caption">API-managed</Typography>
                </Stack>
            </Paper>
        </Box>
    );
}
