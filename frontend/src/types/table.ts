export interface DataTableColumn<T> {
  key: keyof T
  label: string
  // Opt-in; omitted means left, as every table has always rendered. 'right'
  // is for numeric columns (grams, amounts) so figures line up on the
  // decimal side, header included.
  align?: 'left' | 'right'
  // The user's column setup (lib/columnPrefs.ts): `locked` can't be hidden;
  // `pinned` can't be hidden or moved.
  locked?: boolean
  pinned?: 'start' | 'end'
  // Hidden until the user switches it on in Columns (lib/columnPrefs.ts).
  startsHidden?: boolean
}
