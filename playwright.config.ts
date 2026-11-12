import { defineConfig, devices } from '@playwright/test';

/**
 * E2E do dashboard. Por padrão sobe o app no container com um banco próprio (radar_e2e),
 * recriado e semeado pelo E2eSeeder a cada execução. Usa o servidor embutido do PHP (php -S) em vez
 * de `artisan serve`, que não repassa variáveis como DB_DATABASE ao processo do servidor. No CI, E2E_SERVER_CMD sobe o app direto.
 */
const port = Number(process.env.E2E_PORT ?? 8001);
const baseURL = process.env.E2E_BASE_URL ?? `http://localhost:${port}`;

const env = [
    `APP_URL=${baseURL}`,
    'DB_DATABASE=radar_e2e',
    'QUEUE_CONNECTION=sync',
    'BROADCAST_CONNECTION=null',
    'MAIL_MAILER=array',
    'SESSION_DRIVER=file',
    'CACHE_STORE=file',
    'DOCUMENTS_PROCESSING_ENABLED=false',
    'LLM_EXTRACTION_ENABLED=false',
    'VAPID_PUBLIC_KEY=',
];

const dockerCmd = [
    `docker compose run --rm -T --name radar-e2e -p ${port}:${port}`,
    ...env.map((e) => `-e ${e}`),
    `app sh -c "php artisan migrate:fresh --seed --seeder=E2eSeeder --force && cd public && PHP_CLI_SERVER_WORKERS=4 php -S 0.0.0.0:${port} ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php"`,
].join(' ');

export default defineConfig({
    testDir: './e2e',
    globalTeardown: './e2e/teardown.ts',
    fullyParallel: false,
    workers: 1,
    retries: process.env.CI ? 1 : 0,
    reporter: process.env.CI ? [['github'], ['html', { open: 'never' }]] : [['list']],
    timeout: 30_000,
    use: {
        baseURL,
        locale: 'pt-BR',
        timezoneId: 'America/Sao_Paulo',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },
    projects: [
        { name: 'desktop', use: { ...devices['Desktop Chrome'] }, testIgnore: /mobile.spec.ts/ },
        { name: 'celular', use: { ...devices['Pixel 7'] }, testMatch: /mobile\.spec\.ts/ },
    ],
    webServer: {
        command: process.env.E2E_SERVER_CMD ?? dockerCmd,
        url: `${baseURL}/login`,
        timeout: 240_000,
        reuseExistingServer: false,
        stdout: 'ignore',
        stderr: 'pipe',
    },
});
