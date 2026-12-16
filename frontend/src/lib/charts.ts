/*
|--------------------------------------------------------------------------
| Dashboard charts (2026-12-16): the pies and bars' colours and arithmetic.
|--------------------------------------------------------------------------
| Colours were checked with the dataviz palette validator (light surface
| #ffffff), not by eye:
|  - IN / OUT: the brand's green and red (guide: Stock IN #16845B, OUT
|    #C64B4B) stepped apart in lightness. The guide's own pair is too close
|    for red-green colour blindness (ΔE 6.6); #0b6e47 / #d67b7b pass every
|    check (ΔE 13.0). The bars also keep IN left of OUT and carry a legend.
|  - Pie slices: the validated default categorical order (blue, orange,
|    aqua, yellow, magenta), then a warm grey "Other" dark enough to stand
|    apart from magenta and blue. A brand-toned set failed the checks.
|  - Above / below zero: blue / red, the diverging pair (ΔE 17.8).
| Labels and figures always wear the text colours, never these.
|--------------------------------------------------------------------------
*/

export const CHART_COLORS = {
  in: '#0b6e47',
  out: '#d67b7b',
  positive: '#257de0',
  negative: '#d67b7b',
  other: '#6b675f',
  slices: ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac'],
} as const

/** Most slices a pie draws in colour; past it the smallest fold into "Other". */
export const MAX_SLICES = CHART_COLORS.slices.length

/** One series of a grouped column chart: a value per group. */
export interface ColumnSeries {
  key: string
  label: string
  color: string
  values: number[]
  /** Entries behind each value, shown in the tooltip. */
  counts?: number[]
}

export interface PiePart {
  key: string | number
  label: string
  value: number
}

export interface PieSlice {
  key: string | number
  label: string
  value: number
  /** 0–1 of the pie's total. */
  share: number
  color: string
  /** The parts an "Other" slice stands for. */
  parts: PiePart[]
  /** Radians, clockwise from 12 o'clock. */
  start: number
  end: number
}

export interface PieLayout {
  slices: PieSlice[]
  total: number
  /** Parts below zero: a pie can't draw them, so they're listed instead. */
  belowZero: PiePart[]
  /** Which colour each part's key got (folded parts: Other's grey). */
  colorOf: Map<string | number, string>
}

/**
 * Which parts get a colour of their own: the parts above zero, in their
 * business order (Orders No, role order), taking the colours in turn. With
 * more than MAX_SLICES, only the largest MAX_SLICES (still in order) do.
 */
export function slicePalette(parts: PiePart[]): Map<string | number, string> {
  const positive = parts.filter((p) => p.value > 0)
  const largest =
    positive.length > MAX_SLICES
      ? new Set([...positive].sort((a, b) => b.value - a.value).slice(0, MAX_SLICES).map((p) => p.key))
      : null
  const palette = new Map<string | number, string>()
  positive
    .filter((p) => !largest || largest.has(p.key))
    .forEach((p, i) => palette.set(p.key, CHART_COLORS.slices[i]))
  return palette
}

/**
 * A pie from parts in their business order. Zero draws nothing, below zero
 * is listed apart. Parts in the palette keep its colour and the order; any
 * other part above zero folds into one grey "Other" at the end.
 *
 * Pass one palette to every measure of the same parts (Purity | Grams), so
 * an item keeps its colour when the measure changes: colour follows the
 * item, never its rank.
 */
export function pieLayout(parts: PiePart[], palette: Map<string | number, string> = slicePalette(parts)): PieLayout {
  const positive = parts.filter((p) => p.value > 0)
  const belowZero = parts.filter((p) => p.value < 0)
  const total = positive.reduce((sum, p) => sum + p.value, 0)

  const kept = positive.filter((p) => palette.has(p.key))
  const folded = positive.filter((p) => !palette.has(p.key))

  const colorOf = new Map<string | number, string>()
  const raw = kept.map((p) => {
    const color = palette.get(p.key) as string
    colorOf.set(p.key, color)
    return { key: p.key, label: p.label, value: p.value, color, parts: [p] }
  })
  if (folded.length) {
    folded.forEach((p) => colorOf.set(p.key, CHART_COLORS.other))
    raw.push({
      key: '__other__',
      label: 'Other',
      value: folded.reduce((sum, p) => sum + p.value, 0),
      color: CHART_COLORS.other,
      parts: folded,
    })
  }

  let angle = 0
  const slices = raw.map((s) => {
    const share = total > 0 ? s.value / total : 0
    const start = angle
    angle += share * Math.PI * 2
    return { ...s, share, start, end: angle }
  })

  return { slices, total, belowZero, colorOf }
}

/** A slice's SVG path in a circle of radius r centred on (r, r). */
export function slicePath(start: number, end: number, r: number): string {
  const point = (a: number) => [r + r * Math.sin(a), r - r * Math.cos(a)].map((n) => n.toFixed(3)).join(' ')
  const large = end - start > Math.PI ? 1 : 0
  return `M ${r} ${r} L ${point(start)} A ${r} ${r} 0 ${large} 1 ${point(end)} Z`
}

/** "46%", "0.4%", "<0.1%". */
export function formatShare(share: number): string {
  const pct = share * 100
  if (pct > 0 && pct < 0.1) return '<0.1%'
  return `${pct.toLocaleString('en-IN', { maximumFractionDigits: pct < 10 ? 1 : 0 })}%`
}

/**
 * Clean axis ticks from 0 to at least `max`: steps of 1, 2 or 5 × 10ⁿ,
 * about `count` of them. A max of 0 still gives a usable axis.
 */
export function niceTicks(max: number, count = 4): number[] {
  if (!(max > 0)) return [0, 1]
  const rough = max / count
  const power = 10 ** Math.floor(Math.log10(rough))
  const step = [1, 2, 5, 10].map((m) => m * power).find((s) => s >= rough) ?? 10 * power
  const ticks: number[] = []
  for (let t = 0; t < max + step / 2 && ticks.length <= count + 1; t += step) ticks.push(Number(t.toPrecision(12)))
  if (ticks[ticks.length - 1] < max) ticks.push(Number((ticks[ticks.length - 1] + step).toPrecision(12)))
  return ticks
}

const compact = new Intl.NumberFormat('en-IN', { notation: 'compact', maximumFractionDigits: 1 })

/** Axis ticks: in full under 10,000, then 12.5K, 1.5L, 1.2Cr. */
export function formatAxis(value: number): string {
  return Math.abs(value) < 10000 ? value.toLocaleString('en-IN') : compact.format(value)
}

/** "16-Dec" from "16-Dec-2026": an axis label; the tooltip and table show the full date. */
export function shortDay(fullDate: string): string {
  return fullDate.replace(/-\d{4}$/, '')
}
