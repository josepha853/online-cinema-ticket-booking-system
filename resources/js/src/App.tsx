import { lazy, Suspense } from 'react';
import { Route, Routes } from 'react-router-dom';
import { Box, CircularProgress } from '@mui/material';
import { PublicLayout } from './layouts/PublicLayout';
import { AuthProvider } from './hooks/useAuth';
import { AuthPage } from './pages/AuthPage';
import { DiscoverPage } from './pages/DiscoverPage';
import { NotFoundPage } from './pages/NotFoundPage';
import { VerifyEmailPage } from './pages/VerifyEmailPage';
import { ProtectedRoute } from './components/ProtectedRoute';

const AdminDashboard = lazy(() => import('./admin/AdminDashboard').then((module) => ({ default: module.AdminDashboard })));
const AdminFeedbackPage = lazy(() => import('./admin/AdminFeedbackPage').then((module) => ({ default: module.AdminFeedbackPage })));
const AdminFraudPage = lazy(() => import('./admin/AdminFraudPage').then((module) => ({ default: module.AdminFraudPage })));
const AdminLayout = lazy(() => import('./admin/AdminLayout').then((module) => ({ default: module.AdminLayout })));
const AdminReportsPage = lazy(() => import('./admin/AdminReportsPage').then((module) => ({ default: module.AdminReportsPage })));
const AdminResourcePage = lazy(() => import('./admin/AdminResourcePage').then((module) => ({ default: module.AdminResourcePage })));
const AccountPage = lazy(() => import('./pages/AccountPage').then((module) => ({ default: module.AccountPage })));
const BookingPage = lazy(() => import('./pages/BookingPage').then((module) => ({ default: module.BookingPage })));
const StaffLayout = lazy(() => import('./staff/StaffLayout').then((module) => ({ default: module.StaffLayout })));
const StaffDashboard = lazy(() => import('./staff/StaffDashboard').then((module) => ({ default: module.StaffDashboard })));
const StaffCheckInPage = lazy(() => import('./staff/StaffCheckInPage').then((module) => ({ default: module.StaffCheckInPage })));
const StaffCheckInHistoryPage = lazy(() => import('./staff/StaffCheckInHistoryPage').then((module) => ({ default: module.StaffCheckInHistoryPage })));
const StaffGroupBookingPage = lazy(() => import('./staff/StaffGroupBookingPage').then((module) => ({ default: module.StaffGroupBookingPage })));
const StaffCashCollectionPage = lazy(() => import('./staff/StaffCashCollectionPage').then((module) => ({ default: module.StaffCashCollectionPage })));
const StaffCancellationPage = lazy(() => import('./staff/StaffCancellationPage').then((module) => ({ default: module.StaffCancellationPage })));
const StaffProfilePage = lazy(() => import('./staff/StaffProfilePage').then((module) => ({ default: module.StaffProfilePage })));
const ManagerLayout = lazy(() => import('./manager/ManagerLayout').then((module) => ({ default: module.ManagerLayout })));
const ManagerDashboard = lazy(() => import('./manager/ManagerDashboard').then((module) => ({ default: module.ManagerDashboard })));
const ManagerTicketSalesPage = lazy(() => import('./manager/ManagerTicketSalesPage').then((module) => ({ default: module.ManagerTicketSalesPage })));
const ManagerRevenuePage = lazy(() => import('./manager/ManagerRevenuePage').then((module) => ({ default: module.ManagerRevenuePage })));
const ManagerOccupancyPage = lazy(() => import('./manager/ManagerOccupancyPage').then((module) => ({ default: module.ManagerOccupancyPage })));
const ManagerStaffActivityPage = lazy(() => import('./manager/ManagerStaffActivityPage').then((module) => ({ default: module.ManagerStaffActivityPage })));
const ManagerProfilePage = lazy(() => import('./manager/ManagerProfilePage').then((module) => ({ default: module.ManagerProfilePage })));

function RouteLoading() {
    return (
        <Box className="loading-state" role="status" aria-label="Loading page">
            <CircularProgress color="primary" />
        </Box>
    );
}

export function App() {
    return (
        <AuthProvider>
            <Routes>
                <Route element={<PublicLayout />}>
                    <Route path="/" element={<DiscoverPage />} />
                    <Route path="/login" element={<AuthPage mode="login" />} />
                    <Route path="/register" element={<AuthPage mode="register" />} />
                    <Route path="/verify-email" element={<VerifyEmailPage />} />
                    <Route
                        path="/account"
                        element={
                            <ProtectedRoute>
                                <Suspense fallback={<RouteLoading />}>
                                    <AccountPage />
                                </Suspense>
                            </ProtectedRoute>
                        }
                    />
                    <Route
                        path="/shows/:showId/book"
                        element={
                            <ProtectedRoute allowedRoles={['customer']}>
                                <Suspense fallback={<RouteLoading />}>
                                    <BookingPage />
                                </Suspense>
                            </ProtectedRoute>
                        }
                    />
                    <Route path="*" element={<NotFoundPage />} />
                </Route>
                <Route
                    path="/admin"
                    element={
                        <ProtectedRoute allowedRoles={['admin']}>
                            <Suspense fallback={<RouteLoading />}>
                                <AdminLayout />
                            </Suspense>
                        </ProtectedRoute>
                    }
                >
                    <Route index element={<AdminDashboard />} />
                    <Route path="reports" element={<AdminReportsPage />} />
                    <Route path="fraud" element={<AdminFraudPage />} />
                    <Route path="feedback" element={<AdminFeedbackPage />} />
                    <Route path=":section" element={<AdminResourcePage />} />
                </Route>
                <Route
                    path="/staff"
                    element={
                        <ProtectedRoute allowedRoles={['staff', 'cinema_manager', 'admin']}>
                            <Suspense fallback={<RouteLoading />}>
                                <StaffLayout />
                            </Suspense>
                        </ProtectedRoute>
                    }
                >
                    <Route index element={<Suspense fallback={<RouteLoading />}><StaffDashboard /></Suspense>} />
                    <Route path="scan" element={<Suspense fallback={<RouteLoading />}><StaffCheckInPage /></Suspense>} />
                    <Route path="check-ins" element={<Suspense fallback={<RouteLoading />}><StaffCheckInHistoryPage /></Suspense>} />
                    <Route path="group-booking" element={<Suspense fallback={<RouteLoading />}><StaffGroupBookingPage /></Suspense>} />
                    <Route path="cash-collection" element={<Suspense fallback={<RouteLoading />}><StaffCashCollectionPage /></Suspense>} />
                    <Route path="cancellations" element={<Suspense fallback={<RouteLoading />}><StaffCancellationPage /></Suspense>} />
                    <Route path="profile" element={<Suspense fallback={<RouteLoading />}><StaffProfilePage /></Suspense>} />
                </Route>
                <Route
                    path="/manager"
                    element={
                        <ProtectedRoute allowedRoles={['cinema_manager', 'admin']}>
                            <Suspense fallback={<RouteLoading />}>
                                <ManagerLayout />
                            </Suspense>
                        </ProtectedRoute>
                    }
                >
                    <Route index element={<Suspense fallback={<RouteLoading />}><ManagerDashboard /></Suspense>} />
                    <Route path="sales" element={<Suspense fallback={<RouteLoading />}><ManagerTicketSalesPage /></Suspense>} />
                    <Route path="revenue" element={<Suspense fallback={<RouteLoading />}><ManagerRevenuePage /></Suspense>} />
                    <Route path="occupancy" element={<Suspense fallback={<RouteLoading />}><ManagerOccupancyPage /></Suspense>} />
                    <Route path="staff-activity" element={<Suspense fallback={<RouteLoading />}><ManagerStaffActivityPage /></Suspense>} />
                    <Route path="reports" element={<Suspense fallback={<RouteLoading />}><AdminReportsPage /></Suspense>} />
                    <Route path="profile" element={<Suspense fallback={<RouteLoading />}><ManagerProfilePage /></Suspense>} />
                </Route>
            </Routes>
        </AuthProvider>
    );
}
