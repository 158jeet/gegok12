const { test, expect } = require('@playwright/test');

test('parent can open a read-only online exam progress view for linked children', async ({ page }) => {
  await page.goto('/__e2e/session/parent');
  await page.goto('/tagore/parent');
  await expect(page.getByRole('link', { name: /Online exam progress/i })).toBeVisible();
  await page.getByRole('link', { name: /Online exam progress/i }).click();
  await expect(page.getByRole('heading', { name: 'Online exam progress' })).toBeVisible();
  await expect(page.getByRole('heading', { name: "Children's online exams" })).toBeVisible();
  await expect(page.locator('body')).not.toContainText('answer_key_json');
  await expect(page.locator('body')).not.toContainText('options_json');

  const dimensions = await page.evaluate(() => ({
    viewport: document.documentElement.clientWidth,
    content: Math.max(document.documentElement.scrollWidth, document.body.scrollWidth)
  }));
  expect(dimensions.content).toBeLessThanOrEqual(dimensions.viewport + 2);
});
