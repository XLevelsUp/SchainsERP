import { arrangeFields } from './columnPrefs'
import type { PhoneBookContact } from '@/types'

// Helpers for the admin console's Phone Book page (2026-11-24).

/**
 * A WhatsApp chat link for a phone book number, or null when the number
 * can't be one. Numbers are Indian 10-digit mobiles, so 91 is added; a
 * number already carrying 91 (12 digits) is used as it is.
 */
export function whatsappUrl(phone: string | null | undefined): string | null {
  const digits = (phone ?? '').replace(/\D/g, '')
  if (digits.length === 10) return `https://wa.me/91${digits}`
  if (digits.length === 12 && digits.startsWith('91')) return `https://wa.me/${digits}`
  return null
}

/**
 * The numbers of the selected contacts, one per line, for pasting into a
 * WhatsApp broadcast list (the toolbar's WhatsApp button). Blanks and
 * repeats are left out.
 */
export function numbersText(contacts: Pick<PhoneBookContact, 'phone_no'>[]): string {
  const seen = new Set<string>()
  for (const { phone_no } of contacts) {
    const phone = (phone_no ?? '').trim()
    if (phone) seen.add(phone)
  }
  return [...seen].join('\n')
}

function csvCell(value: string): string {
  return /[",\n\r]/.test(value) ? `"${value.replace(/"/g, '""')}"` : value
}

/**
 * The export: the listed contacts as CSV, in the order shown; with a
 * customised table, its shown columns in its order (`keys`).
 */
export function phoneBookCsv(contacts: PhoneBookContact[], keys?: string[] | null): string {
  const fields = arrangeFields<{ col: string; header: string; value: (c: PhoneBookContact, index: number) => string }>(
    [
      { col: 'position', header: '#', value: (_, index) => String(index + 1) },
      { col: 'name', header: 'Name', value: (c) => c.name },
      // Keeps a leading 0 when the file is opened in Excel.
      { col: 'phone_no', header: 'Phone No', value: (c) => (c.phone_no ? `="${c.phone_no}"` : '') },
      { col: 'role_id', header: 'Role', value: (c) => c.role?.role_name ?? '' },
      { col: 'is_active', header: 'Is Active', value: (c) => (c.is_active ? 'Yes' : 'No') },
    ],
    keys,
  )
  const rows = [fields.map((f) => f.header), ...contacts.map((c, index) => fields.map((f) => f.value(c, index)))]
  return rows.map((row) => row.map(csvCell).join(',')).join('\r\n')
}
