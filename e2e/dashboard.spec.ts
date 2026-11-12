import { expect, test } from '@playwright/test';

import { ADMIN, login } from './helpers';

test.describe('Radar de Concursos', () => {
    test('login leva ao início com os números do perfil padrão', async ({ page }) => {
        await login(page);
        await expect(page.getByRole('heading', { name: 'Início' })).toBeVisible();
        await expect(page.getByText('Inscrições abertas').first()).toBeVisible();
        await expect(page.getByText('Prefeitura de Curitiba').first()).toBeVisible(); // prazo da semana
    });

    test('listagem: compatíveis com prioritários primeiro, abas e busca refletida na URL', async ({ page }) => {
        await login(page);
        await page.goto('/concursos');

        const cards = page.locator('article');
        await expect(cards).toHaveCount(3);
        // TI e Técnico em Enfermagem (áreas prioritárias) antes do cargo comum.
        await expect(cards.nth(2)).toContainText('Câmara de Joinville');
        await expect(page.getByText('Prefeitura de Pelotas')).toHaveCount(0); // nível fundamental

        await page.getByRole('tab', { name: /A confirmar|Salário a confirmar/ }).click();
        await expect(page).toHaveURL(/tab=desconhecido/);
        await expect(page.locator('article')).toHaveCount(1);
        await expect(page.locator('article')).toContainText('Prefeitura de Lages');

        await page.getByRole('tab', { name: /Compatíveis/ }).click();
        await page.getByLabel('Buscar concursos').fill('joinville');
        await expect(page).toHaveURL(/q=joinville/);
        await expect(page.locator('article')).toHaveCount(1);
        await expect(page.locator('article')).toContainText('Câmara de Joinville');
    });

    test('detalhe: favoritar e marcar como inscrito aparece no calendário', async ({ page }) => {
        await login(page);
        await page.goto('/concursos');
        await page.getByRole('link', { name: 'Prefeitura de Curitiba' }).first().click();
        await expect(page).toHaveURL(/\/concursos\/\d+$/);
        await expect(page.getByRole('button', { name: 'Salvar anotações' })).toBeVisible();

        const saved = () =>
            page.waitForResponse((r) => r.url().includes('/tracking') && r.request().method() === 'PATCH');
        let done = saved();
        await page.getByRole('button', { name: 'Favoritar' }).first().click();
        await done;
        await expect(page.getByRole('button', { name: 'Remover dos favoritos' }).first()).toBeVisible();
        done = saved();
        await page.getByText('Inscrito', { exact: true }).first().click();
        await done;

        // A prova do seed é daqui a 20 dias: abre o calendário direto no mês dela.
        const prova = new Date();
        prova.setDate(prova.getDate() + 20);
        const mes = `${prova.getFullYear()}-${String(prova.getMonth() + 1).padStart(2, '0')}`;
        await page.goto(`/calendario?escopo=inscritos&mes=${mes}`);
        await expect(page.getByRole('link', { name: /Prova · Prefeitura de Curitiba/ }).first()).toBeVisible();

        // Trocar o escopo pela interface reflete na URL.
        await page.getByText('Favoritos', { exact: true }).first().click();
        await expect(page).toHaveURL(/escopo=favoritos/);
    });

    test('preferências de notificação são salvas', async ({ page }) => {
        await login(page);
        await page.goto('/notificacoes');
        await page.getByRole('tab', { name: 'Preferências' }).click();
        await page.getByLabel('Silêncio do push').fill('22:00');
        await page.getByLabel('Fim do silêncio').fill('07:00');
        await page.getByRole('button', { name: 'Salvar preferências' }).click();
        await expect(page.getByText('Preferências salvas.')).toBeVisible();

        await page.reload();
        await page.getByRole('tab', { name: 'Preferências' }).click();
        await expect(page.getByLabel('Silêncio do push')).toHaveValue('22:00');
    });

    test('admin vê a fila de revisão e o painel de fontes', async ({ page }) => {
        await login(page, ADMIN);
        await page.goto('/admin/revisao');
        const lages = page.getByRole('link', { name: /Prefeitura de Lages/ });
        await expect(lages).toBeVisible();
        await lages.click();
        await expect(page.getByRole('button', { name: 'Salvar revisão' })).toBeVisible();

        await page.goto('/admin/sources');
        await expect(page.getByText('Fundação La Salle').first()).toBeVisible();
    });
});
