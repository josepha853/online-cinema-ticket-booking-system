import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import type { FormEvent, MouseEvent } from 'react';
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
    IconButton,
    MenuItem,
    Pagination,
    Paper,
    Snackbar,
    Stack,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableRow,
    TableSortLabel,
    TextField,
    Tooltip,
    Typography,
} from '@mui/material';
import AddRoundedIcon from '@mui/icons-material/AddRounded';
import DeleteOutlineRoundedIcon from '@mui/icons-material/DeleteOutlineRounded';
import EditOutlinedIcon from '@mui/icons-material/EditOutlined';
import SearchRoundedIcon from '@mui/icons-material/SearchRounded';
import { Link, useParams } from 'react-router-dom';
import { AdminField, AdminResource, adminResources } from './resources';
import { SeatingLayoutGenerator as VisualSeatingLayoutGenerator } from './SeatingLayoutGenerator';
import { getApiErrorMessage, getApiValidationErrors, api } from '../services/api';

type AdminRecord = Record<string, unknown>;

interface AdminNotice {
    message: string;
    severity: 'success' | 'error';
    verificationEmail?: string;
}

interface PageResult {
    data: AdminRecord[];
    meta: {
        current_page: number;
        last_page: number;
        total: number;
        per_page: number;
    };
}

function displayValue(value: unknown): string {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    if (typeof value === 'object') {
        return JSON.stringify(value);
    }

    return String(value);
}

function initialFormValues(resource: AdminResource, record?: AdminRecord): Record<string, string> {
    return Object.fromEntries(resource.fields.map((field) => {
        const value = record?.[field.name];
        if (field.type === 'password' || field.type === 'file') {
            return [field.name, ''];
        }
        if ((field.type === 'json' || field.type === 'seat-layout') && value !== undefined) {
            return [field.name, JSON.stringify(value, null, 2)];
        }
        if (field.type === 'date' && value !== undefined) {
            return [field.name, String(value).slice(0, 10)];
        }
        if (field.type === 'time' && value !== undefined) {
            return [field.name, String(value).slice(0, 5)];
        }
        return [field.name, value === undefined || value === null ? String(field.defaultValue ?? '') : String(value)];
    }));
}

function formatFieldLabel(field: string): string {
    return field.replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());
}

function getPasswordValidationError(password: string): string | null {
    if (Array.from(password).length < 8) {
        return 'Password must be at least 8 characters.';
    }
    if (!/\p{Lu}/u.test(password)) {
        return 'Password must contain an uppercase letter.';
    }
    if (!/\p{N}/u.test(password)) {
        return 'Password must contain a number.';
    }
    if (!/\p{Z}|\p{S}|\p{P}/u.test(password)) {
        return 'Password must contain a symbol.';
    }

    return null;
}

export function AdminResourcePage() {
    const { section = '' } = useParams();
    const resource = adminResources.find((item) => item.key === section);

    if (!resource) {
        return (
            <Box className="admin-content">
                <Alert severity="warning">This administration section is not available.</Alert>
            </Box>
        );
    }

    return <ResourceTable key={resource.key} resource={resource} />;
}

function ResourceTable({ resource }: { resource: AdminResource }) {
    const [rows, setRows] = useState<AdminRecord[]>([]);
    const [page, setPage] = useState(1);
    const [lastPage, setLastPage] = useState(1);
    const [total, setTotal] = useState(0);
    const [loading, setLoading] = useState(true);
    const [pageError, setPageError] = useState('');
    const [search, setSearch] = useState('');
    const [sortField, setSortField] = useState(resource.columns[0] ?? resource.primaryKey);
    const [sortDirection, setSortDirection] = useState<'asc' | 'desc'>('asc');
    const [formOpen, setFormOpen] = useState(false);
    const [editing, setEditing] = useState<AdminRecord | null>(null);
    const [deleting, setDeleting] = useState<AdminRecord | null>(null);
    const [saving, setSaving] = useState(false);
    const [formError, setFormError] = useState('');
    const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});
    const [notice, setNotice] = useState<AdminNotice | null>(null);
    const [formValues, setFormValues] = useState<Record<string, string>>(() => initialFormValues(resource));
    const [layoutCapacityValid, setLayoutCapacityValid] = useState(false);
    const [posterFile, setPosterFile] = useState<File | null>(null);
    const [posterPreview, setPosterPreview] = useState('');
    const dialogTriggerRef = useRef<HTMLButtonElement | null>(null);

    const loadRows = useCallback(async () => {
        setLoading(true);
        setPageError('');

        try {
            const response = await api.get<PageResult>(`/admin/${resource.endpoint}`, {
                params: { page, per_page: 50 },
            });
            setRows(response.data.data);
            setLastPage(response.data.meta.last_page);
            setTotal(response.data.meta.total);
        } catch (requestError) {
            setPageError(getApiErrorMessage(requestError));
        } finally {
            setLoading(false);
        }
    }, [page, resource.endpoint]);

    useEffect(() => {
        void loadRows();
    }, [loadRows]);

    useEffect(() => {
        if (!posterFile) {
            setPosterPreview('');
            return;
        }
        const previewUrl = URL.createObjectURL(posterFile);
        setPosterPreview(previewUrl);

        return () => URL.revokeObjectURL(previewUrl);
    }, [posterFile]);

    const visibleRows = useMemo(() => {
        const filtered = rows.filter((row) => {
            if (!search.trim()) {
                return true;
            }
            return resource.columns
                .map((column) => displayValue(row[column]))
                .join(' ')
                .toLowerCase()
                .includes(search.toLowerCase());
        });

        return [...filtered].sort((first, second) => {
            const left = displayValue(first[sortField]).toLocaleLowerCase();
            const right = displayValue(second[sortField]).toLocaleLowerCase();
            const comparison = left.localeCompare(right, undefined, { numeric: true });

            return sortDirection === 'asc' ? comparison : -comparison;
        });
    }, [resource.columns, rows, search, sortDirection, sortField]);

    function openCreateForm(event: MouseEvent<HTMLButtonElement>) {
        dialogTriggerRef.current = event.currentTarget;
        setEditing(null);
        setFormValues(initialFormValues(resource));
        setLayoutCapacityValid(false);
        setPosterFile(null);
        setFormError('');
        setFieldErrors({});
        setFormOpen(true);
    }

    function openEditForm(record: AdminRecord, event: MouseEvent<HTMLButtonElement>) {
        dialogTriggerRef.current = event.currentTarget;
        setEditing(record);
        setFormValues(initialFormValues(resource, record));
        setPosterFile(null);
        setFormError('');
        setFieldErrors({});
        setFormOpen(true);
    }

    function updateField(name: string, value: string) {
        setFormValues((current) => ({ ...current, [name]: value }));
        setFormError('');
        setFieldErrors((current) => {
            const next = { ...current };
            delete next[name];
            return next;
        });
    }

    async function submitForm(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const missingRequiredFields = resource.fields.filter((field) => (
            (field.required || (field.type === 'password' && !editing))
            && !(formValues[field.name] ?? '').trim()
        ));
        if (missingRequiredFields.length > 0) {
            setFieldErrors(Object.fromEntries(
                missingRequiredFields.map((field) => [field.name, `${field.label} is required.`]),
            ));
            setFormError('Complete the highlighted required fields.');
            return;
        }
        if (resource.key === 'users' || resource.key === 'staff') {
            const password = formValues.password ?? '';
            if (password) {
                const passwordError = getPasswordValidationError(password);
                if (passwordError) {
                    setFieldErrors({ password: passwordError });
                    setFormError('Please correct the highlighted fields before saving.');
                    return;
                }
                if (password !== (formValues.password_confirmation ?? '')) {
                    setFieldErrors({ password_confirmation: 'Passwords do not match.' });
                    setFormError('Please correct the highlighted fields before saving.');
                    return;
                }
            }
        }
        if (resource.key === 'seating-layouts' && !editing && !layoutCapacityValid) {
            setFormError('Check the auditorium status and seat count before saving this layout.');
            return;
        }
        setSaving(true);
        setFormError('');
        setFieldErrors({});

        try {
            const payload: Record<string, unknown> = {};
            const identifier = editing?.[resource.primaryKey];
            for (const field of resource.fields) {
                if (field.type === 'file') {
                    continue;
                }
                if ((resource.key === 'users' || resource.key === 'staff')
                    && identifier === undefined
                    && field.name === 'status') {
                    continue;
                }

                const rawValue = formValues[field.name] ?? '';
                if (field.type === 'password' && !rawValue && editing) {
                    continue;
                }
                if (rawValue === '' && !field.required && !field.nullable) {
                    continue;
                }
                if (rawValue === '' && field.nullable) {
                    payload[field.name] = null;
                    continue;
                }
                if (field.type === 'json' || field.type === 'seat-layout') {
                    payload[field.name] = JSON.parse(rawValue);
                    continue;
                }
                if (field.type === 'number') {
                    payload[field.name] = Number(rawValue);
                    continue;
                }
                if (field.type === 'time' && rawValue.length === 5) {
                    payload[field.name] = `${rawValue}:00`;
                    continue;
                }
                payload[field.name] = rawValue;
            }

            const url = identifier === undefined
                ? `/admin/${resource.endpoint}`
                : `/admin/${resource.endpoint}/${identifier}`;
            let response;

            if (posterFile && resource.key === 'movies') {
                const body = new FormData();
                Object.entries(payload).forEach(([key, value]) => {
                    body.append(key, value === null ? '' : typeof value === 'object' ? JSON.stringify(value) : String(value));
                });
                body.append('poster', posterFile);
                if (identifier !== undefined) {
                    body.append('_method', 'PUT');
                }
                response = await api.post(url, body);
            } else if (identifier === undefined) {
                response = await api.post(url, payload);
            } else {
                response = await api.put(url, payload);
            }

            const requiresEmailVerification = identifier === undefined
                && (resource.key === 'users' || resource.key === 'staff');
            setNotice({
                message: requiresEmailVerification
                    ? 'User created successfully. The account is inactive until email verification; a 6-digit code has been sent.'
                    : response.data.message ?? `${resource.title} saved.`,
                severity: 'success',
                ...(requiresEmailVerification && formValues.email
                    ? { verificationEmail: formValues.email }
                    : {}),
            });
            setFormOpen(false);
            setPage(1);
            await loadRows();
        } catch (requestError) {
            setFormError(getApiErrorMessage(requestError));
            setFieldErrors(getApiValidationErrors(requestError));
        } finally {
            setSaving(false);
        }
    }

    async function confirmDelete() {
        if (!deleting) {
            return;
        }
        setSaving(true);
        setPageError('');

        try {
            const identifier = deleting[resource.primaryKey];
            const response = await api.delete(`/admin/${resource.endpoint}/${identifier}`);
            setNotice({ message: response.data.message ?? `${resource.title} updated.`, severity: 'success' });
            setDeleting(null);
            await loadRows();
        } catch (requestError) {
            setPageError(getApiErrorMessage(requestError));
            setDeleting(null);
        } finally {
            setSaving(false);
        }
    }

    function handleSort(column: string) {
        if (sortField === column) {
            setSortDirection((direction) => direction === 'asc' ? 'desc' : 'asc');
            return;
        }
        setSortField(column);
        setSortDirection('asc');
    }

    const actionLabel = resource.endpoint === 'ticket-types' ? 'Delete' : resource.deactivateLabel ?? 'Deactivate';

    return (
        <Box className="admin-content">
            <Box className="admin-page-heading">
                <Box>
                    <Typography className="eyebrow">ADMINISTRATION</Typography>
                    <Typography component="h1" className="admin-page-title">{resource.title}</Typography>
                    <Typography className="admin-page-caption">
                        {total} records · Changes are validated and saved by the Laravel API.
                    </Typography>
                </Box>
                <Button variant="contained" startIcon={<AddRoundedIcon />} onClick={openCreateForm}>
                    Add {resource.title}
                </Button>
            </Box>

            {pageError && <Alert severity="error" className="admin-alert">{pageError}</Alert>}

            <Paper className="admin-table-card" elevation={0}>
                <Box className="admin-table-toolbar">
                    <TextField
                        size="small"
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        placeholder={`Search ${resource.title.toLowerCase()} on this page`}
                        InputProps={{ startAdornment: <SearchRoundedIcon className="table-search-icon" /> }}
                        aria-label={`Search ${resource.title}`}
                    />
                    <Typography color="text.secondary" variant="body2">
                        Page {page} of {lastPage}
                    </Typography>
                </Box>

                {loading ? (
                    <Box className="admin-loading"><CircularProgress color="primary" /></Box>
                ) : (
                    <Box className="admin-table-scroll">
                        <Table size="small">
                            <TableHead>
                                <TableRow>
                                    <TableCell>{formatFieldLabel(resource.primaryKey)}</TableCell>
                                    {resource.columns.map((column) => (
                                        <TableCell key={column}>
                                            <TableSortLabel
                                                active={sortField === column}
                                                direction={sortField === column ? sortDirection : 'asc'}
                                                onClick={() => handleSort(column)}
                                            >
                                                {formatFieldLabel(column)}
                                            </TableSortLabel>
                                        </TableCell>
                                    ))}
                                    <TableCell align="right">Actions</TableCell>
                                </TableRow>
                            </TableHead>
                            <TableBody>
                                {visibleRows.map((row) => (
                                    <TableRow hover key={String(row[resource.primaryKey])}>
                                        <TableCell>{displayValue(row[resource.primaryKey])}</TableCell>
                                        {resource.columns.map((column) => (
                                            <TableCell key={column} className="admin-table-value">
                                                {column === 'status'
                                                    ? <Chip size="small" label={displayValue(row[column])} className={`status-chip status-${String(row[column])}`} />
                                                    : displayValue(row[column])}
                                            </TableCell>
                                        ))}
                                        <TableCell align="right">
                                            <Tooltip title="Edit record">
                                                <IconButton aria-label={`Edit ${resource.title} ${displayValue(row[resource.primaryKey])}`} onClick={(event) => openEditForm(row, event)}>
                                                    <EditOutlinedIcon fontSize="small" />
                                                </IconButton>
                                            </Tooltip>
                                            <Tooltip title={actionLabel}>
                                                <IconButton
                                                    aria-label={`${actionLabel} ${resource.title} ${displayValue(row[resource.primaryKey])}`}
                                                    onClick={() => setDeleting(row)}
                                                    color="error"
                                                >
                                                    <DeleteOutlineRoundedIcon fontSize="small" />
                                                </IconButton>
                                            </Tooltip>
                                        </TableCell>
                                    </TableRow>
                                ))}
                                {visibleRows.length === 0 && (
                                    <TableRow>
                                        <TableCell colSpan={resource.columns.length + 2}>
                                            <Typography className="admin-empty-row">
                                                {search ? 'No records match this search.' : 'No records yet. Add the first one to get started.'}
                                            </Typography>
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

            <Dialog
                open={formOpen}
                onClose={() => !saving && setFormOpen(false)}
                onTransitionExited={() => {
                    window.requestAnimationFrame(() => {
                        if (!formOpen) {
                            dialogTriggerRef.current?.focus();
                        }
                    });
                }}
                disableRestoreFocus
                fullWidth
                maxWidth="sm"
            >
                <Box component="form" noValidate onSubmit={submitForm}>
                    <DialogTitle>{editing ? `Edit ${resource.title}` : `Add ${resource.title}`}</DialogTitle>
                    <DialogContent className="admin-form-fields">
                        {formError && <Alert severity="error">{formError}</Alert>}
                        <Stack spacing={2} className="admin-form-stack">
                            {resource.fields
                                .filter((field) => !(
                                    (resource.key === 'users' || resource.key === 'staff')
                                    && !editing
                                    && field.name === 'status'
                                ))
                                .map((field) => (
                                    <AdminFieldInput
                                        key={`${field.name}-${formOpen}`}
                                        field={field}
                                        value={formValues[field.name] ?? ''}
                                        auditoriumId={formValues.aud_id ?? ''}
                                        formStatus={formValues.status ?? 'active'}
                                        formOpen={formOpen}
                                        error={fieldErrors[field.name]}
                                        editing={Boolean(editing)}
                                        filePreview={posterPreview}
                                        onChange={(value) => updateField(field.name, value)}
                                        onFileChange={setPosterFile}
                                        onValidityChange={setLayoutCapacityValid}
                                    />
                            ))}
                        </Stack>
                    </DialogContent>
                    <DialogActions>
                        <Button onClick={() => setFormOpen(false)} disabled={saving}>Cancel</Button>
                        <Button
                            type="submit"
                            variant="contained"
                            disabled={saving || (resource.key === 'seating-layouts' && !editing && !layoutCapacityValid)}
                        >
                            {saving ? 'Saving…' : 'Save changes'}
                        </Button>
                    </DialogActions>
                </Box>
            </Dialog>

            <Dialog open={Boolean(deleting)} onClose={() => !saving && setDeleting(null)}>
                <DialogTitle>{actionLabel} this record?</DialogTitle>
                <DialogContent>
                    <Typography color="text.secondary">
                        {resource.endpoint === 'ticket-types'
                            ? 'The ticket category will be deleted only if it has no booking history.'
                            : 'This action is validated by the server and may be rejected if the record is in use.'}
                    </Typography>
                </DialogContent>
                <DialogActions>
                    <Button onClick={() => setDeleting(null)} disabled={saving}>Keep record</Button>
                    <Button color="error" onClick={confirmDelete} disabled={saving}>
                        {saving ? 'Working…' : actionLabel}
                    </Button>
                </DialogActions>
            </Dialog>

            <Snackbar
                open={Boolean(notice)}
                autoHideDuration={notice?.verificationEmail ? 10000 : 4500}
                onClose={() => setNotice(null)}
            >
                {notice ? (
                    <Alert
                        severity={notice.severity}
                        onClose={() => setNotice(null)}
                        action={notice.verificationEmail ? (
                            <Button
                                component={Link}
                                to={`/verify-email?email=${encodeURIComponent(notice.verificationEmail)}`}
                                color="inherit"
                                size="small"
                            >
                                Enter verification code
                            </Button>
                        ) : undefined}
                    >
                        {notice.message}
                    </Alert>
                ) : <span />}
            </Snackbar>
        </Box>
    );
}

function AdminFieldInput({
    field,
    value,
    auditoriumId,
    formStatus,
    formOpen,
    error,
    editing,
    filePreview,
    onChange,
    onFileChange,
    onValidityChange,
}: {
    field: AdminField;
    value: string;
    auditoriumId: string;
    formStatus: string;
    formOpen: boolean;
    error?: string;
    editing: boolean;
    filePreview: string;
    onChange: (value: string) => void;
    onFileChange: (file: File | null) => void;
    onValidityChange: (valid: boolean) => void;
}) {
    if (field.type === 'seat-layout' && !editing) {
        return (
            <VisualSeatingLayoutGenerator
                value={value}
                auditoriumId={auditoriumId}
                layoutStatus={formStatus}
                formOpen={formOpen}
                error={error}
                helperText={field.helperText}
                onChange={onChange}
                onValidityChange={onValidityChange}
            />
        );
    }

    if (field.type === 'file') {
        return (
            <Box>
                <Button component="label" variant="outlined" fullWidth className="file-picker">
                    {field.label}
                    <input
                        hidden
                        type="file"
                        accept="image/jpeg,image/png"
                        onChange={(event) => onFileChange(event.target.files?.[0] ?? null)}
                    />
                </Button>
                {filePreview && <Box component="img" src={filePreview} alt="Selected poster preview" className="poster-preview" />}
                <Typography variant="caption" color={error ? 'error' : 'text.secondary'}>
                    {error || field.helperText || (editing ? 'Select a new JPEG or PNG poster, up to 2 MB.' : 'JPEG or PNG, up to 2 MB.')}
                </Typography>
            </Box>
        );
    }

    const required = field.required || (field.type === 'password' && !editing);

    return (
        <TextField
            fullWidth
            label={field.label}
            type={field.type === 'json' || field.type === 'seat-layout' || field.type === 'textarea' ? 'text' : field.type ?? 'text'}
            value={value}
            onChange={(event) => onChange(event.target.value)}
            required={Boolean(required)}
            error={Boolean(error)}
            helperText={error ?? field.helperText}
            select={field.type === 'select'}
            multiline={field.type === 'textarea' || field.type === 'json' || field.type === 'seat-layout'}
            minRows={field.type === 'json' || field.type === 'seat-layout' ? 8 : field.type === 'textarea' ? 3 : undefined}
            InputLabelProps={field.type === 'date' || field.type === 'time' || field.type === 'select' ? { shrink: true } : undefined}
            inputProps={field.type === 'number' ? { min: 0, step: field.name === 'price' || field.name === 'discount_value' || field.name === 'fee_value' ? '0.01' : '1' } : undefined}
        >
            {field.options?.map((option) => (
                <MenuItem value={option.value} key={option.value}>{option.label}</MenuItem>
            ))}
        </TextField>
    );
}
