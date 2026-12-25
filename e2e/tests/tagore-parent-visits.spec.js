const { test, expect } = require('@playwright/test');

async function signInAsParent(page) {
  await page.goto('/__e2e/session/parent');
  await page.goto('/tagore/parent');
  await page.getByRole('link', { name: /Campus visit/ }).click();
  await expect(page.getByRole('heading', { name: 'Plan a campus visit' })).toBeVisible();
}

async function submitVisitRequest(page, marker) {
  const studentSelect = page.locator('select[name="student_id"]');
  const institutionSelect = page.locator('select[name="institution_id"]');
  expect(await studentSelect.locator('option').count()).toBeGreaterThan(1);
  expect(await institutionSelect.locator('option').count()).toBeGreaterThan(1);
  const studentId = await studentSelect.locator('option').nth(1).getAttribute('value');
  const institutionId = await institutionSelect.locator('option').nth(1).getAttribute('value');
  await studentSelect.selectOption(studentId);
  await institutionSelect.selectOption(institutionId);

  const future = new Date(Date.now() + 3 * 24 * 60 * 60 * 1000);
  const localDateTime = new Date(future.getTime() - future.getTimezoneOffset() * 60000)
    .toISOString().slice(0, 16);
  await page.locator('input[name="requested_for"]').fill(localDateTime);
  await page.locator('input[name="visitor_count"]').fill('2');
  await page.locator('select[name="purpose"]').selectOption('campus_tour');
  await page.locator('textarea[name="notes"]').fill(marker);
  await page.getByRole('button', { name: 'Submit visit request' }).click();
  const row = page.locator('tbody tr').filter({ hasText: marker });
  await expect(row).toContainText('Pending');
  return row;
}

test('parent can request and cancel a campus visit', async ({ page }) => {
  await signInAsParent(page);
  const marker = 'E2E cancel visit ' + Date.now();
  const row = await submitVisitRequest(page, marker);
  page.once('dialog', async dialog => { await dialog.accept(); });
  await row.getByRole('button', { name: 'Cancel request' }).click();
  await expect(row).toContainText('Cancelled');
});

test('school owner can approve a linked-parent campus visit request', async ({ page }) => {
  await signInAsParent(page);
  const marker = 'E2E approve visit ' + Date.now();
  await submitVisitRequest(page, marker);

  await page.goto('/__e2e/session/owner');
  await page.goto('/tagore/parent/visits');
  const row = page.locator('tbody tr').filter({ hasText: marker });
  await expect(row).toContainText('Pending');
  await row.getByRole('button', { name: 'Approve' }).click();
  await expect(row).toContainText('Approved');
});


test('parent can switch between the monthly calendar and event list', async ({ page }) => {
  await page.goto('/__e2e/session/parent');
  await page.goto('/tagore/parent/calendar');
  const monthButton = page.getByRole('button', { name: 'Month', exact: true });
  const listButton = page.getByRole('button', { name: 'List', exact: true });
  const monthView = page.locator('[data-calendar-month-view]');
  const listView = page.locator('[data-calendar-list]');
  await expect(monthView).toBeVisible();
  await listButton.click();
  await expect(monthView).toBeHidden();
  await expect(listView).toBeVisible();
  await monthButton.click();
  await expect(monthView).toBeVisible();
  await expect(listView).toBeHidden();
});
