import { describe, expect, it, vi } from 'vitest'
import { ApiError } from '@/lib/api'
import {
  SPECIAL_PASSWORD_HEADER,
  specialPasswordError,
  specialPasswordHeaders,
  specialPasswordMessage,
  useCompanyLoad,
} from '@/lib/companyPassword'

// The company group's pages (2026-12-02): an admin's special password on
// every load, in both logins.

describe('the company pages\' special password', () => {
  it('goes in the header the console already uses', () => {
    expect(SPECIAL_PASSWORD_HEADER).toBe('X-Special-Password')
    expect(specialPasswordHeaders('s3cret')).toEqual({ 'X-Special-Password': 's3cret' })
  })

  it('keeps the prompt open for a missing or wrong password, and for the lock', () => {
    const wrong = new ApiError('The special password is incorrect.', 422, {
      special_password: ['The special password is incorrect.'],
    })
    expect(specialPasswordError(wrong)).toBe('The special password is incorrect.')
    const locked = new ApiError('Too many incorrect special password attempts. Try again in 299 seconds.', 429)
    expect(specialPasswordError(locked)).toContain('Too many')
  })

  it('leaves any other failure to the page', () => {
    expect(specialPasswordError(new ApiError('Validation error', 422, { role_id: ['bad'] }))).toBeNull()
    expect(specialPasswordError(new ApiError('Only a head can make this change.', 403))).toBeNull()
    expect(specialPasswordError(new Error('boom'))).toBeNull()
  })

  it('asks an admin for their own password, anyone else for an admin\'s', () => {
    expect(specialPasswordMessage('Roles History', true)).toBe('Roles History needs your special password each time it loads.')
    expect(specialPasswordMessage('Customers', false)).toBe("Customers needs an admin's special password each time it loads.")
  })
})

describe('useCompanyLoad: the special password on every load', () => {
  const wrong = new ApiError('The special password is incorrect.', 422, { special_password: ['The special password is incorrect.'] })

  it('loads nothing until the password is confirmed, and sends it with that request', async () => {
    const fetch = vi.fn().mockResolvedValue({ n: 1 })
    const load = useCompanyLoad({ fetch })
    load.requestLoad()
    expect(load.prompt.value).toEqual({ exportAfter: false })
    expect(fetch).not.toHaveBeenCalled()
    await load.confirm('s3cret')
    expect(fetch).toHaveBeenCalledWith('s3cret')
    expect(load.result.value).toEqual({ n: 1 })
    expect(load.prompt.value).toBeNull()
  })

  it('keeps the prompt open on a wrong password, and asks again for the next load', async () => {
    const fetch = vi.fn().mockRejectedValueOnce(wrong).mockResolvedValue({ n: 2 })
    const onLoaded = vi.fn()
    const load = useCompanyLoad({ fetch, onLoaded })
    load.requestLoad(true)
    await load.confirm('nope')
    expect(load.promptError.value).toBe('The special password is incorrect.')
    expect(load.prompt.value).not.toBeNull()
    await load.confirm('right')
    expect(onLoaded).toHaveBeenCalledWith({ n: 2 }, true)
    // The next load (Refresh, a filter) asks again; nothing is remembered.
    load.requestLoad()
    expect(load.prompt.value).toEqual({ exportAfter: false })
  })

  it('closes the prompt and shows any other failure as a load error', async () => {
    const load = useCompanyLoad({ fetch: vi.fn().mockRejectedValue(new ApiError('Only a head can make this change.', 403)) })
    load.requestLoad()
    await load.confirm('right')
    expect(load.prompt.value).toBeNull()
    expect(load.loadError.value).toBe('Only a head can make this change.')
  })

  it('a cancel closes the prompt and tells the page', () => {
    const onCancel = vi.fn()
    const load = useCompanyLoad({ fetch: vi.fn(), onCancel })
    load.requestLoad()
    load.cancel()
    expect(load.prompt.value).toBeNull()
    expect(onCancel).toHaveBeenCalled()
  })
})
