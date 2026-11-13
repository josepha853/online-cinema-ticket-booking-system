import { IconButton, Tooltip } from '@mui/material';
import DarkModeRoundedIcon from '@mui/icons-material/DarkModeRounded';
import LightModeRoundedIcon from '@mui/icons-material/LightModeRounded';
import { useColorMode } from '../hooks/useColorMode';

export function ColorModeToggle() {
    const { mode, toggleColorMode } = useColorMode();
    const nextMode = mode === 'dark' ? 'light' : 'dark';

    return (
        <Tooltip title={`Switch to ${nextMode} mode`}>
            <IconButton
                className="color-mode-toggle"
                aria-label={`Switch to ${nextMode} mode`}
                onClick={toggleColorMode}
                color="inherit"
                size="small"
            >
                {mode === 'dark' ? <LightModeRoundedIcon /> : <DarkModeRoundedIcon />}
            </IconButton>
        </Tooltip>
    );
}
