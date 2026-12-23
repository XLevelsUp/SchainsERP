import { join } from 'node:path'
import { expect, type Locator, type Page, type TestInfo } from '@playwright/test'

// Shared helpers for the browser tests. See playwright.config.ts: these run
// against the shared Aiven database, so tests read and never save.

export const adminCredentials = {
  user: process.env.E2E_ADMIN_USER ?? '',
  password: process.env.E2E_ADMIN_PASSWORD ?? '',
}

// The company group's pages ask for it on every load (2026-12-02). Optional.
export const adminSpecialPassword = process.env.E2E_ADMIN_SPECIAL_PASSWORD ?? ''

export const appCredentials = {
  user: process.env.E2E_APP_USER ?? '',
  password: process.env.E2E_APP_PASSWORD ?? '',
}

/**
 * Full-page screenshot under test-results/screens, for reviewing the page.
 * The shells are h-dvh with a scrolling <main>, so a plain full-page
 * capture stops at the window; the layout is let out to its full height
 * first.
 */
export async function shot(page: Page, testInfo: TestInfo, name: string) {
  await page.evaluate(() => {
    document.querySelectorAll<HTMLElement>('.h-dvh').forEach((el) => {
      el.style.height = 'auto'
      el.style.overflow = 'visible'
    })
    document.querySelectorAll<HTMLElement>('main').forEach((el) => {
      el.style.overflow = 'visible'
    })
  })
  await page.screenshot({ path: join(testInfo.config.rootDir, '..', 'test-results', 'screens', `${name}.png`), fullPage: true })
}

// The admin console's saved session (its localStorage), kept after the first
// sign-in. The backend allows 5 sign-ins a minute per account (the
// admin-login rate limit), and the suite has more console tests than that,
// so later tests reuse the session. One worker (playwright.config.ts), so
// this module state is shared across a run.
let adminSession: { name: string; value: string }[] | null = null

export async function signInToAdminConsole(page: Page) {
  if (adminSession) {
    await page.addInitScript((items) => {
      for (const { name, value } of items) window.localStorage.setItem(name, value)
    }, adminSession)
    await page.goto('/admin/users')
    await expect(page).toHaveURL(/\/admin\/users$/)
    return
  }

  await page.goto('/admin/login')
  await page.locator('#admin_user_name').fill(adminCredentials.user)
  await page.locator('#admin_password').fill(adminCredentials.password)
  await page.getByRole('button', { name: 'Sign in' }).click()
  // The console's home is its Dashboard (2026-12-16), which asks for the
  // special password on opening; the tests start from Users.
  await expect(page).toHaveURL(/\/admin$/)
  await expect(page.getByRole('heading', { name: 'Dashboard', exact: true, level: 1 })).toBeVisible()
  await page.goto('/admin/users')
  await expect(page).toHaveURL(/\/admin\/users$/)

  const origin = new URL(page.url()).origin
  adminSession = (await page.context().storageState()).origins.find((o) => o.origin === origin)?.localStorage ?? null
}

/**
 * A company group page's special password prompt (2026-12-02). With the
 * password configured it's entered; without it the prompt is cancelled and
 * the page must stay locked. Returns whether the page was unlocked.
 */
export async function answerCompanyPrompt(page: Page): Promise<boolean> {
  const dialog = page.getByRole('dialog')
  await expect(dialog.getByLabel(/special password/i)).toBeVisible()
  if (!adminSpecialPassword) {
    await dialog.getByRole('button', { name: 'Cancel' }).click()
    await expect(page.getByTestId('company-locked')).toBeVisible()
    await expect(page.getByTestId('company-locked').getByRole('button', { name: 'Enter special password' })).toBeVisible()
    return false
  }
  await dialog.getByLabel(/special password/i).fill(adminSpecialPassword)
  await dialog.locator('button[type="submit"]').click()
  await expect(dialog).toHaveCount(0)
  return true
}

/**
 * Roles History (2026-12-01), in both logins: asks for the special password
 * on opening and on every load after (2026-12-02); then the Role filter, the
 * OUT / TOTAL / IN summary above and below, the OUT and IN tables. Per(%)
 * only once a role is picked; the heading follows the role. Read-only.
 */
export async function expectRolesHistoryPage(page: Page) {
  await expect(page.getByRole('heading', { name: 'Roles History' }).first()).toBeVisible()
  await expect(page.locator('#rh_role')).toBeVisible()
  // Nothing is shown before the password.
  await expect(page.getByTestId('rh-summary-top')).toHaveCount(0)
  if (!(await answerCompanyPrompt(page))) return

  await expect(page.getByTestId('rh-title')).toHaveText('All users')
  const top = page.getByTestId('rh-summary-top')
  for (const label of ['OUT', 'TOTAL', 'IN']) await expect(top.getByText(label, { exact: true })).toBeVisible()
  await expect(page.getByTestId('rh-summary-bottom')).toBeVisible()
  for (const side of ['out', 'in']) {
    const table = page.getByTestId(`rh-${side}`)
    await expect(table.getByRole('columnheader', { name: 'UserName' })).toBeVisible()
    await expect(table.getByRole('columnheader', { name: 'Grams' })).toBeVisible()
    await expect(table.getByRole('columnheader', { name: 'Purity' })).toBeVisible()
    await expect(table.getByRole('columnheader', { name: 'Date' })).toBeVisible()
    await expect(table.getByRole('columnheader', { name: 'Per(%)' })).toHaveCount(0)
    await expect(table.getByRole('columnheader', { name: 'Action' })).toHaveCount(0)
  }

  // A role change is a new load: the password again. Then Per(%) and the heading.
  await pick(page, 'rh_role', 'EMPLOYEE')
  await answerCompanyPrompt(page)
  await expect(page.getByTestId('rh-title')).toHaveText('Employee users')
  await expect(page.getByTestId('rh-out').getByRole('columnheader', { name: 'Per(%)' })).toBeVisible()

  // Refresh asks again; cancelling keeps what's shown.
  await page.getByRole('button', { name: 'Refresh' }).click()
  await expect(page.getByRole('dialog').getByLabel(/special password/i)).toBeVisible()
  await page.getByRole('dialog').getByRole('button', { name: 'Cancel' }).click()
  await expect(page.getByTestId('rh-title')).toHaveText('Employee users')
}

/**
 * The company group's Customers page (2026-12-02), in both logins: the
 * special password on opening and on Refresh; no filters; OUT / IN tables
 * with Name, Grams, Purity, Order Wgt, Pcs., Date. Read-only.
 */
export async function expectCustomersPage(page: Page) {
  await expect(page.getByRole('heading', { name: 'Customers' }).first()).toBeVisible()
  await expect(page.getByTestId('cu-summary-top')).toHaveCount(0)
  if (!(await answerCompanyPrompt(page))) return

  await expect(page.getByTestId('cu-title')).toHaveText('Customers')
  const top = page.getByTestId('cu-summary-top')
  for (const label of ['OUT', 'TOTAL', 'IN']) await expect(top.getByText(label, { exact: true })).toBeVisible()
  await expect(page.getByTestId('cu-summary-bottom')).toBeVisible()
  for (const side of ['out', 'in']) {
    const table = page.getByTestId(`cu-${side}`)
    for (const name of ['Name', 'Grams', 'Purity', 'Order Wgt', 'Pcs.', 'Date']) {
      await expect(table.getByRole('columnheader', { name, exact: true })).toBeVisible()
    }
    for (const name of ['UserName', 'Per(%)', 'Action']) {
      await expect(table.getByRole('columnheader', { name, exact: true })).toHaveCount(0)
    }
  }

  // Refresh is a new load: the password again; cancelling keeps what's shown.
  await page.getByRole('button', { name: 'Refresh' }).click()
  await expect(page.getByRole('dialog').getByLabel(/special password/i)).toBeVisible()
  await page.getByRole('dialog').getByRole('button', { name: 'Cancel' }).click()
  await expect(page.getByTestId('cu-out')).toBeVisible()
}

/**
 * The company group's Employees page (2026-12-02), in both logins: the
 * special password on opening and on Refresh; no filters; OUT / IN tables
 * with Name, Grams, Purity, Per(%), Date (no order columns). Read-only.
 */
export async function expectEmployeesPage(page: Page) {
  await expect(page.getByRole('heading', { name: 'Employees' }).first()).toBeVisible()
  await expect(page.getByTestId('em-summary-top')).toHaveCount(0)
  if (!(await answerCompanyPrompt(page))) return

  await expect(page.getByTestId('em-title')).toHaveText('Employees')
  const top = page.getByTestId('em-summary-top')
  for (const label of ['OUT', 'TOTAL', 'IN']) await expect(top.getByText(label, { exact: true })).toBeVisible()
  await expect(page.getByTestId('em-summary-bottom')).toBeVisible()
  for (const side of ['out', 'in']) {
    const table = page.getByTestId(`em-${side}`)
    for (const name of ['Name', 'Grams', 'Purity', 'Per(%)', 'Date']) {
      await expect(table.getByRole('columnheader', { name, exact: true })).toBeVisible()
    }
    for (const name of ['UserName', 'Order Wgt', 'Pcs.', 'Action']) {
      await expect(table.getByRole('columnheader', { name, exact: true })).toHaveCount(0)
    }
  }

  // Refresh is a new load: the password again; cancelling keeps what's shown.
  await page.getByRole('button', { name: 'Refresh' }).click()
  await expect(page.getByRole('dialog').getByLabel(/special password/i)).toBeVisible()
  await page.getByRole('dialog').getByRole('button', { name: 'Cancel' }).click()
  await expect(page.getByTestId('em-out')).toBeVisible()
}

/**
 * The Wastage Report / Gold Wastage Report (2026-12-03), in both logins:
 * Item, From / To Date (today on opening; GOLD picked on the Gold page when
 * it exists), OUT / TOTAL / IN with the four figures, the legacy columns.
 * Read-only: only searches.
 */
export async function expectWastagePage(page: Page, kind: 'fitem' | 'gold') {
  const title = kind === 'fitem' ? 'Wastage Report' : 'Gold Wastage Report'
  const prefix = kind === 'fitem' ? 'ws' : 'gw'
  await expect(page.getByRole('heading', { name: title }).first()).toBeVisible()
  const today = new Date()
  const pad = (n: number) => String(n).padStart(2, '0')
  const iso = `${today.getFullYear()}-${pad(today.getMonth() + 1)}-${pad(today.getDate())}`
  await expect(page.locator(`#${prefix}_from_date`)).toHaveValue(asDateText(iso))
  await expect(page.locator(`#${prefix}_to_date`)).toHaveValue(asDateText(iso))
  await expect(page.locator(`#${prefix}_item`)).toBeVisible()
  if (kind === 'gold') await expect(page.locator('#gw_item')).toContainText(/GOLD|Every item/)

  const top = page.getByTestId(`${prefix}-summary-top`)
  await expect(top).toBeVisible()
  for (const label of ['Grams', 'Purity', 'Wastage', 'Wastage Purity']) {
    await expect(top.getByText(label, { exact: true }).first()).toBeVisible()
  }
  await expect(page.getByTestId(`${prefix}-summary-bottom`)).toBeVisible()
  for (const side of ['out', 'in']) {
    const table = page.getByTestId(`${prefix}-${side}`)
    for (const name of ['ID', 'Item', 'Grams', 'Touch', 'MTouch', 'Purity', 'Wastage', 'Wastage Purity', 'Given By', 'Given To', 'Remarks', 'Added At']) {
      await expect(table.getByRole('columnheader', { name, exact: true })).toBeVisible()
    }
  }
  // Search again over a wider range: still read-only.
  await page.locator(`#${prefix}_from_date`).fill(`01-01-${today.getFullYear()}`)
  await page.getByTestId(`${prefix}-search`).click()
  await expect(page.getByTestId(`${prefix}-title`)).toContainText(title)
  // Shown as 01-Jan-2026 to 15-Dec-2026 (lib/date formatDateOnly).
  const mon = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'][today.getMonth()]
  await expect(page.getByText(`01-Jan-${today.getFullYear()} to ${pad(today.getDate())}-${mon}-${today.getFullYear()}`)).toBeVisible()
}

/**
 * Retailers (2026-12-02), in both logins: the password on opening and on
 * Refresh; OUT / TOTAL / IN with Purity and Cash Total; the legacy columns
 * (Name & Phone, Purity, Cash Total, Date), no Grams. Read-only.
 */
export async function expectRetailersPage(page: Page) {
  await expect(page.getByRole('heading', { name: 'Retailers' }).first()).toBeVisible()
  await expect(page.getByTestId('rt-summary-top')).toHaveCount(0)
  if (!(await answerCompanyPrompt(page))) return

  await expect(page.getByTestId('rt-title')).toHaveText('Retailers')
  const top = page.getByTestId('rt-summary-top')
  for (const label of ['OUT', 'TOTAL', 'IN']) await expect(top.getByText(label, { exact: true })).toBeVisible()
  await expect(top.getByText('Cash Total').first()).toBeVisible()
  await expect(top.getByText('Grams')).toHaveCount(0)
  await expect(page.getByTestId('rt-summary-bottom')).toBeVisible()
  for (const side of ['out', 'in']) {
    const table = page.getByTestId(`rt-${side}`)
    for (const name of ['S.No.', 'Name & Phone', 'Purity', 'Cash Total', 'Date']) {
      await expect(table.getByRole('columnheader', { name, exact: true })).toBeVisible()
    }
    for (const name of ['Grams', 'Per(%)', 'Order Wgt', 'Pcs.']) {
      await expect(table.getByRole('columnheader', { name, exact: true })).toHaveCount(0)
    }
  }

  // Refresh is a new load: the password again; cancelling keeps what's shown.
  await page.getByRole('button', { name: 'Refresh' }).click()
  await expect(page.getByRole('dialog').getByLabel(/special password/i)).toBeVisible()
  await page.getByRole('dialog').getByRole('button', { name: 'Cancel' }).click()
  await expect(page.getByTestId('rt-out')).toBeVisible()
}

/**
 * The Completed History Report (2026-12-02), in both logins: the special
 * password on opening and on Search; the User / From Date / To Date filters
 * (To = today); the TOTAL above and below; the legacy columns. Read-only.
 */
export async function expectCompletedHistoryPage(page: Page) {
  await expect(page.getByRole('heading', { name: 'Completed History Report' }).first()).toBeVisible()
  await expect(page.locator('#chr_user')).toBeVisible()
  await expect(page.locator('#chr_from_date')).toHaveValue('')
  const today = new Date()
  const pad = (n: number) => String(n).padStart(2, '0')
  await expect(page.locator('#chr_to_date')).toHaveValue(asDateText(`${today.getFullYear()}-${pad(today.getMonth() + 1)}-${pad(today.getDate())}`))
  await expect(page.getByTestId('chr-summary-top')).toHaveCount(0)
  if (!(await answerCompanyPrompt(page))) return

  await expect(page.getByTestId('chr-summary-top')).toContainText('Amount')
  await expect(page.getByTestId('chr-summary-bottom')).toBeVisible()
  const table = page.getByTestId('chr-table')
  for (const name of [
    'Complete ID', 'User Name', 'From Stock Id', 'To Stock Id', 'Closing Grams', 'Closing Purity',
    'Rate', 'Hallmark', 'Amount', 'Added By', 'Added At',
  ]) {
    await expect(table.getByRole('columnheader', { name, exact: true })).toBeVisible()
  }

  // Search is a new load: the password again; cancelling keeps what's shown.
  await page.getByRole('button', { name: 'Search' }).click()
  await expect(page.getByRole('dialog').getByLabel(/special password/i)).toBeVisible()
  await page.getByRole('dialog').getByRole('button', { name: 'Cancel' }).click()
  await expect(table).toBeVisible()
}

/**
 * Closing Stock (2026-12-02): opens on today, Save Page / Add Initial Stock
 * waiting for their rules, every section after the password. Read-only: the
 * settings modals open and are cancelled (the dev database is shared).
 */
export async function expectClosingStockPage(page: Page) {
  await expect(page.getByRole('heading', { name: 'Closing Stock' }).first()).toBeVisible()
  const today = new Date()
  const pad = (n: number) => String(n).padStart(2, '0')
  await expect(page.locator('#cs_date')).toHaveValue(asDateText(`${today.getFullYear()}-${pad(today.getMonth() + 1)}-${pad(today.getDate())}`))
  await expect(page.getByTestId('cs-save-page')).toBeDisabled()
  await expect(page.getByTestId('cs-add-initial-stock')).toBeDisabled()
  await expect(page.getByTestId('cs-closing-table')).toHaveCount(0)
  if (!(await answerCompanyPrompt(page))) return

  const closing = page.getByTestId('cs-closing-table')
  for (const name of [
    'Daily Wastage', 'Daily Gold Wastage', 'Per Day Expense', 'Per Day Salary', 'Stone Stock', 'Gms Stone Out',
    'Complete History Closing Purity', 'Total', 'Answer', 'Prev Day Stock', 'Closing Stock',
  ]) {
    await expect(closing.getByRole('rowheader', { name, exact: true })).toBeVisible()
  }
  await expect(page.getByTestId('cs-pending-note')).toBeVisible()
  // The two wastage lines link to their reports on the day (2026-12-03).
  await expect(page.getByTestId('cs-daily-wastage').getByRole('link', { name: "Open the day's Wastage Report" })).toBeVisible()
  await expect(page.getByTestId('cs-daily-gold-wastage').getByRole('link', { name: "Open the day's Gold Wastage Report" })).toBeVisible()
  const comparison = page.getByTestId('cs-comparison-table')
  for (const name of ['Role Wise Cash Report', 'Role Wise Gold Report', 'Actual Closing Stock']) {
    await expect(comparison.getByRole('rowheader', { name, exact: true })).toBeVisible()
  }
  const heads = page.getByTestId('cs-head-wise-table')
  await expect(heads.getByRole('columnheader', { name: 'Heads', exact: true })).toBeVisible()
  for (const name of ['Total', 'Touch', 'Answer', 'Grand Total']) {
    await expect(heads.getByRole('rowheader', { name, exact: true })).toBeVisible()
  }
  await expect(page.getByTestId('cs-role-cash-table').getByRole('rowheader', { name: 'BANK', exact: true })).toBeVisible()
  await expect(page.getByTestId('cs-role-gold-table').getByRole('columnheader', { name: 'Gold Total' })).toBeVisible()

  // The gear opens Item Settings, one field per item; cancelled, nothing saved.
  await page.getByTestId('cs-item-settings').click()
  const items = page.getByRole('dialog', { name: 'Item Settings' })
  await expect(items).toBeVisible()
  await expect(items.locator('input').first()).toBeVisible()
  await items.getByRole('button', { name: 'Cancel' }).click()
  await expect(items).toHaveCount(0)

  // Per Gram Price: one field; cancelled.
  await page.getByTestId('cs-per-gram-price').click()
  const rate = page.getByRole('dialog', { name: 'Per Gram Price' })
  await expect(rate.locator('#cs_rate')).toBeVisible()
  await rate.getByRole('button', { name: 'Cancel' }).click()

  // Refresh is a new load: the password again; cancelling keeps what's shown.
  await page.getByRole('button', { name: 'Refresh' }).click()
  await expect(page.getByRole('dialog').getByLabel(/special password/i)).toBeVisible()
  await page.getByRole('dialog').getByRole('button', { name: 'Cancel' }).click()
  await expect(closing).toBeVisible()
}

/** Picks an option in a BaseSelect (a button that opens a teleported listbox). */
export async function pick(page: Page, selectId: string, option: string) {
  await page.locator(`#${selectId}`).click()
  await page.getByRole('option', { name: option, exact: true }).click()
}

/**
 * One Day Action (2026-11-25), in both logins: the legacy filters, today by
 * default, and the two sections with their totals.
 */
export async function expectOneDayActionPage(page: Page) {
  for (const id of ['oda_user', 'oda_item', 'oda_stock_type', 'oda_given_by', 'oda_given_to', 'oda_role']) {
    await expect(page.locator(`#${id}`)).toBeVisible()
  }
  const now = new Date()
  const today = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`
  await expect(page.locator('#oda_from_date')).toHaveValue(asDateText(today))
  await expect(page.locator('#oda_to_date')).toHaveValue('')

  // Both sections start closed, their Totals showing.
  const stockToggle = page.getByRole('button', { name: /^Stock Report/ })
  const cashToggle = page.getByRole('button', { name: /^Cash Management Report/ })
  for (const toggle of [stockToggle, cashToggle]) {
    await expect(toggle).toContainText(/Total: \d+/)
    await expect(toggle).toHaveAttribute('aria-expanded', 'false')
  }
  await expect(page.getByRole('columnheader', { name: 'Stock ID' })).toBeHidden()
  await expect(page.getByRole('columnheader', { name: 'Txn ID' })).toBeHidden()

  // Each opens on its own and closes again.
  await stockToggle.click()
  await expect(stockToggle).toHaveAttribute('aria-expanded', 'true')
  await expect(page.getByRole('columnheader', { name: 'Stock ID' })).toBeVisible()
  await expect(page.getByRole('columnheader', { name: 'Txn ID' })).toBeHidden()
  await cashToggle.click()
  await expect(page.getByRole('columnheader', { name: 'Txn ID' })).toBeVisible()
  await expect(page.getByRole('columnheader', { name: 'Category' })).toBeVisible()
  await stockToggle.click()
  await expect(page.getByRole('columnheader', { name: 'Stock ID' })).toBeHidden()
  await stockToggle.click()
}

/** Today as a date input holds it (local time). */
/** A YYYY-MM-DD value as a date field shows it: dd-mm-yyyy (2026-12-15, DateTextInput). */
export function asDateText(iso: string): string {
  const [y, m, d] = iso.split('-')
  return `${d}-${m}-${y}`
}

export function todayInput(): string {
  const now = new Date()
  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`
}

/**
 * Item Change History / Item Conversion Group History (2026-11-25), in both
 * logins: Item and From / To Date filters, the current month by default,
 * then a search over the whole history (read-only). `prefix` is the page's
 * field prefix.
 */
export async function expectItemHistoryPage(page: Page, prefix: 'ich' | 'icg') {
  await expect(page.locator(`#${prefix}_item`)).toBeVisible()
  await expect(page.locator(`#${prefix}_from_date`)).toHaveValue(asDateText(`${todayInput().slice(0, 8)}01`))
  await expect(page.locator(`#${prefix}_to_date`)).toHaveValue(asDateText(todayInput()))

  await page.locator(`#${prefix}_from_date`).fill('01-01-2026')
  await page.locator(`#${prefix}_to_date`).fill(asDateText(todayInput()))
  const search = page.getByRole('button', { name: 'Search', exact: true })
  await search.click()
  await expect(search).toBeEnabled()
}

/** The number in a "Label: 12" badge. */
export async function badgeCount(page: Page, label: string): Promise<number> {
  const badge = page.getByText(new RegExp(`^\\s*${label}: \\d+\\s*$`))
  await expect(badge).toBeVisible()
  return Number((await badge.innerText()).replace(/\D/g, ''))
}

/**
 * Opens the company group in the app's sidebar. Every company page is for
 * heads (2026-12-10), so others have no group: returns whether it's there.
 */
export async function openCompanyGroup(sidebar: Locator): Promise<boolean> {
  // Labelled with the company_name setting (NIHAA JEWELS), or 'Company' while it isn't set.
  const group = sidebar.getByRole('button', { name: /^(NIHAA JEWELS|Company)$/ })
  if (!(await group.count())) return false
  if ((await group.getAttribute('aria-expanded')) !== 'true') await group.click()
  await expect(sidebar.getByRole('link', { name: 'Customer FITEM', exact: true })).toBeVisible()
  return true
}

/**
 * Customer FITEM (2026-12-10), in both logins: Items, Users, From Date (the
 * 1st of the month) and Date (today); nothing before the special password;
 * then OUT / TOTAL / IN above and below, the Out and In tables, and the
 * Details view and back. Read-only.
 */
export async function expectCustomerFitemPage(page: Page) {
  await expect(page.getByRole('heading', { name: 'Customer FITEM' }).first()).toBeVisible()
  const today = new Date()
  const pad = (n: number) => String(n).padStart(2, '0')
  const month = `${today.getFullYear()}-${pad(today.getMonth() + 1)}`
  await expect(page.locator('#cf_from_date')).toHaveValue(asDateText(`${month}-01`))
  await expect(page.locator('#cf_to_date')).toHaveValue(asDateText(`${month}-${pad(today.getDate())}`))
  await expect(page.locator('#cf_item')).toBeVisible()
  await expect(page.locator('#cf_users')).toBeVisible()
  await expect(page.getByTestId('cf-summary-top')).toHaveCount(0)
  if (!(await answerCompanyPrompt(page))) return

  await expect(page.getByTestId('cf-summary-top')).toBeVisible()
  await expect(page.getByTestId('cf-summary-bottom')).toBeVisible()
  for (const side of ['out', 'in']) {
    const table = page.getByTestId(`cf-${side}`)
    await expect(table).toBeVisible()
    for (const column of ['Name', 'Total Grams', 'Total Purity', 'Total Wastage', 'Action']) {
      await expect(table.getByRole('columnheader', { name: column, exact: true })).toBeVisible()
    }
  }
  await page.getByTestId('cf-view-toggle').click()
  await expect(page.getByTestId('cf-details')).toBeVisible()
  await page.getByTestId('cf-view-toggle').click()
  await expect(page.getByTestId('cf-out')).toBeVisible()
}

/**
 * Consolidated Reports (2026-12-22): the legacy filters, several items at
 * once, the three documents (kept as PDFs next to the screenshots) and the
 * Export. The print dialog is stubbed, so nothing opens.
 */
export async function expectConsolidatedPage(page: Page, testInfo: TestInfo, realm: 'app' | 'admin') {
  await expect(page.getByRole('heading', { name: 'Consolidated Reports', level: 1 })).toBeVisible()
  const main = page.getByRole('main')
  const labels = (await main.locator('label').allInnerTexts()).map((t) => t.trim())
  expect(labels).toEqual([...(realm === 'admin' ? ['Head'] : []), 'Users :', 'Items', 'From Date', 'To Date'])
  await expect(main.getByRole('button', { name: 'Search' })).toHaveCount(0)
  // Nothing until a user or an item is chosen.
  await expect(main.getByText('Choose a user or an item to see the report.')).toBeVisible()
  await expect(main.getByTestId('consolidated-totals')).toHaveCount(0)
  await expect(main.getByRole('button', { name: 'Export', exact: true })).toBeDisabled()
  await shot(page, testInfo, `${realm}-consolidated-empty`)

  // Several items: both go to the server.
  await page.locator('#consolidated_items').click()
  const options = page.getByRole('option')
  await options.nth(0).click()
  const both = page.waitForResponse((r) => {
    const url = new URL(r.url())
    return url.pathname.endsWith('/reports/consolidated') && url.searchParams.getAll('item_id[]').length === 2
  })
  await options.nth(1).click()
  expect((await both).status()).toBe(200)
  await page.keyboard.press('Escape')
  await expect(main.getByTestId('consolidated-totals').first()).toBeVisible()
  await expect(main.getByTestId('consolidated-out').first()).toContainText('Out :')
  await expect(main.getByTestId('consolidated-in').first()).toContainText('In :')

  // The documents, for everything.
  await page.evaluate(() => { window.print = () => {} })
  for (const [button, kind] of [['Nihaa Customer Report', 'nihaa'], ['Customer Report', 'customer'], ['Print', 'screen']] as const) {
    await main.getByRole('button', { name: button, exact: true }).click()
    // Every head's entries, from a dev server that answers one request at a time.
    await expect(page.locator(`.consolidated-print.crp-${kind}`)).toBeAttached({ timeout: 45_000 })
    await expect(main.getByRole('button', { name: button, exact: true })).toBeEnabled()
    await page.pdf({
      path: join(testInfo.config.rootDir, '..', 'test-results', 'screens', `${realm}-consolidated-${kind}.pdf`),
      preferCSSPageSize: true,
    })
    await page.evaluate(() => window.dispatchEvent(new Event('afterprint')))
    await expect(page.locator('.consolidated-print')).toHaveCount(0)
  }
  const download = page.waitForEvent('download', { timeout: 45_000 })
  await main.getByRole('button', { name: 'Export', exact: true }).click()
  expect((await download).suggestedFilename()).toMatch(/^consolidated-.*\.csv$/)

  await expect(main.getByTestId('loading-overlay')).toHaveCount(0)
  await shot(page, testInfo, `${realm}-consolidated`)
}

/**
 * Items OB & CB, as the legacy screen (2026-12-22): User, Item, From Date,
 * To Date (plus Head in the console), no Search; the table loads at once with
 * the "Report: …" heading, its count, the Total row and the legacy columns;
 * Print covers every row. Read-only.
 */
export async function expectItemsObcbPage(page: Page, testInfo: TestInfo, realm: 'app' | 'admin') {
  await expect(page.getByRole('heading', { name: 'Items OB & CB', level: 1 })).toBeVisible()
  const main = page.getByRole('main')
  const labels = (await main.locator('label').allInnerTexts()).map((t) => t.trim())
  expect(labels).toEqual([...(realm === 'admin' ? ['Head'] : []), 'User', 'Item', 'From Date', 'To Date'])
  await expect(main.getByRole('button', { name: 'Search' })).toHaveCount(0)

  const section = main.getByTestId('items-obcb-section').first()
  await expect(section.getByTestId('items-obcb-count')).toHaveText(/^Total: \d+$/, { timeout: 45_000 })
  await expect(section.getByText(/^Report: .+ Items OB & CB$/)).toBeVisible()
  await expect(section.getByTestId('items-obcb-total')).toContainText('Total')
  const headings = (await section.locator('thead th').allInnerTexts()).map((t) => t.trim().toUpperCase())
  expect(headings).toEqual([
    'SNO.', 'ID', 'ADDED AT', 'GIVEN BY', 'GIVE TO', 'TYPE', 'ENTRY TYPE', 'ITEM',
    'GRAMS', 'TOUCH', 'PURITY', 'OB GRAMS', 'CB GRAMS', 'OB PURITY', 'CB PURITY',
  ])
  await shot(page, testInfo, `${realm}-items-obcb`)

  // Picking an item reloads at once and names it in the heading.
  const reloaded = page.waitForResponse((r) => {
    const url = new URL(r.url())
    return url.pathname.endsWith('/reports/items-obcb') && url.searchParams.has('item_id')
  }, { timeout: 45_000 })
  await page.locator('#items_obcb_item').click()
  await page.getByRole('option').first().click()
  expect((await reloaded).status()).toBe(200)
  await expect(section.getByText(/^Report: .+ ==> .+ Items OB & CB$/)).toBeVisible({ timeout: 45_000 })

  // Print: every matching row, through the browser's print dialog.
  await page.evaluate(() => { window.print = () => {} })
  await main.getByRole('button', { name: 'Print', exact: true }).click()
  await expect(page.locator('.items-obcb-print')).toBeAttached({ timeout: 60_000 })
  await page.pdf({
    path: join(testInfo.config.rootDir, '..', 'test-results', 'screens', `${realm}-items-obcb-print.pdf`),
    preferCSSPageSize: true,
  })
  await page.evaluate(() => window.dispatchEvent(new Event('afterprint')))
  await expect(page.locator('.items-obcb-print')).toHaveCount(0)
}
