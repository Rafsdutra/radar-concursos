import { expect, type Page } from '@playwright/test';

export const PASSWORD = process.env.E2E_PASSWORD ?? 'e2e-senha-de-teste';
export const USER = 'e2e@radar.test';
export const ADMIN = 'e2e-admin@radar.test';

export async function login(page: Page, email: string = USER): Promise<void> {
    await page.goto('/login');
    await page.getByLabel('E-mail').fill(email);
    await page.locator('#password').fill(PASSWORD);
    await page.getByRole('button', { name: 'Entrar' }).click();
    // A primeira requisição (cache frio no volume do Windows) pode levar alguns segundos.
    await expect(page).toHaveURL(/\/dashboard$/, { timeout: 30_000 });
}
