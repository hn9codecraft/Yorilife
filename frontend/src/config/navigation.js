// Single source of truth for ERP navigation.
// The sidebar, router, breadcrumbs, page titles and placeholder pages all read
// from NAV_MENU — add, move or rename a page here and every consumer follows.

export const HOME_PATH = '/dashboard'
export const HOME_LABEL = 'Dashboard'
export const APP_TITLE = 'Yorilife ERP'

/**
 * Sidebar menu, in display order. Three kinds of entry:
 *   - link:     { id, label, icon, path, description }            top-level page, no submenu
 *   - group:    { id, label, icon, basePath, items: [...] }       expandable menu
 *   - subgroup: a group nested inside a group's `items` (one level deep)
 * Pages ("leaves") have `path`, `label`, `icon`, `description` and an optional
 * `permission` (shown and routed only for users who have it).
 */
export const NAV_MENU = [
  {
    id: 'dashboard',
    label: 'Dashboard',
    icon: 'bi-speedometer2',
    path: '/dashboard',
    description: 'A summary view of key ERP activity across the organisation.',
  },
  {
    id: 'products',
    label: 'Products',
    icon: 'bi-box-seam',
    basePath: '/products',
    items: [
      {
        path: '/products/category',
        label: 'Category',
        icon: 'bi-tags',
        permission: 'catalogue.view',
        description: 'Product types and product groups, each in its own table. Products choose one of each.',
      },
      {
        path: '/products/list',
        label: 'Product',
        icon: 'bi-box2',
        permission: 'products.view',
        description: 'Products with SKU, product type, packaging unit, product group, MRP, PTR, PTS, scheme and net rate.',
      },
      {
        path: '/products/rate-changes',
        label: 'Rate Changes',
        icon: 'bi-arrow-left-right',
        permission: 'products.view',
        description: 'Every product rate change in one list: what changed, from when, who changed it and why.',
      },
    ],
  },
  {
    // Old sales entry pages were removed on 2026-11-14; the group stays for Bonus Calc.
    id: 'sales',
    label: 'Sales Management',
    icon: 'bi-graph-up-arrow',
    basePath: '/sales',
    items: [
      {
        path: '/sales/bonus-calc',
        label: 'Bonus Calc',
        icon: 'bi-calculator',
        permission: 'sales.view',
        description: 'Monthly bonus by employee, stockist and product for a financial year.',
      },
    ],
  },
  {
    id: 'sales-office',
    label: 'Sales Office',
    icon: 'bi-buildings',
    basePath: '/sales-office',
    items: [
      // Order requested by the owner: Stockist Entry, Employee List, Headquarter List, State List.
      {
        path: '/sales-office/stockists',
        label: 'Stockist Entry',
        icon: 'bi-shop',
        description: 'Stockists and the headquarters each one is mapped to.',
      },
      {
        path: '/sales-office/employees',
        label: 'Employee List',
        icon: 'bi-people',
        description: 'Employees with an optional name, designation, states, headquarters, and the managers they report to.',
      },
      {
        path: '/sales-office/headquarter-list',
        label: 'Headquarter List',
        icon: 'bi-geo',
        description: 'Headquarters that belong to a state, with address and contact details.',
      },
      {
        path: '/sales-office/locations',
        label: 'State List',
        icon: 'bi-geo-alt',
        description: 'States and location codes. Headquarters for each state are on the Headquarter List.',
      },
      // Excel data import for the Sales Office lists (Super Admin and Admin only).
      {
        id: 'imports',
        label: 'Data Import',
        icon: 'bi-file-earmark-spreadsheet',
        basePath: '/imports',
        items: [
          {
            path: '/imports/data',
            label: 'Import Data',
            icon: 'bi-upload',
            description: 'Upload one Excel file with the Sales Office lists, review the preview, then confirm the import.',
            permission: 'imports.manage',
          },
          {
            path: '/imports/history',
            label: 'Import History',
            icon: 'bi-clock-history',
            description: 'Past imports with their files, errors and backups. A completed import can be rolled back once.',
            permission: 'imports.manage',
          },
        ],
      },
    ],
  },
  {
    id: 'app-administration',
    label: 'App Administration',
    icon: 'bi-phone',
    basePath: '/app-administration',
    description: 'Office tools for the Yorilife Team app: approvals, profile changes, password resets and app logins.',
    items: [
      {
        path: '/app-administration/approvals',
        label: 'App Approvals',
        icon: 'bi-clipboard-check',
        permission: 'app.approve',
        description: 'Review submitted secondary sales and closing stock by employee and month. Approve or reject products, with comments, in the 6–10 day window.',
      },
      {
        path: '/app-administration/profile-requests',
        label: 'Profile Requests',
        icon: 'bi-person-gear',
        permission: 'app.admin',
        description: 'Approve or reject field-staff profile changes. Photos apply immediately; other fields wait for office approval.',
      },
      {
        path: '/app-administration/password-resets',
        label: 'Password Resets',
        icon: 'bi-key',
        permission: 'app.admin',
        description: 'Complete app password reset requests and issue a new one-time password.',
      },
      {
        path: '/app-administration/app-users',
        label: 'App Users',
        icon: 'bi-person-vcard',
        permission: 'app.admin',
        description: 'Sales employees and their app logins, including one-time passwords while they still must change them.',
      },
    ],
  },
  // Company announcements (admin side). Super Admin and Admin only; the employee app connects later.
  {
    id: 'announcements',
    label: 'Announcements',
    icon: 'bi-megaphone',
    basePath: '/announcements',
    items: [
      {
        path: '/announcements/list',
        label: 'All Announcements',
        icon: 'bi-megaphone',
        description: 'Drafts, scheduled, published, expired and recalled announcements. Pinned ones are shown first.',
        permission: 'announcements.view',
      },
      {
        path: '/announcements/new',
        label: 'New Announcement',
        icon: 'bi-plus-circle',
        description: 'Write an announcement, choose who receives it, then save it as a draft. Publish or schedule it from the draft.',
        permission: 'announcements.manage',
      },
      {
        path: '/announcements/templates',
        label: 'Templates',
        icon: 'bi-journal-richtext',
        description: 'Saved starting points such as a holiday notice. Use a template to open a prefilled draft.',
        permission: 'announcements.manage',
      },
      {
        path: '/announcements/employees',
        label: 'Employees',
        icon: 'bi-person-vcard',
        description: 'The employee list. Employees receive announcements together with Sales Office managers and ERP users.',
        permission: 'announcements.view',
      },
    ],
  },
  {
    id: 'system',
    label: 'System & Audit',
    icon: 'bi-shield-check',
    basePath: '/system',
    items: [
      {
        path: '/system/users',
        label: 'Users',
        icon: 'bi-people',
        description: 'Who can sign in to the ERP, their roles and account status.',
        // Shown and routed only for users with this permission (the API enforces it too).
        permission: 'users.view',
      },
      {
        path: '/system/audit-logs',
        label: 'Audit Logs',
        icon: 'bi-journal-check',
        description: 'A log of significant actions taken in the system.',
        permission: 'audit.view',
      },
      {
        path: '/system/change-history',
        label: 'Change History',
        icon: 'bi-clock-history',
        description: 'A record of changes made across the system.',
        permission: 'audit.view',
      },
      {
        path: '/system/settings',
        label: 'Settings',
        icon: 'bi-gear',
        description: 'Company, security and retention settings, with a history of each change.',
        permission: 'settings.view',
      },
      {
        path: '/system/privacy',
        label: 'Privacy',
        icon: 'bi-person-lock',
        description: 'Consent, personal-data export, correction requests and anonymising a person without deleting the record.',
        permission: 'privacy.manage',
      },
    ],
  },
]

// Routes that exist but are not in the sidebar.
export const STANDALONE_PAGES = [
  {
    path: '/account/security',
    label: 'Security',
    description: 'Authenticator app, recovery codes and device tokens for this account.',
  },
  {
    path: '/design-system',
    label: 'Design System',
    description: 'Yorilife ERP brand tokens and standard components — reference for developers.',
  },
  {
    path: '/sales-office/hierarchy',
    label: 'Sales Office Hierarchy',
    description: 'Shyam, then each 2nd line manager, 1st line manager, headquarters, and stockists.',
  },
]

// Routes with an id in the path (not in the sidebar). `parent` is the menu
// item highlighted while the page is open.
export const DYNAMIC_PAGES = [
  {
    pattern: /^\/products\/list\/\d+$/,
    label: 'Product rates',
    description: 'The rate in force, upcoming rates and every rate change with who changed it and why.',
    parent: '/products/list',
  },
  {
    pattern: /^\/sales\/bonus-calc\/\d{4}-\d{2}\/\d+\/(?:[1-9]|1[0-2])$/,
    label: 'Bonus month',
    description: 'Opening stock, purchases and bonus for one employee and month.',
    parent: '/sales/bonus-calc',
  },
  {
    pattern: /^\/announcements\/\d+\/edit$/,
    label: 'Edit Announcement',
    description: 'Change the announcement. Changes after publishing are kept in its history.',
    parent: '/announcements/list',
  },
  {
    pattern: /^\/announcements\/\d+$/,
    label: 'Announcement',
    description: 'Content, audience, tracking and history of one announcement.',
    parent: '/announcements/list',
  },
  {
    pattern: /^\/app-administration\/approvals\/\d{4}-\d{2}\/\d+\/(?:[1-9]|1[0-2])$/,
    label: 'Approval',
    description: 'Review submitted products for one employee and month. Approve or reject, with comments.',
    parent: '/app-administration/approvals',
  },
]

export const NOT_FOUND_PAGE = {
  label: 'Page not found',
  description: 'The page you are looking for does not exist or has moved.',
}

export const isGroup = (entry) => Array.isArray(entry.items)

/**
 * Every group and subgroup (for redirects from their basePath).
 * Each has `parents`: the groups above it.
 */
export const NAV_GROUPS = (function collect(entries, parents = []) {
  return entries.filter(isGroup).flatMap((group) => [
    { ...group, parents },
    ...collect(group.items, [...parents, group]),
  ])
})(NAV_MENU)

/**
 * Flat list of every page in the menu. Each has `parents` (enclosing groups,
 * outermost first) and `group` (its top-level group, or null for top-level links).
 */
export const NAV_ITEMS = (function collect(entries, parents = []) {
  return entries.flatMap((entry) =>
    isGroup(entry)
      ? collect(entry.items, [...parents, entry])
      : [{ ...entry, parents, group: parents[0] ?? null }],
  )
})(NAV_MENU)

export function normalisePath(pathname) {
  const trimmed = pathname.replace(/\/+$/, '')
  return trimmed === '' ? '/' : trimmed
}

/**
 * Describes the page at `pathname` for the layout: title, description, its
 * enclosing groups and breadcrumb trail.
 * Breadcrumbs: Dashboard › [Group] › [Subgroup] › Page. Group crumbs are plain
 * text because groups have no page of their own.
 * `activeIds` lists the menu entries to highlight/expand (groups + top-level link).
 */
export function getRouteMeta(pathname) {
  const path = normalisePath(pathname)
  const home = { label: HOME_LABEL, to: HOME_PATH }

  const item = NAV_ITEMS.find((entry) => entry.path === path)
  if (item) {
    const breadcrumbs = item.path === HOME_PATH
      ? [{ label: item.label }]
      : [home, ...item.parents.map((parent) => ({ label: parent.label })), { label: item.label }]

    return {
      title: item.label,
      description: item.description,
      icon: item.icon,
      group: item.group,
      activeIds: [...item.parents.map((parent) => parent.id), ...(item.id ? [item.id] : [])],
      breadcrumbs,
    }
  }

  const dynamic = DYNAMIC_PAGES.find((entry) => entry.pattern.test(path))
  const parent = dynamic && NAV_ITEMS.find((entry) => entry.path === dynamic.parent)
  if (dynamic && parent) {
    return {
      title: dynamic.label,
      description: dynamic.description,
      icon: parent.icon,
      group: parent.group,
      activeIds: parent.parents.map((group) => group.id),
      breadcrumbs: [home, ...parent.parents.map((group) => ({ label: group.label })), { label: parent.label, to: parent.path }, { label: dynamic.label }],
    }
  }

  const page = STANDALONE_PAGES.find((entry) => entry.path === path) ?? NOT_FOUND_PAGE
  return {
    title: page.label,
    description: page.description,
    icon: null,
    group: null,
    activeIds: [],
    breadcrumbs: [home, { label: page.label }],
  }
}
