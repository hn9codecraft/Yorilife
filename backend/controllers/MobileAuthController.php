<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AppAuthService;
use App\Utils\JsonResponse;
use App\Utils\Request;

final class MobileAuthController
{
    public function login(Request $request): void
    {
        JsonResponse::success((new AppAuthService())->login($request->json(), $request->ip()));
    }

    public function logout(Request $request): void
    {
        $header = $request->header('Authorization') ?? '';
        $plain = preg_match('/^Bearer\s+(\S+)$/i', $header, $match) === 1 ? $match[1] : '';
        (new AppAuthService())->logout($request->user ?? [], $plain);
        JsonResponse::success(['signedOut' => true]);
    }

    public function logoutDevice(Request $request): void
    {
        JsonResponse::success(['apiToken' => (new AppAuthService())->logoutDevice($request->user ?? [], $request->json())]);
    }

    public function devices(Request $request): void
    {
        JsonResponse::success(['devices' => (new AppAuthService())->devices($request->user ?? [], $request->apiTokenId)]);
    }

    public function me(Request $request): void
    {
        JsonResponse::success(['user' => (new AppAuthService())->me($request->user ?? [], $request->employee ?? [])]);
    }

    public function changePassword(Request $request): void
    {
        JsonResponse::success((new AppAuthService())->changePassword($request->user ?? [], $request->json()));
    }

    public function forgotPassword(Request $request): void
    {
        JsonResponse::success((new AppAuthService())->requestPasswordReset($request->json(), $request->ip()));
    }
}
