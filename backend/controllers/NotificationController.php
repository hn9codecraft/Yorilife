<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AppNotificationService;
use App\Services\Input;
use App\Services\NotificationCatalog;
use App\Utils\JsonResponse;
use App\Utils\Request;

/** ERP header bell. Session cookie, same user row the office events are written to. */
final class NotificationController
{
    public function index(Request $request): void
    {
        $service = new AppNotificationService();
        $user = $request->user ?? [];
        JsonResponse::success([
            'notifications' => $service->list($user, $_GET, NotificationCatalog::ERP_TYPES),
            'unreadCount' => $service->unreadCount($user, NotificationCatalog::ERP_TYPES),
        ]);
    }

    public function read(Request $request): void
    {
        $id = Input::pathId($request->params, 'Notification not found.');
        JsonResponse::success((new AppNotificationService())->markRead($request->user ?? [], $id));
    }

    public function readAll(Request $request): void
    {
        JsonResponse::success((new AppNotificationService())->markAllRead($request->user ?? [], NotificationCatalog::ERP_TYPES));
    }
}
