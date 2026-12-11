import { computed, inject, provide, type ComputedRef, type InjectionKey } from 'vue'

/*
| Page density (2026-12-11, compact trial: Stocks, then every report page).
|
| A page calls `useCompactPage()` once in its setup; every shared control
| below it (BaseInput, BaseSelect, BaseMultiSelect, BaseButton, BaseCard,
| BaseTextarea, PageHeader) then draws its small, tight form — like the
| legacy screens, more rows on screen and less scrolling. A control's own
| `size` prop still wins. Pages that don't call it are unchanged.
|
| BaseModal resets it to comfortable, so dialogs opened from a compact page
| keep their usual spacing.
*/

export type Density = 'comfortable' | 'compact'

const DENSITY: InjectionKey<Density> = Symbol('density')

export function provideDensity(density: Density): void {
  provide(DENSITY, density)
}

export function useCompactPage(): void {
  provideDensity('compact')
}

export function useIsCompact(): boolean {
  return inject(DENSITY, 'comfortable') === 'compact'
}

/** The size a control draws: its own prop, else the page's density. */
export function useControlSize(own: () => 'md' | 'sm' | undefined): ComputedRef<'md' | 'sm'> {
  const compact = useIsCompact()
  return computed(() => own() ?? (compact ? 'sm' : 'md'))
}
