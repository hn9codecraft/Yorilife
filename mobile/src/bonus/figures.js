/** Bonus Calc figures for the mobile app. The API sends quantities as strings ("15.00");
 *  empty values count as 0. Nothing here touches the network. */

const ZERO = { secQty: 0, closingStock: 0 }

export function toNumber(value) {
  const number = Number(value)
  return Number.isFinite(number) ? number : 0
}

/** 15 -> "15", 15.5 -> "15.5", 1234567.25 -> "12,34,567.25" (Indian grouping). */
export function formatQty(value) {
  return new Intl.NumberFormat('en-IN', { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(toNumber(value))
}

function totalsOf(raw) {
  return { secQty: toNumber(raw?.secQty), closingStock: toNumber(raw?.closingStock) }
}

function monthOf(raw) {
  return {
    month: raw?.month ?? null,
    monthStart: raw?.monthStart ?? null,
    label: raw?.label ?? '',
    secQty: toNumber(raw?.secQty),
    closingStock: toNumber(raw?.closingStock),
  }
}

function employeeOf(raw) {
  return {
    employeeId: raw?.employeeId ?? null,
    name: raw?.name ?? '',
    code: raw?.code ?? '',
    designation: raw?.designation ?? '',
    isSelf: Boolean(raw?.isSelf),
    secQty: toNumber(raw?.secQty),
    closingStock: toNumber(raw?.closingStock),
  }
}

/** The signed-in person's own row always comes first. */
export function sortEmployees(employees) {
  const list = Array.isArray(employees) ? employees : []
  return [...list.filter((row) => row.isSelf), ...list.filter((row) => !row.isSelf)]
}

/** GET /summary/bonus */
export function normalizeBonusSummary(data) {
  const isManager = Boolean(data?.isManager)
  return {
    months: Array.isArray(data?.months) ? data.months.map(monthOf) : [],
    totals: totalsOf(data?.totals),
    isManager,
    team: isManager
      ? {
          totals: totalsOf(data?.team?.totals),
          employees: sortEmployees(Array.isArray(data?.team?.employees) ? data.team.employees.map(employeeOf) : []),
        }
      : null,
  }
}

/** GET /team/{id}/bonus-months */
export function normalizeEmployeeMonths(data) {
  return {
    employee: data?.employee
      ? { ...employeeOf(data.employee), employeeId: data.employee.employeeId ?? data.employee.id ?? null }
      : null,
    months: Array.isArray(data?.months) ? data.months.map(monthOf) : [],
    totals: totalsOf(data?.totals),
  }
}

/** Home box totals: a manager sees the whole team (the API already includes the manager). */
export function homeTotals(bonus) {
  if (!bonus) return ZERO
  if (bonus.isManager && bonus.team) return bonus.team.totals
  return bonus.totals || ZERO
}
