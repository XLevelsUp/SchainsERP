import { expect, test, type Locator, type Page } from '@playwright/test'
import { appCredentials, shot } from './support'

// Cash Management's Pay ("Add Expense") and Gold To Cash ("Add Gold To
// Cash"), laid out as the legacy dialogs (2026-12-19). Read-only, like every
// browser test here (the database is the shared one): each dialog is opened,
// checked and closed, never saved.

test.describe('app', () => {
  test.skip(!appCredentials.user, 'Set E2E_APP_USER / E2E_APP_PASSWORD in .env.e2e')

  // Signs in, opens Cash Management on a head and picks its first user.
  // Returns false when there's no head or user to pick.
  async function openWithUser(page: Page): Promise<boolean> {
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
      // The list comes from the API: wait for it before deciding it is empty.
      await firstHead.waitFor({ timeout: 15_000 }).catch(() => {})
      if (!(await firstHead.count())) return false
      await firstHead.click()
    }
    await page.locator('#user').click()
    const firstUser = page.getByRole('option').first()
    await firstUser.waitFor({ timeout: 15_000 }).catch(() => {})
    if (!(await firstUser.count())) return false
    await firstUser.click()
    return true
  }

  // The fields sit top to bottom in this order.
  async function expectInOrder(dialog: Locator, ids: string[]) {
    const tops: number[] = []
    for (const id of ids) {
      const box = await dialog.locator(id).first().boundingBox()
      tops.push(box ? Math.round(box.y) : -1)
    }
    expect(tops.every((top) => top >= 0)).toBe(true)
    expect(tops.every((top, i) => i === 0 || top > tops[i - 1]!)).toBe(true)
  }

  test('Pay has the legacy "Add Expense" fields in the legacy order', async ({ page }, testInfo) => {
    test.skip(!(await openWithUser(page)), 'The signed-in user has no head or user to pick')
    const button = page.getByRole('button', { name: 'OUT', exact: true })
    test.skip(!(await button.count()), 'The signed-in user cannot create cash entries')
    await button.click()

    const dialog = page.getByRole('dialog', { name: 'Add Expense' })
    await expect(dialog.getByTestId('pay-parties')).toContainText(' to ')
    await expect(dialog.getByRole('columnheader', { name: 'Hand Cash', exact: true }).first()).toBeVisible()
    await expectInOrder(dialog, [
      '#category_id',
      '#amount',
      '#payment_method',
      '#amnt_transfer_from_head',
      '#remarks',
      '[data-testid="file-input-selected"]',
      '#remainder_at',
      '#remainder',
    ])
    await expect(dialog.getByRole('button', { name: 'Take Photo' })).toBeVisible()
    await expect(dialog.getByRole('switch', { name: 'Amount Transfer From Head' })).toHaveAttribute('aria-checked', 'true')
    await shot(page, testInfo, 'app-pay-add-expense')

    // No hides Source Type (nothing is saved).
    await dialog.getByRole('switch', { name: 'Amount Transfer From Head' }).click()
    await expect(dialog.locator('#payment_method')).toHaveCount(0)
    await expect(dialog.getByTestId('pay-record-only')).toBeVisible()
    await shot(page, testInfo, 'app-pay-add-expense-record-only')

    await dialog.getByRole('button', { name: 'Close', exact: true }).last().click()
    await expect(dialog).toHaveCount(0)
  })

  test('Gold To Cash has the legacy "Add Gold To Cash" fields in the legacy order', async ({ page }, testInfo) => {
    test.skip(!(await openWithUser(page)), 'The signed-in user has no head or user to pick')
    const button = page.getByRole('button', { name: 'GoldToCash', exact: true })
    test.skip(!(await button.count()), 'The signed-in user cannot create cash entries')
    await button.click()

    const dialog = page.getByRole('dialog', { name: 'Add Gold To Cash' })
    await expect(dialog.getByText('( Head given cash for return GOLD )')).toBeVisible()
    await expect(dialog.getByTestId('g2c-parties')).toContainText(' to ')
    await expect(dialog.getByRole('columnheader', { name: 'RTGS', exact: true }).first()).toBeVisible()
    await expectInOrder(dialog, ['#total_grams', '#touch', '#total_gold', '#per_gram_cash', '#total_cash', '#remarks'])
    await expect(dialog.locator('#touch')).toHaveValue('100')
    await expect(dialog.locator('input[type="file"]')).toHaveCount(0)
    await expect(dialog.getByRole('heading', { name: 'Amount Sources' })).toBeVisible()
    await expect(dialog.getByTestId('amount-sources')).toContainText('S.No.')

    // The preview shows what is saved: the customer (first table) gains the
    // gold, the head only pays the cash (2026-12-28). Never submitted.
    await page.route('**/gold-to-cash', (r) => (r.request().method() === 'POST' ? r.abort() : r.continue()))
    await dialog.locator('#total_grams').fill('10')
    await dialog.locator('#touch').fill('91.6')
    await dialog.locator('#per_gram_cash').fill('100')
    await dialog.locator('#source_amount_0').fill('916')
    const change = dialog.getByRole('row', { name: /^Txn/ })
    await expect(change.nth(0)).toContainText('+9.16')
    await expect(change.nth(1)).toContainText('−916')
    await expect(change.nth(1)).not.toContainText('9.16')
    await shot(page, testInfo, 'app-gold-to-cash-legacy')

    await dialog.getByRole('button', { name: 'Close', exact: true }).last().click()
    await expect(dialog).toHaveCount(0)
  })
})
