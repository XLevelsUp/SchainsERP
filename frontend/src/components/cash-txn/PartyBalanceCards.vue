<script setup lang="ts">
import { computed } from 'vue'
import { CHANGE_TONE_CLASS, balanceChange, changeTone, formatChange } from '@/lib/balanceChange'
import { categoryShowsGrams, categoryShowsPurity } from '@/lib/userCategory'
import type { CategoryName } from '@/types'

// OB (opening balance, fetched live) / CB (closing balance, calculated
// client-side from the form's amount + payment method) for both parties —
// matches the legacy "Add Expense"/"Add Gold To Cash" dialogs' balance
// tables, which always show Hand Cash and RTGS Cash as separate columns
// (never collapsed) even on gold conversion screens, since which one moves
// depends on which payment source the operator picks. CB is null until
// there's enough on the form to compute it (no amount entered yet); shown
// as "—" rather than the legacy dialog's broken "NaN".
//
// Right side is optional — omit it (e.g. Auto Entry, where only one
// party's balance ever moves) to render a single full-width table instead
// of the two-party comparison.
const props = withDefaults(
  defineProps<{
    leftLabel: string
    leftObCash: number
    leftObRtgs: number
    leftCbCash: number | null
    leftCbRtgs: number | null
    // Grams/Purity are optional — pass all four *Grams/*Purity props to add
    // gold columns (gold-conversion screens); omit them for cash-only
    // screens and the columns don't render at all. Hand Cash/RTGS Cash
    // always render as their own columns regardless — see header comment.
    leftObGrams?: number
    leftObPurity?: number
    leftCbGrams?: number | null
    leftCbPurity?: number | null
    rightLabel?: string
    rightObCash?: number
    rightObRtgs?: number
    rightCbCash?: number | null
    rightCbRtgs?: number | null
    rightObGrams?: number
    rightObPurity?: number
    rightCbGrams?: number | null
    rightCbPurity?: number | null
    // The selected party's category_name, passed for that side only (never
    // the head's): the measure they are not kept in reads 0 — see
    // lib/userCategory.ts. Omitted shows both, as before.
    leftCategory?: CategoryName | null
    rightCategory?: CategoryName | null
    isLoading?: boolean
    // Which balance column the pending transaction will move — lets the
    // operator see at a glance whether Hand Cash or RTGS Cash is affected
    // before submitting, without changing the underlying OB/CB numbers.
    // Ignored on gold screens (no Hand Cash/RTGS Cash split there).
    activeColumn?: 'cash' | 'rtgs' | null
    // Column headings. The legacy Purchase Gold dialog says "Cash" / "RTGS"
    // (2026-12-19); the other dialogs keep "Hand Cash" / "RTGS Cash".
    cashLabel?: string
    rtgsLabel?: string
  }>(),
  {
    isLoading: false,
    activeColumn: null,
    rightLabel: undefined,
    cashLabel: 'Hand Cash',
    rtgsLabel: 'RTGS Cash',
  },
)

const hasRight = computed(() => props.rightLabel !== undefined)
const showGold = computed(() => props.leftObGrams !== undefined)

// Balances are withheld from non-heads (the API leaves the fields out), and a
// closing balance computed from a missing opening one comes out as NaN, so
// both show as "—".
function fmt(value: number | null | undefined) {
  return value === null || value === undefined || !Number.isFinite(value)
    ? '—'
    : value.toLocaleString()
}

const leftShowsGrams = computed(() => categoryShowsGrams(props.leftCategory))
const leftShowsPurity = computed(() => categoryShowsPurity(props.leftCategory))
const rightShowsGrams = computed(() => categoryShowsGrams(props.rightCategory))
const rightShowsPurity = computed(() => categoryShowsPurity(props.rightCategory))

// Display only — the parent's OB/CB maths is untouched. A CB that cannot be
// computed yet stays "—" rather than reading 0.
function goldValue(value: number | null | undefined, shown: boolean) {
  return shown || value === null || value === undefined ? value : 0
}
function fmtGold(value: number | null | undefined, shown: boolean) {
  return fmt(goldValue(value, shown))
}

function sum(a: number | null | undefined, b: number | null | undefined) {
  return a === null || a === undefined || b === null || b === undefined ? null : a + b
}

// The change row (lib/balanceChange.ts): CB − OB of the figures shown above
// and below it, so it updates as the form is typed in, like CB.
interface ChangeCell {
  text: string
  tone: string
}
function cell(ob: number | null | undefined, cb: number | null | undefined): ChangeCell {
  const change = balanceChange(ob, cb)
  return { text: formatChange(change), tone: CHANGE_TONE_CLASS[changeTone(change)] }
}

const leftChange = computed(() => ({
  cash: cell(props.leftObCash, props.leftCbCash),
  rtgs: cell(props.leftObRtgs, props.leftCbRtgs),
  total: cell(sum(props.leftObCash, props.leftObRtgs), sum(props.leftCbCash, props.leftCbRtgs)),
  grams: cell(goldValue(props.leftObGrams, leftShowsGrams.value), goldValue(props.leftCbGrams, leftShowsGrams.value)),
  purity: cell(goldValue(props.leftObPurity, leftShowsPurity.value), goldValue(props.leftCbPurity, leftShowsPurity.value)),
}))
const rightChange = computed(() => ({
  cash: cell(props.rightObCash, props.rightCbCash),
  rtgs: cell(props.rightObRtgs, props.rightCbRtgs),
  total: cell(sum(props.rightObCash, props.rightObRtgs), sum(props.rightCbCash, props.rightCbRtgs)),
  grams: cell(goldValue(props.rightObGrams, rightShowsGrams.value), goldValue(props.rightCbGrams, rightShowsGrams.value)),
  purity: cell(goldValue(props.rightObPurity, rightShowsPurity.value), goldValue(props.rightCbPurity, rightShowsPurity.value)),
}))
</script>

<template>
  <div v-if="isLoading" class="grid gap-4" :class="hasRight ? 'sm:grid-cols-2' : ''">
    <div
      v-for="n in hasRight ? 2 : 1"
      :key="n"
      class="animate-pulse overflow-hidden rounded-lg border border-slate-200"
    >
      <div class="h-8 bg-slate-100" />
      <div class="h-8 border-t border-slate-100 bg-slate-50" />
      <div class="h-8 border-t border-slate-100 bg-slate-50" />
      <div class="h-8 border-t border-slate-100 bg-slate-50" />
    </div>
  </div>
  <div v-else class="grid gap-4" :class="hasRight ? 'sm:grid-cols-2' : ''">
    <table class="w-full min-w-[260px] overflow-hidden rounded-lg border border-slate-200 text-sm">
      <thead>
        <tr class="bg-slate-50 text-left text-xs font-semibold text-slate-600">
          <th class="px-3 py-2">{{ leftLabel }}</th>
          <th class="px-3 py-2 text-right" :class="activeColumn === 'cash' ? 'text-brand-700' : ''">
            {{ cashLabel }}
          </th>
          <th class="px-3 py-2 text-right" :class="activeColumn === 'rtgs' ? 'text-brand-700' : ''">
            {{ rtgsLabel }}
          </th>
          <th class="px-3 py-2 text-right">Total</th>
          <template v-if="showGold">
            <th class="px-3 py-2 text-right">Grams</th>
            <th class="px-3 py-2 text-right">Purity</th>
          </template>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <tr>
          <td class="px-3 py-2 font-medium text-slate-500">OB</td>
          <td
            class="px-3 py-2 text-right tabular-nums"
            :class="activeColumn === 'cash' ? 'font-semibold text-slate-900' : 'text-slate-700'"
          >
            {{ fmt(leftObCash) }}
          </td>
          <td
            class="px-3 py-2 text-right tabular-nums"
            :class="activeColumn === 'rtgs' ? 'font-semibold text-slate-900' : 'text-slate-700'"
          >
            {{ fmt(leftObRtgs) }}
          </td>
          <td class="px-3 py-2 text-right font-semibold tabular-nums text-slate-700">
            {{ fmt(leftObCash + leftObRtgs) }}
          </td>
          <template v-if="showGold">
            <td class="px-3 py-2 text-right tabular-nums text-slate-700">{{ fmtGold(leftObGrams, leftShowsGrams) }}</td>
            <td class="px-3 py-2 text-right tabular-nums text-slate-700">{{ fmtGold(leftObPurity, leftShowsPurity) }}</td>
          </template>
        </tr>
        <tr data-testid="balance-change-left">
          <td class="px-3 py-2 font-medium text-slate-500">Txn</td>
          <td class="px-3 py-2 text-right tabular-nums" :class="leftChange.cash.tone">{{ leftChange.cash.text }}</td>
          <td class="px-3 py-2 text-right tabular-nums" :class="leftChange.rtgs.tone">{{ leftChange.rtgs.text }}</td>
          <td class="px-3 py-2 text-right font-semibold tabular-nums" :class="leftChange.total.tone">{{ leftChange.total.text }}</td>
          <template v-if="showGold">
            <td class="px-3 py-2 text-right tabular-nums" :class="leftChange.grams.tone">{{ leftChange.grams.text }}</td>
            <td class="px-3 py-2 text-right tabular-nums" :class="leftChange.purity.tone">{{ leftChange.purity.text }}</td>
          </template>
        </tr>
        <tr class="bg-rose-50/50">
          <td class="px-3 py-2 font-medium text-slate-500">CB</td>
          <td
            class="px-3 py-2 text-right tabular-nums"
            :class="activeColumn === 'cash' ? 'font-semibold text-slate-900' : 'text-slate-700'"
          >
            {{ fmt(leftCbCash) }}
          </td>
          <td
            class="px-3 py-2 text-right tabular-nums"
            :class="activeColumn === 'rtgs' ? 'font-semibold text-slate-900' : 'text-slate-700'"
          >
            {{ fmt(leftCbRtgs) }}
          </td>
          <td class="px-3 py-2 text-right font-semibold tabular-nums text-slate-900">
            {{ leftCbCash === null || leftCbRtgs === null ? '—' : fmt(leftCbCash + leftCbRtgs) }}
          </td>
          <template v-if="showGold">
            <td class="px-3 py-2 text-right font-semibold tabular-nums text-slate-900">{{ fmtGold(leftCbGrams, leftShowsGrams) }}</td>
            <td class="px-3 py-2 text-right font-semibold tabular-nums text-slate-900">{{ fmtGold(leftCbPurity, leftShowsPurity) }}</td>
          </template>
        </tr>
      </tbody>
    </table>

    <table v-if="hasRight" class="w-full min-w-[260px] overflow-hidden rounded-lg border border-slate-200 text-sm">
      <thead>
        <tr class="bg-slate-50 text-left text-xs font-semibold text-slate-600">
          <th class="px-3 py-2">{{ rightLabel }}</th>
          <th class="px-3 py-2 text-right" :class="activeColumn === 'cash' ? 'text-brand-700' : ''">
            {{ cashLabel }}
          </th>
          <th class="px-3 py-2 text-right" :class="activeColumn === 'rtgs' ? 'text-brand-700' : ''">
            {{ rtgsLabel }}
          </th>
          <th class="px-3 py-2 text-right">Total</th>
          <template v-if="showGold">
            <th class="px-3 py-2 text-right">Grams</th>
            <th class="px-3 py-2 text-right">Purity</th>
          </template>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <tr>
          <td class="px-3 py-2 font-medium text-slate-500">OB</td>
          <td
            class="px-3 py-2 text-right tabular-nums"
            :class="activeColumn === 'cash' ? 'font-semibold text-slate-900' : 'text-slate-700'"
          >
            {{ fmt(rightObCash) }}
          </td>
          <td
            class="px-3 py-2 text-right tabular-nums"
            :class="activeColumn === 'rtgs' ? 'font-semibold text-slate-900' : 'text-slate-700'"
          >
            {{ fmt(rightObRtgs) }}
          </td>
          <td class="px-3 py-2 text-right font-semibold tabular-nums text-slate-700">
            {{ rightObCash == null || rightObRtgs == null ? '—' : (rightObCash + rightObRtgs).toLocaleString() }}
          </td>
          <template v-if="showGold">
            <td class="px-3 py-2 text-right tabular-nums text-slate-700">{{ fmtGold(rightObGrams, rightShowsGrams) }}</td>
            <td class="px-3 py-2 text-right tabular-nums text-slate-700">{{ fmtGold(rightObPurity, rightShowsPurity) }}</td>
          </template>
        </tr>
        <tr data-testid="balance-change-right">
          <td class="px-3 py-2 font-medium text-slate-500">Txn</td>
          <td class="px-3 py-2 text-right tabular-nums" :class="rightChange.cash.tone">{{ rightChange.cash.text }}</td>
          <td class="px-3 py-2 text-right tabular-nums" :class="rightChange.rtgs.tone">{{ rightChange.rtgs.text }}</td>
          <td class="px-3 py-2 text-right font-semibold tabular-nums" :class="rightChange.total.tone">{{ rightChange.total.text }}</td>
          <template v-if="showGold">
            <td class="px-3 py-2 text-right tabular-nums" :class="rightChange.grams.tone">{{ rightChange.grams.text }}</td>
            <td class="px-3 py-2 text-right tabular-nums" :class="rightChange.purity.tone">{{ rightChange.purity.text }}</td>
          </template>
        </tr>
        <tr class="bg-emerald-50/50">
          <td class="px-3 py-2 font-medium text-slate-500">CB</td>
          <td
            class="px-3 py-2 text-right tabular-nums"
            :class="activeColumn === 'cash' ? 'font-semibold text-slate-900' : 'text-slate-700'"
          >
            {{ fmt(rightCbCash) }}
          </td>
          <td
            class="px-3 py-2 text-right tabular-nums"
            :class="activeColumn === 'rtgs' ? 'font-semibold text-slate-900' : 'text-slate-700'"
          >
            {{ fmt(rightCbRtgs) }}
          </td>
          <td class="px-3 py-2 text-right font-semibold tabular-nums text-slate-900">
            {{ rightCbCash == null || rightCbRtgs == null ? '—' : (rightCbCash + rightCbRtgs).toLocaleString() }}
          </td>
          <template v-if="showGold">
            <td class="px-3 py-2 text-right font-semibold tabular-nums text-slate-900">{{ fmtGold(rightCbGrams, rightShowsGrams) }}</td>
            <td class="px-3 py-2 text-right font-semibold tabular-nums text-slate-900">{{ fmtGold(rightCbPurity, rightShowsPurity) }}</td>
          </template>
        </tr>
      </tbody>
    </table>
  </div>
</template>
