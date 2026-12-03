import './bootstrap.js';
import '../css/app.css';
import React from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter } from 'react-router-dom';
import { App } from './src/App';
import { ColorModeProvider } from './src/hooks/useColorMode';
import { LanguageProvider } from './src/hooks/useLanguage';

const rootElement = document.getElementById('app');

if (!rootElement) {
    throw new Error('The frontend root element was not found.');
}

createRoot(rootElement).render(
    <React.StrictMode>
        <ColorModeProvider>
            <LanguageProvider>
                <BrowserRouter>
                    <App />
                </BrowserRouter>
            </LanguageProvider>
        </ColorModeProvider>
    </React.StrictMode>,
);
