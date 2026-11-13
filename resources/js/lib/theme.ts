import { definePreset } from '@primeuix/themes';
import Aura from '@primeuix/themes/aura';

/**
 * Identidade visual do EditalRadar sobre o Aura do PrimeVue 4:
 * destaque roxo/magenta (com degradê vinho → roxo nos detalhes, ver `.bg-brand` no app.css)
 * e superfícies grafite (fundo bem escuro, cartões um tom acima).
 */
const orchid = {
    50: '#fbf3fd',
    100: '#f5e4fa',
    200: '#ebc9f4',
    300: '#dca0ea',
    400: '#c66fdb',
    500: '#a94bc4',
    600: '#8e36a6',
    700: '#742b87',
    800: '#5f256d',
    900: '#4e2159',
    950: '#320b3a',
};

const graphite = {
    0: '#ffffff',
    50: '#f6f6f8',
    100: '#ececf0',
    200: '#dcdce3',
    300: '#bdbdc8',
    400: '#91919f',
    500: '#6e6e7b',
    600: '#53535f',
    700: '#3c3c46',
    800: '#2a2a32',
    900: '#1b1b21',
    950: '#111115',
};

export const EditalRadarTheme = definePreset(Aura, {
    semantic: {
        primary: orchid,
        colorScheme: {
            light: { surface: graphite },
            dark: { surface: graphite },
        },
    },
});

/** Cor da barra de progresso do Inertia e do `theme-color` (roxo do destaque). */
export const BRAND_COLOR = '#a94bc4';
