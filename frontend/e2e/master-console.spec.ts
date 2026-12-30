import { expect, test } from '@playwright/test'
import { shot } from './support'

// The master console (2026-12-30): its own sign-in and the Companies page.
// Read-only: every writing request to the companies is blocked, and the
// forms are opened and closed.

const master = { user: process.env.E2E_MASTER_USER ?? '', password: process.env.E2E_MASTER_PASSWORD ?? '' }

test('the master console has its own sign-in page', async ({ page }, testInfo) => {
  await page.goto('/master')
  await expect(page).toHaveURL(/\/master\/login/)
  await expect(page.getByRole('heading', { name: 'Master console' })).toBeVisible()
  await shot(page, testInfo, 'master-login')
})

test('Companies: the list, and the new, edit, admin and status dialogs', async ({ page }, testInfo) => {
  test.skip(!master.user, 'E2E_MASTER_USER is not set')
  await page.route('**/api/v1/master/companies**', (r) => (r.request().method() === 'GET' ? r.continue() : r.abort()))

  await page.goto('/master/login')
  await page.locator('#master_user_name').fill(master.user)
  await page.locator('#master_password').fill(master.password)
  await page.getByRole('button', { name: 'Sign in' }).click()
  await expect(page).toHaveURL(/\/master$/)
  await expect(page.getByRole('heading', { name: 'Companies', exact: true, level: 1 })).toBeVisible()
  await expect(page.getByRole('button', { name: /^Deactivate / }).first()).toBeVisible()
  await shot(page, testInfo, 'master-companies')

  await page.getByRole('button', { name: 'New company' }).click()
  await page.getByRole('button', { name: 'Save' }).click()
  await expect(page.getByText('Company name is required.')).toBeVisible()
  await expect(page.locator('#admin_user_name')).toBeVisible()
  await shot(page, testInfo, 'master-new-company')
  await page.getByRole('button', { name: 'Cancel' }).click()

  await page.getByRole('button', { name: /^Edit / }).first().click()
  await expect(page.locator('#company_name')).not.toHaveValue('')
  await page.getByRole('button', { name: 'Cancel' }).click()

  await page.getByRole('button', { name: /^Admin of / }).first().click()
  await expect(page.locator('#current_password')).toBeVisible()
  await shot(page, testInfo, 'master-company-admin')
  await page.getByRole('button', { name: 'Cancel' }).click()

  await page.getByRole('button', { name: /^Deactivate / }).first().click()
  await expect(page.getByRole('heading', { name: 'Switch company off' })).toBeVisible()
  await page.getByRole('button', { name: 'Cancel' }).click()

  await page.goto('/master/account')
  await expect(page.getByLabel('Current password')).toBeVisible()
  await shot(page, testInfo, 'master-account')
})
