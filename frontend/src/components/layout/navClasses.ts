/*
| Menu item states on the charcoal sidebar (brand guide, 2026-12-10), shared
| by AppSidebar and NavGroupItem so links and groups can't drift apart.
| Active: a lighter tile, white label and the champagne marker on the left.
*/
export const NAV_ITEM_ACTIVE = 'bg-white/10 text-white shadow-[inset_3px_0_0_var(--color-gold-500)]'
export const NAV_ITEM_IDLE = 'text-slate-300 hover:bg-white/5 hover:text-white'
// An open group (or one holding the current page) that isn't itself a link.
export const NAV_GROUP_OPEN = 'bg-white/5 text-white'
