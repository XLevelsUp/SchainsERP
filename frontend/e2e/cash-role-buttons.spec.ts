import { expect, test } from '@playwright/test'
import { adminCredentials, appCredentials, shot, signInToAdminConsole } from './support'

// Cash Management's buttons per role (agreed 2026-12-19). Read-only, like
// every browser test here (the database is the shared one): the Roles View
// is opened and closed without saving, and Cash Management is only looked at.

const ALL_SEVEN = ['PAY', 'Purchase Gold', 'Gold To Cash', 'RECEIVE', 'Cash To Gold', 'Sale Gold', 'Auto Entry']

test.describe('admin console', () => {
  test.skip(!adminCredentials.user, 'Set E2E_ADMIN_USER / E2E_ADMIN_PASSWORD in .env.e2e')

  test("a role's View has the seven Cash Management tick boxes", async ({ page }, testInfo) => {
    await signInToAdminConsole(page)
    await page.goto('/admin/roles')
    const view = page.getByRole('button', { name: 'View SALARY' })
    test.skip(!(await view.count()), 'No SALARY role')
    await view.click()

    const dialog = page.getByRole('dialog', { name: 'SALARY' })
    const section = dialog.getByTestId('role-cash-actions')
    await expect(section.getByRole('heading', { name: 'Cash Management buttons' })).toBeVisible()
    for (const name of ALL_SEVEN) {
      await expect(section.getByRole('checkbox', { name, exact: true })).toBeVisible()
    }
    // Nothing changed yet, so nothing to save.
    await expect(dialog.getByRole('button', { name: 'Save' })).toBeDisabled()

    await shot(page, testInfo, 'admin-role-cash-buttons')
    await dialog.getByRole('button', { name: 'Close' }).last().click()
    await expect(dialog).toHaveCount(0)
  })
})

test.describe('app', () => {
  test.skip(!appCredentials.user, 'Set E2E_APP_USER / E2E_APP_PASSWORD in .env.e2e')

  test("a SALARY user's Cash Management shows only the role's buttons", async ({ page }, testInfo) => {
    await page.goto('/login')
    await page.locator('#app_user_name').fill(appCredentials.user)
    await page.locator('#app_password').fill(appCredentials.password)
    await page.getByRole('button', { name: 'Sign in' }).click()
    await expect(page).not.toHaveURL(/\/login/)

    await page.goto('/cash-management')
    await expect(page.locator('#head')).toBeVisible()
    if (await page.locator('#head').getByText('Select a head…').count()) {
      await page.locator('#head').click()
      const firstHead = page.getByRole('option').first()
      test.skip(!(await firstHead.count()), 'No head to pick')
      await firstHead.click()
    }

    // Pick a SALARY user through the Roles filter, keeping the list the page got:
    // each row says which buttons its role allows.
    await page.locator('#role').click()
    const salary = page.getByRole('option', { name: 'SALARY', exact: true })
    test.skip(!(await salary.count()), 'No SALARY role')
    const listed = page.waitForResponse((r) => r.url().includes('/user-details?') && r.url().includes('type=SALARY'))
    await salary.click()
    const rows = ((await (await listed).json()).data ?? []) as { cash_actions?: string[] }[]
    await page.locator('#user').click()
    const firstUser = page.getByRole('option').first()
    test.skip(!rows.length || !(await firstUser.count()), 'The head has no SALARY user')
    await firstUser.click()

    const entries = page.locator('section[aria-labelledby="manual-entries-heading"]')
    test.skip(!(await entries.count()), 'The signed-in user cannot create cash entries')

    // Exactly the role's buttons show (SALARY starts on PAY and RECEIVE).
    const labels: Record<string, string> = {
      PAY: 'PAY', PURCHASE_GOLD: 'Purchase Gold', GOLD_TO_CASH: 'Gold To Cash', RECEIVE: 'RECEIVE',
      CASH_TO_GOLD: 'Cash To Gold', SALE_GOLD: 'Sale Gold', AUTO_ENTRY: 'Auto Entry',
    }
    const expected = (rows[0]!.cash_actions ?? Object.keys(labels)).map((key) => labels[key])
    const shown: string[] = []
    for (const name of ALL_SEVEN) {
      if (await entries.getByRole('button', { name, exact: true }).count()) shown.push(name)
    }
    expect(shown).toEqual(ALL_SEVEN.filter((name) => expected.includes(name)))

    await shot(page, testInfo, 'app-cash-salary-buttons')
  })
})
