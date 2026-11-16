// Capturas de tela do README (docs/img). Roda contra o ambiente de desenvolvimento já no ar:
//   npm run build
//   DEMO_EMAIL=... DEMO_PASSWORD=... node scripts/screenshots.mjs [http://localhost:8000]
// Use um usuário de demonstração (o e-mail aparece no menu lateral).
import { chromium, devices } from '@playwright/test';

const baseURL = process.argv[2] ?? 'http://localhost:8000';
const { DEMO_EMAIL: email, DEMO_PASSWORD: password } = process.env;
if (!email || !password) {
    console.error('Defina DEMO_EMAIL e DEMO_PASSWORD.');
    process.exit(1);
}
const out = (name) => `docs/img/${name}.png`;

async function login(page) {
    await page.goto(`${baseURL}/login`);
    await page.getByLabel('E-mail').fill(email);
    await page.locator('#password').fill(password);
    await page.getByRole('button', { name: 'Entrar' }).click();
    await page.waitForURL(/\/dashboard$/, { timeout: 60_000 });
}

async function settle(page) {
    await page.waitForLoadState('networkidle');
    await page.waitForTimeout(600); // animações e gráficos
}

async function shoot(page, path, name) {
    await page.goto(`${baseURL}${path}`);
    await settle(page);
    await page.screenshot({ path: out(name) });
    console.log(out(name));
}

const browser = await chromium.launch();
const theme = (mode) => `try { localStorage.setItem('theme', '${mode}') } catch {}`;

// Computador, tema escuro (padrão)
const desktop = await browser.newContext({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 1, locale: 'pt-BR' });
const page = await desktop.newPage();
await page.addInitScript(theme('dark'));
await login(page);
await shoot(page, '/dashboard', 'dashboard');
await shoot(page, '/concursos', 'concursos');
await page.locator('article a[href*="/concursos/"]').first().click();
await page.waitForURL(/\/concursos\/\d+$/);
await settle(page);
await page.screenshot({ path: out('concurso') });
console.log(out('concurso'));
await shoot(page, '/calendario', 'calendario');
await shoot(page, '/admin/revisao', 'revisao');
const comSugestao = page.locator('a[href*="/admin/revisao/"]');
await page.goto(`${baseURL}/admin/revisao?motivo=com_sugestao`);
await settle(page);
if ((await comSugestao.count()) > 0) {
    await comSugestao.first().click();
    await settle(page);
    await page.screenshot({ path: out('revisao-ia'), fullPage: true });
    console.log(out('revisao-ia'));
}

// Tema claro
const light = await browser.newContext({ viewport: { width: 1440, height: 900 }, locale: 'pt-BR' });
const lightPage = await light.newPage();
await lightPage.addInitScript(theme('light'));
await login(lightPage);
await shoot(lightPage, '/concursos', 'concursos-claro');

// Celular
const mobile = await browser.newContext({ ...devices['Pixel 7'], locale: 'pt-BR' });
const mobilePage = await mobile.newPage();
await mobilePage.addInitScript(theme('dark'));
await login(mobilePage);
await shoot(mobilePage, '/concursos', 'celular');

await browser.close();
