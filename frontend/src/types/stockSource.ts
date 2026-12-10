// Which stock table a listed row lives in (2026-12-10). Stock In, GMS In and
// Numeric Wastage In entries are saved in stock_in_details ('stock_in'),
// everything else in stock_details ('stock'). The two number their ids
// separately, so a row is identified by (source, id), never the id alone.
export type StockSource = 'stock' | 'stock_in'
