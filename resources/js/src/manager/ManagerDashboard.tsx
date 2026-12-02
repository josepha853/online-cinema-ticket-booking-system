import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { Alert, Box, Button, CircularProgress, Paper, Typography } from '@mui/material';
import ArrowForwardRoundedIcon from '@mui/icons-material/ArrowForwardRounded';
import AssessmentRoundedIcon from '@mui/icons-material/AssessmentRounded';
import ConfirmationNumberRoundedIcon from '@mui/icons-material/ConfirmationNumberRounded';
import PaymentsRoundedIcon from '@mui/icons-material/PaymentsRounded';
import EventSeatRoundedIcon from '@mui/icons-material/EventSeatRounded';
import TheatersRoundedIcon from '@mui/icons-material/TheatersRounded';
import { Link } from 'react-router-dom';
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
import { getApiErrorMessage } from '../services/api';
import { getManagerDashboard, ManagerDashboardData } from '../services/manager';
import { useAuth } from '../hooks/useAuth';
import { formatCurrency, formatShowDate, formatShowTime } from '../utils/format';

function ManagerChartCard({ title, children }: { title: string; children: ReactNode }) {
    return (
        <Paper className="manager-glass-card" elevation={0} sx={{ p: 2.5, minWidth: 0 }}>
            <Typography component="h2" variant="h6" sx={{ fontWeight: 800, mb: 2 }}>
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

export function ManagerDashboard() {
    const { user } = useAuth();
    const [data, setData] = useState<ManagerDashboardData | null>(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');

    useEffect(() => {
        let active = true;
        getManagerDashboard()
            .then((res) => {
                if (active) setData(res);
            })
            .catch((err) => {
                if (active) setError(getApiErrorMessage(err));
            })
            .finally(() => {
                if (active) setLoading(false);
            });

        return () => {
            active = false;
        };
    }, []);

    return (
        <Box className="manager-content">
            <Box className="manager-page-heading">
                <Box>
                    <Typography className="manager-eyebrow">CINEMA MANAGEMENT OVERVIEW</Typography>
                    <Typography component="h1" className="manager-page-title">Manager Dashboard</Typography>
                    <Typography className="manager-page-caption">
                        Welcome, {user?.name}. Monitor theater admissions, revenue metrics, and screening occupancy.
                    </Typography>
                </Box>
                <Button component={Link} to="/manager/reports" variant="contained" startIcon={<AssessmentRoundedIcon />}>
                    Export Reports (PDF/CSV)
                </Button>
            </Box>

            {error && <Alert severity="error" sx={{ mb: 3, borderRadius: 2 }}>{error}</Alert>}

            {/* Metrics Grid */}
            <Box className="manager-metric-grid">
                <Paper className="manager-metric-card" elevation={0}>
                    <Typography className="manager-metric-label">Total Tickets Sold</Typography>
                    {loading ? (
                        <CircularProgress size={28} />
                    ) : (
                        <Typography className="manager-metric-value">
                            {data ? data.total_tickets_sold.toLocaleString() : '0'}
                        </Typography>
                    )}
                    <Typography className="manager-metric-footnote">Confirmed ticket admissions</Typography>
                </Paper>

                <Paper className="manager-metric-card" elevation={0}>
                    <Typography className="manager-metric-label">Total Gross Revenue</Typography>
                    {loading ? (
                        <CircularProgress size={28} />
                    ) : (
                        <Typography className="manager-metric-value" sx={{ color: '#38bdf8 !important' }}>
                            {data ? formatCurrency(Math.round(Number(data.total_revenue))) : 'RWF 0'}
                        </Typography>
                    )}
                    <Typography className="manager-metric-footnote">Paid admissions & bookings</Typography>
                </Paper>

                <Paper className="manager-metric-card" elevation={0}>
                    <Typography className="manager-metric-label">Occupancy Rate (Today)</Typography>
                    {loading ? (
                        <CircularProgress size={28} />
                    ) : (
                        <Typography className="manager-metric-value" sx={{ color: '#34d399 !important' }}>
                            {data ? `${data.occupancy_rate}%` : '0%'}
                        </Typography>
                    )}
                    <Typography className="manager-metric-footnote">Seats booked vs total capacity</Typography>
                </Paper>

                <Paper className="manager-metric-card" elevation={0}>
                    <Typography className="manager-metric-label">Upcoming Shows</Typography>
                    {loading ? (
                        <CircularProgress size={28} />
                    ) : (
                        <Typography className="manager-metric-value">
                            {data ? data.upcoming_shows_count.toLocaleString() : '0'}
                        </Typography>
                    )}
                    <Typography className="manager-metric-footnote">Active scheduled screenings</Typography>
                </Paper>
            </Box>

            {!loading && data && (
                <Box sx={{ display: 'grid', gridTemplateColumns: { xs: '1fr', lg: 'repeat(2, minmax(0, 1fr))' }, gap: 2.5, mb: 4 }}>
                    <ManagerChartCard title="Daily ticket sales · last 7 days">
                        {data.charts.daily_ticket_sales.length === 0 ? <EmptyChart /> : (
                            <Box sx={{ width: '100%', height: 280 }}>
                                <ResponsiveContainer>
                                    <LineChart data={data.charts.daily_ticket_sales}>
                                        <CartesianGrid strokeDasharray="3 3" />
                                        <XAxis dataKey="date" />
                                        <YAxis allowDecimals={false} />
                                        <Tooltip />
                                        <Line type="monotone" dataKey="tickets_sold" name="Tickets sold" stroke="#e6b94a" strokeWidth={3} />
                                    </LineChart>
                                </ResponsiveContainer>
                            </Box>
                        )}
                    </ManagerChartCard>

                    <ManagerChartCard title="Revenue by theater · last 30 days">
                        {data.charts.revenue_by_theater.length === 0 ? <EmptyChart /> : (
                            <Box sx={{ width: '100%', height: 280 }}>
                                <ResponsiveContainer>
                                    <BarChart data={data.charts.revenue_by_theater}>
                                        <CartesianGrid strokeDasharray="3 3" />
                                        <XAxis dataKey="theater_name" />
                                        <YAxis />
                                        <Tooltip />
                                        <Bar dataKey="revenue" name="Revenue (RWF)" fill="#6d7ef2" radius={[6, 6, 0, 0]} />
                                    </BarChart>
                                </ResponsiveContainer>
                            </Box>
                        )}
                    </ManagerChartCard>

                    <ManagerChartCard title="Upcoming show occupancy">
                        {data.charts.occupancy_by_show.length === 0 ? <EmptyChart /> : (
                            <Box sx={{ width: '100%', height: 280 }}>
                                <ResponsiveContainer>
                                    <BarChart data={data.charts.occupancy_by_show} margin={{ left: 8, right: 12 }}>
                                        <CartesianGrid strokeDasharray="3 3" />
                                        <XAxis dataKey="show" hide />
                                        <YAxis domain={[0, 100]} unit="%" />
                                        <Tooltip />
                                        <Bar dataKey="occupancy_rate" name="Occupancy" fill="#4ca98d" radius={[6, 6, 0, 0]} />
                                    </BarChart>
                                </ResponsiveContainer>
                            </Box>
                        )}
                    </ManagerChartCard>

                    <ManagerChartCard title="Top movies by tickets sold">
                        {data.charts.top_movies.length === 0 ? <EmptyChart /> : (
                            <Box sx={{ width: '100%', height: 280 }}>
                                <ResponsiveContainer>
                                    <BarChart data={data.charts.top_movies} layout="vertical" margin={{ left: 24 }}>
                                        <CartesianGrid strokeDasharray="3 3" />
                                        <XAxis type="number" allowDecimals={false} />
                                        <YAxis type="category" dataKey="movie_title" width={120} />
                                        <Tooltip />
                                        <Bar dataKey="tickets_sold" name="Tickets sold" fill="#d8795a" radius={[0, 6, 6, 0]} />
                                    </BarChart>
                                </ResponsiveContainer>
                            </Box>
                        )}
                    </ManagerChartCard>
                </Box>
            )}

            {/* Quick Section Links */}
            <Typography variant="h6" sx={{ fontWeight: 800, color: 'text.primary', mb: 2 }}>
                Executive Reporting Modules
            </Typography>
            <Box sx={{ display: 'grid', gridTemplateColumns: { xs: '1fr', md: 'repeat(3, 1fr)' }, gap: 3, mb: 4 }}>
                <Paper className="manager-glass-card" elevation={0}>
                    <ConfirmationNumberRoundedIcon sx={{ fontSize: 36, color: '#38bdf8', mb: 1 }} />
                    <Typography variant="h6" sx={{ fontWeight: 700, color: 'text.primary' }}>Ticket Sales Reports</Typography>
                    <Typography variant="body2" sx={{ color: 'text.secondary', mb: 2, mt: 0.5 }}>
                        Track tickets sold per show, screening times, and highest performing auditoriums.
                    </Typography>
                    <Button component={Link} to="/manager/sales" endIcon={<ArrowForwardRoundedIcon />} sx={{ color: '#38bdf8' }}>
                        View Ticket Sales
                    </Button>
                </Paper>

                <Paper className="manager-glass-card" elevation={0}>
                    <PaymentsRoundedIcon sx={{ fontSize: 36, color: '#34d399', mb: 1 }} />
                    <Typography variant="h6" sx={{ fontWeight: 700, color: 'text.primary' }}>Revenue Reports</Typography>
                    <Typography variant="body2" sx={{ color: 'text.secondary', mb: 2, mt: 0.5 }}>
                        Analyze cash, momo, and card collections alongside refunds and cancellations.
                    </Typography>
                    <Button component={Link} to="/manager/revenue" endIcon={<ArrowForwardRoundedIcon />} sx={{ color: '#34d399' }}>
                        View Revenue Details
                    </Button>
                </Paper>

                <Paper className="manager-glass-card" elevation={0}>
                    <EventSeatRoundedIcon sx={{ fontSize: 36, color: '#f59e0b', mb: 1 }} />
                    <Typography variant="h6" sx={{ fontWeight: 700, color: 'text.primary' }}>Auditorium Occupancy</Typography>
                    <Typography variant="body2" sx={{ color: 'text.secondary', mb: 2, mt: 0.5 }}>
                        Check hall capacity saturation, sold seats, and unsold inventory.
                    </Typography>
                    <Button component={Link} to="/manager/occupancy" endIcon={<ArrowForwardRoundedIcon />} sx={{ color: '#f59e0b' }}>
                        View Hall Occupancy
                    </Button>
                </Paper>
            </Box>

            {/* Upcoming Shows Schedule */}
            <Typography variant="h6" sx={{ fontWeight: 800, color: 'text.primary', mb: 2 }}>
                Upcoming Screenings Schedule
            </Typography>
            <Paper className="manager-glass-card" elevation={0}>
                {loading ? (
                    <Box sx={{ display: 'flex', justifyContent: 'center', py: 4 }}>
                        <CircularProgress />
                    </Box>
                ) : data?.upcoming_shows && data.upcoming_shows.length > 0 ? (
                    <Box sx={{ display: 'grid', gridTemplateColumns: { xs: '1fr', md: '1fr 1fr' }, gap: 2 }}>
                        {data.upcoming_shows.map((show) => (
                            <Box
                                key={show.show_id}
                                sx={{
                                    p: 2,
                                    borderRadius: 2,
                                    bgcolor: 'action.hover',
                                    border: '1px solid',
                                    borderColor: 'divider',
                                }}
                            >
                                <Typography variant="subtitle1" sx={{ fontWeight: 700, color: 'text.primary' }}>
                                    {show.movie?.title}
                                </Typography>
                                <Typography variant="body2" sx={{ color: 'text.secondary' }}>
                                    📅 {formatShowDate(show.show_date)} at {formatShowTime(show.start_time)}
                                </Typography>
                                <Typography variant="caption" sx={{ color: '#38bdf8' }}>
                                    🏛️ {show.auditorium?.theater?.name} — {show.auditorium?.name}
                                </Typography>
                            </Box>
                        ))}
                    </Box>
                ) : (
                    <Typography color="text.secondary">No upcoming scheduled shows found.</Typography>
                )}
            </Paper>
        </Box>
    );
}

