import { computed, ref } from 'vue';

type ThemeMode = 'light' | 'dark';

const STORAGE_KEY = 'theme';
const mode = ref<ThemeMode>(readStored());

/** Escuro é o padrão; o claro só vale se o usuário escolheu (mesma regra do script no app.blade.php). */
function readStored(): ThemeMode {
    try {
        return localStorage.getItem(STORAGE_KEY) === 'light' ? 'light' : 'dark';
    } catch {
        return 'dark';
    }
}

function apply(): void {
    document.documentElement.classList.toggle('dark', mode.value === 'dark');
}

/** Tema claro/escuro, persistido no navegador e aplicado via classe `.dark`. */
export function useTheme() {
    function setMode(next: ThemeMode): void {
        mode.value = next;
        try {
            localStorage.setItem(STORAGE_KEY, next);
        } catch {
            // armazenamento indisponível (aba privada) — só aplica em memória
        }
        apply();
    }

    function toggle(): void {
        setMode(mode.value === 'dark' ? 'light' : 'dark');
    }

    const isLight = computed({
        get: () => mode.value === 'light',
        set: (light: boolean) => setMode(light ? 'light' : 'dark'),
    });

    return { mode, isLight, setMode, toggle };
}
