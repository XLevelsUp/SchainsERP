import { expect, test } from '@playwright/test'
import { appCredentials, shot } from './support'

// Cash Management laid out as the legacy screen (2026-12-26): Head, Roles and
// Users with their ₹ buttons, "Out :" and "In :" each with its buttons, a
// total band above and below and Load More, and the Hide pair. Read-only: the
// hide-pair POST is aborted, so nothing is hidden.

test.describe('app', () => {
  test.skip(!appCredentials.user, 'Set E2E_APP_USER / E2E_APP_PASSWORD in .env.e2e')

  test('the legacy filters, totals, ₹ words and Hide pair', async ({ page }, testInfo) => {
    const hideCalls: string[] = []
    await page.route('**/api/v1/cash-txn-details/hide-pair', (route) => {
      hideCalls.push(route.request().postData() ?? '')
      return route.abort()
    })

    await page.goto('/login')
    await page.locator('#app_user_name').fill(appCredentials.user)
    await page.locator('#app_password').fill(appCredentials.password)
    await page.getByRole('button', { name: 'Sign in' }).click()
    await expect(page).not.toHaveURL(/\/login/)

    await page.goto('/cash-management')
    await expect(page.locator('#head')).toBeVisible()
    await expect(page.getByText('Roles :')).toBeVisible()
    await expect(page.getByText('Users :')).toBeVisible()
    if (await page.locator('#head').getByText('Select a head…').count()) {
      await page.locator('#head').click()
      const firstHead = page.getByRole('option').first()
      test.skip(!(await firstHead.count()), 'No head to pick')
      await firstHead.click()
    }

    // The legacy label: "NAME (ROLE) ==> Ex(+) 97,360.00 : D 26-Dec".
    await expect(page.locator('#head')).toContainText(/\(HEAD\) ==> (Ex\(\+\)|Bal\(-\))/, { timeout: 30_000 })

    // Both sections and their totals (above and below each table).
    await expect(page.locator('#cash-out-heading')).toHaveText('Out :')
    await expect(page.locator('#cash-in-heading')).toHaveText('In :')
    await expect(page.getByTestId('cash-out-total')).toBeVisible({ timeout: 30_000 })
    await expect(page.getByTestId('cash-in-total')).toBeVisible()

    // The head's cash in words.
    const headWords = page.getByTestId('cm-head-words')
    await expect(headWords).toBeEnabled({ timeout: 30_000 })
    await headWords.click()
    await expect(page.getByTestId('cm-words-text')).toHaveText(/^Rupees .+ Only$/i)
    await shot(page, testInfo, 'app-cash-words')
    await page.getByRole('dialog').getByLabel('Close').click()
    await expect(page.getByTestId('cm-words-text')).toHaveCount(0)

    // The Hide pair: one In and one Out ticked. Equal amounts offer Hide, others
    // say "Amount mismatched.".
    const outBoxes = page.locator('section[aria-labelledby="cash-out-heading"] [data-hide-box]')
    const inBoxes = page.locator('section[aria-labelledby="cash-in-heading"] [data-hide-box]')
    await page.waitForTimeout(1000)
    if ((await outBoxes.count()) && (await inBoxes.count())) {
      await outBoxes.first().check()
      await inBoxes.first().check()
      const hide = page.getByTestId('cm-hide-pair')
      const message = page.getByTestId('cm-hide-message')
      await expect(hide.or(message)).toBeVisible()
      if (await hide.count()) {
        await hide.click()
        await expect.poll(() => hideCalls.length).toBe(1)
        expect(JSON.parse(hideCalls[0])).toEqual({ in_id: expect.any(Number), out_id: expect.any(Number) })
      } else {
        await expect(message).toHaveText('Amount mismatched.')
      }
    }

    await shot(page, testInfo, 'app-cash-legacy')
  })
})
