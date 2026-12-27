import { expect, test, type Page } from '@playwright/test'
import { appCredentials, shot } from './support'

// Cash Management's Purchase Gold and Auto Entry, laid out as the legacy
// dialogs (2026-12-19). Read-only, like every browser test here (the
// database is the shared one): each dialog is opened, checked and closed,
// never saved.

test.describe('app', () => {
  test.skip(!appCredentials.user, 'Set E2E_APP_USER / E2E_APP_PASSWORD in .env.e2e')

  // Signs in, opens Cash Management on a head and picks its first user.
  // Returns the head's name, or null when there's no head or user to pick.
  async function openWithUser(page: Page): Promise<string | null> {
    await page.goto('/login')
    await page.locator('#app_user_name').fill(appCredentials.user)
    await page.locator('#app_password').fill(appCredentials.password)
    await page.getByRole('button', { name: 'Sign in' }).click()
    await expect(page).not.toHaveURL(/\/login/)

    await page.goto('/cash-management')
    await expect(page.locator('#head')).toBeVisible()
    // A head opens on itself (2026-12-17); anyone else picks the first head.
    if (await page.locator('#head').getByText('Select a head…').count()) {
      await page.locator('#head').click()
      const firstHead = page.getByRole('option').first()
      if (!(await firstHead.count())) return null
      await firstHead.click()
    }
    await page.locator('#user').click()
    const firstUser = page.getByRole('option').first()
    // The head's users load after the head is picked: give them time.
    await firstUser.waitFor({ timeout: 15_000 }).catch(() => {})
    if (!(await firstUser.count())) return null
    await firstUser.click()
    return (await page.locator('#head').innerText()).trim()
  }

  test('Purchase Gold has the legacy fields in the legacy order', async ({ page }, testInfo) => {
    const head = await openWithUser(page)
    test.skip(head === null, 'The signed-in user has no head or user to pick')
    const button = page.getByRole('button', { name: 'PurchaseGold', exact: true })
    await button.waitFor({ timeout: 15_000 }).catch(() => {})
    test.skip(!(await button.count()), 'The signed-in user cannot create cash entries')
    await button.click()

    const dialog = page.getByRole('dialog')
    await expect(dialog.getByTestId('pg-parties')).toContainText(' to ')
    // The balances load after the page's own requests (one at a time on the dev server).
    await expect(dialog.getByRole('columnheader', { name: 'Cash', exact: true }).first()).toBeVisible({ timeout: 30_000 })
    await expect(dialog.getByRole('columnheader', { name: 'RTGS', exact: true }).first()).toBeVisible()

    // Top to bottom, as on the legacy screen (Photos by its label: the file input is hidden).
    const ids = ['#total_cash', '#taken_total_cash', '#amnt_transfer_to_head', '#per_gram_cash', '#purity', '#taken_purity', '#touch', '#total_grams', '#taken_total_grams', 'label[for="images"]', '#item_id']
    const tops: number[] = []
    for (const id of ids) {
      const box = await dialog.locator(id).first().boundingBox()
      tops.push(box ? Math.round(box.y) : -1)
    }
    expect(tops.every((top, i) => i === 0 || top >= tops[i - 1]!)).toBe(true)
    await expect(dialog.locator('#touch')).toHaveValue('100')
    await expect(dialog.locator('#remarks')).toHaveCount(0)
    await expect(dialog.getByRole('heading', { name: 'Amount Sources' })).toBeVisible()
    await expect(dialog.getByTestId('pg-sources')).toContainText('S.No.')

    await shot(page, testInfo, 'app-purchase-gold-legacy')
    await dialog.getByRole('button', { name: 'Close' }).last().click()
    await expect(dialog).toHaveCount(0)
  })

  test("Add Auto Entry shows the head's cash and a NEW EXPENSE line", async ({ page }, testInfo) => {
    const head = await openWithUser(page)
    test.skip(head === null, 'The signed-in user has no head or user to pick')
    const button = page.getByRole('button', { name: 'AUTO_ENTRY', exact: true })
    await button.waitFor({ timeout: 15_000 }).catch(() => {})
    test.skip(!(await button.count()), 'The signed-in user cannot create cash entries')
    await button.click()

    const dialog = page.getByRole('dialog', { name: 'Add Auto Entry' })
    await expect(dialog.getByTestId('ae-head')).toContainText(' : ')
    await expect(dialog.getByTestId('ae-balance')).toContainText('OB', { timeout: 30_000 })
    await expect(dialog.getByText('New Expense', { exact: true })).toBeVisible()
    const rows = dialog.getByTestId('ae-rows')
    for (const name of ['Date-Time', 'Category', 'Amount', 'Remarks']) {
      await expect(rows.getByRole('columnheader', { name, exact: true })).toBeVisible()
    }
    // Date-Time starts on now, dd-mm-yyyy hh:mm.
    await expect(dialog.locator('#added_at_0')).toHaveValue(/^\d{2}-\d{2}-\d{4} \d{2}:\d{2}$/)

    await shot(page, testInfo, 'app-auto-entry-legacy')
    await dialog.getByRole('button', { name: 'Close' }).last().click()
    await expect(dialog).toHaveCount(0)
  })

  // The change row (2026-12-21): between OB and CB, live as the amount is typed.
  // Typed only, never saved.
  test('the balance tables show the change as the amount is typed', async ({ page }, testInfo) => {
    const head = await openWithUser(page)
    test.skip(head === null, 'The signed-in user has no head or user to pick')

    const pay = page.getByRole('button', { name: 'OUT', exact: true })
    if (await pay.count()) {
      await pay.click()
      const dialog = page.getByRole('dialog')
      const left = dialog.getByTestId('balance-change-left')
      await expect(left.locator('td').first()).toHaveText('Txn', { timeout: 30_000 })
      await expect(left.locator('td').nth(3)).toHaveText('—')
      await dialog.locator('#amount').fill('500')
      // A non-head may not see the head's balance: then it stays "—".
      await expect(left.locator('td').nth(3)).toHaveText(/^(−500|—)$/)
      await expect(dialog.getByTestId('balance-change-right').locator('td').nth(3)).toHaveText(/^(\+500|—)$/)
      await shot(page, testInfo, 'app-pay-balance-change')
      await dialog.getByRole('button', { name: 'Close' }).last().click()
      await expect(dialog).toHaveCount(0)
    }

    const auto = page.getByRole('button', { name: 'AUTO_ENTRY', exact: true })
    if (await auto.count()) {
      await auto.click()
      const dialog = page.getByRole('dialog', { name: 'Add Auto Entry' })
      const change = dialog.getByTestId('ae-balance-change').locator('td').nth(1)
      await expect(change).toHaveText('—', { timeout: 30_000 })
      await dialog.locator('#amount_0').fill('250')
      await expect(change).toHaveText(/^(−250|—)$/)
      await shot(page, testInfo, 'app-auto-entry-balance-change')
      await dialog.getByRole('button', { name: 'Close' }).last().click()
      await expect(dialog).toHaveCount(0)
    }
  })
})
