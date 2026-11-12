import { execSync } from 'node:child_process';

/** Remove o container do servidor E2E (no Windows o Playwright não encerra o `docker compose run`). */
export default function globalTeardown(): void {
    if (process.env.E2E_SERVER_CMD) return;
    try {
        execSync('docker rm -f radar-e2e', { stdio: 'ignore' });
    } catch {
        // já removido
    }
}
