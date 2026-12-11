function pad(n: number): string {
  return String(n).padStart(2, '0')
}

/*
| The one date format on screen and in prints (agreed 2026-12-11):
| "10-Dec-2026" for a date, "10-Dec-2026 01:22 PM" for a date and time.
| Every page goes through formatDateOnly / formatDateTime; don't format a
| date by hand.
*/
const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']

const DATE_ONLY = /^(\d{4})-(\d{2})-(\d{2})$/

/** "10-Dec-2026" from a Date, read in the viewer's (the server's) timezone. */
function dayOf(date: Date): string {
  return `${pad(date.getDate())}-${MONTHS[date.getMonth()]}-${date.getFullYear()}`
}

/** "01:22 PM" from a Date. */
function timeOf(date: Date): string {
  const hours = date.getHours()
  return `${pad(hours % 12 || 12)}:${pad(date.getMinutes())} ${hours < 12 ? 'AM' : 'PM'}`
}

/**
 * A backend date-time as a Date. "YYYY-MM-DD HH:MM:SS" (no zone) is the
 * server's local time; ISO strings with a zone are instants.
 */
function parseDateTime(value: string): Date {
  return new Date(/^\d{4}-\d{2}-\d{2} \d/.test(value) ? value.replace(' ', 'T') : value)
}

/** Formats a date/time value as "10-Dec-2026 01:22 PM" (a plain date as "10-Dec-2026"). */
export function formatDateTime(value?: string | null): string {
  if (!value) return '—'
  if (DATE_ONLY.test(value)) return formatDateOnly(value)
  const date = parseDateTime(value)
  if (Number.isNaN(date.getTime())) return value
  return `${dayOf(date)} ${timeOf(date)}`
}

/** A Date as "10-Dec-2026 01:22 PM", e.g. the time a slip was printed. */
export function formatDateTimeOf(date: Date): string {
  return `${dayOf(date)} ${timeOf(date)}`
}

/** Today's date as "YYYY-MM-DD", for pre-filling `<input type="date">` values. */
export function todayDateInputValue(): string {
  const date = new Date()
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
}

/** Now, as "YYYY-MM-DDTHH:MM" — for pre-filling `<input type="datetime-local">`. */
export function nowDateTimeInputValue(): string {
  const date = new Date()
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`
}

/** Now, as "10-Dec-2026 01:22 PM" — the stamp printed on report slips. */
export function nowTimestamp(): string {
  return formatDateTimeOf(new Date())
}

/** Converts a `datetime-local` input value ("YYYY-MM-DDTHH:MM") to the backend's "YYYY-MM-DD HH:MM:SS". */
export function toBackendDateTime(value: string): string {
  if (!value) return ''
  return `${value.replace('T', ' ')}:00`
}

/**
 * Normalises any backend date or date-time to "YYYY-MM-DD" for an
 * `<input type="date">`.
 *
 * Not the same as `value.slice(0, 10)`, and that difference matters. A
 * Laravel `date` cast serialises midnight **in the app timezone** as a UTC
 * instant, so `reminders.remainder_at` = 2026-10-15 comes back as
 * "2026-10-14T18:30:00.000000Z" (Asia/Kolkata is +05:30, per the backend's
 * config/app.php). Slicing that string yields the 14th — a day early. Reading
 * the instant back through local getters yields the 15th, which is the date
 * that was stored.
 *
 * Assumes the viewer's clock is on the same timezone as the server, which
 * holds for this ERP's operators. A browser set to UTC would still read a
 * day early; the real fix is the backend sending a bare "YYYY-MM-DD".
 */
export function toDateInputValue(value?: string | null): string {
  if (!value) return ''
  // Already a plain date — no instant to convert, no shift to undo.
  if (/^\d{4}-\d{2}-\d{2}$/.test(value)) return value
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return ''
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
}

/**
 * Formats a date-only value as "10-Dec-2026". A plain "YYYY-MM-DD" is read
 * straight off the string, so no timezone can move the day; a date-time
 * keeps only its day.
 */
export function formatDateOnly(value?: string | null): string {
  if (!value) return '—'
  const plain = DATE_ONLY.exec(value)
  if (plain) {
    const month = MONTHS[Number(plain[2]) - 1]
    return month ? `${plain[3]}-${month}-${plain[1]}` : value
  }
  const date = parseDateTime(value)
  if (Number.isNaN(date.getTime())) return value
  return dayOf(date)
}

/** A time of day "HH:MM[:SS]" (24-hour) as "01:22 PM". */
export function formatTimeOfDay(value?: string | null): string {
  const match = value ? /^(\d{1,2}):(\d{2})/.exec(value) : null
  if (!match) return value || '—'
  const hours = Number(match[1])
  return `${pad(hours % 12 || 12)}:${match[2]} ${hours < 12 ? 'AM' : 'PM'}`
}
