<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AppAccountService;
use App\Services\AppAdminService;
use App\Services\AppOtpService;
use App\Services\AppProfileService;
use App\Services\AppSubmissionService;
use App\Services\Authorization;
use App\Services\Input;
use App\Services\UtcTime;
use App\Utils\HttpException;
use App\Utils\JsonResponse;
use App\Utils\Request;

final class AppAdminController
{
    public function queue(Request $request): void
    {
        JsonResponse::success(['entries' => (new AppSubmissionService())->queue($request->user ?? [])]);
    }

    public function overview(Request $request): void
    {
        JsonResponse::success((new AppAdminService())->overview($request->user ?? [], $_GET));
    }

    public function detail(Request $request): void
    {
        $id = Input::pathId($request->params, 'Employee not found.');
        $year = isset($request->params['year']) && is_string($request->params['year']) ? $request->params['year'] : '';
        $month = isset($request->params['month']) && is_numeric($request->params['month']) ? (int) $request->params['month'] : 0;
        if (preg_match('/^\d{4}-\d{2}$/', $year) !== 1 || $month < 1 || $month > 12) {
            throw HttpException::notFound('Month not found.');
        }
        JsonResponse::success((new AppAdminService())->detail($request->user ?? [], $id, $year, $month));
    }

    public function approve(Request $request): void
    {
        $id = Input::pathId($request->params, 'Entry not found.');
        JsonResponse::success(['entry' => (new AppSubmissionService())->approve($request->user ?? [], $id)]);
    }

    public function reject(Request $request): void
    {
        $id = Input::pathId($request->params, 'Entry not found.');
        JsonResponse::success(['entry' => (new AppSubmissionService())->reject($request->user ?? [], $id, $request->json())]);
    }

    public function bulkApprove(Request $request): void
    {
        JsonResponse::success((new AppAdminService())->bulkApprove($request->user ?? [], $request->json()));
    }

    public function bulkReject(Request $request): void
    {
        JsonResponse::success((new AppAdminService())->bulkReject($request->user ?? [], $request->json()));
    }

    public function comments(Request $request): void
    {
        $id = Input::pathId($request->params, 'Entry not found.');
        JsonResponse::success((new AppSubmissionService())->comments($request->user ?? [], $id));
    }

    public function addComment(Request $request): void
    {
        $id = Input::pathId($request->params, 'Entry not found.');
        JsonResponse::success((new AppSubmissionService())->addComment($request->user ?? [], $id, $request->json()));
    }

    public function profileRequests(Request $request): void
    {
        $status = isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : null;
        JsonResponse::success(['requests' => (new AppProfileService())->listRequests($request->user ?? [], $status)]);
    }

    public function approveProfileRequest(Request $request): void
    {
        $id = Input::pathId($request->params, 'Request not found.');
        JsonResponse::success(['request' => (new AppProfileService())->approveRequest($request->user ?? [], $id)]);
    }

    public function rejectProfileRequest(Request $request): void
    {
        $id = Input::pathId($request->params, 'Request not found.');
        JsonResponse::success(['request' => (new AppProfileService())->rejectRequest($request->user ?? [], $id, $request->json())]);
    }

    public function resetRequests(Request $request): void
    {
        Authorization::authorize($request->user ?? [], 'app.admin');
        $status = isset($_GET['status']) && is_string($_GET['status']) ? trim($_GET['status']) : null;
        $rows = (new \App\Repositories\AppNotificationRepository())->listResetRequests($status);
        $list = array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'email' => $row['email'],
            'status' => $row['status'] ?? 'pending',
            'matched' => $row['user_id'] !== null,
            'userId' => $row['user_id'] !== null ? (int) $row['user_id'] : null,
            'salesEmployeeId' => $row['sales_employee_id'] !== null ? (int) $row['sales_employee_id'] : null,
            'employeeName' => $row['employee_name'] ?? null,
            'createdAt' => UtcTime::iso($row['created_at'] ?? null),
            'completedAt' => UtcTime::iso($row['completed_at'] ?? null),
        ], $rows);
        JsonResponse::success(['requests' => $list]);
    }

    public function completeResetRequest(Request $request): void
    {
        Authorization::authorize($request->user ?? [], 'app.admin');
        $id = Input::pathId($request->params, 'Request not found.');
        $repo = new \App\Repositories\AppNotificationRepository();
        $row = $repo->findResetRequest($id) ?? throw HttpException::notFound('Request not found.');
        if ($row['status'] !== 'pending') {
            throw new HttpException(409, 'not_pending', 'This request has already been handled.');
        }
        if ($row['user_id'] === null) {
            $repo->completeResetRequest($id, (int) $request->user['id'], UtcTime::now());
            JsonResponse::success(['completed' => true, 'matched' => false]);
            return;
        }
        $user = (new \App\Repositories\UserRepository())->find((int) $row['user_id']);
        $employeeId = $user !== null && $user['sales_employee_id'] !== null ? (int) $user['sales_employee_id'] : 0;
        if ($employeeId < 1) {
            throw HttpException::notFound('No field employee is linked to this request.');
        }
        $result = (new AppAccountService())->resetOneTimePassword($employeeId, $request->user ?? []);
        $repo->completeResetRequest($id, (int) $request->user['id'], UtcTime::now());
        $payload = ['completed' => true, 'matched' => true, 'salesEmployeeId' => $employeeId, 'userId' => $result['userId']];
        if (($request->user['role_slug'] ?? '') === 'super_admin') {
            $payload['oneTimePassword'] = $result['oneTimePassword'];
        }
        JsonResponse::success($payload);
    }

    public function provisionLogin(Request $request): void
    {
        $id = Input::pathId($request->params, 'Employee not found.');
        $result = (new AppAccountService())->resetOneTimePassword($id, $request->user ?? []);
        $payload = ['userId' => $result['userId'], 'salesEmployeeId' => $id];
        if (($request->user['role_slug'] ?? '') === 'super_admin') {
            $payload['oneTimePassword'] = $result['oneTimePassword'];
        }
        JsonResponse::success($payload);
    }

    public function users(Request $request): void
    {
        JsonResponse::success((new AppAdminService())->users($request->user ?? [], $_GET));
    }

    public function revealOtp(Request $request): void
    {
        $id = Input::pathId($request->params, 'Employee not found.');
        JsonResponse::success((new AppOtpService())->reveal($request->user ?? [], $id));
    }
}
