import { createTheme } from '@mui/material/styles';
import type { PaletteMode } from '@mui/material/styles';

export function createAppTheme(mode: PaletteMode) {
    const isDark = mode === 'dark';

    return createTheme({
        palette: {
            mode,
            primary: { main: isDark ? '#f5b942' : '#936000' },
            secondary: { main: isDark ? '#f56767' : '#c34242' },
            background: {
                default: isDark ? '#101114' : '#f5f6f8',
                paper: isDark ? '#191a1f' : '#ffffff',
            },
            text: {
                primary: isDark ? '#f4f2ee' : '#20212a',
                secondary: isDark ? '#a5a6ad' : '#646b78',
            },
        },
        shape: { borderRadius: 14 },
        typography: {
            fontFamily: '"Inter", "Segoe UI", sans-serif',
            button: { textTransform: 'none', fontWeight: 700 },
        },
        components: {
            MuiButton: {
                styleOverrides: {
                    root: { borderRadius: 10, paddingInline: 18 },
                },
            },
            MuiOutlinedInput: {
                styleOverrides: {
                    root: { backgroundColor: isDark ? '#202126' : '#ffffff' },
                },
            },
        },
    });
}
