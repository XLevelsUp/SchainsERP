/*
|--------------------------------------------------------------------------
| Typed dates as dd-mm-yyyy (2026-12-15)
|--------------------------------------------------------------------------
| A native <input type="date"> shows its value in the browser's own
| order (12-14-2026 on an American-English Chrome), whatever the app
| wants. Every date field therefore shows and takes dd-mm-yyyy text, and
| dd-mm-yyyy hh:mm (24-hour) for a date and time (DateTextInput.vue).
|
| The bound value doesn't change: still "YYYY-MM-DD" for a date and
| "YYYY-MM-DDTHH:MM" for a date and time, exactly what the native inputs
| gave, so no page, payload or helper (toBackendDateTime) notices.
|--------------------------------------------------------------------------
*/

export type DateTextKind = 'date' | 'datetime'

const SEGMENTS: Record<DateTextKind, number[]> = {
  date: [2, 2, 4],
  datetime: [2, 2, 4, 2, 2],
}
const SEPARATORS = ['-', '-', ' ', ':']

export function dateTextPlaceholder(kind: DateTextKind): string {
  return kind === 'date' ? 'dd-mm-yyyy' : 'dd-mm-yyyy hh:mm'
}

/**
 * Tidies what was typed or pasted into dd-mm-yyyy[ hh:mm]. Separators are
 * put in only between digits, so Backspace works normally. A separator
 * typed after one digit pads it ("1-" → "01-"), so 1-2-2026 can be typed
 * as it is said. A pasted "2026-12-14" (year first) is turned round.
 */
export function maskDateText(raw: string, kind: DateTextKind): string {
  const iso = raw.trim().match(/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2}))?/)
  if (iso) {
    const [, y, m, d, hh, mm] = iso
    const date = `${d}-${m}-${y}`
    return kind === 'datetime' && hh !== undefined ? `${date} ${hh}:${mm}` : date
  }

  const sizes = SEGMENTS[kind]
  const parts: string[] = ['']
  for (const ch of raw) {
    const index = parts.length - 1
    const size = sizes[index]!
    if (/\d/.test(ch)) {
      if (parts[index]!.length < size) {
        parts[index] += ch
      } else if (parts.length < sizes.length) {
        parts.push(ch)
      }
    } else if (parts[index]!.length > 0 && parts.length < sizes.length) {
      // A separator closes the part it follows; a short day, month, hour or
      // minute gets its leading zero. A short year is left as typed.
      if (parts[index]!.length < size && size === 2) parts[index] = parts[index]!.padStart(2, '0')
      if (parts[index]!.length === size) parts.push('')
    }
  }

  let text = ''
  parts.forEach((part, index) => {
    if (index > 0 && part !== '') text += SEPARATORS[index - 1]
    text += part
  })
  return text
}

function realDate(y: number, m: number, d: number): boolean {
  if (m < 1 || m > 12 || d < 1) return false
  return d <= new Date(y, m, 0).getDate()
}

/** The bound value for a finished text, or null while it is incomplete or not a real date. */
export function parseDateText(text: string, kind: DateTextKind): string | null {
  const match =
    kind === 'date'
      ? text.match(/^(\d{2})-(\d{2})-(\d{4})$/)
      : text.match(/^(\d{2})-(\d{2})-(\d{4}) (\d{2}):(\d{2})$/)
  if (!match) return null
  const [, d, m, y, hh, mm] = match
  if (Number(y) < 1000 || !realDate(Number(y), Number(m), Number(d))) return null
  if (kind === 'date') return `${y}-${m}-${d}`
  if (Number(hh) > 23 || Number(mm) > 59) return null
  return `${y}-${m}-${d}T${hh}:${mm}`
}

/** The text a bound value shows as ('' for none or a value that can't be read). */
export function dateTextOf(value: string | null | undefined, kind: DateTextKind): string {
  const match = (value ?? '').match(/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2}))?/)
  if (!match) return ''
  const [, y, m, d, hh, mm] = match
  if (kind === 'date') return `${d}-${m}-${y}`
  return `${d}-${m}-${y} ${hh ?? '00'}:${mm ?? '00'}`
}

/** Where the caret goes after tidying: just after the same number of digits as before. */
export function caretAfterDigits(text: string, digits: number): number {
  if (digits <= 0) return 0
  let seen = 0
  for (let i = 0; i < text.length; i++) {
    if (/\d/.test(text[i]!)) {
      seen++
      if (seen === digits) return i + 1
    }
  }
  return text.length
}
