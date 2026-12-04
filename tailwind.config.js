import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    darkMode: 'class',

    theme: {
        extend: {
            fontFamily: {
                sans: ['Inter', ...defaultTheme.fontFamily.sans],
                display: ['Inter', ...defaultTheme.fontFamily.sans],
                mono: ['JetBrains Mono', 'Consolas', ...defaultTheme.fontFamily.mono],
            },

            colors: {
                // Textile brand palette — indigo = yarn/spool, used for primary actions.
                brand: {
                    50: '#eef2ff',
                    100: '#e0e7ff',
                    200: '#c7d2fe',
                    300: '#a5b4fc',
                    400: '#818cf8',
                    500: '#6366f1',
                    600: '#4f46e5',
                    700: '#4338ca',
                    800: '#3730a3',
                    900: '#312e81',
                },
                // Per-module accents (PLAN §1 "UI direction").
                module: {
                    purchase: '#6366f1',   // indigo
                    inventory: '#0d9488',   // teal
                    production: '#f59e0b', // amber
                    sales: '#e11d48',       // rose
                    quality: '#0891b2',     // cyan
                    formula: '#7c3aed',     // violet
                    wip: '#ea580c',         // orange
                },
                // Semantic surfaces driven by CSS variables so dark mode is one switch.
                surface: {
                    base: 'rgb(var(--surface-base) / <alpha-value>)',
                    card: 'rgb(var(--surface-card) / <alpha-value>)',
                    muted: 'rgb(var(--surface-muted) / <alpha-value>)',
                    line: 'rgb(var(--surface-line) / <alpha-value>)',
                    ink: 'rgb(var(--surface-ink) / <alpha-value>)',
                    soft: 'rgb(var(--surface-soft) / <alpha-value>)',
                },
            },

            boxShadow: {
                card: '0 1px 2px rgba(15, 23, 42, 0.06), 0 8px 24px -16px rgba(15, 23, 42, 0.25)',
                pop: '0 12px 32px -8px rgba(15, 23, 42, 0.22)',
                innerrail: 'inset -1px 0 0 rgb(var(--surface-line) / 1)',
            },

            keyframes: {
                'toast-in': {
                    '0%': { transform: 'translateX(16px)', opacity: '0' },
                    '100%': { transform: 'translateX(0)', opacity: '1' },
                },
                'fade-up': {
                    '0%': { transform: 'translateY(6px)', opacity: '0' },
                    '100%': { transform: 'translateY(0)', opacity: '1' },
                },
                shimmer: {
                    '100%': { transform: 'translateX(100%)' },
                },
            },

            animation: {
                'toast-in': 'toast-in .22s ease-out',
                'fade-up': 'fade-up .25s ease-out both',
            },
        },
    },

    plugins: [forms],
};
