import { describe, expect, it } from 'vitest'
import router from '@/router'

// Pages hidden on request: no menu link (nav.spec.ts) and no route, so the old
// address falls to the catch-all and goes back to the start.
const CATCH_ALL = ['/:pathMatch(.*)*', '/admin/:pathMatch(.*)*']
const lands = (path: string) => router.resolve(path).matched.map((r) => r.path)

describe('Retailers is hidden in both logins (2026-12-16)', () => {
  it('has no app route: /company/retailers falls to the catch-all', () => {
    const matched = lands('/company/retailers')
    expect(matched.some((p) => CATCH_ALL.includes(p))).toBe(true)
    expect(router.hasRoute('company-retailers')).toBe(false)
  })

  it('has no console route: /admin/company/retailers falls to the catch-all', () => {
    const matched = lands('/admin/company/retailers')
    expect(matched.some((p) => CATCH_ALL.includes(p))).toBe(true)
    expect(router.hasRoute('admin-company-retailers')).toBe(false)
  })

  it('leaves the other company pages where they were', () => {
    expect(router.resolve('/company/customers').name).toBe('company-customers')
    expect(router.resolve('/admin/company/customers').name).toBe('admin-company-customers')
  })
})
