import { FormControl, MenuItem, Select } from '@mui/material';
import type { SelectChangeEvent } from '@mui/material';
import { useLanguage, SUPPORTED_LANGUAGES } from '../hooks/useLanguage';

const languageNames = {
    EN: 'English',
    FR: 'Français',
} as const;

export function LanguageSelector() {
    const { language, setLanguage, t } = useLanguage();

    function handleChange(event: SelectChangeEvent<string>) {
        const selected = SUPPORTED_LANGUAGES.find((code) => code === event.target.value);
        if (selected) {
            setLanguage(selected);
        }
    }

    return (
        <FormControl size="small" variant="standard">
            <Select
                value={language}
                onChange={handleChange}
                disableUnderline
                inputProps={{ 'aria-label': t('Language') }}
                sx={{ minWidth: 48, color: 'inherit', fontWeight: 700 }}
            >
                {SUPPORTED_LANGUAGES.map((code) => (
                    <MenuItem key={code} value={code}>
                        {languageNames[code]}
                    </MenuItem>
                ))}
            </Select>
        </FormControl>
    );
}
