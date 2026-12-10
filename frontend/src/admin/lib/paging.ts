import { computed, ref, watch, type Ref } from 'vue'

/**
 * Client-side paging for a list the page already holds (the salary pages
 * load each list whole, with one special password). 20 a page like the
 * legacy screens, or everything with "Show all". Goes back to page 1 when
 * `resetOn` changes (the filters).
 */
export function usePaging<T>(rows: Ref<T[]>, resetOn: () => unknown, pageSize = 20) {
  const page = ref(1)
  const showAll = ref(false)
  const lastPage = computed(() => Math.max(1, Math.ceil(rows.value.length / pageSize)))
  const offset = computed(() => (showAll.value ? 0 : (page.value - 1) * pageSize))
  const pageRows = computed(() => (showAll.value ? rows.value : rows.value.slice(offset.value, offset.value + pageSize)))
  const rangeTo = computed(() => (showAll.value ? rows.value.length : Math.min(page.value * pageSize, rows.value.length)))

  watch(resetOn, () => (page.value = 1), { deep: true })
  watch(lastPage, (last) => {
    if (page.value > last) page.value = last
  })

  return { page, showAll, lastPage, offset, pageRows, rangeTo, pageSize }
}

export type Paging = ReturnType<typeof usePaging>
