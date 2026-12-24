import { expect, test, type Page } from '@playwright/test'
import { appCredentials, shot } from './support'

// The Stocks page (legacy layout, 2026-12-24): its NEW OUT, Item Change and Item Conversion, as the legacy
// screen (2026-12-24). Read-only, like every browser test here (the
// database is the shared one): rows and dialogs are opened, checked and
// closed, never submitted.

test.describe('app', () => {
  test.skip(!appCredentials.user, 'Set E2E_APP_USER / E2E_APP_PASSWORD in .env.e2e')

  async function openStocks(page: Page) {
    await page.goto('/login')
    await page.locator('#app_user_name').fill(appCredentials.user)
    await page.locator('#app_password').fill(appCredentials.password)
    await page.getByRole('button', { name: 'Sign in' }).click()
    await expect(page).not.toHaveURL(/\/login/)
    await page.goto('/stock')
    await expect(page.getByRole('button', { name: 'NEW OUT', exact: true })).toBeVisible({ timeout: 60_000 })
  }

  test('NEW OUT rows have the Waste and Description dropdowns', async ({ page }, testInfo) => {
    await openStocks(page)
    await page.getByRole('button', { name: 'NEW OUT', exact: true }).click()

    const panel = page.locator('section[aria-label="Out"]')
    await expect(panel.getByRole('columnheader', { name: 'Purity', exact: true })).toBeVisible()

    // Waste: the legacy list, and picking one fills Waste %.
    await panel.getByLabel('Waste', { exact: true }).click()
    await expect(page.getByRole('option', { name: 'SORAI BERADAI' })).toBeVisible()
    await page.getByRole('option', { name: 'SORAI BERADAI' }).click()
    await expect(panel.getByLabel('Waste %')).toHaveValue('1.2')

    // Description fills Item remarks.
    await panel.getByLabel('Description', { exact: true }).click()
    await page.getByRole('option', { name: 'BANGLE' }).click()
    await expect(panel.getByLabel('Item remarks')).toHaveValue('BANGLE')

    // Purity preview follows the legacy rule: (10 + 0.12) × 92 ÷ 100 = 9.31.
    await panel.getByLabel('Touch %').fill('92')
    await panel.getByLabel('Grams').fill('10')
    await shot(page, testInfo, 'app-stock-new-out')
    // Either 9.31 (the head holds 10 g) or the grams were refused as
    // "Stock Not Available" and cleared; both follow the legacy screen.
    const grams = await panel.getByLabel('Grams').inputValue()
    if (grams === '10') await expect(panel).toContainText('9.31')
    else await expect(page.getByText(/Stock Not Available/).first()).toBeVisible()

    await panel.getByRole('button', { name: 'Remove row' }).click()
  })

  test('NEW IN uses the legacy purity and FITEM opens the Fitem IN pop-up', async ({ page }, testInfo) => {
    await openStocks(page)
    await page.getByRole('button', { name: 'NEW IN', exact: true }).click()
    const panel = page.locator('section[aria-label="In"]')

    // (10 + 0.2) × 92 ÷ 100 = 9.384, shown as 9.384 (no availability check on IN).
    await panel.getByLabel('Touch %').fill('92')
    await panel.getByLabel('Waste %').fill('2')
    await panel.getByLabel('Grams').fill('10')
    await expect(panel).toContainText('9.384')

    // A FITEM item opens the legacy pop-up, IN this time; closed unsaved.
    await panel.getByLabel('Item', { exact: true }).click()
    await page.getByRole('option', { name: 'FITEM', exact: true }).click()
    const dialog = page.getByRole('dialog')
    await expect(dialog).toContainText('Create new Fitem Entry')
    await expect(dialog).toContainText('IN')
    await expect(dialog.getByLabel('MTouch')).toBeVisible()
    await expect(dialog).toContainText(/Available => \d/, { timeout: 30_000 }) // the head's FITEM grams (0 without a row)
    await shot(page, testInfo, 'app-stock-fitem-in')
    await dialog.getByText('Close', { exact: true }).click()
    await expect(dialog).toHaveCount(0)
    await panel.getByRole('button', { name: 'Remove row' }).click()
  })

  test('Item Change has one Touch and a Total', async ({ page }, testInfo) => {
    await openStocks(page)
    const button = page.getByRole('button', { name: 'ITEM CHANGE', exact: true })
    test.skip(!(await button.count()), 'The signed-in user has no Item Change permission')
    await button.click()

    const dialog = page.getByRole('dialog')
    await expect(dialog.getByLabel('Touch', { exact: true })).toBeVisible()
    await expect(dialog.getByText('Requested touch')).toHaveCount(0)
    await expect(dialog.getByText('Total', { exact: true }).first()).toBeVisible()
    await shot(page, testInfo, 'app-stock-item-change')
    await dialog.getByRole('button', { name: 'Cancel' }).click()
  })

  test('Item Conversion shows Total and Alloy, with no alloy items', async ({ page }, testInfo) => {
    await openStocks(page)
    const button = page.getByRole('button', { name: 'ITEM CONVERSION', exact: true })
    test.skip(!(await button.count()), 'The signed-in user has no Item Conversion permission')
    await button.click()

    const dialog = page.getByRole('dialog')
    await expect(dialog.getByRole('button', { name: 'Add alloy' })).toHaveCount(0)
    await dialog.getByLabel('Source grams').fill('10')
    await dialog.getByLabel('Source touch').fill('90')
    await dialog.getByLabel('Target touch').fill('75')
    await expect(dialog).toContainText('12.000') // Total
    await expect(dialog).toContainText('2.000') // Alloy = 12 − 10
    await shot(page, testInfo, 'app-stock-item-conversion')
    await dialog.getByRole('button', { name: 'Cancel' }).click()
  })

  // The legacy GMS and Numeric Wastage dialogs (2026-12-24): fields and
  // worked-out figures, opened and closed. Every stock write is blocked.
  test('GMS and Numeric Wastage open the legacy dialogs', async ({ page }, testInfo) => {
    await page.route('**/api/v1/stock/**', (route) => (route.request().method() === 'GET' ? route.continue() : route.abort()))
    await openStocks(page)

    for (const button of ['GMS OUT', 'GMS IN']) {
      await page.getByRole('button', { name: button, exact: true }).click()
      const dialog = page.getByRole('dialog')
      await expect(dialog).toContainText('Create new Gms Entry')
      await expect(dialog.locator('label', { hasText: 'Users' })).toBeVisible()
      await expect(dialog.locator('label', { hasText: 'Customer Touch' })).toBeVisible()
      for (const heading of ['Item', 'Grams', 'Stone', 'Wastage', 'Hallmark', 'MTouch', 'MTouch Wastage', 'Total', 'Action']) {
        await expect(dialog.getByRole('columnheader', { name: heading, exact: true })).toBeVisible()
      }
      await expect(dialog.getByLabel('Hallmark')).toHaveValue('92')
      await expect(dialog.getByLabel('MTouch', { exact: true })).toHaveValue('92')
      // MTouch Wastage = net × Hallmark ÷ MTouch − net; Total = net × Hallmark ÷ 100.
      // IN takes no stock from the head, so its grams are never refused.
      if (button === 'GMS IN') {
        await dialog.getByLabel('Grams').fill('10')
        await dialog.getByLabel('Hallmark').fill('91.6')
        await expect(dialog.getByLabel('MTouch Wastage')).toHaveText('-0.043')
        await expect(dialog.getByLabel('Total', { exact: true })).toHaveText('9.160')
        await shot(page, testInfo, 'app-stock-gms-in')
      }
      await dialog.getByText('Close', { exact: true }).click()
      await expect(dialog).toHaveCount(0)
    }

    for (const button of ['NUMERIC WASTAGE OUT', 'NUMERIC WASTAGE IN']) {
      await page.getByRole('button', { name: button, exact: true }).click()
      const dialog = page.getByRole('dialog')
      await expect(dialog).toContainText('Add Numeric Wastages')
      for (const heading of ['Item', 'Grams', 'Touch', 'Pcs', 'Wastage', 'WValue', 'Total', 'Action']) {
        await expect(dialog.getByRole('columnheader', { name: heading, exact: true })).toBeVisible()
      }
      await expect(dialog.getByLabel('Touch', { exact: true })).toHaveValue('92')
      await expect(dialog.getByLabel('Amount/Pcs')).toBeVisible()
      // OUT has its own Users (ours); IN uses the page's user.
      await expect(dialog.locator('#nw_user')).toHaveCount(button === 'NUMERIC WASTAGE OUT' ? 1 : 0)
      if (button === 'NUMERIC WASTAGE OUT') await shot(page, testInfo, 'app-stock-numeric-wastage-out')
      // The Waste dropdown fills the wastage per piece; WValue and Total wait for both.
      await dialog.getByLabel('Waste', { exact: true }).click()
      await page.getByRole('option', { name: 'KAMBI' }).click()
      await expect(dialog.getByLabel('Wastage', { exact: true })).toHaveValue('0.1')
      await expect(dialog.getByLabel('WValue')).toHaveText('')
      await dialog.getByLabel('No. of Pcs').fill('4')
      await expect(dialog.getByLabel('WValue')).toHaveText('0.400')
      if (button === 'NUMERIC WASTAGE IN') {
        await dialog.getByLabel('Grams').fill('10')
        await expect(dialog.getByLabel('Total', { exact: true })).toHaveText('9.568')
        await shot(page, testInfo, 'app-stock-numeric-wastage-in')
      }
      await dialog.getByText('Close', { exact: true }).click()
      await expect(dialog).toHaveCount(0)
    }
  })

  // CASH OUT / CASH IN are Cash Management's Pay / Receive dialogs (2026-12-24).
  test('CASH OUT and CASH IN open Cash Management\'s Pay and Receive dialogs', async ({ page }, testInfo) => {
    for (const writes of ['**/api/v1/stock/**', '**/api/v1/cash-txn-details/**', '**/api/v1/reminders**']) {
      await page.route(writes, (route) => (route.request().method() === 'GET' ? route.continue() : route.abort()))
    }
    // The Stocks user list carries each user's Cash Management buttons (PostgreSQL, via the API).
    const stockUsers = page.waitForResponse((r) => r.url().includes('/user-details') && r.url().includes('module=stock'))
    await openStocks(page)
    const rows = ((await (await stockUsers).json()) as { data: { cash_actions?: string[] }[] }).data
    expect(rows.length).toBeGreaterThan(0)
    for (const row of rows) expect(Array.isArray(row.cash_actions)).toBe(true)
    await page.locator('#stock-user-picker').click()
    const first = page.getByRole('option').first()
    await expect(first).toBeVisible({ timeout: 30_000 })
    await first.click()
    await page.getByRole('button', { name: 'CASH OUT', exact: true }).click()
    const dialog = page.getByRole('dialog')
    await expect(dialog).toContainText('Add Expense')
    await expect(dialog).toContainText('Amount Transfer From Head')
    await expect(dialog).toContainText('Remainder')
    await shot(page, testInfo, 'app-stock-cash-out')
    await dialog.getByText('Close', { exact: true }).click()
    await expect(dialog).toHaveCount(0)
    await page.getByRole('button', { name: 'CASH IN', exact: true }).click()
    await expect(page.getByRole('dialog')).toContainText('Add Income (Receive)')
    await page.getByRole('dialog').getByRole('button', { name: /^(Close|Cancel)$/ }).last().click()
    await expect(page.getByRole('dialog')).toHaveCount(0)
  })

  test('a user picked in the Numeric Wastage OUT dialog is picked on the page too', async ({ page }) => {
    await page.route('**/api/v1/stock/**', (route) => (route.request().method() === 'GET' ? route.continue() : route.abort()))
    await openStocks(page)
    await page.getByRole('button', { name: 'NUMERIC WASTAGE OUT', exact: true }).click()
    const dialog = page.getByRole('dialog')
    await dialog.locator('#nw_user').click()
    const first = page.getByRole('option').first()
    await expect(first).toBeVisible({ timeout: 30_000 })
    const label = (await first.innerText()).trim()
    await first.click()
    await dialog.getByText('Close', { exact: true }).click()
    await expect(page.locator('#stock-user-picker')).toContainText(label.slice(0, 20))
  })

  test('a user picked in the GMS dialog is picked on the page too', async ({ page }) => {
    await page.route('**/api/v1/stock/**', (route) => (route.request().method() === 'GET' ? route.continue() : route.abort()))
    await openStocks(page)
    await page.getByRole('button', { name: 'GMS OUT', exact: true }).click()
    const dialog = page.getByRole('dialog')
    await dialog.locator('#gms_user').click()
    const first = page.getByRole('option').first()
    await expect(first).toBeVisible({ timeout: 30_000 })
    const label = (await first.innerText()).trim()
    await first.click()
    await dialog.getByText('Close', { exact: true }).click()
    await expect(page.locator('#stock-user-picker')).toContainText(label.slice(0, 20))
  })
})

// The legacy layout (2026-12-24): the blocks at the legacy screen's spots at
// 1366 × 768 (content origin 230, 50). X positions are fixed; Y follows how
// many items Head Stocks lists, so only the top row is checked for Y.
test.describe('app layout', () => {
  test.skip(!appCredentials.user, 'Set E2E_APP_USER / E2E_APP_PASSWORD in .env.e2e')
  test.use({ viewport: { width: 1366, height: 768 } })

  test('Stocks places its blocks where the legacy screen does', async ({ page }, testInfo) => {
    await page.goto('/login')
    await page.locator('#app_user_name').fill(appCredentials.user)
    await page.locator('#app_password').fill(appCredentials.password)
    await page.getByRole('button', { name: 'Sign in' }).click()
    await expect(page).not.toHaveURL(/\/login/)
    await page.goto('/stock')
    const newOut = page.getByRole('button', { name: 'NEW OUT', exact: true })
    await expect(newOut).toBeVisible({ timeout: 60_000 })

    const at = async (locator: ReturnType<Page['locator']>) => {
      const box = await locator.boundingBox()
      if (!box) throw new Error('not on screen')
      return { x: Math.round(box.x - 230), y: Math.round(box.y - 50), w: Math.round(box.width), h: Math.round(box.height) }
    }
    // Clear (35, 5) 51 × 30; Users 452 wide at 5; NEW OUT at 5 and NEW IN at 583, 22 tall.
    expect(await at(page.getByRole('button', { name: 'Clear', exact: true }).first())).toEqual({ x: 35, y: 5, w: 51, h: 30 })
    const users = await at(page.locator('#stock-user-picker'))
    expect([users.x, users.w, users.h]).toEqual([5, 452, 34])
    const out = await at(newOut)
    expect([out.x, out.w, out.h]).toEqual([5, 69, 22])
    const inn = await at(page.getByRole('button', { name: 'NEW IN', exact: true }))
    expect([inn.x, inn.w, inn.h]).toEqual([583, 55, 22])
    expect(inn.y).toBe(out.y)
    // The Transaction History box: 160 tall, 701 wide, right of Head Stocks.
    await expect(page.getByRole('heading', { name: 'Transaction History :' })).toBeVisible()
    await shot(page, testInfo, 'app-stock-legacy-layout')

    // The entry grids (aligned 2026-12-24): every field 30px tall, on one of
    // three lines (8, 46, 84 from the row's top), with a line between columns.
    await newOut.click()
    await page.getByRole('button', { name: 'NEW IN', exact: true }).click()
    for (const side of ['Out', 'In']) {
      const lines = await page.locator(`section[aria-label="${side}"] tbody tr`).first().evaluate((row) => {
        const top = row.getBoundingClientRect().y
        return [...row.querySelectorAll('input, button[aria-haspopup="listbox"], output')].map((el) => {
          const b = el.getBoundingClientRect()
          return { y: Math.round(b.y - top), h: Math.round(b.height), divider: getComputedStyle(el.closest('td') as Element).borderLeftWidth }
        })
      })
      expect(lines.length).toBeGreaterThan(8)
      for (const field of lines) {
        expect(field.h).toBe(30)
        expect([8, 46, 84]).toContain(field.y)
      }
      expect(lines.some((field) => field.divider === '1px')).toBe(true)
    }
    await shot(page, testInfo, 'app-stock-entry-grids')
  })
})

// Add User (2026-12-24): role, name, phone and Head lists; opened, checked
// and closed, never saved.
test.describe('app add user', () => {
  test.skip(!appCredentials.user, 'Set E2E_APP_USER / E2E_APP_PASSWORD in .env.e2e')

  test('Add User asks for role, name, phone and heads only', async ({ page }, testInfo) => {
    await page.goto('/login')
    await page.locator('#app_user_name').fill(appCredentials.user)
    await page.locator('#app_password').fill(appCredentials.password)
    await page.getByRole('button', { name: 'Sign in' }).click()
    await expect(page).not.toHaveURL(/\/login/)
    await page.goto('/stock')
    const add = page.getByRole('button', { name: 'Add User', exact: true })
    await expect(add).toBeVisible({ timeout: 60_000 })
    test.skip(await add.isDisabled(), 'The signed-in user is not a head')
    await add.click()

    const dialog = page.getByRole('dialog')
    await expect(dialog.getByText('Add User', { exact: true }).first()).toBeVisible()
    for (const label of ['Role', 'Name', 'Phone Number', 'Head lists']) {
      await expect(dialog.locator('label').filter({ hasText: label }).first()).toBeVisible()
    }
    // HEAD and ADMIN aren't offered.
    // The roles load with the dialog: wait for them.
    await expect(dialog.getByText('You are always one of the heads.').or(dialog.getByText(/are added as a head too/))).toBeVisible()
    await page.waitForResponse((r) => r.url().includes('/api/v1/roles')).catch(() => null)
    await dialog.locator('#quick_add_role').click()
    await expect(page.getByRole('option').first()).toBeVisible({ timeout: 30_000 })
    const roles = (await page.getByRole('option').allInnerTexts()).map((t) => t.trim().toUpperCase())
    expect(roles.length).toBeGreaterThan(0)
    expect(roles).not.toContain('HEAD')
    expect(roles).not.toContain('ADMIN')
    await dialog.locator('#quick_add_role').click() // closes the list
    // Save with nothing typed refuses before sending.
    await dialog.getByRole('button', { name: 'Save' }).click()
    await expect(dialog.getByText('Name is required.')).toBeVisible()
    await shot(page, testInfo, 'app-stock-add-user')
    await dialog.getByRole('button', { name: 'Close', exact: true }).last().click()
    await expect(dialog).toHaveCount(0)
  })
})

// Responsive (2026-12-24): legacy spots at 1366, the same proportions wider,
// stacked below 1280; nothing scrolls the page sideways at any size.
test.describe('app responsive', () => {
  test.skip(!appCredentials.user, 'Set E2E_APP_USER / E2E_APP_PASSWORD in .env.e2e')

  test('Stocks fits every screen size without scrolling sideways', async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 1366, height: 768 })
    await page.goto('/login')
    await page.locator('#app_user_name').fill(appCredentials.user)
    await page.locator('#app_password').fill(appCredentials.password)
    await page.getByRole('button', { name: 'Sign in' }).click()
    await expect(page).not.toHaveURL(/\/login/)
    await page.goto('/stock')
    await expect(page.getByRole('button', { name: 'NEW OUT', exact: true })).toBeVisible({ timeout: 60_000 })
    await page.getByRole('button', { name: 'NEW OUT', exact: true }).click()
    await page.getByRole('button', { name: 'NEW IN', exact: true }).click()

    for (const [width, height] of [[1920, 1080], [1280, 800], [1024, 768], [390, 844]]) {
      await page.setViewportSize({ width, height })
      const overflow = await page.evaluate(() => {
        const main = document.querySelector('main')!
        return { page: document.documentElement.scrollWidth > window.innerWidth, main: main.scrollWidth > main.clientWidth + 1 }
      })
      expect(overflow, `sideways scroll at ${width}px`).toEqual({ page: false, main: false })
      const out = await page.getByRole('button', { name: 'NEW OUT', exact: true }).boundingBox()
      const inn = await page.getByRole('button', { name: 'NEW IN', exact: true }).boundingBox()
      // Side by side from 1280, OUT above IN below it.
      if (width >= 1280) expect(Math.round(inn!.y)).toBe(Math.round(out!.y))
      else expect(inn!.y).toBeGreaterThan(out!.y)
      await shot(page, testInfo, `app-stock-responsive-${width}`)
    }
  })
})
