<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AppAnnouncementReadService;
use App\Services\AppBonusSummaryService;
use App\Services\AppClock;
use App\Services\AppNotificationService;
use App\Services\AppProfileService;
use App\Services\AppSubmissionService;
use App\Services\Input;
use App\Utils\JsonResponse;
use App\Utils\Request;

final class MobileAppController
{
    public function month(Request $request): void
    {
        JsonResponse::success([
            'month' => AppClock::monthPayload(),
            'summary' => (new AppSubmissionService())->homeSummary($request->user ?? [], $request->employee ?? []),
        ]);
    }

    public function stockists(Request $request): void
    {
        JsonResponse::success(['stockists' => (new AppSubmissionService())->stockists($request->employee ?? [])]);
    }

    public function team(Request $request): void
    {
        JsonResponse::success((new AppSubmissionService())->team($request->user ?? []));
    }

    public function teamMember(Request $request): void
    {
        $id = Input::pathId($request->params, 'Employee not found.');
        JsonResponse::success((new AppSubmissionService())->teamMember($request->user ?? [], $id));
    }

    /** Bonus Calc Sec. Qty and Closing Stock for the completed months of this financial year (from bonus_calc_lines). */
    public function bonusSummary(Request $request): void
    {
        JsonResponse::success((new AppBonusSummaryService())->summary($request->employee ?? []));
    }

    /** The same month-wise Bonus Calc figures for one employee: the caller or someone on their team. */
    public function bonusMonths(Request $request): void
    {
        $id = Input::pathId($request->params, 'Employee not found.');
        JsonResponse::success((new AppBonusSummaryService())->employeeMonths($request->user ?? [], $request->employee ?? [], $id));
    }

    public function products(Request $request): void
    {
        $id = Input::pathId($request->params, 'Stockist not found.');
        JsonResponse::success((new AppSubmissionService())->productsForStockist($request->employee ?? [], $id));
    }

    public function saveDraft(Request $request): void
    {
        JsonResponse::success(['entry' => (new AppSubmissionService())->saveDraft($request->user ?? [], $request->employee ?? [], $request->json())]);
    }

    public function submit(Request $request): void
    {
        JsonResponse::success(['entry' => (new AppSubmissionService())->submit($request->user ?? [], $request->employee ?? [], $request->json())]);
    }

    public function notifications(Request $request): void
    {
        $service = new AppNotificationService();
        $user = $request->user ?? [];
        JsonResponse::success([
            'notifications' => $service->list($user, $_GET),
            'unreadCount' => $service->unreadCount($user),
        ]);
    }

    public function readNotification(Request $request): void
    {
        $id = Input::pathId($request->params, 'Notification not found.');
        JsonResponse::success((new AppNotificationService())->markRead($request->user ?? [], $id));
    }

    public function readAllNotifications(Request $request): void
    {
        JsonResponse::success((new AppNotificationService())->markAllRead($request->user ?? []));
    }

    public function notificationPreferences(Request $request): void
    {
        JsonResponse::success(['preferences' => (new AppNotificationService())->preferences($request->user ?? [])]);
    }

    public function saveNotificationPreference(Request $request): void
    {
        JsonResponse::success((new AppNotificationService())->savePreference($request->user ?? [], $request->json()));
    }

    public function registerPushToken(Request $request): void
    {
        JsonResponse::success((new AppNotificationService())->registerPushToken(
            $request->user ?? [],
            $request->json(),
            $request->apiTokenId,
        ));
    }

    public function forgetPushToken(Request $request): void
    {
        JsonResponse::success((new AppNotificationService())->forgetPushToken($request->user ?? [], $request->json()));
    }

    public function announcements(Request $request): void
    {
        JsonResponse::success(['announcements' => (new AppAnnouncementReadService())->list($request->user ?? [])]);
    }

    public function announcement(Request $request): void
    {
        $id = Input::pathId($request->params, 'Announcement not found.');
        JsonResponse::success(['announcement' => (new AppAnnouncementReadService())->detail($request->user ?? [], $id)]);
    }

    public function profile(Request $request): void
    {
        JsonResponse::success((new AppProfileService())->view($request->user ?? [], $request->employee ?? []));
    }

    public function requestProfileChange(Request $request): void
    {
        JsonResponse::success(['request' => (new AppProfileService())->requestChange($request->user ?? [], $request->employee ?? [], $request->json())]);
    }

    public function photo(Request $request): void
    {
        JsonResponse::success((new AppProfileService())->photoData($request->employee ?? []));
    }

    public function uploadPhoto(Request $request): void
    {
        JsonResponse::success((new AppProfileService())->uploadPhoto($request->employee ?? [], $_FILES['photo'] ?? null));
    }
}
