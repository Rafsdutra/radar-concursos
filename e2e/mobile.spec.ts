import { expect, test } from '@playwright/test';

import { login } from './helpers';

test('celular: navegação inferior, filtros em gaveta e calendário em lista', async ({ page }) => {
    await login(page);

    const nav = page.locator('nav.fixed');
    await expect(nav).toBeVisible();
    await nav.getByRole('link', { name: 'Concursos' }).click();
    await expect(page.locator('article')).toHaveCount(3);

    await page.getByRole('button', { name: /^Filtros/ }).click();
    await expect(page.getByRole('button', { name: /Ver 3 resultado/ })).toBeVisible();
    await page.getByRole('button', { name: /Ver 3 resultado/ }).click();

    await nav.getByRole('link', { name: 'Calendário' }).click();
    await expect(page).toHaveURL(/\/calendario/);
    // No celular a grade some e entra a lista por dia.
    await expect(page.locator('.grid-cols-7').first()).toBeHidden();
});
