import type { CashToGoldAmountSourceInput } from '@/types'

/*
| The legacy "Amount Sources" table of the gold dialogs (2026-12-19): each
| row is a source (cash on hand or a bank), its bank, and an amount, and
| the rows must add up to Total Cash. Drawn by AmountSourcesTable.vue.
*/

/** A new row: cash on hand, no bank, no amount yet. */
export function emptyAmountSource(): CashToGoldAmountSourceInput {
  return { source: 'CASH_ON_HAND', bank_id: null, amount: null }
}

/** The rows' amounts added up (an empty amount counts as 0). */
export function amountSourcesTotal(sources: CashToGoldAmountSourceInput[]): number {
  return sources.reduce((sum, s) => sum + (s.amount ?? 0), 0)
}

/** Whether the rows add up to Total Cash, to the paisa. */
export function amountSourcesMatch(sources: CashToGoldAmountSourceInput[], totalCash: number | null): boolean {
  return Math.round(amountSourcesTotal(sources) * 100) === Math.round((totalCash ?? 0) * 100)
}

/** Only a Bank row keeps its bank: switching a row to cash on hand drops it. */
export function withSource(
  row: CashToGoldAmountSourceInput,
  source: CashToGoldAmountSourceInput['source'],
): CashToGoldAmountSourceInput {
  return { ...row, source, bank_id: source === 'BANK' ? row.bank_id : null }
}
