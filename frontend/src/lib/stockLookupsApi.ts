import { api, type ApiResponse } from './api'
import type { ItemDescription, WastageType } from '@/types'

/*
| The Stocks page's NEW OUT dropdowns (2026-12-24, the legacy screen):
| Waste (GET /wastage-types, fills the row's waste %) and Description
| (GET /item-descriptions, fills its item remarks). Fetched once per page
| load and shared by every row; a failed load is retried on next use.
*/
let wastageTypes: Promise<WastageType[]> | null = null
let itemDescriptions: Promise<ItemDescription[]> | null = null

export const stockLookupsApi = {
  wastageTypes(): Promise<WastageType[]> {
    wastageTypes ??= api
      .get<ApiResponse<WastageType[]>>('/wastage-types')
      .then((r) => r.data)
      .catch((err) => {
        wastageTypes = null
        throw err
      })
    return wastageTypes
  },
  itemDescriptions(): Promise<ItemDescription[]> {
    itemDescriptions ??= api
      .get<ApiResponse<ItemDescription[]>>('/item-descriptions')
      .then((r) => r.data)
      .catch((err) => {
        itemDescriptions = null
        throw err
      })
    return itemDescriptions
  },
}
