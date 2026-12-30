import { expect, test } from '@playwright/test'
import { appCredentials, expectConsolidatedPage, expectItemsObcbPage, expectCustomerFitemPage, openCompanyGroup, expectItemHistoryPage, expectOneDayActionPage, expectCompletedHistoryPage, expectClosingStockPage, expectCustomersPage, expectEmployeesPage, expectWastagePage, expectRolesHistoryPage, shot } from './support'

// The operational app: its sign-in, and that pages need a session and the
// right permission. Read-only.

test('the app sign-in page links to the admin console', async ({ page }, testInfo) => {
  await page.goto('/login')
  await expect(page.locator('#app_user_name')).toBeVisible()
  await expect(page.getByRole('link', { name: 'Admin console' })).toHaveAttribute('href', '/admin/login')
  await shot(page, testInfo, 'app-login')
})

test('a page needs a session first', async ({ page }) => {
  await page.goto('/phone-book')
  await expect(page).toHaveURL(/\/login\?redirect=/)
})

test.describe('signed in', () => {
  test.skip(!appCredentials.user, 'Set E2E_APP_USER / E2E_APP_PASSWORD in .env.e2e')

  test('the sidebar shows only what the user may use', async ({ page }, testInfo) => {
    await page.goto('/login')
    await page.locator('#app_user_name').fill(appCredentials.user)
    await page.locator('#app_password').fill(appCredentials.password)
    await page.getByRole('button', { name: 'Sign in' }).click()
    await expect(page).not.toHaveURL(/\/login/)

    // The agreed order (2026-11-24); Phone Book only with its permission,
    // everything else under More, the company group named from the setting.
    const sidebar = page.getByRole('navigation').first()
    // Every company page is for heads (2026-12-10): others have no company group.
    const isHead = await openCompanyGroup(sidebar)
    // The group shows 'Company' until the name has loaded.
    if (isHead) await expect(sidebar.getByRole('button', { name: 'NIHAA JEWELS' })).toBeVisible()
    const top = (await sidebar.locator(':scope > a, :scope > div > button').allInnerTexts()).map((t) => t.trim())
    const byPermission = ['Phone Book', 'Item Conversion Group History', 'Item Change History']
    expect(top.filter((t) => !byPermission.includes(t))).toEqual([
      'Dashboard',
      'Stocks',
      'Cash Management',
      'Consolidated Reports',
      'Items OB CB',
      'One Day Action Report',
      ...(isHead ? ['NIHAA JEWELS'] : []),
      'ID Wise',
      'More',
    ])

    // Customer FITEM (2026-12-10): heads only, the special password on opening.
    if (isHead) {
      await sidebar.getByRole('link', { name: 'Customer FITEM', exact: true }).click()
      await expect(page).toHaveURL(/\/company\/customer-fitem$/)
      await expectCustomerFitemPage(page)
      await shot(page, testInfo, 'app-customer-fitem')
    } else {
      await page.goto('/company/customer-fitem')
      await expect(page).not.toHaveURL(/\/company\/customer-fitem$/)
    }

    // The Dashboard is first (2026-12-16), no longer under More.
    const more = sidebar.getByRole('button', { name: 'More', exact: true })
    if ((await more.getAttribute('aria-expanded')) !== 'true') await more.click()
    await expect(sidebar.getByRole('link', { name: 'Clients', exact: true })).toBeVisible()
    await expect(sidebar.getByRole('link', { name: 'Dashboard', exact: true })).toHaveCount(1)
    await shot(page, testInfo, 'app-signed-in')
  })

  // Items OB & CB, as the legacy screen (2026-12-22). Read-only.
  test('Items OB & CB has the legacy filters, columns, totals and print', async ({ page }, testInfo) => {
    test.slow()
    await page.goto('/login')
    await page.locator('#app_user_name').fill(appCredentials.user)
    await page.locator('#app_password').fill(appCredentials.password)
    await page.getByRole('button', { name: 'Sign in' }).click()
    await expect(page).not.toHaveURL(/\/login/)
    await page.getByRole('navigation').first().getByRole('link', { name: 'Items OB CB' }).click()
    await expectItemsObcbPage(page, testInfo, 'app')
  })

  // The Dashboard (2026-12-16): the home page and first menu item. Read-only:
  // the figures and notes are looked at, nothing is added.
  test('the Dashboard opens on sign-in with live figures, activity and reminders', async ({ page }, testInfo) => {
    await page.goto('/login')
    await page.locator('#app_user_name').fill(appCredentials.user)
    await page.locator('#app_password').fill(appCredentials.password)
    await page.getByRole('button', { name: 'Sign in' }).click()
    await expect(page).toHaveURL(/\/$/)
    await expect(page.getByRole('heading', { name: 'Dashboard', exact: true })).toBeVisible()

    const sidebar = page.getByRole('navigation').first()
    await expect(sidebar.locator(':scope > a').first()).toHaveText(/Dashboard/)

    for (const id of ['tile-gold', 'tile-cash', 'tile-today-stock', 'tile-today-cash']) {
      await expect(page.getByTestId(id).getByTestId('tile-value')).not.toHaveText('')
    }
    await expect(page.getByTestId('tile-today-stock')).toContainText(/\d+ entr(y|ies)/)
    await expect(page.getByTestId('tile-today-cash')).toContainText('Receive')
    await expect(page.getByTestId('dashboard-items')).toBeVisible()

    // Charts (2026-12-16): seven days of bars, each with its table; the item
    // pie switches between purity and grams.
    for (const id of ['chart-stock-trend', 'chart-cash-trend']) {
      const card = page.getByTestId(id)
      await expect(card.getByTestId('column-group')).toHaveCount(7)
      await card.getByRole('radio', { name: 'Table' }).click()
      await expect(card.getByTestId('chart-table').locator('tbody tr')).toHaveCount(7)
      await card.getByRole('radio', { name: 'Chart' }).click()
    }
    const items = page.getByTestId('dashboard-items')
    await expect(items.getByRole('radio', { name: 'Purity' })).toHaveAttribute('aria-checked', 'true')
    await items.getByRole('radio', { name: 'Grams' }).click()
    await expect(items).toContainText('Share of grams')
    await items.getByRole('radio', { name: 'Purity' }).click()

    const activity = page.getByTestId('dashboard-activity')
    await expect(activity.getByRole('heading', { name: 'Recent activity' })).toBeVisible()
    await expect(activity.locator('li').first().or(activity.getByText('No activity yet.'))).toBeVisible()

    const reminders = page.getByTestId('dashboard-reminders')
    await expect(reminders.getByRole('heading', { name: 'Reminders' })).toBeVisible()
    await expect(reminders.getByTestId('reminder-row').first().or(reminders.getByTestId('reminders-empty'))).toBeVisible()
    // The add form opens with its three fields, and is cancelled.
    await reminders.getByRole('button', { name: 'New' }).click()
    await expect(page.locator('#reminder_description')).toBeVisible()
    await expect(page.locator('#reminder_assign_to')).toBeVisible()
    await shot(page, testInfo, 'app-dashboard')
    await reminders.getByRole('button', { name: 'Cancel' }).click()

    // Refresh reloads with its spinner and keeps the page.
    await page.getByRole('button', { name: 'Refresh' }).click()
    await expect(page.getByTestId('tile-gold')).toBeVisible()
  })

  // Read-only: the report is loaded and its sections folded, nothing saved.
  test('One Day Action shows the stock and cash sections for today', async ({ page }, testInfo) => {
    await page.goto('/login')
    await page.locator('#app_user_name').fill(appCredentials.user)
    await page.locator('#app_password').fill(appCredentials.password)
    await page.getByRole('button', { name: 'Sign in' }).click()
    await expect(page).not.toHaveURL(/\/login/)

    await page.getByRole('navigation').first().getByRole('link', { name: 'One Day Action Report' }).click()
    await expect(page).toHaveURL(/\/one-day-action$/)
    await expect(page.getByRole('heading', { name: 'One Day Action Report' })).toBeVisible()
    // The app is scoped to the signed-in head: no Head filter.
    await expect(page.locator('#report_head')).toHaveCount(0)
    await expectOneDayActionPage(page)
    await shot(page, testInfo, 'app-one-day-action')
  })

  // Read-only. Each page follows its Stocks page feature's permission: with
  // it, the menu link and the page (no Head filter); without, no link, and
  // the address goes to the dashboard.
  test('the item history pages follow their permissions', async ({ page }, testInfo) => {
    await page.goto('/login')
    await page.locator('#app_user_name').fill(appCredentials.user)
    await page.locator('#app_password').fill(appCredentials.password)
    await page.getByRole('button', { name: 'Sign in' }).click()
    await expect(page).not.toHaveURL(/\/login/)
    const sidebar = page.getByRole('navigation').first()
    await expect(sidebar.getByRole('link', { name: 'One Day Action Report' })).toBeVisible()

    const pages = [
      { label: 'Item Conversion Group History', path: '/item-conversion-group-history', prefix: 'icg' },
      { label: 'Item Change History', path: '/item-change-history', prefix: 'ich' },
    ] as const
    for (const { label, path, prefix } of pages) {
      const link = sidebar.getByRole('link', { name: label, exact: true })
      if (await link.count()) {
        await link.click()
        await expect(page).toHaveURL(new RegExp(`${path}$`))
        await expect(page.getByRole('heading', { name: label })).toBeVisible()
        await expect(page.locator('#report_head')).toHaveCount(0)
        await expectItemHistoryPage(page, prefix)
        await shot(page, testInfo, `app-${prefix}-history`)
      } else {
        await page.goto(path)
        await expect(page).not.toHaveURL(new RegExp(`${path}$`))
        await expect(page.getByRole('heading', { name: label })).toHaveCount(0)
      }
    }
    await shot(page, testInfo, 'app-item-history-permissions')
  })

  // Roles History (2026-12-01) lists everyone's balances: heads only.
  test('Roles History opens for a head and stays closed to anyone else', async ({ page }, testInfo) => {
    await page.goto('/login')
    await page.locator('#app_user_name').fill(appCredentials.user)
    await page.locator('#app_password').fill(appCredentials.password)
    await page.getByRole('button', { name: 'Sign in' }).click()
    await expect(page).not.toHaveURL(/\/login/)
    const sidebar = page.getByRole('navigation').first()
    // Every company page is for heads (2026-12-10): others have no company group.
    await openCompanyGroup(sidebar)

    const link = sidebar.getByRole('link', { name: 'Roles History', exact: true })
    if (await link.count()) {
      await link.click()
      await expect(page).toHaveURL(/\/company\/roles-history$/)
      await expectRolesHistoryPage(page)
      await shot(page, testInfo, 'app-roles-history')
    } else {
      await page.goto('/company/roles-history')
      await expect(page).not.toHaveURL(/\/company\/roles-history$/)
      await expect(page.getByRole('heading', { name: 'Roles History' })).toHaveCount(0)
      await shot(page, testInfo, 'app-roles-history-refused')
    }
  })

  // Customers (2026-12-02) lists every customer's balance: heads only.
  test('Customers opens for a head and stays closed to anyone else', async ({ page }, testInfo) => {
    await page.goto('/login')
    await page.locator('#app_user_name').fill(appCredentials.user)
    await page.locator('#app_password').fill(appCredentials.password)
    await page.getByRole('button', { name: 'Sign in' }).click()
    await expect(page).not.toHaveURL(/\/login/)
    const sidebar = page.getByRole('navigation').first()
    // Every company page is for heads (2026-12-10): others have no company group.
    await openCompanyGroup(sidebar)

    const link = sidebar.getByRole('link', { name: 'Customers', exact: true })
    if (await link.count()) {
      await link.click()
      await expect(page).toHaveURL(/\/company\/customers$/)
      await expectCustomersPage(page)
      await shot(page, testInfo, 'app-customers')
    } else {
      await page.goto('/company/customers')
      await expect(page).not.toHaveURL(/\/company\/customers$/)
      await shot(page, testInfo, 'app-customers-refused')
    }
  })

  // Employees (2026-12-02) lists every employee's balance: heads only.
  test('Employees opens for a head and stays closed to anyone else', async ({ page }, testInfo) => {
    await page.goto('/login')
    await page.locator('#app_user_name').fill(appCredentials.user)
    await page.locator('#app_password').fill(appCredentials.password)
    await page.getByRole('button', { name: 'Sign in' }).click()
    await expect(page).not.toHaveURL(/\/login/)
    const sidebar = page.getByRole('navigation').first()
    // Every company page is for heads (2026-12-10): others have no company group.
    await openCompanyGroup(sidebar)

    const link = sidebar.getByRole('link', { name: 'Employees', exact: true })
    if (await link.count()) {
      await link.click()
      await expect(page).toHaveURL(/\/company\/employees$/)
      await expectEmployeesPage(page)
      await shot(page, testInfo, 'app-employees')
    } else {
      await page.goto('/company/employees')
      await expect(page).not.toHaveURL(/\/company\/employees$/)
      await shot(page, testInfo, 'app-employees-refused')
    }
  })

  // Retailers (2026-12-02) is hidden in both logins since 2026-12-16: no link
  // for anyone, and its old address goes back to the start. The page code is
  // kept (expectRetailersPage in support.ts) for when it is switched back on.
  test('Retailers is hidden: no menu link, and its address does not open', async ({ page }, testInfo) => {
    await page.goto('/login')
    await page.locator('#app_user_name').fill(appCredentials.user)
    await page.locator('#app_password').fill(appCredentials.password)
    await page.getByRole('button', { name: 'Sign in' }).click()
    await expect(page).not.toHaveURL(/\/login/)
    const sidebar = page.getByRole('navigation').first()
    // Every company page is for heads (2026-12-10): others have no company group.
    await openCompanyGroup(sidebar)

    await expect(sidebar.getByRole('link', { name: 'Retailers', exact: true })).toHaveCount(0)
    await page.goto('/company/retailers')
    await expect(page).not.toHaveURL(/\/company\/retailers$/)
    await shot(page, testInfo, 'app-retailers-hidden')
  })

  // The Completed History Report (2026-12-02): every user's records, heads only.
  test('the Completed History Report opens for a head and stays closed to anyone else', async ({ page }, testInfo) => {
    await page.goto('/login')
    await page.locator('#app_user_name').fill(appCredentials.user)
    await page.locator('#app_password').fill(appCredentials.password)
    await page.getByRole('button', { name: 'Sign in' }).click()
    await expect(page).not.toHaveURL(/\/login/)
    const sidebar = page.getByRole('navigation').first()
    // Every company page is for heads (2026-12-10): others have no company group.
    await openCompanyGroup(sidebar)

    const link = sidebar.getByRole('link', { name: 'Completed History Report', exact: true })
    if (await link.count()) {
      await link.click()
      await expect(page).toHaveURL(/\/company\/completed-history$/)
      await expectCompletedHistoryPage(page)
      await shot(page, testInfo, 'app-completed-history')
    } else {
      await page.goto('/company/completed-history')
      await expect(page).not.toHaveURL(/\/company\/completed-history$/)
      await shot(page, testInfo, 'app-completed-history-refused')
    }
  })

  // The Wastage Reports (2026-12-03): every entry with wastage, heads only (in More).
  test('the Wastage Reports open for a head and stay closed to anyone else', async ({ page }, testInfo) => {
    await page.goto('/login')
    await page.locator('#app_user_name').fill(appCredentials.user)
    await page.locator('#app_password').fill(appCredentials.password)
    await page.getByRole('button', { name: 'Sign in' }).click()
    await expect(page).not.toHaveURL(/\/login/)
    const sidebar = page.getByRole('navigation').first()
    const more = sidebar.getByRole('button', { name: 'More', exact: true })
    if ((await more.getAttribute('aria-expanded')) !== 'true') await more.click()
    await expect(sidebar.getByRole('link', { name: 'Dashboard' })).toBeVisible()

    for (const [kind, name, path] of [
      ['fitem', 'Wastage Report', '/wastage-report'],
      ['gold', 'Gold Wastage Report', '/gold-wastage-report'],
    ] as const) {
      const link = sidebar.getByRole('link', { name, exact: true })
      if (await link.count()) {
        await link.click()
        await expect(page).toHaveURL(new RegExp(`${path}$`))
        await expectWastagePage(page, kind)
        await shot(page, testInfo, `app-${kind === 'fitem' ? 'wastage' : 'gold-wastage'}`)
      } else {
        await page.goto(path)
        await expect(page).not.toHaveURL(new RegExp(`${path}$`))
      }
    }
  })

  // Cash Management (2026-12-17): a signed-in head opens on itself as Head;
  // anyone else starts with no head. Read-only: nothing is recorded.
  test('Cash Management picks the signed-in head as Head', async ({ page }, testInfo) => {
    await page.goto('/login')
    await page.locator('#app_user_name').fill(appCredentials.user)
    await page.locator('#app_password').fill(appCredentials.password)
    await page.getByRole('button', { name: 'Sign in' }).click()
    await expect(page).not.toHaveURL(/\/login/)
    const isHead = await page.evaluate(() => {
      const raw = localStorage.getItem('schainserp:auth')
      return (JSON.parse(raw ?? '{}')?.user?.role_name ?? '').toUpperCase() === 'HEAD'
    })

    await page.goto('/cash-management')
    const head = page.locator('#head')
    await expect(head).toBeVisible()
    if (isHead) {
      await expect(head).not.toContainText('Select a head…')
      // Its users are listed and its history shows, as if the head were picked.
      await expect(page.getByText('Out :', { exact: true }).first()).toBeVisible()
    } else {
      await expect(head).toContainText('Select a head…')
    }
    await shot(page, testInfo, 'app-cash-management-head')
  })

  // Consolidated Reports (2026-12-22): the legacy fields and four buttons.
  test('Consolidated Reports has the legacy fields, reports, Print and Export', async ({ page }, testInfo) => {
    await page.goto('/login')
    await page.locator('#app_user_name').fill(appCredentials.user)
    await page.locator('#app_password').fill(appCredentials.password)
    await page.getByRole('button', { name: 'Sign in' }).click()
    await expect(page).not.toHaveURL(/\/login/)
    await page.getByRole('navigation').first().getByRole('link', { name: 'Consolidated Reports' }).click()
    await expectConsolidatedPage(page, testInfo, 'app')
  })

  // Closing Stock (2026-12-02): everyone's balances, heads only.
  test('Closing Stock opens for a head and stays closed to anyone else', async ({ page }, testInfo) => {
    await page.goto('/login')
    await page.locator('#app_user_name').fill(appCredentials.user)
    await page.locator('#app_password').fill(appCredentials.password)
    await page.getByRole('button', { name: 'Sign in' }).click()
    await expect(page).not.toHaveURL(/\/login/)
    const sidebar = page.getByRole('navigation').first()
    // Every company page is for heads (2026-12-10): others have no company group.
    await openCompanyGroup(sidebar)

    const link = sidebar.getByRole('link', { name: 'Closing Stock', exact: true })
    if (await link.count()) {
      await link.click()
      await expect(page).toHaveURL(/\/company\/closing-stock$/)
      await expectClosingStockPage(page)
      await shot(page, testInfo, 'app-closing-stock')
    } else {
      await page.goto('/company/closing-stock')
      await expect(page).not.toHaveURL(/\/company\/closing-stock$/)
      await shot(page, testInfo, 'app-closing-stock-refused')
    }
  })
})
