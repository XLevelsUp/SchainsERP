import { expect, test } from '@playwright/test'
import { appCredentials, shot } from './support'

// Cash Management's Print (agreed 2026-12-19): every Paid line, then every
// Received line on a new page. Read-only: the print dialog is replaced so
// nothing is printed, and the print-only layout is checked instead.

test.describe('app', () => {
  test.skip(!appCredentials.user, 'Set E2E_APP_USER / E2E_APP_PASSWORD in .env.e2e')

  test('Print lays out Paid, then Received, with totals', async ({ page }, testInfo) => {
    await page.addInitScript(() => {
      window.print = () => {
        ;(window as unknown as { __printed: number }).__printed =
          ((window as unknown as { __printed?: number }).__printed ?? 0) + 1
      }
    })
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

    const print = page.getByRole('button', { name: 'Print', exact: true })
    await expect(print).toBeVisible()
    await print.click()
    await page.waitForFunction(() => (window as unknown as { __printed?: number }).__printed === 1)

    const root = page.getByTestId('cash-history-print')
    const sections = root.locator('section')
    await expect(sections).toHaveCount(2)
    await expect(sections.nth(0)).toHaveAttribute('data-testid', 'cash-print-out')
    await expect(sections.nth(1)).toHaveAttribute('data-testid', 'cash-print-in')
    await expect(sections.nth(0).locator('h1')).toHaveText('Cash history: Paid')
    await expect(sections.nth(1).locator('h1')).toHaveText('Cash history: Received')
    await expect(sections.nth(0).locator('thead')).toContainText('Paid To')
    await expect(sections.nth(1).locator('thead')).toContainText('Received From')
    await expect(sections.nth(0).locator('tfoot')).toContainText('Total Paid')
    await expect(sections.nth(1).locator('tfoot')).toContainText('Total Received')
    await expect(page.locator('body')).toHaveClass(/printing-cash-history/)

    // What the print dialog would get.
    await page.emulateMedia({ media: 'print' })
    await shot(page, testInfo, 'app-cash-print')
  })
})
