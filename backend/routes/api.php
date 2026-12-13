<?php

declare(strict_types=1);

use App\Controllers\AnnouncementController;
use App\Controllers\BonusCalcController;
use App\Controllers\ApiTokenController;
use App\Controllers\PrivacyController;
use App\Controllers\RetentionController;
use App\Controllers\TwoFactorController;
use App\Controllers\AuditLogController;
use App\Controllers\ExportController;
use App\Controllers\AuthController;
use App\Controllers\CatalogueController;
use App\Controllers\ChangeHistoryController;
use App\Controllers\EmployeeController;
use App\Controllers\ErpController;
use App\Controllers\HealthController;
use App\Controllers\ImportController;
use App\Controllers\ProductCategoryController;
use App\Controllers\CustomCategoryController;
use App\Controllers\DataTransferController;
use App\Controllers\DashboardController;
use App\Controllers\ProductController;
use App\Controllers\ProductRateController;
use App\Controllers\SalesEmployeeController;
use App\Controllers\SalesOfficeController;
use App\Controllers\SearchController;
use App\Controllers\SettingsController;
use App\Controllers\UserController;
use App\Controllers\NotificationController;
use App\Controllers\MobileAuthController;
use App\Controllers\MobileAppController;
use App\Controllers\AppAdminController;
use App\Middleware\AuthMiddleware;
use App\Middleware\MobileMiddleware;
use App\Utils\Router;

/** @var Router $router */

// System (public)
$router->get('/api/health', [HealthController::class, 'index']);
$router->get('/api/health/database', [HealthController::class, 'database']);

// Authentication
$auth = AuthMiddleware::authenticated();
$router->post('/api/auth/login', [AuthController::class, 'login']);
$router->post('/api/auth/logout', [AuthController::class, 'logout'], [$auth]);
$router->get('/api/auth/me', [AuthController::class, 'me'], [$auth]);
$router->get('/api/auth/2fa', [TwoFactorController::class, 'status'], [$auth]);
$router->post('/api/auth/2fa/setup', [TwoFactorController::class, 'setup'], [$auth]);
$router->post('/api/auth/2fa/confirm', [TwoFactorController::class, 'confirm'], [$auth]);
$router->post('/api/auth/2fa/verify', [TwoFactorController::class, 'verify'], [$auth]);
$router->post('/api/auth/2fa/recover', [TwoFactorController::class, 'recover'], [$auth]);
$router->post('/api/auth/2fa/disable', [TwoFactorController::class, 'disable'], [$auth]);
$router->get('/api/auth/tokens', [ApiTokenController::class, 'index'], [$auth]);
$router->post('/api/auth/tokens', [ApiTokenController::class, 'store'], [$auth]);
$router->post('/api/auth/tokens/{id}/revoke', [ApiTokenController::class, 'revoke'], [$auth]);

// User management (Sprint 3 foundation). Fine-grained rules are in UserService.
$router->get('/api/roles', [UserController::class, 'roles'], [$auth, AuthMiddleware::can('users.view')]);
$router->get('/api/users', [UserController::class, 'index'], [$auth, AuthMiddleware::can('users.view')]);
$router->post('/api/users', [UserController::class, 'store'], [$auth, AuthMiddleware::can('users.create')]);
$router->get('/api/users/{id}', [UserController::class, 'show'], [$auth, AuthMiddleware::can('users.view')]);
$router->post('/api/users/{id}/password', [UserController::class, 'resetPassword'], [$auth, AuthMiddleware::can('users.update')]);
$router->patch('/api/users/{id}', [UserController::class, 'update'], [$auth, AuthMiddleware::can('users.view')]);

// Business data (Sprint 4). Viewing is open to every sales role; changes follow
// the permission map. Managers and location states can be deleted only when
// nothing still depends on them. Headquarters, stockists and sales entries
// have no delete route.
$router->get('/api/erp', [ErpController::class, 'state'], [$auth, AuthMiddleware::can('sales_office.view')]);
$router->get('/api/search', [SearchController::class, 'index'], [$auth]);

// Dashboard: one live summary read from the module tables on every request (no cache).
// Any signed-in user may call it; DashboardService returns only the sections their
// module permissions allow (sales.view, sales_office.view, products.view,
// announcements.view, audit.view, users.view).
$router->get('/api/dashboard', [DashboardController::class, 'index'], [$auth]);

$router->get('/api/headquarters', [SalesOfficeController::class, 'headquarters'], [$auth, AuthMiddleware::can('sales_office.view')]);
$router->post('/api/headquarters', [SalesOfficeController::class, 'storeHeadquarters'], [$auth, AuthMiddleware::can('sales_office.manage')]);
$router->patch('/api/headquarters/{id}', [SalesOfficeController::class, 'updateHeadquarters'], [$auth, AuthMiddleware::can('sales_office.manage')]);
$router->post('/api/headquarters/{id}/delete', [SalesOfficeController::class, 'deleteHeadquarters'], [$auth, AuthMiddleware::can('sales_office.manage')]);

$router->get('/api/locations', [SalesOfficeController::class, 'locations'], [$auth, AuthMiddleware::can('sales_office.view')]);
$router->post('/api/locations', [SalesOfficeController::class, 'storeLocation'], [$auth, AuthMiddleware::can('sales_office.manage')]);
$router->post('/api/location-headquarters', [SalesOfficeController::class, 'storeLocationHeadquarters'], [$auth, AuthMiddleware::can('sales_office.manage')]);
$router->patch('/api/location-headquarters/{id}', [SalesOfficeController::class, 'updateLocationHeadquarters'], [$auth, AuthMiddleware::can('sales_office.manage')]);
$router->post('/api/location-headquarters/{id}/delete', [SalesOfficeController::class, 'deleteLocationHeadquarters'], [$auth, AuthMiddleware::can('sales_office.manage')]);
$router->patch('/api/locations/{id}', [SalesOfficeController::class, 'updateLocation'], [$auth, AuthMiddleware::can('sales_office.manage')]);
$router->post('/api/locations/{id}/delete', [SalesOfficeController::class, 'deleteLocation'], [$auth, AuthMiddleware::can('sales_office.manage')]);

$router->get('/api/managers', [SalesOfficeController::class, 'managers'], [$auth, AuthMiddleware::can('sales_office.view')]);
$router->post('/api/managers', [SalesOfficeController::class, 'storeManager'], [$auth, AuthMiddleware::can('sales_office.manage')]);
$router->patch('/api/managers/{id}', [SalesOfficeController::class, 'updateManager'], [$auth, AuthMiddleware::can('sales_office.manage')]);
$router->post('/api/managers/{id}/delete', [SalesOfficeController::class, 'deleteManager'], [$auth, AuthMiddleware::can('sales_office.manage')]);


$router->get('/api/stockists', [SalesOfficeController::class, 'stockists'], [$auth, AuthMiddleware::can('sales_office.view')]);
$router->post('/api/stockists', [SalesOfficeController::class, 'storeStockist'], [$auth, AuthMiddleware::can('sales_office.manage')]);
$router->patch('/api/stockists/{id}', [SalesOfficeController::class, 'updateStockist'], [$auth, AuthMiddleware::can('sales_office.manage')]);
$router->post('/api/stockists/{id}/delete', [SalesOfficeController::class, 'deleteStockist'], [$auth, AuthMiddleware::can('sales_office.manage')]);

$router->get('/api/sales-employees', [SalesEmployeeController::class, 'index'], [$auth, AuthMiddleware::can('sales_office.view')]);
$router->post('/api/sales-employees', [SalesEmployeeController::class, 'store'], [$auth, AuthMiddleware::can('sales_office.manage')]);
$router->patch('/api/sales-employees/{id}', [SalesEmployeeController::class, 'update'], [$auth, AuthMiddleware::can('sales_office.manage')]);
$router->post('/api/sales-employees/{id}/delete', [SalesEmployeeController::class, 'delete'], [$auth, AuthMiddleware::can('sales_office.manage')]);
$router->post('/api/sales-employees/{id}/app-login', [AppAdminController::class, 'provisionLogin'], [$auth]);

$router->get('/api/catalogue-terms', [CatalogueController::class, 'index'], [$auth, AuthMiddleware::can('catalogue.view')]);
$router->post('/api/catalogue-terms', [CatalogueController::class, 'store'], [$auth, AuthMiddleware::can('catalogue.manage')]);
$router->patch('/api/catalogue-terms/{id}', [CatalogueController::class, 'update'], [$auth, AuthMiddleware::can('catalogue.manage')]);
$router->post('/api/catalogue-terms/{id}/delete', [CatalogueController::class, 'delete'], [$auth, AuthMiddleware::can('catalogue.manage')]);
$router->post('/api/catalogue-terms/{id}/restore', [CatalogueController::class, 'restore'], [$auth, AuthMiddleware::can('catalogue.restore')]);

// Products > Category: Product Type and Product Group masters.
$router->get('/api/product-categories', [ProductCategoryController::class, 'index'], [$auth, AuthMiddleware::can('catalogue.view')]);
$router->post('/api/product-types', [ProductCategoryController::class, 'storeType'], [$auth, AuthMiddleware::can('catalogue.manage')]);
$router->patch('/api/product-types/{id}', [ProductCategoryController::class, 'updateType'], [$auth, AuthMiddleware::can('catalogue.manage')]);
$router->post('/api/product-types/{id}/delete', [ProductCategoryController::class, 'deleteType'], [$auth, AuthMiddleware::can('catalogue.manage')]);
$router->post('/api/product-groups', [ProductCategoryController::class, 'storeGroup'], [$auth, AuthMiddleware::can('catalogue.manage')]);
$router->patch('/api/product-groups/{id}', [ProductCategoryController::class, 'updateGroup'], [$auth, AuthMiddleware::can('catalogue.manage')]);
$router->post('/api/product-groups/{id}/delete', [ProductCategoryController::class, 'deleteGroup'], [$auth, AuthMiddleware::can('catalogue.manage')]);
// Extra category tables (added from the Category page) and their items. Tables are renamed, never deleted.
$router->post('/api/product-category-tables', [CustomCategoryController::class, 'storeTable'], [$auth, AuthMiddleware::can('catalogue.manage')]);
$router->patch('/api/product-category-tables/{id}', [CustomCategoryController::class, 'updateTable'], [$auth, AuthMiddleware::can('catalogue.manage')]);
$router->post('/api/product-category-tables/{id}/delete', [CustomCategoryController::class, 'deleteTable'], [$auth, AuthMiddleware::can('catalogue.manage')]);
$router->post('/api/product-category-tables/{id}/items', [CustomCategoryController::class, 'storeItem'], [$auth, AuthMiddleware::can('catalogue.manage')]);
$router->patch('/api/product-category-items/{id}', [CustomCategoryController::class, 'updateItem'], [$auth, AuthMiddleware::can('catalogue.manage')]);
$router->post('/api/product-category-items/{id}/delete', [CustomCategoryController::class, 'deleteItem'], [$auth, AuthMiddleware::can('catalogue.manage')]);

$router->get('/api/products', [ProductController::class, 'index'], [$auth, AuthMiddleware::can('products.view')]);
$router->post('/api/products', [ProductController::class, 'store'], [$auth, AuthMiddleware::can('products.manage')]);
$router->patch('/api/products/{id}', [ProductController::class, 'update'], [$auth, AuthMiddleware::can('products.manage')]);
$router->post('/api/products/{id}/delete', [ProductController::class, 'delete'], [$auth, AuthMiddleware::can('products.delete')]);
$router->post('/api/products/{id}/restore', [ProductController::class, 'restore'], [$auth, AuthMiddleware::can('products.restore')]);
// Product rate history. Adding a rate is Super Admin only (checked again in ProductRateService).
$router->get('/api/product-rates', [ProductRateController::class, 'changes'], [$auth, AuthMiddleware::can('products.view')]);
$router->get('/api/products/{id}/rates', [ProductRateController::class, 'index'], [$auth, AuthMiddleware::can('products.view')]);
$router->get('/api/products/{id}/rates/preview', [ProductRateController::class, 'preview'], [$auth, AuthMiddleware::can('products.rates.manage')]);
$router->post('/api/products/{id}/rates', [ProductRateController::class, 'store'], [$auth, AuthMiddleware::can('products.rates.manage')]);

$router->post('/api/financial-years', [ErpController::class, 'storeYear'], [$auth, AuthMiddleware::can('financial_years.manage')]);

// Bonus Calc. Every sales role can open it; Super Admin, Admin and Sales Manager edit it.
$bonusView = AuthMiddleware::can('sales.view');
$bonusManage = AuthMiddleware::can('sales.manage');
$router->get('/api/bonus-calc', [BonusCalcController::class, 'index'], [$auth, $bonusView]);
$router->post('/api/bonus-calc/rows', [BonusCalcController::class, 'store'], [$auth, $bonusManage]);
$router->post('/api/bonus-calc/rows/delete', [BonusCalcController::class, 'deleteMany'], [$auth, $bonusManage]);
$router->patch('/api/bonus-calc/rows/{id}', [BonusCalcController::class, 'update'], [$auth, $bonusManage]);
$router->post('/api/bonus-calc/rows/{id}/delete', [BonusCalcController::class, 'delete'], [$auth, $bonusManage]);
$router->get('/api/bonus-calc/{financialYear}/{employeeId}/{month}', [BonusCalcController::class, 'showMonth'], [$auth, $bonusView]);
$router->put('/api/bonus-calc/{financialYear}/{employeeId}/{month}', [BonusCalcController::class, 'saveMonth'], [$auth, $bonusManage]);
$router->get('/api/master-sheet/{year}/scan', [ErpController::class, 'scanSheet'], [$auth, AuthMiddleware::can('master_sheet.update')]);
$router->post('/api/master-sheet/{year}/update-products', [ErpController::class, 'updateSheetProducts'], [$auth, AuthMiddleware::can('master_sheet.update')]);
$router->post('/api/master-sheet/{year}/add-products', [ErpController::class, 'addSheetProducts'], [$auth, AuthMiddleware::can('master_sheet.update')]);
$router->put('/api/master-sheet/{year}/{productId}', [ErpController::class, 'saveSheet'], [$auth, AuthMiddleware::can('master_sheet.update')]);


// Excel data import (Super Admin and Admin). Upload validates and previews; confirm
// takes a backup and applies the rows; rollback undoes a completed import once.
$imports = AuthMiddleware::can('imports.manage');
$router->get('/api/imports/types', [ImportController::class, 'types'], [$auth, $imports]);
$router->get('/api/imports/template', [ImportController::class, 'template'], [$auth, $imports]);
$router->get('/api/imports', [ImportController::class, 'index'], [$auth, $imports]);
$router->post('/api/imports', [ImportController::class, 'store'], [$auth, $imports]);
$router->get('/api/imports/{id}', [ImportController::class, 'show'], [$auth, $imports]);
$router->post('/api/imports/{id}/confirm', [ImportController::class, 'confirm'], [$auth, $imports]);
$router->get('/api/imports/{id}/file', [ImportController::class, 'file'], [$auth, $imports]);
$router->get('/api/imports/{id}/errors', [ImportController::class, 'errors'], [$auth, $imports]);
$router->get('/api/imports/{id}/backup', [ImportController::class, 'backup'], [$auth, $imports]);
$router->post('/api/imports/{id}/rollback/preview', [ImportController::class, 'rollbackPreview'], [$auth, $imports]);
$router->post('/api/imports/{id}/rollback', [ImportController::class, 'rollback'], [$auth, $imports]);

// Import & Export (CSV) for the 9 data-entry modules (Super Admin and Admin). POST routes
// need the session CSRF token. Static paths come before /api/data-transfers/{id}/download.
$transfers = AuthMiddleware::can('data_transfers.manage');
$router->get('/api/data-transfers/modules', [DataTransferController::class, 'modules'], [$auth, $transfers]);
$router->get('/api/data-transfers/history', [DataTransferController::class, 'history'], [$auth, $transfers]);
$router->get('/api/data-transfers/sample/{module}', [DataTransferController::class, 'sample'], [$auth, $transfers]);
$router->post('/api/data-transfers/import/{module}/preview', [DataTransferController::class, 'preview'], [$auth, $transfers]);
$router->post('/api/data-transfers/import/{module}/commit', [DataTransferController::class, 'commit'], [$auth, $transfers]);
$router->post('/api/data-transfers/export/{module}', [DataTransferController::class, 'export'], [$auth, $transfers]);
$router->get('/api/data-transfers/{id}/download', [DataTransferController::class, 'download'], [$auth, $transfers]);

// Announcements (admin side; Super Admin and Admin). The employee app connects later.
// Static paths come before /api/announcements/{id}.
$annView = AuthMiddleware::can('announcements.view');
$annManage = AuthMiddleware::can('announcements.manage');
$annPublish = AuthMiddleware::can('announcements.publish');
$annReports = AuthMiddleware::can('announcements.reports');
$router->get('/api/announcements/options', [AnnouncementController::class, 'options'], [$auth, $annView]);
$router->post('/api/announcements/audience-preview', [AnnouncementController::class, 'audiencePreview'], [$auth, $annManage]);
$router->get('/api/announcements', [AnnouncementController::class, 'index'], [$auth, $annView]);
$router->post('/api/announcements', [AnnouncementController::class, 'store'], [$auth, $annManage]);
$router->get('/api/announcements/{id}', [AnnouncementController::class, 'show'], [$auth, $annView]);
$router->put('/api/announcements/{id}', [AnnouncementController::class, 'update'], [$auth, $annManage]);
$router->post('/api/announcements/{id}/delete', [AnnouncementController::class, 'delete'], [$auth, $annManage]);
$router->post('/api/announcements/{id}/copy', [AnnouncementController::class, 'copy'], [$auth, $annManage]);
$router->post('/api/announcements/{id}/publish', [AnnouncementController::class, 'publish'], [$auth, $annPublish]);
$router->post('/api/announcements/{id}/unschedule', [AnnouncementController::class, 'unschedule'], [$auth, $annPublish]);
$router->post('/api/announcements/{id}/pin', [AnnouncementController::class, 'pin'], [$auth, $annPublish]);
$router->post('/api/announcements/{id}/recall', [AnnouncementController::class, 'recall'], [$auth, $annPublish]);
$router->get('/api/announcements/{id}/tracking', [AnnouncementController::class, 'tracking'], [$auth, $annReports]);
$router->get('/api/announcements/{id}/tracking/export', [AnnouncementController::class, 'trackingExport'], [$auth, $annReports]);
$router->post('/api/announcements/{id}/attachments', [AnnouncementController::class, 'uploadAttachment'], [$auth, $annManage]);
$router->get('/api/announcements/{id}/attachments/{attachmentId}', [AnnouncementController::class, 'downloadAttachment'], [$auth, $annView]);
$router->post('/api/announcements/{id}/attachments/{attachmentId}/delete', [AnnouncementController::class, 'removeAttachment'], [$auth, $annManage]);

$router->get('/api/announcement-templates', [AnnouncementController::class, 'templates'], [$auth, $annView]);
$router->post('/api/announcement-templates', [AnnouncementController::class, 'storeTemplate'], [$auth, $annManage]);
$router->patch('/api/announcement-templates/{id}', [AnnouncementController::class, 'updateTemplate'], [$auth, $annManage]);
$router->post('/api/announcement-templates/{id}/delete', [AnnouncementController::class, 'deleteTemplate'], [$auth, $annManage]);

$router->get('/api/employees', [EmployeeController::class, 'index'], [$auth, $annView]);
$router->post('/api/employees', [EmployeeController::class, 'store'], [$auth, $annManage]);
$router->patch('/api/employees/{id}', [EmployeeController::class, 'update'], [$auth, $annManage]);
$router->post('/api/employees/{id}/delete', [EmployeeController::class, 'delete'], [$auth, $annManage]);

// System & Audit (Super Admin and Admin).
$auditView = AuthMiddleware::can('audit.view');
$settingsView = AuthMiddleware::can('settings.view');
$router->post('/api/exports', [ExportController::class, 'store'], [$auth]);
$router->get('/api/audit-logs/export', [AuditLogController::class, 'export'], [$auth, $auditView]);
$router->get('/api/audit-logs/verify', [AuditLogController::class, 'verify'], [$auth, $auditView]);
$router->post('/api/audit-logs/archive', [AuditLogController::class, 'archive'], [$auth, $auditView]);
$router->get('/api/audit-logs', [AuditLogController::class, 'index'], [$auth, $auditView]);
$router->get('/api/audit-logs/{id}', [AuditLogController::class, 'show'], [$auth, $auditView]);
$router->get('/api/change-history/export', [ChangeHistoryController::class, 'export'], [$auth, $auditView]);
$router->post('/api/change-history/archive', [ChangeHistoryController::class, 'archive'], [$auth, $auditView]);
$router->get('/api/change-history', [ChangeHistoryController::class, 'index'], [$auth, $auditView]);
$router->get('/api/settings/history', [SettingsController::class, 'history'], [$auth, $settingsView]);
$router->patch('/api/settings', [SettingsController::class, 'update'], [$auth, $settingsView]);
$router->get('/api/settings', [SettingsController::class, 'index'], [$auth, $settingsView]);
$router->post('/api/retention/apply', [RetentionController::class, 'apply'], [$auth, AuthMiddleware::can('settings.edit')]);

$privacy = AuthMiddleware::can('privacy.manage');
$router->get('/api/privacy/me', [PrivacyController::class, 'me'], [$auth]);
$router->get('/api/privacy/consents', [PrivacyController::class, 'consents'], [$auth, $privacy]);
$router->post('/api/privacy/consents', [PrivacyController::class, 'storeConsent'], [$auth, $privacy]);
$router->get('/api/privacy/requests', [PrivacyController::class, 'requests'], [$auth, $privacy]);
$router->post('/api/privacy/requests', [PrivacyController::class, 'storeRequest'], [$auth, $privacy]);
$router->patch('/api/privacy/requests/{id}', [PrivacyController::class, 'updateRequest'], [$auth, $privacy]);
$router->post('/api/privacy/requests/{id}/export', [PrivacyController::class, 'export'], [$auth, $privacy]);
$router->post('/api/privacy/requests/{id}/anonymize', [PrivacyController::class, 'anonymize'], [$auth, $privacy]);

// Yorilife Team mobile API (bearer tokens). CSRF is not required on bearer calls.
$mobile = MobileMiddleware::employee();
$router->post('/api/mobile/v1/auth/login', [MobileAuthController::class, 'login']);
$router->post('/api/mobile/v1/auth/forgot-password', [MobileAuthController::class, 'forgotPassword']);
$router->post('/api/mobile/v1/auth/logout', [MobileAuthController::class, 'logout'], [$auth, $mobile]);
$router->get('/api/mobile/v1/auth/devices', [MobileAuthController::class, 'devices'], [$auth, $mobile]);
$router->post('/api/mobile/v1/auth/logout-device', [MobileAuthController::class, 'logoutDevice'], [$auth, $mobile]);
$router->get('/api/mobile/v1/auth/me', [MobileAuthController::class, 'me'], [$auth, $mobile]);
$router->post('/api/mobile/v1/auth/change-password', [MobileAuthController::class, 'changePassword'], [$auth, $mobile]);
$router->get('/api/mobile/v1/month', [MobileAppController::class, 'month'], [$auth, $mobile]);
$router->get('/api/mobile/v1/stockists', [MobileAppController::class, 'stockists'], [$auth, $mobile]);
$router->get('/api/mobile/v1/stockists/{id}/products', [MobileAppController::class, 'products'], [$auth, $mobile]);
$router->get('/api/mobile/v1/team', [MobileAppController::class, 'team'], [$auth, $mobile]);
$router->get('/api/mobile/v1/team/{id}', [MobileAppController::class, 'teamMember'], [$auth, $mobile]);
$router->get('/api/mobile/v1/team/{id}/bonus-months', [MobileAppController::class, 'bonusMonths'], [$auth, $mobile]);
$router->get('/api/mobile/v1/summary/bonus', [MobileAppController::class, 'bonusSummary'], [$auth, $mobile]);
$router->put('/api/mobile/v1/entries', [MobileAppController::class, 'saveDraft'], [$auth, $mobile]);
$router->post('/api/mobile/v1/entries/submit', [MobileAppController::class, 'submit'], [$auth, $mobile]);
$router->get('/api/notifications', [NotificationController::class, 'index'], [$auth]);
$router->post('/api/notifications/read-all', [NotificationController::class, 'readAll'], [$auth]);
$router->post('/api/notifications/{id}/read', [NotificationController::class, 'read'], [$auth]);

$router->get('/api/mobile/v1/notifications', [MobileAppController::class, 'notifications'], [$auth, $mobile]);
$router->post('/api/mobile/v1/notifications/read-all', [MobileAppController::class, 'readAllNotifications'], [$auth, $mobile]);
$router->post('/api/mobile/v1/notifications/{id}/read', [MobileAppController::class, 'readNotification'], [$auth, $mobile]);
$router->get('/api/mobile/v1/notification-preferences', [MobileAppController::class, 'notificationPreferences'], [$auth, $mobile]);
$router->put('/api/mobile/v1/notification-preferences', [MobileAppController::class, 'saveNotificationPreference'], [$auth, $mobile]);
$router->post('/api/mobile/v1/push-tokens', [MobileAppController::class, 'registerPushToken'], [$auth, $mobile]);
$router->delete('/api/mobile/v1/push-tokens', [MobileAppController::class, 'forgetPushToken'], [$auth, $mobile]);
$router->get('/api/mobile/v1/announcements', [MobileAppController::class, 'announcements'], [$auth, $mobile]);
$router->get('/api/mobile/v1/announcements/{id}', [MobileAppController::class, 'announcement'], [$auth, $mobile]);
$router->get('/api/mobile/v1/profile', [MobileAppController::class, 'profile'], [$auth, $mobile]);
$router->post('/api/mobile/v1/profile/change-requests', [MobileAppController::class, 'requestProfileChange'], [$auth, $mobile]);
$router->get('/api/mobile/v1/profile/photo', [MobileAppController::class, 'photo'], [$auth, $mobile]);
$router->post('/api/mobile/v1/profile/photo', [MobileAppController::class, 'uploadPhoto'], [$auth, $mobile]);

// ERP App Administration (session auth). No approve/reject: status is read-only
// (Pending / Submitted); Super Admin may correct a submitted entry.
$appApprove = AuthMiddleware::can('app.approve');
$appAdmin = AuthMiddleware::can('app.admin');
$router->get('/api/app/admin/overview', [AppAdminController::class, 'overview'], [$auth, $appApprove]);
$router->get('/api/app/admin/employees/{id}/months/{year}/{month}', [AppAdminController::class, 'detail'], [$auth, $appApprove]);
$router->patch('/api/app/admin/entries/{id}', [AppAdminController::class, 'editEntry'], [$auth]);
$router->get('/api/app/admin/users', [AppAdminController::class, 'users'], [$auth, $appAdmin]);
$router->post('/api/app/admin/users/{id}/reveal-otp', [AppAdminController::class, 'revealOtp'], [$auth, $appAdmin]);
$router->get('/api/app/admin/profile-requests', [AppAdminController::class, 'profileRequests'], [$auth, $appAdmin]);
$router->post('/api/app/admin/profile-requests/{id}/approve', [AppAdminController::class, 'approveProfileRequest'], [$auth, $appAdmin]);
$router->post('/api/app/admin/profile-requests/{id}/reject', [AppAdminController::class, 'rejectProfileRequest'], [$auth, $appAdmin]);
$router->get('/api/app/admin/reset-requests', [AppAdminController::class, 'resetRequests'], [$auth, $appAdmin]);
$router->post('/api/app/admin/reset-requests/{id}/complete', [AppAdminController::class, 'completeResetRequest'], [$auth, $appAdmin]);
