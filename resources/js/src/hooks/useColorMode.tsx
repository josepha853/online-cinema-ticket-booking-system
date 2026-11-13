import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import type { ReactNode } from 'react';
import { CssBaseline, ThemeProvider } from '@mui/material';
import type { PaletteMode } from '@mui/material/styles';
import { createAppTheme } from '../theme';

const storageKey = 'cinemabook-color-mode';

interface ColorModeContextValue {
    mode: PaletteMode;
    toggleColorMode: () => void;
}

const ColorModeContext = createContext<ColorModeContextValue | null>(null);

export function ColorModeProvider({ children }: { children: ReactNode }) {
    const [mode, setMode] = useState<PaletteMode>(() => {
        const savedMode = window.localStorage.getItem(storageKey);

        return savedMode === 'light' ? 'light' : 'dark';
    });
    const theme = useMemo(() => createAppTheme(mode), [mode]);
    const toggleColorMode = useCallback(() => {
        setMode((current) => current === 'dark' ? 'light' : 'dark');
    }, []);
    const contextValue = useMemo(() => ({ mode, toggleColorMode }), [mode, toggleColorMode]);

    useEffect(() => {
        document.documentElement.dataset.colorMode = mode;
        window.localStorage.setItem(storageKey, mode);
    }, [mode]);

    return (
        <ColorModeContext.Provider value={contextValue}>
            <ThemeProvider theme={theme}>
                <CssBaseline />
                {children}
            </ThemeProvider>
        </ColorModeContext.Provider>
    );
}

export function useColorMode(): ColorModeContextValue {
    const context = useContext(ColorModeContext);

    if (!context) {
        throw new Error('useColorMode must be used within ColorModeProvider.');
    }

    return context;
}
