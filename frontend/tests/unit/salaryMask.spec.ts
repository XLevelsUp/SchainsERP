import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ApiError } from '@/lib/api'

// Per-day salary masked on the Users page (2026-12-08): ₹ plus one star per
// digit of the whole rupees; the special password reveals the page's salaries.

const verify = vi.fn()
vi.mock('@/lib/companyPassword', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/lib/companyPassword')>()),
  createCompanyPasswordApi: () => ({ verify }),
}))

const { maskSalary, useSalaryReveal } = await import('@/admin/lib/salaryMask')

describe('maskSalary', () => {
  it('shows one star per digit of the whole rupees', () => {
    expect(maskSalary('500.00')).toBe('₹***')
    expect(maskSalary('1250.00')).toBe('₹****')
    expect(maskSalary(12000)).toBe('₹*****')
    expect(maskSalary('99.75')).toBe('₹**')
  })

  it('counts zero as one digit and ignores leading zeros', () => {
    expect(maskSalary('0.00')).toBe('₹*')
    expect(maskSalary('0050')).toBe('₹**')
  })

  it('is empty when there is no salary', () => {
    expect(maskSalary(null)).toBe('')
    expect(maskSalary(undefined)).toBe('')
    expect(maskSalary('  ')).toBe('')
  })
})

describe('useSalaryReveal', () => {
  beforeEach(() => {
    verify.mockReset()
    useSalaryReveal().forget()
  })

  it('reveals every salary once the special password is accepted, until forgotten', async () => {
    const reveal = useSalaryReveal()
    verify.mockResolvedValue({ success: true })
    reveal.ask()
    expect(reveal.prompting.value).toBe(true)
    await reveal.confirm('secret')
    expect(verify).toHaveBeenCalledWith('secret')
    expect(reveal.revealed.value).toBe(true)
    expect(reveal.prompting.value).toBe(false)
    // Shared: another part of the page sees the same state.
    expect(useSalaryReveal().revealed.value).toBe(true)
    reveal.forget()
    expect(reveal.revealed.value).toBe(false)
  })

  it('keeps the prompt open with the error on a wrong password', async () => {
    const reveal = useSalaryReveal()
    verify.mockRejectedValue(
      new ApiError('Invalid', 422, { special_password: ['The special password is incorrect.'] }),
    )
    reveal.ask()
    await reveal.confirm('wrong')
    expect(reveal.revealed.value).toBe(false)
    expect(reveal.prompting.value).toBe(true)
    expect(reveal.promptError.value).toBe('The special password is incorrect.')
  })

  it('stays masked when the prompt is cancelled', () => {
    const reveal = useSalaryReveal()
    reveal.ask()
    reveal.cancel()
    expect(reveal.prompting.value).toBe(false)
    expect(reveal.revealed.value).toBe(false)
  })
})
