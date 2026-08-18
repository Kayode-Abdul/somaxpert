import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    darkMode: 'class',
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.tsx',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: [...defaultTheme.fontFamily.sans],
            },
            colors: {
                brand: {
                    50:  '#eaf6f7',
                    100: '#d0eeef',
                    200: '#a3dde0',
                    300: '#72c8cc',
                    400: '#51cbce',
                    500: '#3e8189',
                    600: '#356f76',
                    700: '#2c5c62',
                    800: '#234a4e',
                    900: '#1a3739',
                    950: '#0f2123',
                },
            },
        },
    },

    plugins: [forms],
};
