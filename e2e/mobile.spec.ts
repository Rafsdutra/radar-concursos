import { expect, test } from '@playwright/test';

import { ADMIN, login } from './helpers';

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

test('celular: a página Conta dá acesso à administração e ao "Sair"', async ({ page }) => {
    await login(page, ADMIN);

    // A barra lateral, onde ficam o "Sair" e os itens de admin, não aparece no celular.
    await expect(page.locator('aside')).toBeHidden();
    await page.locator('nav.fixed').getByRole('link', { name: 'Conta' }).click();
    await expect(page.getByRole('link', { name: /Revisão de extração/ })).toBeVisible();

    await page.getByTestId('logout').click();
    await expect(page).toHaveURL(/\/login$/);
});
