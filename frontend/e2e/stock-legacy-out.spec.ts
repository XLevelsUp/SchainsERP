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

  test('NEW OUT starts on GOLD and lists the head\'s items as "NAME => grams", names in full', async ({ page }, testInfo) => {
    await openStocks(page)
    await page.getByRole('button', { name: 'NEW OUT', exact: true }).click()
    const panel = page.locator('section[aria-label="Out"]')
    const itemBox = panel.getByLabel('Item', { exact: true })

    // The legacy afterInsert picks GOLD (when the head holds it).
    await expect(itemBox).toContainText(/GOLD => -?\d/, { timeout: 15_000 })
    // The picked "GOLD => 414.011" reads in full in the closed box (column 200px, 2026-12-25).
    const boxCut = await itemBox.locator('button span.truncate').first().evaluate((s) => s.scrollWidth > s.clientWidth + 1)
    expect(boxCut).toBe(false)

    // On the name: in this narrow box the centre is the clear (×) button.
    await itemBox.click({ position: { x: 20, y: 15 } })
    const options = page.getByRole('listbox').getByRole('option')
    await expect(options.first()).toBeVisible()
    const labels = await options.allInnerTexts()
    expect(labels.length).toBeGreaterThan(0)
    for (const label of labels) expect(label.trim()).toMatch(/^.+ => -?\d+(\.\d{1,3})?$/)

    // No name is cut short: every label fits its line (it wraps instead).
    const cut = await options.evaluateAll((els) =>
      els.map((el) => el.querySelector('span')!).filter((s) => s.scrollWidth > s.clientWidth + 1).map((s) => s.textContent),
    )
    expect(cut).toEqual([])
    // "=>" as typed, not Inter's ⇒ arrow (2026-12-25).
    const features = await options.first().locator('span').first().evaluate((s) => getComputedStyle(s).fontFeatureSettings)
    expect(features).toContain('"calt" 0')
    await shot(page, testInfo, 'app-stock-new-out-items')

    // A FITEM item opens the Fitem pop-up: its title and Item list read "=>" too. Closed, never saved.
    const fitem = labels.find((l) => /^FITEM/i.test(l.trim()))
    if (fitem) {
      await options.filter({ hasText: fitem.trim() }).first().click()
      const dialog = page.getByRole('dialog')
      // The title reads "Available => …" until the head's grams load; then the list has them too.
      const title = dialog.getByRole('heading', { name: /Available => -?\d/ })
      await expect(title).toBeVisible({ timeout: 30_000 })
      await expect(title).toHaveCSS('font-feature-settings', '"calt" 0')
      await dialog.getByLabel('Item', { exact: true }).click({ position: { x: 20, y: 15 } })
      const fitemOptions = page.getByRole('listbox').getByRole('option')
      for (const label of await fitemOptions.allInnerTexts()) expect(label.trim()).toMatch(/^FITEM.* => -?\d+(\.\d{1,3})?$/i)
      await shot(page, testInfo, 'app-stock-fitem-items')
      await page.keyboard.press('Escape')
      await dialog.getByRole('button', { name: 'Close', exact: true }).last().click()
      await expect(dialog).toHaveCount(0)
    } else {
      await page.keyboard.press('Escape')
    }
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
    await expect(dialog.locator('[data-direction="in"]')).toBeVisible()
    await expect(dialog.getByLabel('MTouch')).toBeVisible()
    await expect(dialog).toContainText(/Available => \d/, { timeout: 30_000 }) // the head's FITEM grams (0 without a row)
    await shot(page, testInfo, 'app-stock-fitem-in')
    await dialog.getByText('Close', { exact: true }).click()
    await expect(dialog).toHaveCount(0)
    await panel.getByRole('button', { name: 'Remove row' }).click()
  })

  // The legacy Metal Entry lot picker (2026-12-26), opened from NEW OUT's METAL; closed unsaved.
  test('METAL on NEW OUT opens the legacy Metal Entry picker', async ({ page }, testInfo) => {
    await openStocks(page)
    await page.getByRole('button', { name: 'NEW OUT', exact: true }).click()
    const panel = page.locator('section[aria-label="Out"]')
    const itemBox = panel.getByLabel('Item', { exact: true })
    await expect(itemBox).toContainText(/=>/, { timeout: 15_000 })
    await itemBox.click({ position: { x: 20, y: 15 } })
    const metal = page.getByRole('listbox').getByRole('option').filter({ hasText: /^metal =>/i }).first()
    test.skip(!(await metal.count()), 'The head holds no METAL')
    await metal.click()

    const dialog = page.getByRole('dialog')
    await expect(dialog.getByRole('heading', { name: 'Metal Entry' })).toBeVisible()
    for (const name of ['Required', 'Taken', 'Remaining']) await expect(dialog.getByLabel(name, { exact: true })).toBeVisible()
    const headers = await dialog.locator('thead th').allInnerTexts()
    expect(headers.map((h) => h.trim())).toEqual(['ID', 'Grams', 'Touch', 'Purity', 'Party Name', 'Taken', 'Balance'])
    await expect(dialog.getByRole('button', { name: 'Save', exact: true })).toBeVisible()
    await expect(dialog.getByRole('button', { name: 'Cancel' })).toHaveCount(0)
    await shot(page, testInfo, 'app-stock-metal-entry')
    await dialog.getByRole('button', { name: 'Close', exact: true }).click() // the ×: the legacy picker has no Close button
    await expect(dialog).toHaveCount(0)
    await panel.getByRole('button', { name: 'Remove row' }).click()
  })

  // The legacy Item Change (2026-12-26): one line per entry, no Date-Time or
  // remarks, both items on GOLD. Filled, never saved (stock writes blocked).
  test('Item Change is one legacy line: From, To, Grams, Touch, Total, Action', async ({ page }, testInfo) => {
    await page.route('**/api/v1/stock/**', (route) => (route.request().method() === 'GET' ? route.continue() : route.abort()))
    await openStocks(page)
    const button = page.getByRole('button', { name: 'ITEM CHANGE', exact: true })
    test.skip(!(await button.count()), 'The signed-in user has no Item Change permission')
    await button.click()

    const dialog = page.getByRole('dialog')
    const headers = await dialog.locator('thead th').allInnerTexts()
    expect(headers.map((h) => h.trim())).toEqual(['From Item', 'To Item', 'Grams', 'Touch', 'Total', 'Action'])
    await expect(dialog.getByText('Date-Time')).toHaveCount(0)
    await expect(dialog.getByText('Remarks')).toHaveCount(0)
    await expect(dialog.getByRole('button', { name: 'Close', exact: true }).last()).toBeVisible()
    await expect(dialog.getByRole('button', { name: 'Save', exact: true })).toBeVisible()

    // Every field of the entry on one line.
    const row = dialog.locator('tr[data-row="item-change"]').first()
    const tops = await row.locator('.legacy-h30, output').evaluateAll((els) => els.map((el) => Math.round(el.getBoundingClientRect().top)))
    expect(new Set(tops).size).toBe(1)

    // From and To start on GOLD (when the head holds it), named in full.
    const from = row.getByLabel('From Item', { exact: true })
    const to = row.getByLabel('To Item', { exact: true })
    await expect(from).toContainText(/GOLD => -?\d/, { timeout: 15_000 })
    await expect(to).toContainText(/GOLD => -?\d/)
    const cut = await from.locator('button span.truncate').first().evaluate((s) => s.scrollWidth > s.clientWidth + 1)
    expect(cut).toBe(false)

    // Same item: typed grams are cleared (the legacy check).
    await row.getByLabel('Grams').fill('1')
    await expect(row.getByLabel('Grams')).toHaveValue('')

    // Total = grams × touch ÷ 100 once To differs (0.5 × 90 ÷ 100 = 0.450),
    // unless the head holds too little GOLD ("Stock Not Available").
    await to.click({ position: { x: 20, y: 15 } })
    const other = page.getByRole('listbox').getByRole('option').filter({ hasNotText: /^GOLD =>/ }).first()
    if (await other.count()) {
      await other.click()
      await row.getByLabel('Touch').fill('90')
      await row.getByLabel('Grams').fill('0.5')
      if ((await row.getByLabel('Grams').inputValue()) === '0.5') await expect(row.getByLabel('Total')).toHaveText('0.450')
    } else {
      await page.keyboard.press('Escape')
    }
    await shot(page, testInfo, 'app-stock-item-change')
    await dialog.getByRole('button', { name: 'Close', exact: true }).last().click()
    await expect(dialog).toHaveCount(0)
  })

  test('Item Conversion is one legacy line with Total and Alloy', async ({ page }, testInfo) => {
    await page.route('**/api/v1/stock/**', (route) => (route.request().method() === 'GET' ? route.continue() : route.abort()))
    await openStocks(page)
    const button = page.getByRole('button', { name: 'ITEM CONVERSION', exact: true })
    test.skip(!(await button.count()), 'The signed-in user has no Item Conversion permission')
    await button.click()

    const dialog = page.getByRole('dialog')
    const headers = await dialog.locator('thead th').allInnerTexts()
    expect(headers.map((h) => h.trim())).toEqual(['From Item', 'To Item', 'Grams', 'From Touch', 'Req Touch', 'Total', 'Alloy', 'Action'])
    await expect(dialog.getByText('Date-Time')).toHaveCount(0)
    await expect(dialog.getByRole('button', { name: 'Add alloy' })).toHaveCount(0)

    const row = dialog.locator('tr[data-row="item-conversion"]').first()
    const tops = await row.locator('.legacy-h30, output').evaluateAll((els) => els.map((el) => Math.round(el.getBoundingClientRect().top)))
    expect(new Set(tops).size).toBe(1)
    // From starts on "Select", To on GOLD.
    await expect(row.getByLabel('From Item', { exact: true })).toContainText('Select')
    await expect(row.getByLabel('To Item', { exact: true })).toContainText(/GOLD => -?\d/, { timeout: 15_000 })

    await row.getByLabel('From Touch').fill('90')
    await row.getByLabel('Req Touch').fill('75')
    await row.getByLabel('Grams').fill('10') // no From item yet: nothing to check against
    await expect(row.getByLabel('Total')).toHaveText('12.000')
    await expect(row.getByLabel('Alloy')).toHaveText('2.000') // 12 − 10

    // An added line starts at From Touch 92 (the legacy afterInsert).
    await dialog.getByRole('button', { name: 'Add', exact: true }).click()
    await expect(dialog.locator('tr[data-row="item-conversion"]').nth(1).getByLabel('From Touch')).toHaveValue('92')
    await shot(page, testInfo, 'app-stock-item-conversion')
    await dialog.getByRole('button', { name: 'Close', exact: true }).last().click()
    await expect(dialog).toHaveCount(0)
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
      // Items read "GOLD => 300.011" (the head's grams), and a picked one isn't cut.
      if (button === 'GMS OUT') {
        await dialog.getByLabel('Item', { exact: true }).click()
        const options = page.getByRole('option')
        await expect(options.first()).toHaveText(/ => -?\d/)
        const longest = (await options.allInnerTexts()).reduce((a, b) => (b.length > a.length ? b : a))
        await options.filter({ hasText: longest }).first().click()
        const shown = dialog.getByLabel('Item', { exact: true }).locator('span').filter({ hasText: longest }).first()
        expect(await shown.evaluate((el) => el.scrollWidth <= el.clientWidth + 1)).toBe(true)
        await dialog.getByText('Close', { exact: true }).click()
        await page.getByRole('button', { name: button, exact: true }).click()
      }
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

  // Phone Number Search lists users as the Users dropdown does, and the other way round (2026-12-24).
  test('Phone Number Search and the Users dropdown find each other\'s users', async ({ page }, testInfo) => {
    await openStocks(page)
    // Users -> phone: read a user's phone off the dropdown, search it there too.
    await page.locator('#stock-user-picker').click()
    const first = page.getByRole('option').first()
    await expect(first).toBeVisible({ timeout: 30_000 })
    const label = (await first.innerText()).trim()
    const phone = /, (\d{10})\)/.exec(label)?.[1]
    expect(phone, label).toBeTruthy()
    await page.getByPlaceholder('Search…').fill(phone!.slice(0, 6))
    await expect(page.getByRole('option', { name: label })).toBeVisible()
    await page.keyboard.press('Escape')
    // Phone -> users: the first digits open the list with the same label.
    const box = page.locator('#stock-phone-search')
    await box.fill(phone!.slice(0, 5))
    const list = page.getByRole('listbox', { name: 'Users with this phone number' })
    await expect(list.getByRole('option', { name: label })).toBeVisible()
    await shot(page, testInfo, 'app-stock-phone-search')
    await list.getByRole('option', { name: label }).click()
    await expect(page.locator('#stock-user-picker')).toContainText(label.slice(0, 20))
    await expect(box).toHaveValue(phone!)
    await expect(list).toHaveCount(0)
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
      // Three lines 38px apart (8 / 46 / 84 from the row's top), measured
      // from the first line so the cell borders (2026-12-26) don't count.
      const first = Math.min(...lines.map((field) => field.y))
      expect([8, 9]).toContain(first)
      for (const field of lines) {
        expect(field.h).toBe(30)
        expect([0, 38, 76]).toContain(field.y - first)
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
