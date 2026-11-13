import { toRaw } from 'vue';

/**
 * Cópia profunda de dados vindos das props (JSON do servidor).
 * `structuredClone` direto falha com DataCloneError quando o objeto é um Proxy reativo do Vue
 * (props aninhadas da página do Inertia); `toRaw` só desembrulha o primeiro nível, então a cópia
 * vai via JSON, suficiente para dados que já chegaram como JSON.
 */
export function cloneProps<T>(value: T): T {
    return JSON.parse(JSON.stringify(toRaw(value))) as T;
}
