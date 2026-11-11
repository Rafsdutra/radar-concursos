import { ref } from 'vue';

type ThemeMode = 'light' | 'dark' | 'system';

const STORAGE_KEY = 'theme';
const mode = ref<ThemeMode>(readStored());

function readStored(): ThemeMode {
    try {
        const v = localStorage.getItem(STORAGE_KEY);
        return v === 'light' || v === 'dark' ? v : 'system';
    } catch {
        return 'system';
    }
}

function systemPrefersDark(): boolean {
    return window.matchMedia('(prefers-color-scheme: dark)').matches;
}

function apply(): void {
    const dark = mode.value === 'dark' || (mode.value === 'system' && systemPrefersDark());
    document.documentElement.classList.toggle('dark', dark);
}

/** Tema claro/escuro/sistema, persistido no navegador e aplicado via classe `.dark`. */
export function useTheme() {
    function setMode(next: ThemeMode): void {
        mode.value = next;
        try {
            if (next === 'system') localStorage.removeItem(STORAGE_KEY);
            else localStorage.setItem(STORAGE_KEY, next);
        } catch {
            // armazenamento indisponível (aba privada) — só aplica em memória
        }
        apply();
    }

    function toggle(): void {
        const isDark = document.documentElement.classList.contains('dark');
        setMode(isDark ? 'light' : 'dark');
    }

    return { mode, setMode, toggle };
}

window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => {
    if (mode.value === 'system') apply();
});
