<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\DashboardService;
use App\Utils\JsonResponse;
use App\Utils\Request;

/**
 * GET /api/dashboard — live summary for the Dashboard page. Every signed-in
 * user can call it; DashboardService returns only the sections their role's
 * permissions allow. Responses are never cached (JsonResponse sends no-store).
 */
final class DashboardController
{
    public function index(Request $request): void
    {
        JsonResponse::success((new DashboardService())->summary($request->user ?? [], $_GET));
    }
}
