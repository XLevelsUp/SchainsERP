import { expect, test } from '@playwright/test'
import { adminCredentials, answerCompanyPrompt, appCredentials, pick, shot, signInToAdminConsole } from './support'

// Salary Details -> Cash Management (agreed 2026-12-17). Saving a salary
// period writes a cash entry, IN from the salary person to the Head picked
// on the form, and Cash Management shows a green box for a picked salary
// person: their latest saved period and their balance.
//
// Read-only, like every browser test here (the database is the shared one):
// no salary is saved and nothing is recorded.

test.describe('console', () => {
  test.skip(!adminCredentials.user, 'Set E2E_ADMIN_USER / E2E_ADMIN_PASSWORD in .env.e2e')

  test('Salary Details takes a Head and says the salary goes to Cash Management', async ({ page }, testInfo) => {
    await signInToAdminConsole(page)
    await page.goto('/admin/salary/details')
    await expect(page.getByRole('heading', { name: 'Salary Details' }).first()).toBeVisible()
    test.skip(!(await answerCompanyPrompt(page)), 'Set E2E_ADMIN_SPECIAL_PASSWORD in .env.e2e')

    await expect(page.getByRole('columnheader', { name: 'Head', exact: true }).first()).toBeVisible()

    await page.getByRole('button', { name: 'New salary' }).click()
    const dialog = page.getByRole('dialog')
    await expect(dialog.locator('#sd_head')).toBeVisible()
    await expect(dialog.getByTestId('sd-cash-note')).toContainText('Cash Management')
    // Without a Head the form refuses before anything is sent.
    await dialog.getByRole('button', { name: 'Save' }).click()
    await expect(dialog.getByText('Choose the head that pays this salary.')).toBeVisible()
    await shot(page, testInfo, 'admin-salary-details-head')
    await dialog.getByRole('button', { name: 'Close' }).last().click()
    await expect(dialog).toHaveCount(0)
  })
})

test.describe('app', () => {
  test.skip(!appCredentials.user, 'Set E2E_APP_USER / E2E_APP_PASSWORD in .env.e2e')

  test("Cash Management shows a salary person's green box only with a saved salary", async ({ page }, testInfo) => {
    await page.goto('/login')
    await page.locator('#app_user_name').fill(appCredentials.user)
    await page.locator('#app_password').fill(appCredentials.password)
    await page.getByRole('button', { name: 'Sign in' }).click()
    await expect(page).not.toHaveURL(/\/login/)

    await page.goto('/cash-management')
    await expect(page.locator('#head')).toBeVisible()
    // No user picked: no box.
    await expect(page.getByTestId('cm-salary-box')).toHaveCount(0)

    // A head opens on itself (2026-12-17); anyone else picks the first head.
    if (await page.locator('#head').getByText('Select a head…').count()) {
      await page.locator('#head').click()
      const firstHead = page.getByRole('option').first()
      if (!(await firstHead.count())) return
      await firstHead.click()
    }

    // Narrow the users to SALARY and pick the first one, if the head has any.
    // Wait for the SALARY list: the dev server answers one request at a time.
    const salaryList = page
      .waitForResponse((r) => r.url().includes('/user-details?') && r.url().includes('type=SALARY'), { timeout: 30_000 })
      .catch(() => undefined)
    await pick(page, 'role', 'SALARY').catch(() => undefined)
    await salaryList
    await page.locator('#user').click()
    const firstUser = page.getByRole('option').first()
    if (!(await firstUser.count())) {
      await page.keyboard.press('Escape')
      await shot(page, testInfo, 'app-cash-management-salary-box')
      return
    }
    const summary = page.waitForResponse((r) => r.url().includes('/cash-txn-details/salary-summary'), { timeout: 30_000 })
    await firstUser.click()
    const body = (await (await summary).json()) as { data?: { period?: unknown } }

    // The box follows the person's latest saved salary period.
    if (body.data?.period) {
      await expect(page.getByTestId('cm-salary-box')).toBeVisible()
      await expect(page.getByTestId('cm-salary-box')).toContainText('Salary =')
    } else {
      await expect(page.getByTestId('cm-salary-box')).toHaveCount(0)
    }
    await shot(page, testInfo, 'app-cash-management-salary-box')
  })
})
