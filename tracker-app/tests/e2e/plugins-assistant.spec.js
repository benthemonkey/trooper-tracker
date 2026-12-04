// The Ask plugin's drawer on a Blade page and a Svelte page. Claude's answer is faked in the
// browser, so no API key is needed and nothing is sent to Anthropic. Ask can only be enabled
// where its Composer package (anthropic-ai/sdk) is installed; elsewhere the test is skipped.
import { test, expect } from '@playwright/test';
import { personas } from './support/personas.js';

function askRow(page) {
    return page.getByRole('row').filter({ hasText: '(assistant)' });
}

async function setAsk(page, action) {
    await page.goto('/admin/plugins');
    await askRow(page).getByRole('button', { name: action }).click();

    const dialog = page.getByRole('dialog');
    if (await dialog.isVisible()) {
        await dialog.getByRole('button', { name: action }).click();
    }
}

test.describe('Ask', () => {
    test.use({ storageState: personas.admin.storageState });

    test('answers a question and takes the member to the page', async ({ page }) => {
        await page.goto('/admin/plugins');
        const enable = askRow(page).getByRole('button', { name: 'Enable' });
        test.skip(
            (await enable.count()) === 0 || !(await enable.isEnabled()),
            'anthropic-ai/sdk is not installed, so Ask cannot be enabled',
        );

        await setAsk(page, 'Enable');
        await expect(askRow(page)).toContainText('Enabled');

        try {
            await page.route('**/plugins/assistant/ask', (route) => route.fulfill({
                json: {
                    status: 'answered',
                    answer: 'Open My account and pick the Costumes tab.',
                    pages: [{ key: 'account', label: 'My account', url: '/account' }],
                },
            }));

            await page.goto('/faq');
            await page.locator('.navbar').getByRole('button', { name: 'Ask' }).click();
            const drawer = page.getByRole('dialog', { name: 'Ask' });
            await expect(drawer).toBeVisible();

            await drawer.getByLabel('Your question').fill('How do I add a costume?');
            await drawer.getByLabel('Your question').press('Enter');
            await expect(drawer.getByText('Open My account and pick the Costumes tab.')).toBeVisible();

            await drawer.getByRole('link', { name: 'Take me there: My account' }).click();
            await expect(page).toHaveURL(/\/account$/);

            // The account page is a Svelte page; the conversation is still there.
            await page.locator('.navbar').getByRole('button', { name: 'Ask' }).click();
            await expect(page.getByRole('dialog', { name: 'Ask' }).getByText('How do I add a costume?')).toBeVisible();
        } finally {
            await setAsk(page, 'Disable');
        }
    });
});
