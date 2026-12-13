import { cloneElement } from 'react'
import { Navigate, createBrowserRouter, useParams } from 'react-router'
import ProtectedApp from './layouts/ProtectedApp.jsx'
import RequireAuth from './auth/RequireAuth.jsx'
import RequirePermission from './auth/RequirePermission.jsx'
import LoginPage from './pages/LoginPage.jsx'
import ModulePlaceholderPage from './pages/ModulePlaceholderPage.jsx'
import DashboardPage from './pages/dashboard/DashboardPage.jsx'
import DesignSystemPreview from './pages/DesignSystemPreview.jsx'
import NotFoundPage from './pages/NotFoundPage.jsx'
import HierarchyPage from './pages/sales-office/HierarchyPage.jsx'
import StockistsPage from './pages/sales-office/StockistsPage.jsx'
import LocationPage from './pages/sales-office/LocationPage.jsx'
import HeadquarterListPage from './pages/sales-office/HeadquarterListPage.jsx'
import ProductCategoryPage from './pages/products/ProductCategoryPage.jsx'
import ProductListPage from './pages/products/ProductListPage.jsx'
import ProductRatePage from './pages/products/ProductRatePage.jsx'
import ProductRateChangesPage from './pages/products/ProductRateChangesPage.jsx'
import BonusCalcPage from './pages/sales/BonusCalcPage.jsx'
import BonusCalcMonthPage from './pages/sales/BonusCalcMonthPage.jsx'
import UsersPage from './pages/system/UsersPage.jsx'
import AuditLogsPage from './pages/system/AuditLogsPage.jsx'
import ChangeHistoryPage from './pages/system/ChangeHistoryPage.jsx'
import SettingsPage from './pages/system/SettingsPage.jsx'
import PrivacyPage from './pages/system/PrivacyPage.jsx'
import SecurityPage from './pages/account/SecurityPage.jsx'
import ImportDataPage from './pages/imports/ImportDataPage.jsx'
import ImportHistoryPage from './pages/imports/ImportHistoryPage.jsx'
import DataTransfersPage from './pages/imports/DataTransfersPage.jsx'
import AnnouncementsListPage from './pages/announcements/AnnouncementsListPage.jsx'
import AnnouncementFormPage from './pages/announcements/AnnouncementFormPage.jsx'
import AnnouncementDetailPage from './pages/announcements/AnnouncementDetailPage.jsx'
import AnnouncementPrintPage from './pages/announcements/AnnouncementPrintPage.jsx'
import AnnouncementTemplatesPage from './pages/announcements/AnnouncementTemplatesPage.jsx'
import AnnouncementEmployeesPage from './pages/announcements/EmployeesPage.jsx'
import SalesEmployeesPage from './pages/sales-office/EmployeesPage.jsx'
import ApprovalsPage from './pages/app-admin/ApprovalsPage.jsx'
import { approvalDetailPath } from './data/appAdmin.js'
import AppRequestsPage from './pages/app-admin/AppRequestsPage.jsx'
import AppUsersPage from './pages/app-admin/AppUsersPage.jsx'
import { HOME_PATH, NAV_GROUPS, NAV_ITEMS } from './config/navigation.js'

// Old /app-administration/approvals/:fy/:employeeId/:month links (bookmarks, older notices).
function ApprovalDetailRedirect() {
  const { financialYear, employeeId, month } = useParams()
  return <Navigate to={approvalDetailPath({ financialYear, employeeId, month })} replace />
}

// Pages that have a real screen. Every other menu item keeps the shared
// placeholder until its module is built. Paths must exist in navigation.js.
const PAGE_ELEMENTS = {
  '/dashboard': <DashboardPage />,
  '/products/category': <ProductCategoryPage />,
  '/products/list': <ProductListPage />,
  '/products/rate-changes': <ProductRateChangesPage />,
  '/sales-office/employees': <SalesEmployeesPage />,
  '/sales-office/stockists': <StockistsPage />,
  '/sales-office/locations': <LocationPage />,
  '/sales-office/headquarter-list': <HeadquarterListPage />,
  '/sales/bonus-calc': <BonusCalcPage />,
  '/imports/data': <ImportDataPage />,
  '/imports/history': <ImportHistoryPage />,
  '/data-transfers': <DataTransfersPage />,
  '/system/users': <UsersPage />,
  '/system/audit-logs': <AuditLogsPage />,
  '/system/change-history': <ChangeHistoryPage />,
  '/system/settings': <SettingsPage />,
  '/system/privacy': <PrivacyPage />,
  '/announcements/list': <AnnouncementsListPage />,
  '/announcements/new': <AnnouncementFormPage />,
  '/announcements/templates': <AnnouncementTemplatesPage />,
  '/announcements/employees': <AnnouncementEmployeesPage />,
  '/app-administration/approvals': <ApprovalsPage />,
  '/app-administration/requests': <AppRequestsPage />,
  '/app-administration/app-users': <AppUsersPage />,
}

const unknownPaths = Object.keys(PAGE_ELEMENTS).filter((path) => !NAV_ITEMS.some((item) => item.path === path))
if (unknownPaths.length) {
  throw new Error(`router.jsx PAGE_ELEMENTS has paths missing from navigation.js: ${unknownPaths.join(', ')}`)
}

// Every route is generated from the navigation config — nothing is listed twice.
// `key` remounts the page when two routes share a component;
// items with a `permission` are wrapped in RequirePermission.
const moduleRoutes = NAV_ITEMS.map((item) => {
  const page = PAGE_ELEMENTS[item.path] ? cloneElement(PAGE_ELEMENTS[item.path], { key: item.path }) : <ModulePlaceholderPage />
  return {
    path: item.path,
    element: item.permission ? <RequirePermission permission={item.permission}>{page}</RequirePermission> : page,
  }
})

// Group and subgroup URLs (e.g. /products, /imports) have no page of their
// own; send them to the first page inside (preferring one without a permission).
const groupRedirects = NAV_GROUPS
  .filter((group) => group.basePath && !NAV_ITEMS.some((item) => item.path === group.basePath))
  .flatMap((group) => {
    const pages = NAV_ITEMS.filter((item) => item.parents.some((parent) => parent.id === group.id))
    const target = (pages.find((page) => !page.permission) ?? pages[0])?.path
    return target ? [{ path: group.basePath, element: <Navigate to={target} replace /> }] : []
  })

export const router = createBrowserRouter([
  // Public
  { path: '/login', element: <LoginPage /> },

  // Clean A4 print view of one announcement (no sidebar or top bar).
  {
    path: '/announcements/:id/print',
    element: (
      <RequireAuth>
        <RequirePermission permission="announcements.view"><AnnouncementPrintPage /></RequirePermission>
      </RequireAuth>
    ),
  },

  // Everything else requires a signed-in user (checked with the server on load).
  {
    path: '/',
    element: (
      <RequireAuth>
        <ProtectedApp />
      </RequireAuth>
    ),
    children: [
      { index: true, element: <Navigate to={HOME_PATH} replace /> },
      ...moduleRoutes,
      ...groupRedirects,
      // Former Application Details placeholders (Sales Entry Overview / Status / History).
      { path: '/sales-app', element: <Navigate to={HOME_PATH} replace /> },
      { path: '/sales-app/overview', element: <Navigate to={HOME_PATH} replace /> },
      { path: '/sales-app/submission-status', element: <Navigate to={HOME_PATH} replace /> },
      { path: '/sales-app/history', element: <Navigate to={HOME_PATH} replace /> },
      // Profile Requests and Password Resets were merged into App Requests.
      { path: '/app-administration/profile-requests', element: <Navigate to="/app-administration/requests" replace /> },
      { path: '/app-administration/password-resets', element: <Navigate to="/app-administration/requests?type=password" replace /> },
      // The approval detail page was merged into App Approvals; old links open that row there.
      { path: '/app-administration/approvals/:financialYear/:employeeId/:month', element: <ApprovalDetailRedirect /> },
      { path: '/account/security', element: <SecurityPage /> },
      { path: '/products/list/:productId', element: <RequirePermission permission="products.view"><ProductRatePage /></RequirePermission> },
      { path: '/sales/bonus-calc/:fy/:employeeId/:month', element: <RequirePermission permission="sales.view"><BonusCalcMonthPage /></RequirePermission> },
      { path: '/sales-office/hierarchy', element: <HierarchyPage /> },
      { path: '/announcements/:id', element: <RequirePermission permission="announcements.view"><AnnouncementDetailPage /></RequirePermission> },
      { path: '/announcements/:id/edit', element: <RequirePermission permission="announcements.manage"><AnnouncementFormPage key="edit" /></RequirePermission> },
      { path: '/design-system', element: <DesignSystemPreview /> },
      { path: '*', element: <NotFoundPage /> },
    ],
  },
])
