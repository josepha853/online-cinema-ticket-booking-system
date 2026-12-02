import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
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
import ConfirmationNumberRoundedIcon from '@mui/icons-material/ConfirmationNumberRounded';
import EventAvailableRoundedIcon from '@mui/icons-material/EventAvailableRounded';
import EventSeatRoundedIcon from '@mui/icons-material/EventSeatRounded';
import MovieCreationRoundedIcon from '@mui/icons-material/MovieCreationRounded';
import PeopleAltRoundedIcon from '@mui/icons-material/PeopleAltRounded';
import PaymentsRoundedIcon from '@mui/icons-material/PaymentsRounded';
import ReplayRoundedIcon from '@mui/icons-material/ReplayRounded';
import WarningAmberRoundedIcon from '@mui/icons-material/WarningAmberRounded';
import {
    Bar,
    BarChart,
    CartesianGrid,
    Line,
    LineChart,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import { Link } from 'react-router-dom';
import { api, getApiErrorMessage } from '../services/api';

interface AdminDashboardData {
    summary: {
        total_bookings: number;
        tickets_sold: number;
        revenue: number;
        active_users: number;
        upcoming_shows: number;
        cancellations: number;
        refunds: number;
        occupancy_rate: number;
        pending_payments: number;
        open_fraud_signals: number;
    };
    charts: {
        daily_ticket_sales: { date: string; tickets_sold: number }[];
        revenue_by_theater: { theater_name: string; revenue: number }[];
        occupancy_by_show: { show: string; occupancy_rate: number }[];
        top_movies: { movie_title: string; tickets_sold: number }[];
    };
}

interface ApiResponse<T> {
    data: T;
}

interface MetricCard {
    key: keyof AdminDashboardData['summary'];
    label: string;
    icon: ReactNode;
    color: string;
    format?: 'currency' | 'percent';
}

const metricCards: MetricCard[] = [
    { key: 'total_bookings', label: 'Total bookings', icon: <ConfirmationNumberRoundedIcon />, color: 'gold' },
    { key: 'tickets_sold', label: 'Tickets sold', icon: <EventSeatRoundedIcon />, color: 'violet' },
    { key: 'revenue', label: 'Confirmed revenue', icon: <PaymentsRoundedIcon />, color: 'blue', format: 'currency' },
    { key: 'active_users', label: 'Active users', icon: <PeopleAltRoundedIcon />, color: 'green' },
    { key: 'upcoming_shows', label: 'Upcoming shows', icon: <EventAvailableRoundedIcon />, color: 'violet' },
    { key: 'cancellations', label: 'Cancellations', icon: <ReplayRoundedIcon />, color: 'red' },
    { key: 'refunds', label: 'Processed refunds', icon: <PaymentsRoundedIcon />, color: 'gold', format: 'currency' },
    { key: 'occupancy_rate', label: 'Upcoming occupancy', icon: <EventSeatRoundedIcon />, color: 'blue', format: 'percent' },
    { key: 'pending_payments', label: 'Pending payments', icon: <PaymentsRoundedIcon />, color: 'gold' },
    { key: 'open_fraud_signals', label: 'Open fraud signals', icon: <WarningAmberRoundedIcon />, color: 'red' },
];

function ChartCard({ title, children }: { title: string; children: ReactNode }) {
    return (
        <Paper className="admin-chart-card" elevation={0} sx={{ p: 2.5, minWidth: 0 }}>
            <Typography component="h2" className="admin-section-heading" sx={{ mt: 0 }}>
                {title}
            </Typography>
            {children}
        </Paper>
    );
}

function EmptyChart() {
    return (
        <Typography color="text.secondary" role="status" sx={{ py: 10, textAlign: 'center' }}>
            No data available for this chart yet.
        </Typography>
    );
}

export function AdminDashboard() {
    const [dashboard, setDashboard] = useState<AdminDashboardData | null>(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');

    useEffect(() => {
        let isCurrent = true;
        api.get<ApiResponse<AdminDashboardData>>('/admin/dashboard')
            .then((response) => {
                if (isCurrent) {
                    setDashboard(response.data.data);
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
                        Monitor bookings, revenue, activity, and upcoming cinema operations.
                    </Typography>
                </Box>
                <Button component={Link} to="/admin/reports" variant="outlined" endIcon={<BarChartRoundedIcon />}>
                    Open reports
                </Button>
            </Box>

            {error && <Alert severity="error" className="admin-alert">{error}</Alert>}
            <Box className="admin-metric-grid">
                {metricCards.map((metric) => {
                    const value = dashboard?.summary[metric.key];
                    return (
                        <Paper className="admin-metric-card" elevation={0} key={metric.key}>
                            <Box className={`admin-metric-icon metric-${metric.color}`}>{metric.icon}</Box>
                            <Typography className="admin-metric-label">{metric.label}</Typography>
                            {loading
                                ? <CircularProgress size={24} className="metric-progress" />
                                : (
                                    <Typography className="admin-metric-value">
                                        {value === undefined
                                            ? '—'
                                            : metric.format === 'currency'
                                                ? `RWF ${Number(value).toLocaleString()}`
                                                : metric.format === 'percent'
                                                    ? `${Number(value).toLocaleString()}%`
                                                    : Number(value).toLocaleString()}
                                    </Typography>
                                )}
                            <Typography className="admin-metric-footnote">
                                {metric.key === 'revenue'
                                    ? 'Paid transactions, including collected cash'
                                    : metric.key === 'occupancy_rate'
                                        ? 'Across scheduled future shows'
                                        : 'Current database total'}
                            </Typography>
                        </Paper>
                    );
                })}
            </Box>

            {loading ? (
                <Box className="admin-loading"><CircularProgress color="primary" /></Box>
            ) : dashboard && (
                <Box sx={{ display: 'grid', gridTemplateColumns: { xs: '1fr', lg: 'repeat(2, minmax(0, 1fr))' }, gap: 2.5, mb: 4 }}>
                    <ChartCard title="Daily ticket sales · last 7 days">
                        {dashboard.charts.daily_ticket_sales.length === 0 ? <EmptyChart /> : (
                            <Box sx={{ width: '100%', height: 280 }}>
                                <ResponsiveContainer>
                                    <LineChart data={dashboard.charts.daily_ticket_sales}>
                                        <CartesianGrid strokeDasharray="3 3" />
                                        <XAxis dataKey="date" />
                                        <YAxis allowDecimals={false} />
                                        <Tooltip />
                                        <Line type="monotone" dataKey="tickets_sold" name="Tickets sold" stroke="#e6b94a" strokeWidth={3} />
                                    </LineChart>
                                </ResponsiveContainer>
                            </Box>
                        )}
                    </ChartCard>

                    <ChartCard title="Revenue by theater · last 30 days">
                        {dashboard.charts.revenue_by_theater.length === 0 ? <EmptyChart /> : (
                            <Box sx={{ width: '100%', height: 280 }}>
                                <ResponsiveContainer>
                                    <BarChart data={dashboard.charts.revenue_by_theater}>
                                        <CartesianGrid strokeDasharray="3 3" />
                                        <XAxis dataKey="theater_name" />
                                        <YAxis />
                                        <Tooltip />
                                        <Bar dataKey="revenue" name="Revenue (RWF)" fill="#6d7ef2" radius={[6, 6, 0, 0]} />
                                    </BarChart>
                                </ResponsiveContainer>
                            </Box>
                        )}
                    </ChartCard>

                    <ChartCard title="Upcoming show occupancy">
                        {dashboard.charts.occupancy_by_show.length === 0 ? <EmptyChart /> : (
                            <Box sx={{ width: '100%', height: 280 }}>
                                <ResponsiveContainer>
                                    <BarChart data={dashboard.charts.occupancy_by_show} margin={{ left: 8, right: 12 }}>
                                        <CartesianGrid strokeDasharray="3 3" />
                                        <XAxis dataKey="show" hide />
                                        <YAxis domain={[0, 100]} unit="%" />
                                        <Tooltip />
                                        <Bar dataKey="occupancy_rate" name="Occupancy" fill="#4ca98d" radius={[6, 6, 0, 0]} />
                                    </BarChart>
                                </ResponsiveContainer>
                            </Box>
                        )}
                    </ChartCard>

                    <ChartCard title="Top movies by tickets sold">
                        {dashboard.charts.top_movies.length === 0 ? <EmptyChart /> : (
                            <Box sx={{ width: '100%', height: 280 }}>
                                <ResponsiveContainer>
                                    <BarChart data={dashboard.charts.top_movies} layout="vertical" margin={{ left: 24 }}>
                                        <CartesianGrid strokeDasharray="3 3" />
                                        <XAxis type="number" allowDecimals={false} />
                                        <YAxis type="category" dataKey="movie_title" width={120} />
                                        <Tooltip />
                                        <Bar dataKey="tickets_sold" name="Tickets sold" fill="#d8795a" radius={[0, 6, 6, 0]} />
                                    </BarChart>
                                </ResponsiveContainer>
                            </Box>
                        )}
                    </ChartCard>
                </Box>
            )}

            <Typography component="h2" className="admin-section-heading">Administration shortcuts</Typography>
            <Box className="admin-shortcut-grid">
                {[
                    { title: 'Manage shows', description: 'Schedule screenings, edit details, and update show status.', path: '/admin/shows', icon: <MovieCreationRoundedIcon /> },
                    { title: 'Manage locations', description: 'Maintain theaters, auditoriums, seats, and their layouts.', path: '/admin/theaters', icon: <EventSeatRoundedIcon /> },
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
                <Stack>
                    <Typography className="admin-note-title">Administrator access</Typography>
                    <Typography color="text.secondary">
                        Changes are validated and saved by the Laravel API. Historical booking and financial records are preserved.
                    </Typography>
                </Stack>
            </Paper>
        </Box>
    );
}
