import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';
import temaPanel from './tailwind.tema-panel.js';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        // Componentes Livewire y enums (generan clases de color por estado).
        './app/Livewire/**/*.php',
        './app/Enums/**/*.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Inter Variable', ...defaultTheme.fontFamily.sans],
            },
            // Paleta de The Underground Auto, tomada del logo. Las variantes
            // "claro" y "oscuro" existen por contraste (mínimo 4.5:1 en texto):
            // el dorado del logo no se lee sobre blanco y el morado del logo
            // no alcanza en texto chico sobre negro.
            colors: {
                marca: {
                    negro: '#0B0B0F',        // fondo del catálogo y el login
                    superficie: '#16161D',   // tarjetas sobre el fondo negro
                    borde: '#2A2A33',        // bordes sobre el fondo negro
                    morado: '#9233BF',       // botones y líneas (blanco encima: 6.1:1)
                    'morado-hover': '#7B2AA3',
                    'morado-claro': '#B16BDB', // enlaces sobre negro (5.6:1)
                    dorado: '#E4A834',       // precios sobre negro (9.3:1)
                    'dorado-oscuro': '#8A5A00', // precios sobre blanco (5.9:1)
                    plata: '#C3C2C5',        // textos secundarios sobre negro
                },
            },
            boxShadow: {
                // Sombra suave y elevada para barras flotantes (nav inferior).
                'elevada': '0 -1px 3px 0 rgb(0 0 0 / 0.06), 0 -1px 2px -1px rgb(0 0 0 / 0.04)',
            },
        },
    },

    plugins: [forms, temaPanel],
};
