import { expect, test, type Page } from '@playwright/test'
import { adminCredentials, appCredentials, shot, signInToAdminConsole } from './support'

// The Columns button of the listing tables (2026-12-08), in both logins.
// Read-only: the picker is opened and closed, nothing is ticked or moved,
// because a choice is saved to the account.

async function openPicker(page: Page) {
  await page.getByTestId('column-picker').first().getByRole('button', { name: /columns/i }).click()
  return page.getByTestId('column-picker').first().getByRole('group')
}

test.describe('admin console', () => {
  test.skip(!adminCredentials.user, 'Set E2E_ADMIN_USER / E2E_ADMIN_PASSWORD in .env.e2e')

  test('the Users list offers its columns, identity and actions locked', async ({ page }, testInfo) => {
    await signInToAdminConsole(page)
    const panel = await openPicker(page)
    for (const label of ['User name', 'Phone no', 'Role', 'Salary person', 'Per day salary (₹)', 'Status', 'Actions']) {
      await expect(panel.getByText(label, { exact: true })).toBeVisible()
    }
    await expect(panel.getByRole('checkbox', { name: 'User name' })).toBeDisabled()
    await expect(panel.getByRole('checkbox', { name: 'Actions' })).toBeDisabled()
    await expect(panel.getByRole('checkbox', { name: 'Role' })).toBeEnabled()
    await shot(page, testInfo, 'admin-users-columns')
    await page.keyboard.press('Escape')
    await expect(panel).toHaveCount(0)
  })
})

test.describe('app', () => {
  test.skip(!appCredentials.user, 'Set E2E_APP_USER / E2E_APP_PASSWORD in .env.e2e')

  test('One Day Action has one picker for stock and one for cash', async ({ page }, testInfo) => {
    await page.goto('/login')
    await page.locator('#app_user_name').fill(appCredentials.user)
    await page.locator('#app_password').fill(appCredentials.password)
    await page.getByRole('button', { name: 'Sign in' }).click()
    await expect(page).not.toHaveURL(/\/login/)

    await page.goto('/one-day-action')
    await page.getByRole('button', { name: /Stock Report/ }).click()
    await page.getByRole('button', { name: /Cash Management Report/ }).click()
    await expect(page.getByRole('button', { name: 'Stock columns' })).toBeVisible()
    await expect(page.getByRole('button', { name: 'Cash columns' })).toBeVisible()

    const panel = await openPicker(page)
    await expect(panel.getByRole('checkbox', { name: 'Stock ID' })).toBeDisabled()
    await expect(panel.getByRole('checkbox', { name: 'Grams' })).toBeEnabled()
    await shot(page, testInfo, 'app-one-day-action-columns')
  })
})
