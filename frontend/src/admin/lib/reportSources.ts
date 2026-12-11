import { onMounted, ref } from 'vue'
import type {
  ConsolidatedSource,
  IdWiseSource,
  ItemChangeHistorySource,
  ItemConversionGroupSource,
  ItemsObcbSource,
  OneDayActionSource,
  ReportHead,
  RolesHistorySource,
  CustomersSource,
  EmployeesSource,
  RetailersSource,
  CompleteHistorySource,
  CustomerFitemSource,
  ClosingStockSource,
  WastageReportSource,
} from '@/lib/reportSources'
import { createWastageReportApi } from '@/lib/wastageReport'
import { createClosingStockApi } from '@/lib/closingStock'
import { createCompleteHistoryApi } from '@/lib/completeHistory'
import { createCustomerFitemApi } from '@/lib/customerFitem'
import { createCustomersReportApi, createEmployeesReportApi, createRetailersReportApi, createRolesHistoryApi } from '@/lib/rolesHistory'
import { adminApi } from './adminApi'
import { itemsApi, rolesApi, userDetailsApi } from './resources'
import { adminItemHistoryApi, adminOneDayActionApi, adminStockReportsApi } from './reportsApi'

// The report screens' data in the admin console (2026-11-24): every user in
// the party pickers, and the /admin/reports routes.

const lookups = {
  loadUsers: () => userDetailsApi.list(),
  loadUsersOfHead: (headId: number) => userDetailsApi.list(undefined, undefined, { headId }),
  loadItems: () => itemsApi.list(),
}

export const adminItemsObcbSource: ItemsObcbSource = {
  fetch: adminStockReportsApi.getItemsObcb,
  exportCsv: adminStockReportsApi.exportItemsObcb,
  ...lookups,
}

export const adminConsolidatedSource: ConsolidatedSource = {
  fetch: adminStockReportsApi.getConsolidated,
  exportCsv: adminStockReportsApi.exportConsolidated,
  ...lookups,
}

export const adminOneDayActionSource: OneDayActionSource = {
  fetch: adminOneDayActionApi.get,
  loadRoles: () => rolesApi.list(),
  ...lookups,
}

export const adminItemChangeHistorySource: ItemChangeHistorySource = {
  fetch: adminItemHistoryApi.getItemChanges,
  loadItems: lookups.loadItems,
}

export const adminItemConversionGroupSource: ItemConversionGroupSource = {
  fetch: adminItemHistoryApi.getConversionGroups,
  loadItems: lookups.loadItems,
}

// Roles History (2026-12-01): every user's balance, optionally one role.
const adminRolesHistoryApi = createRolesHistoryApi(adminApi, '/reports')

export const adminRolesHistorySource: RolesHistorySource = {
  fetch: adminRolesHistoryApi.get,
  loadRoles: () => rolesApi.list(),
}

// The company group's Customers page (2026-12-02).
export const adminCustomersSource: CustomersSource = {
  fetch: createCustomersReportApi(adminApi, '/reports').get,
}

// The company group's Employees page (2026-12-02).
export const adminEmployeesSource: EmployeesSource = {
  fetch: createEmployeesReportApi(adminApi, '/reports').get,
}

// The company group's Retailers page (2026-12-02).
export const adminRetailersSource: RetailersSource = {
  fetch: createRetailersReportApi(adminApi, '/reports').get,
}

// The Completed History Report (2026-12-02): every user's.
export const adminCompleteHistorySource: CompleteHistorySource = {
  fetch: createCompleteHistoryApi(adminApi, '/reports').get,
  loadUsers: lookups.loadUsers,
}

// Customer FITEM (2026-12-10): every listed person's FITEM Out and In.
export const adminCustomerFitemSource: CustomerFitemSource = {
  fetch: createCustomerFitemApi(adminApi, '/reports').get,
}

// Closing Stock (2026-12-02): the console's own requests, with the admin's special password.
const adminClosingStockApi = createClosingStockApi(adminApi, '/reports')
export const adminClosingStockSource: ClosingStockSource = {
  fetch: adminClosingStockApi.get,
  setPerGramPrice: adminClosingStockApi.setPerGramPrice,
  setItemSettings: adminClosingStockApi.setItemSettings,
}

export const adminIdWiseSource: IdWiseSource = {
  fetch: adminStockReportsApi.getIdWise,
}

/** The HEAD users the reports cover, sorted by name. */
export function useReportHeads() {
  const heads = ref<ReportHead[] | null>(null)
  const error = ref('')

  async function load() {
    error.value = ''
    try {
      const rows = await userDetailsApi.list('HEAD')
      heads.value = rows
        .map((u) => ({ id: u.id, name: u.name || u.user_name || `#${u.id}` }))
        .sort((a, b) => a.name.localeCompare(b.name))
    } catch {
      heads.value = []
      error.value = "Couldn't load the heads. Refresh the page to try again."
    }
  }

  onMounted(load)
  return { heads, error, reload: load }
}

// The Wastage Report and the Gold Wastage Report (2026-12-03): every entry.
export const adminWastageSource: WastageReportSource = {
  fetch: createWastageReportApi(adminApi, '/reports').get,
  loadItems: lookups.loadItems,
}
