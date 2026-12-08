import { expect, test } from '@playwright/test'
import { adminCredentials, shot, signInToAdminConsole } from './support'

// Delete asks for a password, and a filter's X shows everything (2026-12-08).
// Read-only: the delete prompt is opened and cancelled.

test.describe('admin console', () => {
  test.skip(!adminCredentials.user, 'Set E2E_ADMIN_USER / E2E_ADMIN_PASSWORD in .env.e2e')

  test('deleting an item asks for the special password', async ({ page }, testInfo) => {
    await signInToAdminConsole(page)
    await page.goto('/admin/items')
    await page.getByRole('button', { name: /^Delete / }).first().click()
    await expect(page.locator('#special_password_confirm')).toBeVisible()
    await shot(page, testInfo, 'admin-item-delete-password')
    await page.getByRole('button', { name: 'Cancel' }).click()
    await expect(page.locator('#special_password_confirm')).toHaveCount(0)
  })

  test('the X on the Users status filter shows every status', async ({ page }, testInfo) => {
    await signInToAdminConsole(page)
    await page.goto('/admin/users')
    const status = page.getByRole('button', { name: 'Filter by status' }).or(page.getByRole('button', { name: /^Active/ })).first()
    await status.getByRole('button', { name: 'Clear selection' }).click()
    await expect(page.getByText('All statuses')).toBeVisible()
    await shot(page, testInfo, 'admin-users-all-statuses')
  })
})
