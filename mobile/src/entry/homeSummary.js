/** Same days as AppClock and MonthClock. Used only when the month payload omits them. */
export const DEFAULT_WINDOWS = { submitDay: 5, approveDay: 10, officeCloseDay: 15 }

export function monthWindows(month) {
  const days = month?.deadlines && typeof month.deadlines === 'object' ? month.deadlines : {}
  const day = (value, fallback) => {
    const number = Number(value)
    return Number.isInteger(number) && number >= 1 && number <= 28 ? number : fallback
  }
  return {
    submitDay: day(days.submitDay, DEFAULT_WINDOWS.submitDay),
    approveDay: day(days.approveDay, DEFAULT_WINDOWS.approveDay),
    officeCloseDay: day(days.officeCloseDay, DEFAULT_WINDOWS.officeCloseDay),
  }
}

/** Home count boxes. Team counts appear only for a manager. */
export function homeBoxes(summary, unreadCount) {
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
    return boxes
  }
  return [
    { key: 'stockists', labelKey: 'home.stockists', value: Number(summary?.ownStockists) || 0, icon: 'stockists' },
    { key: 'notifications', labelKey: 'home.notifications', value: unread, icon: 'notifications' },
  ]
}
