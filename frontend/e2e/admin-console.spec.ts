import { expect, test } from '@playwright/test'
import {
  adminCredentials,
  answerCompanyPrompt,
  expectItemsObcbPage,
  badgeCount,
  expectItemHistoryPage,
  expectOneDayActionPage,
  expectCustomersPage,
  expectCustomerFitemPage,
  expectEmployeesPage,
  expectWastagePage,
  expectConsolidatedPage,
  expectCompletedHistoryPage,
  expectClosingStockPage,
  expectRolesHistoryPage,
  asDateText,
  pick,
  shot,
  signInToAdminConsole,
} from './support'

// The admin console: its own sign-in, the Users list, the role-driven user
// form and the Roles page. Read-only — the form is opened and cancelled.

test('the admin console has its own sign-in page', async ({ page }, testInfo) => {
  await page.goto('/admin')
  await expect(page).toHaveURL(/\/admin\/login/)
  await expect(page.getByRole('heading', { name: 'Admin console' })).toBeVisible()
  await expect(page.locator('#admin_user_name')).toBeVisible()
  await shot(page, testInfo, 'admin-login')
})

test.describe('signed in', () => {
  test.skip(!adminCredentials.user, 'Set E2E_ADMIN_USER / E2E_ADMIN_PASSWORD in .env.e2e')

  test('a wrong password is refused on the page', async ({ page }) => {
    await page.goto('/admin/login')
    await page.locator('#admin_user_name').fill(adminCredentials.user)
    await page.locator('#admin_password').fill(`${adminCredentials.password}-wrong`)
    await page.getByRole('button', { name: 'Sign in' }).click()
    await expect(page.getByText('Invalid username or password')).toBeVisible()
    await expect(page).toHaveURL(/\/admin\/login/)
  })

  test('the Users list loads with its filters', async ({ page }, testInfo) => {
    await signInToAdminConsole(page)
    await expect(page.getByRole('heading', { name: 'Users', exact: true })).toBeVisible()
    await expect(page.getByPlaceholder('User name…')).toBeVisible()
    await expect(page.getByText(/Showing \d+–\d+ of \d+ users|No users/)).toBeVisible()
    await shot(page, testInfo, 'admin-users-list')

    // No Delete on the rows (2026-12-08); salaries show as stars until the
    // special password is given (the prompt is opened and cancelled).
    await expect(page.getByRole('button', { name: /^Delete / })).toHaveCount(0)
    await page.getByRole('button', { name: 'Salary: all' }).click()
    await page.getByRole('listbox').getByRole('option', { name: 'Salary person', exact: true }).click()
    const masked = page.getByTestId('masked-salary')
    if (await masked.count()) {
      await expect(masked.first()).toHaveText(/^₹\*+$/)
      await page.getByRole('button', { name: 'Show salaries' }).first().click()
      const prompt = page.getByRole('dialog')
      await expect(prompt.getByText('Show salaries')).toBeVisible()
      await shot(page, testInfo, 'admin-users-salary-prompt')
      await prompt.getByRole('button', { name: 'Cancel' }).click()
      await expect(masked.first()).toHaveText(/^₹\*+$/)
    }

    // The role filter leaves ADMIN out (2026-12-08); the other roles are there.
    await page.getByRole('button', { name: /All roles/ }).click()
    const roleOptions = page.getByRole('listbox').getByRole('option')
    await expect(roleOptions.filter({ hasText: /^\s*HEAD\s*$/ })).toHaveCount(1)
    await expect(roleOptions.filter({ hasText: /^\s*ADMIN\s*$/ })).toHaveCount(0)
    await page.keyboard.press('Escape')
  })

  test('the user form follows the role (HEAD) and never offers ADMIN', async ({ page }, testInfo) => {
    await signInToAdminConsole(page)
    await page.getByRole('button', { name: 'New user' }).click()
    await expect(page.getByRole('heading', { name: 'New user' })).toBeVisible()
    await expect(page.getByText('Pick a role to see the rest of the form')).toBeVisible()

    await pick(page, 'user_role', 'HEAD')
    await expect(page.getByText('HEAD form', { exact: false })).toBeVisible()
    // A new head starts on category Both, with GOLD as its primary item at
    // 0 grams and 0 purity (2026-11-24).
    await expect(page.locator('#user_category')).toContainText('Both')
    const itemsSection = page.locator('section').filter({ has: page.getByRole('heading', { name: 'Items', exact: true }) })
    await expect(itemsSection.getByRole('button', { name: /^GOLD/ })).toBeVisible()
    await expect(itemsSection.getByRole('checkbox', { name: 'Primary' })).toBeChecked()
    await expect(itemsSection.getByText('0.000', { exact: true })).toHaveCount(2)
    for (const label of ['Head users', 'Aadhar number', 'Per day salary (₹)', 'Report password', 'Item change in stock (head)', 'Phone book shown']) {
      await expect(page.getByText(label, { exact: true }).first()).toBeVisible()
    }
    // Not on the HEAD form.
    await expect(page.getByText('Customer touches', { exact: true })).toHaveCount(0)
    await expect(page.getByText('Head lists', { exact: true })).toHaveCount(0)
    await shot(page, testInfo, 'admin-user-form-head')

    // Head users lists HEAD users only (2026-11-23).
    await page.locator('#user_head_users').click()
    const headUserOptions = page.getByRole('listbox').getByRole('option')
    await expect(headUserOptions.first()).toBeVisible()
    const labels = await headUserOptions.allInnerTexts()
    expect(labels.length).toBeGreaterThan(0)
    for (const label of labels) expect(label).toContain('(HEAD)')
    await shot(page, testInfo, 'admin-user-form-head-users')
    await page.keyboard.press('Escape')

    // Phone: digits only, at most 10, and a short number is stopped before
    // anything is sent (the rest of the form is empty, so nothing saves).
    const phone = page.locator('#user_phone')
    await phone.fill('98a76 54')
    await expect(phone).toHaveValue('987654')
    await page.getByRole('button', { name: 'Create user' }).click()
    await expect(page.getByText('Phone number must be exactly 10 digits.')).toBeVisible()
    await shot(page, testInfo, 'admin-user-form-phone-error')
    await phone.fill('012345678999')
    await expect(phone).toHaveValue('0123456789')

    // No user gets the ADMIN role: the admin is the single console login
    // (agreed 2026-12-05), so the Role list leaves it out.
    await page.locator('#user_role').click()
    await expect(page.getByRole('option', { name: 'HEAD', exact: true })).toBeVisible()
    await expect(page.getByRole('option', { name: 'ADMIN', exact: true })).toHaveCount(0)
    await shot(page, testInfo, 'admin-user-form-roles')
    await page.keyboard.press('Escape')

    // Leave without saving.
    await page.getByRole('button', { name: 'Cancel' }).click()
    await expect(page.getByRole('heading', { name: 'Users', exact: true })).toBeVisible()
  })

  // Read-only: the modal fills the new-user form, which is then cancelled.
  test('opening balances on a new user wait for the save and need the special password', async ({ page }, testInfo) => {
    await signInToAdminConsole(page)
    await page.getByRole('button', { name: 'New user' }).click()
    await pick(page, 'user_role', 'HEAD')
    await expect(page.getByRole('button', { name: 'Update GOLD grams' })).toBeEnabled()

    // GOLD grams: previous 0, value 10.5 → closing 10.5.
    await page.getByRole('button', { name: 'Update GOLD grams' }).click()
    const dialog = page.getByRole('dialog')
    await expect(dialog.getByText('Opening balance — GOLD grams')).toBeVisible()
    await expect(dialog.locator('#ob_previous')).toHaveText('0.000')
    await dialog.locator('#ob_value').fill('10.5')
    await expect(dialog.locator('#ob_closing')).toHaveText('10.500')
    await expect(dialog.locator('#ob_special_password')).toHaveCount(0)
    await dialog.locator('#ob_remarks').fill('Opening stock')
    await shot(page, testInfo, 'admin-opening-balance-modal')
    await dialog.getByRole('button', { name: 'Save' }).click()
    await expect(dialog).toBeHidden()

    // The item and its grand total show it; the save will ask for the special password.
    const itemsSection = page.locator('section').filter({ has: page.getByRole('heading', { name: 'Items', exact: true }) })
    await expect(itemsSection.getByText('10.500', { exact: true })).toBeVisible()
    await expect(page.getByText('Opening balances saved with the user:')).toBeVisible()
    await expect(page.getByText('GOLD grams: +10.5 g · Opening stock')).toBeVisible()
    await expect(page.locator('#user_special_password')).toBeVisible()

    // CASH from the balances block; a 0 value is refused in the modal.
    await page.getByRole('button', { name: 'Update Cash balance (₹)' }).click()
    await dialog.locator('#ob_value').fill('0')
    await dialog.getByRole('button', { name: 'Save' }).click()
    await expect(dialog.getByText(/Enter a value other than 0/)).toBeVisible()
    await dialog.locator('#ob_value').fill('2500')
    await dialog.getByRole('button', { name: 'Save' }).click()
    await expect(page.getByText('Cash balance: +2500 ₹')).toBeVisible()
    await shot(page, testInfo, 'admin-opening-balance-pending')

    await page.getByRole('button', { name: 'Cancel' }).click()
    await expect(page.getByRole('heading', { name: 'Users', exact: true })).toBeVisible()
  })

  // Read-only: the form is opened and cancelled.
  test('the EMPLOYEE form follows the legacy one: no sign-in, BOTH, GOLD, today, alloy value, outside vendor', async ({ page }, testInfo) => {
    await signInToAdminConsole(page)
    await page.getByRole('button', { name: 'New user' }).click()
    await pick(page, 'user_role', 'EMPLOYEE')
    await expect(page.getByText('EMPLOYEE form', { exact: false })).toBeVisible()

    // No sign-in: no Name or Password.
    await expect(page.locator('#user_full_name')).toHaveCount(0)
    await expect(page.locator('#user_password')).toHaveCount(0)
    // Defaults.
    await expect(page.locator('#user_category')).toContainText('Both')
    const itemsSection = page.locator('section').filter({ has: page.getByRole('heading', { name: 'Items', exact: true }) })
    await expect(itemsSection.getByRole('button', { name: /^GOLD/ })).toBeVisible()
    await expect(itemsSection.getByRole('checkbox', { name: 'Primary' })).toBeChecked()
    const now = new Date()
    const today = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`
    await expect(page.locator('#user_joining_date')).toHaveValue(asDateText(today))
    await expect(page.locator('#user_alloy_value')).toHaveValue('0')
    await expect(page.locator('#user_outside_vendor')).toContainText('No')

    for (const label of ['Head lists', 'Balances', 'Image']) {
      await expect(page.getByText(label, { exact: true }).first()).toBeVisible()
    }
    // Not on the legacy employee form.
    for (const label of ['Head users', 'Cash heads', 'Customer comments', 'Customer touches', 'Aadhar number', 'Salary person', 'Report password', 'Permissions']) {
      await expect(page.getByText(label, { exact: true })).toHaveCount(0)
    }
    await expect(page.locator('#user_additional_phone')).toHaveCount(0)

    // Alloy value: a number of 0 or more, up to 3 decimals.
    await page.locator('#user_alloy_value').fill('1.2345')
    await page.getByRole('button', { name: 'Create user' }).click()
    await expect(page.getByText('Alloy value must be a number of 0 or more with up to 3 decimals.').first()).toBeVisible()
    await page.locator('#user_alloy_value').fill('0')
    await shot(page, testInfo, 'admin-user-form-employee')
    await page.getByRole('button', { name: 'Cancel' }).click()
  })

  // Read-only: the form is opened and cancelled. PURCHASE has no profile of
  // its own, so it gets the full form; since 2026-12-17 that has no Cash
  // heads (a head's users are its Head lists users, on the cash screens too).
  test('the full form (PURCHASE): Head lists, no Cash heads', async ({ page }, testInfo) => {
    await signInToAdminConsole(page)
    await page.getByRole('button', { name: 'New user' }).click()
    await pick(page, 'user_role', 'PURCHASE')

    await expect(page.getByText('Head lists', { exact: true }).first()).toBeVisible()
    await expect(page.getByText('Cash heads', { exact: true })).toHaveCount(0)
    await expect(page.getByRole('button', { name: 'Add cash head' })).toHaveCount(0)
    await shot(page, testInfo, 'admin-user-form-purchase')

    await page.getByRole('button', { name: 'Cancel' }).click()
    await expect(page.getByRole('heading', { name: 'Users', exact: true })).toBeVisible()
  })

  // Read-only: the form is opened and cancelled.
  test('the CUSTOMER form: no name or password, PURITY by default, its six switches', async ({ page }, testInfo) => {
    await signInToAdminConsole(page)
    await page.getByRole('button', { name: 'New user' }).click()
    await pick(page, 'user_role', 'CUSTOMER')

    await expect(page.getByText('CUSTOMER form', { exact: false })).toBeVisible()
    await expect(page.locator('#user_full_name')).toHaveCount(0)
    await expect(page.locator('#user_password')).toHaveCount(0)
    await expect(page.locator('#user_category')).toContainText('Purity')
    for (const label of [
      'Head lists', 'Customer comments', 'Customer touches',
      'Cash reminder shown', 'WhatsApp share needed in stock', 'Delivery item shown (head)',
      'Delivery checks shown in stock (employee)', 'Cash amount on thermal print in stock', 'Customer touch shown',
    ]) {
      await expect(page.getByText(label, { exact: true }).first()).toBeVisible()
    }
    for (const label of ['Cash heads', 'Report password', 'Create order shown']) {
      await expect(page.getByText(label, { exact: true })).toHaveCount(0)
    }
    await shot(page, testInfo, 'admin-user-form-customer')

    await page.getByRole('button', { name: 'Cancel' }).click()
    await expect(page.getByRole('heading', { name: 'Users', exact: true })).toBeVisible()
  })

  // Read-only: the form is opened and cancelled.
  test('the SALARY form: additional phone, GRAMS, salary person YES, joining today', async ({ page }, testInfo) => {
    await signInToAdminConsole(page)
    await page.getByRole('button', { name: 'New user' }).click()
    await pick(page, 'user_role', 'SALARY')

    await expect(page.getByText('SALARY form', { exact: false })).toBeVisible()
    await expect(page.locator('#user_full_name')).toHaveCount(0)
    await expect(page.locator('#user_password')).toHaveCount(0)
    await expect(page.locator('#user_category')).toContainText('Grams')
    await expect(page.locator('#user_salary_person')).toContainText('Yes')
    const now = new Date()
    const today = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`
    await expect(page.locator('#user_joining_date')).toHaveValue(asDateText(today))
    for (const label of ['Additional phone no', 'Head lists', 'Aadhar number', 'Per day salary (₹)', 'Joining date']) {
      await expect(page.getByText(label, { exact: true }).first()).toBeVisible()
    }
    for (const label of ['Cash heads', 'Customer touches', 'Customer comments', 'Report password', 'Create order shown']) {
      await expect(page.getByText(label, { exact: true })).toHaveCount(0)
    }

    // The additional phone takes digits only, and can't repeat the phone.
    const extra = page.locator('#user_additional_phone')
    await extra.fill('98a7')
    await expect(extra).toHaveValue('987')
    await page.locator('#user_phone').fill('9876543210')
    await extra.fill('9876543210')
    await page.getByRole('button', { name: 'Create user' }).click()
    await expect(page.getByText('Additional phone number must differ from the phone number.').first()).toBeVisible()
    await shot(page, testInfo, 'admin-user-form-salary')

    await page.getByRole('button', { name: 'Cancel' }).click()
    await expect(page.getByRole('heading', { name: 'Users', exact: true })).toBeVisible()
  })

  // Read-only: the View modal is opened and closed.
  test('the Phone Book lists contacts, with View only', async ({ page }, testInfo) => {
    await signInToAdminConsole(page)
    await page.getByRole('link', { name: 'Phone Book' }).click()
    await expect(page.getByRole('heading', { name: 'Phone Book', exact: true })).toBeVisible()
    for (const header of ['#', 'Name', 'Phone no', 'Image', 'Role', 'Is active']) {
      await expect(page.getByRole('columnheader', { name: header, exact: true })).toBeVisible()
    }
    await expect(page.getByText(/Showing \d+–\d+ of \d+ contacts/)).toBeVisible()
    await expect(page.getByRole('button', { name: /^WhatsApp/ })).toBeDisabled()

    // Ticking a contact enables the WhatsApp copy.
    await page.getByRole('checkbox', { name: /^Select (?!every)/ }).first().check()
    await expect(page.getByRole('button', { name: 'WhatsApp (1)' })).toBeEnabled()
    await expect(page.getByRole('link', { name: /^WhatsApp / }).first()).toHaveAttribute('href', /^https:\/\/wa\.me\/91\d{10}$/)
    await shot(page, testInfo, 'admin-phone-book')

    // New contact, Edit and Delete are commented out (2026-12-08): rows offer
    // WhatsApp and View only, and the View modal has no Edit button.
    await expect(page.getByRole('button', { name: 'New contact' })).toHaveCount(0)
    await expect(page.getByRole('button', { name: /^Edit / })).toHaveCount(0)
    await expect(page.getByRole('button', { name: /^Delete / })).toHaveCount(0)
    await page.getByRole('button', { name: /^View / }).first().click()
    const viewDialog = page.getByRole('dialog')
    await expect(viewDialog.getByText('From a user')).toBeVisible()
    await expect(viewDialog.getByRole('button', { name: 'Edit', exact: true })).toHaveCount(0)
    await shot(page, testInfo, 'admin-phone-book-view')
    await viewDialog.getByRole('button', { name: 'Close', exact: true }).last().click()
    await expect(viewDialog).toBeHidden()
  })

  // The Dashboard (2026-12-16): the console's home and first menu item, behind
  // the special password on every load. Read-only.
  test('the Dashboard asks for the special password, then shows every head', async ({ page }, testInfo) => {
    await signInToAdminConsole(page)
    const sidebar = page.getByRole('navigation').first()
    await sidebar.getByRole('link', { name: 'Dashboard', exact: true }).click()
    await expect(page).toHaveURL(/\/admin$/)
    await expect(page.getByRole('heading', { name: 'Dashboard', exact: true, level: 1 })).toBeVisible()
    await expect(page.getByTestId('tile-gold')).toHaveCount(0)
    if (!(await answerCompanyPrompt(page))) {
      await shot(page, testInfo, 'admin-dashboard-locked')
      return
    }
    for (const id of ['tile-gold', 'tile-cash', 'tile-today-stock', 'tile-today-cash']) {
      await expect(page.getByTestId(id)).toBeVisible()
    }
    const heads = page.getByTestId('dashboard-heads')
    for (const name of ['Head', 'Status', 'Grams', 'Purity', 'Cash', 'RTGS']) {
      await expect(heads.getByRole('columnheader', { name, exact: true })).toBeVisible()
    }
    await expect(heads.getByRole('button', { name: /Columns/ })).toBeVisible()
    await expect(page.getByTestId('dashboard-roles').getByText('ADMIN', { exact: true })).toHaveCount(0)

    // Charts (2026-12-16): seven days of bars across every head, the item pie
    // for all heads, purity per head, and users per role.
    await expect(page.getByTestId('chart-stock-trend').getByTestId('column-group')).toHaveCount(7)
    await expect(page.getByTestId('chart-cash-trend').getByTestId('column-group')).toHaveCount(7)
    await expect(page.getByTestId('dashboard-items')).toContainText('All heads')
    await expect(heads.getByTestId('diverging-bars').or(heads.getByText('No heads yet.'))).toBeVisible()
    await expect(page.getByTestId('dashboard-roles').getByTestId('pie').or(page.getByTestId('dashboard-roles').getByTestId('pie-empty'))).toBeVisible()
    await expect(page.getByTestId('dashboard-activity')).toBeVisible()
    await shot(page, testInfo, 'admin-dashboard')

    // Refresh asks again.
    await page.getByRole('button', { name: 'Refresh' }).click()
    await expect(page.getByRole('dialog').getByLabel(/special password/i)).toBeVisible()
    await page.getByRole('dialog').getByRole('button', { name: 'Cancel' }).click()
    await expect(page.getByTestId('tile-gold')).toBeVisible()
  })

  test('the console menu follows the agreed order, with the company group and Salary', async ({ page }, testInfo) => {
    await signInToAdminConsole(page)
    const sidebar = page.getByRole('navigation').first()
    await expect(sidebar.getByRole('button', { name: 'NIHAA JEWELS' })).toBeVisible()
    const top = (await sidebar.locator(':scope > a, :scope > div > button').allInnerTexts()).map((t) => t.trim())
    expect(top).toEqual([
      'Dashboard', 'Roles', 'Phone Book', 'Users', 'ID Wise', 'One Day Action Report', 'Item Conversion Group History',
      'Item Change History', 'Consolidated Reports', 'Items OB CB', 'Wastage Report', 'Gold Wastage Report',
      'NIHAA JEWELS', 'Customer Touch', 'Items', 'Salary', 'Head Employee Mappings', 'My account',
    ])

    await sidebar.getByRole('button', { name: 'NIHAA JEWELS' }).click()
    for (const name of ['Roles History', 'Customers', 'Employees', 'Customer FITEM', 'Completed History Report', 'Closing Stock']) {
      await expect(sidebar.getByRole('link', { name, exact: true })).toBeVisible()
    }
    // Retailers is hidden in both logins (2026-12-16).
    await expect(sidebar.getByRole('link', { name: 'Retailers', exact: true })).toHaveCount(0)
    // Every company page asks for the special password on opening (2026-12-02).
    // Customer FITEM is built (2026-12-10): every listed person's FITEM Out and In.
    await sidebar.getByRole('link', { name: 'Customer FITEM', exact: true }).click()
    await expect(page).toHaveURL(/\/admin\/company\/customer-fitem$/)
    await expect(page.getByTestId('company-locked')).toContainText('Customer FITEM needs the special password')
    await shot(page, testInfo, 'admin-company-password-prompt')
    await expectCustomerFitemPage(page)
    await shot(page, testInfo, 'admin-customer-fitem')
    await shot(page, testInfo, 'admin-menu')
    // Moving to another company page asks again: Roles History (built
    // 2026-12-01), every user's balance. (Retailers did this until it was
    // hidden, 2026-12-16.)
    await sidebar.getByRole('link', { name: 'Roles History' }).click()
    await expect(page).toHaveURL(/\/admin\/company\/roles-history$/)
    await expectRolesHistoryPage(page)
    await shot(page, testInfo, 'admin-roles-history')

    // Customers is built (2026-12-02): every customer's balance.
    await sidebar.getByRole('link', { name: 'Customers', exact: true }).click()
    await expect(page).toHaveURL(/\/admin\/company\/customers$/)
    await expectCustomersPage(page)
    await shot(page, testInfo, 'admin-customers')

    // Employees is built (2026-12-02): every employee's balance.
    await sidebar.getByRole('link', { name: 'Employees', exact: true }).click()
    await expect(page).toHaveURL(/\/admin\/company\/employees$/)
    await expectEmployeesPage(page)
    await shot(page, testInfo, 'admin-employees')

    // The Completed History Report (2026-12-02): every user's records.
    await sidebar.getByRole('link', { name: 'Completed History Report', exact: true }).click()
    await expect(page).toHaveURL(/\/admin\/company\/completed-history$/)
    await expectCompletedHistoryPage(page)
    await shot(page, testInfo, 'admin-completed-history')

    // Closing Stock (2026-12-02): every head's and role's figures.
    await sidebar.getByRole('link', { name: 'Closing Stock', exact: true }).click()
    await expect(page).toHaveURL(/\/admin\/company\/closing-stock$/)
    await expectClosingStockPage(page)
    await shot(page, testInfo, 'admin-closing-stock')

    // Salary (2026-12-10): a group of three pages, each asking for the
    // special password on every load. Read-only: nothing is saved.
    await sidebar.getByRole('button', { name: 'Salary', exact: true }).click()
    const salaryPages = [
      { name: 'Salary Components', path: /\/admin\/salary\/components$/, shot: 'admin-salary-components', columns: ['Component Name', 'Percentage', 'Is Active'] },
      { name: 'Salary Details', path: /\/admin\/salary\/details$/, shot: 'admin-salary-details', columns: ['Employee Name', 'Salary Type', 'From Date', 'To Date', 'Total Salary'] },
      { name: 'Salary Given Details', path: /\/admin\/salary\/given$/, shot: 'admin-salary-given', columns: ['Employee Name', 'Date', 'Amount', 'Remarks'] },
    ]
    for (const salary of salaryPages) {
      await sidebar.getByRole('link', { name: salary.name, exact: true }).click()
      await expect(page).toHaveURL(salary.path)
      await expect(page.getByRole('heading', { name: salary.name }).first()).toBeVisible()
      if (await answerCompanyPrompt(page)) {
        for (const column of salary.columns) {
          await expect(page.getByRole('columnheader', { name: column, exact: true }).first()).toBeVisible()
        }
      }
      await shot(page, testInfo, salary.shot)
    }

    await sidebar.getByRole('link', { name: 'Customer Touch' }).click()
    await expect(page).toHaveURL(/\/admin\/customer-touch$/)
    await expect(page.getByRole('button', { name: /New|Add/ }).first()).toBeVisible()

    // Retailers is hidden (2026-12-16): its old address goes back to the console's start.
    await page.goto('/admin/company/retailers')
    await expect(page).not.toHaveURL(/\/admin\/company\/retailers$/)
    await shot(page, testInfo, 'admin-retailers-hidden')
  })

  // Read-only: the reports are searched, nothing is saved.
  test('the reports cover every head: grouped sections, one feed with a Head filter, any stock ID', async ({ page }, testInfo) => {
    test.slow()
    await signInToAdminConsole(page)
    const sidebar = page.getByRole('navigation').first()

    await sidebar.getByRole('link', { name: 'Items OB CB' }).click()
    await expectItemsObcbPage(page, testInfo, 'admin')
    await expect(page.locator('#report_head')).toBeVisible()
    // One section per head, each with its own export (legacy layout 2026-12-22).
    await expect(page.getByRole('button', { name: 'Export', exact: true }).first()).toBeVisible()
    expect(await page.getByRole('button', { name: 'Export', exact: true }).count()).toBeGreaterThan(1)
    await expect(page.getByTestId('items-obcb-count').first()).toBeVisible()
    await expect(page.getByRole('button', { name: 'Print', exact: true })).toBeVisible()

    await sidebar.getByRole('link', { name: 'Consolidated Reports' }).click()
    await expect(page.getByRole('heading', { name: 'Consolidated Reports' })).toBeVisible()
    await expectConsolidatedPage(page, testInfo, 'admin')
    await shot(page, testInfo, 'admin-consolidated')

    // The Wastage Reports (2026-12-03): every entry with wastage.
    await sidebar.getByRole('link', { name: 'Wastage Report', exact: true }).click()
    await expect(page).toHaveURL(/\/admin\/wastage-report$/)
    await expectWastagePage(page, 'fitem')
    await shot(page, testInfo, 'admin-wastage')
    await sidebar.getByRole('link', { name: 'Gold Wastage Report', exact: true }).click()
    await expect(page).toHaveURL(/\/admin\/gold-wastage-report$/)
    await expectWastagePage(page, 'gold')
    await shot(page, testInfo, 'admin-gold-wastage')

    await sidebar.getByRole('link', { name: 'One Day Action Report' }).click()
    await expect(page.getByRole('heading', { name: 'One Day Action Report' })).toBeVisible()
    await expect(page.locator('#report_head')).toBeVisible()
    await expectOneDayActionPage(page)
    await shot(page, testInfo, 'admin-one-day-action')

    await sidebar.getByRole('link', { name: 'ID Wise' }).click()
    await expect(page).toHaveURL(/\/admin\/id-wise-report$/)
    await expect(page.getByRole('columnheader', { name: 'Print' })).toHaveCount(0)
  })

  // Read-only: the reports are searched, nothing is saved.
  test('the item history pages cover every head, and a stock ID opens ID Wise', async ({ page }, testInfo) => {
    await signInToAdminConsole(page)
    const sidebar = page.getByRole('navigation').first()

    await sidebar.getByRole('link', { name: 'Item Change History' }).click()
    await expect(page).toHaveURL(/\/admin\/item-change-history$/)
    await expect(page.getByRole('heading', { name: 'Item Change History' })).toBeVisible()
    await expect(page.locator('#report_head')).toBeVisible()
    await expectItemHistoryPage(page, 'ich')
    const changes = await badgeCount(page, 'Total')
    for (const name of [
      'Date', 'User', 'From Item → To Item', 'Grams', 'From Touch', 'Req. Touch',
      'From Purity', 'To Purity', 'Remarks', 'Stock IDs (Out / In)',
    ]) {
      await expect(page.getByRole('columnheader', { name, exact: true })).toBeVisible()
    }
    await shot(page, testInfo, 'admin-item-change-history')

    // A stock ID opens that stock in ID Wise.
    if (changes > 0) {
      const link = page.getByRole('link', { name: /^\d+$/ }).first()
      const stockId = (await link.innerText()).trim()
      await link.click()
      await expect(page).toHaveURL(new RegExp(`/admin/id-wise-report\\?stock_id=${stockId}$`))
      await expect(page.getByRole('columnheader', { name: 'Entry Type' })).toBeVisible()
      await expect(page.getByRole('cell', { name: stockId, exact: true }).first()).toBeVisible()
      await shot(page, testInfo, 'admin-item-change-to-id-wise')
    }

    await sidebar.getByRole('link', { name: 'Item Conversion Group History' }).click()
    await expect(page).toHaveURL(/\/admin\/item-conversion-group-history$/)
    await expect(page.getByRole('heading', { name: 'Item Conversion Group History' })).toBeVisible()
    await expect(page.locator('#report_head')).toBeVisible()
    await expectItemHistoryPage(page, 'icg')
    await badgeCount(page, 'Conversions')
    if ((await badgeCount(page, 'Groups')) > 0) {
      // Each group (an item pair) folds away and opens again.
      const toggle = page.getByRole('button', { name: /→.*conversions?/ }).first()
      await expect(toggle).toHaveAttribute('aria-expanded', 'true')
      await expect(page.getByRole('columnheader', { name: 'Converted Grams' }).first()).toBeVisible()
      await expect(page.getByRole('columnheader', { name: 'Alloy', exact: true }).first()).toBeVisible()
      await expect(page.getByRole('columnheader', { name: 'Bill No' }).first()).toBeVisible()
      await toggle.click()
      await expect(toggle).toHaveAttribute('aria-expanded', 'false')
      await toggle.click()
      await expect(toggle).toHaveAttribute('aria-expanded', 'true')
    } else {
      await expect(page.getByText('No item conversions for these filters.')).toBeVisible()
    }
    await shot(page, testInfo, 'admin-item-conversion-group-history')
  })

  // Read-only: the modal is opened, checked and closed.
  test('the Items page lists items by Orders No, and dropdowns follow it', async ({ page }, testInfo) => {
    await signInToAdminConsole(page)
    const sidebar = page.getByRole('navigation').first()
    await sidebar.getByRole('link', { name: 'Items', exact: true }).click()
    await expect(page.getByRole('heading', { name: 'Items', exact: true })).toBeVisible()
    // Opens Lot Picker (2026-12-23): which items open the stock screens' lot picker.
    for (const header of ['Item Name', 'Item Touch', 'Is Need Fitem Shown', 'Opens Lot Picker', 'Is Active', 'Orders No', 'Actions']) {
      await expect(page.getByRole('columnheader', { name: header, exact: true })).toBeVisible()
    }
    await expect(page.getByText(/Showing \d+–\d+ of \d+ items/)).toBeVisible()

    // The list opens on active items (2026-12-08); every item for the order check.
    await page.getByRole('button', { name: 'Active: Yes' }).click()
    await page.getByRole('listbox').getByRole('option', { name: 'Active: All' }).click()
    await expect(page.getByRole('button', { name: 'Active: All' })).toBeVisible()

    // Rows run in Orders No order.
    const rows = page.locator('tbody tr')
    const orders = (await rows.locator('td:nth-child(6)').allInnerTexts()).map((t) => Number(t.trim()))
    expect(orders.length).toBeGreaterThan(1)
    expect(orders).toEqual([...orders].sort((a, b) => a - b))
    const names = await rows.locator('td:nth-child(1)').allInnerTexts()
    await shot(page, testInfo, 'admin-items')

    // The modal suggests the next number and refuses one already taken.
    await page.getByRole('button', { name: 'New item', exact: true }).click()
    const dialog = page.getByRole('dialog')
    await expect(dialog.locator('#item_order_no')).toHaveValue(String(Math.max(...orders) + 1))
    await expect(dialog.getByLabel('Opens lot picker')).not.toBeChecked()
    await dialog.locator('#item_name').fill('zz never saved')
    await dialog.locator('#item_order_no').fill(String(orders[0]))
    await dialog.getByRole('button', { name: 'Save' }).click()
    await expect(dialog.getByText('already has this order number.')).toBeVisible()
    await shot(page, testInfo, 'admin-items-modal')
    await dialog.getByRole('button', { name: 'Close', exact: true }).last().click()
    await expect(dialog).toBeHidden()

    // An item dropdown elsewhere lists the items in the same order.
    await sidebar.getByRole('link', { name: 'Items OB CB' }).click()
    // The items list loads with the page: wait until the field has them.
    await expect(page.getByTestId('items-obcb-count').first()).toBeVisible()
    await page.getByRole('button', { name: 'Item', exact: true }).click()
    await expect(page.getByRole('listbox').getByRole('option').first()).toBeVisible()
    const options = (await page.getByRole('listbox').getByRole('option').allInnerTexts()).map((t) => t.trim())
    expect(options.slice(0, 3)).toEqual(names.slice(0, 3).map((n) => n.trim()))
  })

  test('the Roles page lists the roles', async ({ page }, testInfo) => {
    await signInToAdminConsole(page)
    await page.getByRole('link', { name: 'Roles', exact: true }).click()
    await expect(page).toHaveURL(/\/admin\/roles$/)
    await expect(page.getByRole('heading', { name: 'Roles', exact: true })).toBeVisible()
    await expect(page.getByRole('cell', { name: 'HEAD', exact: true })).toBeVisible()
    await shot(page, testInfo, 'admin-roles')
  })

  // Read-only: the prompt is opened and cancelled, so no role changes. The
  // status request is blocked outright as well (2026-12-24): with the
  // development switch off (SPECIAL_PASSWORD_ENABLED=false) the prompt
  // confirms itself, and this click once switched HEAD off on the shared
  // database. Without a prompt there's nothing to check, so it skips.
  test('a role status asks for the special password before switching', async ({ page }, testInfo) => {
    await page.route('**/api/v1/admin/roles/*/status', (route) => route.abort())
    await signInToAdminConsole(page)
    const rolesLoaded = page.waitForResponse((r) => r.url().includes('/api/v1/admin/roles'), { timeout: 30_000 }).catch(() => null)
    await page.getByRole('link', { name: 'Roles', exact: true }).click()
    await expect(page).toHaveURL(/\/admin\/roles$/)
    const status = await rolesLoaded
    test.skip(
      status?.headers()['x-special-password-required'] === '0',
      'The special password is switched off (SPECIAL_PASSWORD_ENABLED=false): no prompt to check',
    )
    await page.getByRole('button', { name: 'Deactivate HEAD' }).click()

    const dialog = page.getByRole('dialog')
    await expect(dialog.getByText('Deactivate role')).toBeVisible()
    await expect(dialog.getByText(/Users with this role can't sign in/)).toBeVisible()
    await expect(dialog.getByLabel(/special password/i)).toBeVisible()
    // Masked, but not a password field: the browser mustn't offer to save it
    // as the login password (2026-12-05).
    const secret = dialog.getByLabel(/special password/i)
    await expect(secret).toHaveAttribute('type', 'text')
    await expect(secret).toHaveAttribute('autocomplete', 'off')
    await secret.fill('typed-secret')
    expect(await secret.evaluate((el) => getComputedStyle(el).getPropertyValue('-webkit-text-security'))).toBe('disc')
    await expect(dialog.locator('input[type="password"]')).toHaveCount(0)
    await shot(page, testInfo, 'admin-roles-status-confirm')
    // The eye shows it and hides it again; the copy button is there (2026-12-10).
    await dialog.getByRole('button', { name: 'Show password' }).click()
    expect(await secret.evaluate((el) => getComputedStyle(el).getPropertyValue('-webkit-text-security'))).not.toBe('disc')
    await dialog.getByRole('button', { name: 'Hide password' }).click()
    expect(await secret.evaluate((el) => getComputedStyle(el).getPropertyValue('-webkit-text-security'))).toBe('disc')
    await expect(dialog.getByRole('button', { name: 'Copy password' })).toBeEnabled()

    await dialog.getByRole('button', { name: 'Cancel' }).click()
    await expect(dialog).toBeHidden()
    await expect(page.getByRole('button', { name: 'Deactivate HEAD' })).toBeVisible()
  })
})
