import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import {
  CHART_COLORS,
  formatAxis,
  formatShare,
  niceTicks,
  pieLayout,
  shortDay,
  slicePalette,
  slicePath,
} from '@/lib/charts'
import PieChart from '@/components/charts/PieChart.vue'
import GroupedColumnChart from '@/components/charts/GroupedColumnChart.vue'
import DivergingBarList from '@/components/charts/DivergingBarList.vue'
import SegmentedSwitch from '@/components/charts/SegmentedSwitch.vue'
import ChartCard from '@/components/charts/ChartCard.vue'
import DailyTrendCharts from '@/components/dashboard/DailyTrendCharts.vue'
import type { DashboardToday } from '@/types'

// The Dashboard's charts (2026-12-16): daily bars, pies and bars around zero.

const part = (key: number, value: number) => ({ key, label: `P${key}`, value })

describe('pie layout', () => {
  it('keeps the business order, gives the colours in turn and fills the circle', () => {
    const layout = pieLayout([part(1, 30), part(2, 0), part(3, 10), part(4, -5)])
    expect(layout.slices.map((s) => s.key)).toEqual([1, 3])
    expect(layout.slices.map((s) => s.color)).toEqual([CHART_COLORS.slices[0], CHART_COLORS.slices[1]])
    expect(layout.total).toBe(40)
    expect(layout.slices[0].share).toBe(0.75)
    expect(layout.slices[1].end).toBeCloseTo(Math.PI * 2)
    // Zero draws nothing; below zero is listed apart.
    expect(layout.colorOf.has(2)).toBe(false)
    expect(layout.belowZero).toEqual([part(4, -5)])
  })

  it('folds the smallest into a grey Other past five slices', () => {
    const layout = pieLayout([part(1, 1), part(2, 50), part(3, 40), part(4, 2), part(5, 30), part(6, 20), part(7, 10)])
    expect(layout.slices.map((s) => s.key)).toEqual([2, 3, 5, 6, 7, '__other__'])
    const other = layout.slices[5]
    expect(other.label).toBe('Other')
    expect(other.value).toBe(3)
    expect(other.color).toBe(CHART_COLORS.other)
    expect(other.parts.map((p) => p.key)).toEqual([1, 4])
    expect(layout.colorOf.get(1)).toBe(CHART_COLORS.other)
  })

  it('keeps each part\'s colour across measures with one palette', () => {
    const palette = slicePalette([part(1, 40), part(2, 100)])
    const purity = pieLayout([part(1, 0), part(2, 92)], palette)
    const grams = pieLayout([part(1, 40), part(2, 100)], palette)
    expect(purity.colorOf.get(2)).toBe(grams.colorOf.get(2))
    expect(purity.colorOf.has(1)).toBe(false)
    expect(grams.colorOf.get(1)).toBe(CHART_COLORS.slices[0])
  })

  it('draws slice paths and shares', () => {
    expect(slicePath(0, Math.PI / 2, 10)).toBe('M 10 10 L 10.000 0.000 A 10 10 0 0 1 20.000 10.000 Z')
    expect(slicePath(0, Math.PI * 1.5, 10)).toContain(' 0 1 1 ')
    expect(formatShare(0.4567)).toBe('46%')
    expect(formatShare(0.004)).toBe('0.4%')
    expect(formatShare(0.0004)).toBe('<0.1%')
    expect(formatShare(0)).toBe('0%')
  })
})

describe('axes', () => {
  it('picks clean ticks from zero', () => {
    expect(niceTicks(0)).toEqual([0, 1])
    expect(niceTicks(95)).toEqual([0, 50, 100])
    expect(niceTicks(100)).toEqual([0, 50, 100])
    expect(niceTicks(1960)).toEqual([0, 500, 1000, 1500, 2000])
    expect(niceTicks(0.3)).toEqual([0, 0.1, 0.2, 0.3])
    const ticks = niceTicks(123456)
    expect(ticks[0]).toBe(0)
    expect(ticks[ticks.length - 1]).toBeGreaterThanOrEqual(123456)
  })

  it('writes ticks in full under 10,000, compact (Indian) above', () => {
    expect(formatAxis(2500)).toBe('2,500')
    expect(formatAxis(150000)).toBe('1.5L')
    expect(shortDay('16-Dec-2026')).toBe('16-Dec')
  })
})

describe('chart components', () => {
  it('pie: a tooltip on hover, the rest dimmed, and an empty state', async () => {
    const layout = pieLayout([part(1, 30), part(3, 10)])
    const wrapper = mount(PieChart, { props: { layout, format: (v: number) => `${v} g`, label: 'Test pie' } })
    const slices = wrapper.findAll('[data-testid="pie-slice"]')
    expect(slices).toHaveLength(2)
    expect(wrapper.get('[data-testid="pie"]').attributes('aria-label')).toBe('Test pie: P1: 30 g, 75%; P3: 10 g, 25%')

    await slices[1].trigger('focus')
    expect(wrapper.get('[role="status"]').text()).toContain('10 g')
    expect(wrapper.get('[role="status"]').text()).toContain('P3 · 25%')
    expect(slices[0].classes()).toContain('opacity-40')

    const empty = mount(PieChart, { props: { layout: pieLayout([part(1, -2)]), format: String, label: 'x' } })
    expect(empty.get('[data-testid="pie-empty"]').text()).toBe('Nothing above zero')
  })

  it('grouped columns: one group per day, the tooltip lists every series with its entries', async () => {
    const wrapper = mount(GroupedColumnChart, {
      props: {
        groups: [
          { key: 'a', label: '15-Dec', title: '15-Dec-2026' },
          { key: 'b', label: '16-Dec', title: '16-Dec-2026' },
        ],
        series: [
          { key: 'in', label: 'IN', color: CHART_COLORS.in, values: [100, 0], counts: [1, 0] },
          { key: 'out', label: 'OUT', color: CHART_COLORS.out, values: [50, 200], counts: [2, 3] },
        ],
        format: (v: number) => `${v} g`,
        label: 'Stock',
      },
    })
    const groups = wrapper.findAll('[data-testid="column-group"]')
    expect(groups).toHaveLength(2)
    expect(groups[1].attributes('aria-label')).toBe('16-Dec-2026: IN 0 g, OUT 200 g')
    // The tallest column reaches the top tick (200 → axis 0..200).
    expect((groups[1].findAll('div')[1].element as HTMLElement).style.height).toBe('100%')

    await groups[0].trigger('pointerenter')
    const tip = wrapper.get('[role="status"]').text()
    expect(tip).toContain('15-Dec-2026')
    expect(tip).toContain('100 g')
    expect(tip).toContain('IN (1)')
    expect(tip).toContain('OUT (2)')
  })

  it('bars around zero: right in blue above zero, left in red below', () => {
    const wrapper = mount(DivergingBarList, {
      props: {
        rows: [
          { key: 1, label: 'head1', value: 300 },
          { key: 2, label: 'head2', value: -100 },
          { key: 3, label: 'head3', value: 0 },
        ],
        format: (v: number) => String(v),
        label: 'Purity per head',
      },
    })
    const bars = wrapper.findAll('li').map((li) => li.findAll('span[aria-hidden="true"] > span'))
    const head1 = bars[0][1].element as HTMLElement
    const head2 = bars[1][1].element as HTMLElement
    // Zero sits a quarter of the way in: -100 .. 300.
    expect((bars[0][0].element as HTMLElement).style.left).toBe('25%')
    expect(head1.style.left).toBe('25%')
    expect(head1.style.width).toBe('75%')
    expect(head2.style.right).toBe('75%')
    expect(head2.style.width).toBe('25%')
    expect(bars[2]).toHaveLength(1) // zero: only the zero line
    expect(wrapper.findAll('li')[1].attributes('aria-label')).toBe('head2: -100')
  })

  it('switch: a radio group, arrow keys move the choice', async () => {
    const wrapper = mount(SegmentedSwitch, {
      props: {
        label: 'Measure',
        options: [
          { value: 'purity', label: 'Purity' },
          { value: 'grams', label: 'Grams' },
        ],
        modelValue: 'purity',
        'onUpdate:modelValue': (v: string) => wrapper.setProps({ modelValue: v }),
      },
    })
    expect(wrapper.findAll('[role="radio"]')[0].attributes('aria-checked')).toBe('true')
    await wrapper.get('[role="radiogroup"]').trigger('keydown', { key: 'ArrowRight' })
    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual(['grams'])
    expect(wrapper.findAll('[role="radio"]')[1].attributes('aria-checked')).toBe('true')
  })

  it('chart card: Chart | Table switch only when there is a table', async () => {
    const withTable = mount(ChartCard, {
      props: { title: 'Stock' },
      slots: { default: '<p class="chart">chart</p>', table: '<p class="table">table</p>' },
    })
    expect(withTable.find('.chart').exists()).toBe(true)
    await withTable.findAll('[role="radio"]')[1].trigger('click')
    expect(withTable.find('.chart').exists()).toBe(false)
    expect(withTable.find('.table').exists()).toBe(true)

    const bare = mount(ChartCard, { props: { title: 'Pie' }, slots: { default: '<p>pie</p>' } })
    expect(bare.find('[role="radiogroup"]').exists()).toBe(false)
  })
})

describe('daily trend charts', () => {
  const day = (date: string, inG: number, outG: number, cashIn: number, cashOut: number): DashboardToday => ({
    date,
    stock: {
      entries: 2,
      grams: inG + outG,
      purity: 0,
      in: { entries: 1, grams: inG, purity: inG * 0.92 },
      out: { entries: 1, grams: outG, purity: outG * 0.92 },
    },
    cash: { entries: 2, in: { entries: 1, amount: cashIn }, out: { entries: 1, amount: cashOut } },
  })

  it('draws a day per group, short dates on the axis, the full date in the table', async () => {
    const wrapper = mount(DailyTrendCharts, {
      props: { trend: [day('2026-12-15', 100, 0, 400, 0), day('2026-12-16', 0, 30, 0, 2500.5)] },
    })
    const stock = wrapper.get('[data-testid="chart-stock-trend"]')
    const cash = wrapper.get('[data-testid="chart-cash-trend"]')
    expect(stock.findAll('[data-testid="column-group"]')).toHaveLength(2)
    expect(stock.text()).toContain('15-Dec')
    expect(stock.findAll('[data-testid="column-group"]')[1].attributes('aria-label')).toBe('16-Dec-2026: IN 0 g, OUT 30 g')
    expect(cash.findAll('[data-testid="column-group"]')[0].attributes('aria-label')).toBe('15-Dec-2026: Receive ₹400.00, Pay ₹0.00')

    await stock.findAll('[role="radio"]')[1].trigger('click')
    const table = stock.get('[data-testid="chart-table"]')
    expect(table.text()).toContain('15-Dec-2026')
    expect(table.get('tfoot').text()).toContain('100')
    expect(table.get('tfoot').text()).toContain('30')
  })
})
