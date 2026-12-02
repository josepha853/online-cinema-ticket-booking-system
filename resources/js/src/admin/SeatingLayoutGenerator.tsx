import { useEffect, useMemo, useState } from 'react';
import { Alert, Box, Stack, TextField, Typography } from '@mui/material';
import { api, getApiErrorMessage } from '../services/api';

function getGridDimensions(value: string): { rows: string; seatsPerRow: string } {
    try {
        const layout = JSON.parse(value) as { rows?: { seats?: unknown[] }[] };
        const rows = layout.rows ?? [];
        return {
            rows: String(rows.length || 1),
            seatsPerRow: String(rows[0]?.seats?.length || 4),
        };
    } catch {
        return { rows: '1', seatsPerRow: '4' };
    }
}

function toRowLabel(index: number): string {
    let value = index + 1;
    let label = '';

    while (value > 0) {
        const remainder = (value - 1) % 26;
        label = String.fromCharCode(65 + remainder) + label;
        value = Math.floor((value - 1) / 26);
    }

    return label;
}

function generateSeatRows(numberOfRows: number, seatsPerRow: number) {
    return Array.from({ length: numberOfRows }, (_, rowIndex) => ({
        label: toRowLabel(rowIndex),
        seats: Array.from({ length: seatsPerRow }, (_, seatIndex) => seatIndex + 1),
    }));
}

export function SeatingLayoutGenerator({
    value,
    auditoriumId,
    layoutStatus,
    formOpen,
    error,
    helperText,
    onChange,
    onValidityChange,
}: {
    value: string;
    auditoriumId: string;
    layoutStatus: string;
    formOpen: boolean;
    error?: string;
    helperText?: string;
    onChange: (value: string) => void;
    onValidityChange: (valid: boolean) => void;
}) {
    const initialDimensions = getGridDimensions(value);
    const [numberOfRows, setNumberOfRows] = useState(initialDimensions.rows);
    const [seatsPerRow, setSeatsPerRow] = useState(initialDimensions.seatsPerRow);
    const [capacity, setCapacity] = useState<number | null>(null);
    const [hasActiveShows, setHasActiveShows] = useState(false);
    const [capacityLoading, setCapacityLoading] = useState(false);
    const [capacityError, setCapacityError] = useState('');
    const parsedRows = Number(numberOfRows);
    const parsedSeatsPerRow = Number(seatsPerRow);
    const validDimensions = Number.isSafeInteger(parsedRows)
        && parsedRows > 0
        && Number.isSafeInteger(parsedSeatsPerRow)
        && parsedSeatsPerRow > 0;
    const totalSeats = validDimensions ? parsedRows * parsedSeatsPerRow : 0;
    const validTotal = Number.isSafeInteger(totalSeats);
    const matchesCapacity = validDimensions && validTotal && capacity !== null && totalSeats === capacity;
    const activeLayoutBlocked = hasActiveShows && layoutStatus === 'active';
    const canSubmit = matchesCapacity && !capacityLoading && !capacityError && !activeLayoutBlocked;
    const previewRows = useMemo(
        () => validDimensions && validTotal ? generateSeatRows(parsedRows, parsedSeatsPerRow) : [],
        [validDimensions, validTotal, parsedRows, parsedSeatsPerRow],
    );

    useEffect(() => {
        let cancelled = false;
        const id = Number(auditoriumId);

        setCapacity(null);
        setHasActiveShows(false);
        setCapacityError('');
        if (!auditoriumId || !Number.isSafeInteger(id) || id < 1) {
            setCapacityLoading(false);
            return () => {
                cancelled = true;
            };
        }

        setCapacityLoading(true);
        api.get<{ data: { capacity: number; has_active_shows: boolean } }>(`/admin/auditoriums/${id}`)
            .then((response) => {
                if (!cancelled) {
                    setCapacity(Number(response.data.data.capacity));
                    setHasActiveShows(response.data.data.has_active_shows);
                }
            })
            .catch((requestError: unknown) => {
                if (!cancelled) setCapacityError(getApiErrorMessage(requestError));
            })
            .finally(() => {
                if (!cancelled) setCapacityLoading(false);
            });

        return () => {
            cancelled = true;
        };
    }, [auditoriumId, formOpen]);

    useEffect(() => {
        onValidityChange(Boolean(canSubmit));
    }, [canSubmit, onValidityChange]);

    function updateDimensions(rows: string, seats: string) {
        setNumberOfRows(rows);
        setSeatsPerRow(seats);

        const rowsCount = Number(rows);
        const seatsCount = Number(seats);
        if (
            Number.isSafeInteger(rowsCount)
            && rowsCount > 0
            && Number.isSafeInteger(seatsCount)
            && seatsCount > 0
            && Number.isSafeInteger(rowsCount * seatsCount)
        ) {
            onChange(JSON.stringify({ rows: generateSeatRows(rowsCount, seatsCount) }));
        }
    }

    return (
        <Stack spacing={1.5}>
            <Box sx={{ display: 'grid', gridTemplateColumns: { xs: '1fr', sm: '1fr 1fr' }, gap: 2 }}>
                <TextField
                    fullWidth
                    label="Number of Rows"
                    type="number"
                    value={numberOfRows}
                    onChange={(event) => updateDimensions(event.target.value, seatsPerRow)}
                    inputProps={{ min: 1, step: 1 }}
                    error={numberOfRows !== '' && !validDimensions}
                    helperText="Rows are labeled A, B, C … Z, AA, AB …"
                />
                <TextField
                    fullWidth
                    label="Seats per Row"
                    type="number"
                    value={seatsPerRow}
                    onChange={(event) => updateDimensions(numberOfRows, event.target.value)}
                    inputProps={{ min: 1, step: 1 }}
                    error={seatsPerRow !== '' && !validDimensions}
                    helperText="Seat numbers start at 1 for every row."
                />
            </Box>

            {capacityLoading ? (
                <Alert severity="info">Loading auditorium capacity…</Alert>
            ) : capacity !== null ? (
                <>
                    <Alert severity={activeLayoutBlocked ? 'warning' : matchesCapacity ? 'success' : 'error'}>
                        {activeLayoutBlocked
                            ? 'This auditorium has scheduled shows. Save the new layout as inactive, or wait until the shows are complete before activating it.'
                            : `Total Seats: ${totalSeats} / ${capacity}${!validDimensions ? ' — enter positive whole numbers.' : validDimensions && !validTotal ? ' — total is too large.' : validDimensions && validTotal && !matchesCapacity ? ' — seat total must match auditorium capacity.' : ''}`}
                    </Alert>
                    {hasActiveShows && layoutStatus !== 'active' && (
                        <Alert severity="info">
                            This auditorium has scheduled shows. The new layout will be saved inactive and can be activated later.
                        </Alert>
                    )}
                </>
            ) : (
                <Alert severity={capacityError ? 'error' : 'info'}>
                    {capacityError || 'Enter a valid Auditorium ID to load its capacity.'}
                </Alert>
            )}

            {error && <Alert severity="error">{error}</Alert>}
            {helperText && <Typography variant="caption" color="text.secondary">{helperText}</Typography>}

            <Box>
                <Typography variant="subtitle2" sx={{ mb: 1, fontWeight: 700 }}>Live seat preview</Typography>
                {validDimensions && validTotal ? (
                    <Stack
                        spacing={1}
                        sx={{
                            maxHeight: 260,
                            overflow: 'auto',
                            p: 1.5,
                            borderRadius: 2,
                            border: '1px solid',
                            borderColor: 'divider',
                            bgcolor: 'rgba(255,255,255,0.03)',
                        }}
                    >
                        {previewRows.map((row) => (
                            <Box key={row.label} sx={{ display: 'flex', alignItems: 'flex-start', gap: 1 }}>
                                <Typography
                                    variant="caption"
                                    sx={{ width: 28, pt: 0.5, fontWeight: 800, color: 'text.secondary', flexShrink: 0 }}
                                >
                                    {row.label}
                                </Typography>
                                <Box sx={{ display: 'flex', flexWrap: 'wrap', gap: 0.5 }}>
                                    {row.seats.map((seat) => (
                                        <Box
                                            key={seat}
                                            aria-label={`${row.label}${seat}`}
                                            sx={{
                                                minWidth: 34,
                                                px: 0.5,
                                                py: 0.4,
                                                borderRadius: 1,
                                                border: '1px solid',
                                                borderColor: 'divider',
                                                textAlign: 'center',
                                                fontSize: '0.68rem',
                                                lineHeight: 1.2,
                                                color: 'text.secondary',
                                                bgcolor: 'rgba(255,255,255,0.05)',
                                            }}
                                        >
                                            {row.label}{seat}
                                        </Box>
                                    ))}
                                </Box>
                            </Box>
                        ))}
                    </Stack>
                ) : (
                    <Typography variant="body2" color="text.secondary">
                        Enter positive whole numbers to preview the seats.
                    </Typography>
                )}
            </Box>
        </Stack>
    );
}
