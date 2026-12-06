import { formatQty, homeTotals } from '../bonus/figures.js'

export const BONUS_ROUTE = '/(tabs)/bonus'

/** The two Bonus Calc boxes that sit first on Home. Totals are 0 until the figures load. */
export function bonusBoxes(bonus) {
  const totals = homeTotals(bonus)
  return [
    { key: 'secQty', labelKey: 'home.secQty', value: formatQty(totals.secQty), icon: 'secQty', route: BONUS_ROUTE },
    { key: 'closingStock', labelKey: 'home.closingStock', value: formatQty(totals.closingStock), icon: 'closingStock', route: BONUS_ROUTE },
  ]
}

/** Home boxes: Sec. Qty and Closing Stock first, then the count boxes.
 *  Employee: 4. Manager: 5, or 6 when the manager also has their own sales. */
export function homeBoxes(summary, unreadCount, bonus = null) {
  const unread = Number(unreadCount) || 0
  if (summary?.managesTeam) {
    const boxes = [
      { key: 'notifications', labelKey: 'home.notifications', value: unread, icon: 'notifications' },
      { key: 'employees', labelKey: 'home.employees', value: Number(summary.teamEmployees) || 0, icon: 'employees' },
      { key: 'teamStockists', labelKey: 'home.teamStockists', value: Number(summary.teamStockists) || 0, icon: 'teamStockists' },
    ]
    if (summary.hasOwnSales) {
      boxes.push({ key: 'myStockists', labelKey: 'home.myStockists', value: Number(summary.ownStockists) || 0, icon: 'myStockists' })
    }
    return [...bonusBoxes(bonus), ...boxes]
  }
  return [
    ...bonusBoxes(bonus),
    { key: 'stockists', labelKey: 'home.stockists', value: Number(summary?.ownStockists) || 0, icon: 'stockists' },
    { key: 'notifications', labelKey: 'home.notifications', value: unread, icon: 'notifications' },
  ]
}
