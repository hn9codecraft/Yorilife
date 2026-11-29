<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Repositories\SalesEmployeeRepository;
use App\Utils\HttpException;
use App\Utils\Request;

/**
 * After AuthMiddleware::authenticated(), require a field-employee login.
 * A one-time password must be changed before other app endpoints work.
 */
final class MobileMiddleware
{
    public static function employee(): callable
    {
        return static function (Request $request): void {
            if ($request->user === null) {
                throw HttpException::unauthenticated();
            }
            $employeeId = isset($request->user['sales_employee_id']) ? (int) $request->user['sales_employee_id'] : 0;
            if ($employeeId < 1) {
                throw HttpException::forbidden('This login is not linked to a field employee.', 'not_app_user');
            }
            $employee = (new SalesEmployeeRepository())->find($employeeId);
            if ($employee === null) {
                throw HttpException::forbidden('This account is closed.', 'account_disabled');
            }
            $request->employee = $employee;
            if ((int) ($request->user['must_change_password'] ?? 0) !== 1) {
                return;
            }
            $allowed = [
                '/api/mobile/v1/auth/me',
                '/api/mobile/v1/auth/logout',
                '/api/mobile/v1/auth/change-password',
            ];
            if (!in_array($request->path, $allowed, true)) {
                throw HttpException::forbidden('Set a new password before continuing.', 'password_change_required');
            }
        };
    }
}
