<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\SalesEmployeeRepository;
use App\Repositories\UserRepository;

/**
 * Manager lookup for the Yorilife Team app (there is no approval step).
 * resolve() = nearest filled designation above the employee. If that person
 * has left or their login is missing/disabled/locked, walk further up. If
 * none remain, kind is "super_admin" (used for comment notices).
 *
 * Managers may view the full downward team, including skip-level reports.
 */
final class AppApprover
{
    public function __construct(
        private readonly SalesEmployeeRepository $employees = new SalesEmployeeRepository(),
        private readonly UserRepository $users = new UserRepository(),
    ) {
    }

    /**
     * @return array{kind: string, employee: ?array<string, mixed>, user: ?array<string, mixed>, users: list<array<string, mixed>>}
     */
    public function resolve(int $employeeId): array
    {
        $employee = $this->employees->find($employeeId);
        $designation = is_array($employee) ? ($employee['designation'] ?? null) : null;
        $above = array_reverse(SalesEmployeeService::above(is_string($designation) ? $designation : null));
        $slots = [];
        foreach ($employee['managers'] ?? [] as $link) {
            $slots[(string) $link['manager_designation']] = (int) $link['manager_employee_id'];
        }
        foreach ($above as $code) {
            $managerId = $slots[$code] ?? 0;
            if ($managerId < 1) {
                continue;
            }
            $manager = $this->employees->find($managerId);
            if ($manager === null) {
                continue;
            }
            $user = $this->users->findBySalesEmployeeId($managerId);
            if ($user === null || $user['status'] !== 'active') {
                continue;
            }

            return [
                'kind' => 'manager',
                'employee' => $manager,
                'user' => $user,
                'users' => [$user],
            ];
        }

        $supers = $this->users->listActiveByRole('super_admin');

        return [
            'kind' => 'super_admin',
            'employee' => null,
            'user' => $supers[0] ?? null,
            'users' => $supers,
        ];
    }

    /**
     * Employee ids in the downward team of this manager (direct and skip-level,
     * via every manager slot and then walking transitively).
     *
     * @return list<int>
     */
    public function downwardTeamIds(int $managerEmployeeId): array
    {
        $ids = [];
        $queue = [$managerEmployeeId];
        $seen = [$managerEmployeeId => true];
        while ($queue !== []) {
            $current = array_shift($queue);
            foreach ($this->employees->reportsOf($current) as $id) {
                if (isset($seen[$id])) {
                    continue;
                }
                $seen[$id] = true;
                $ids[] = $id;
                $queue[] = $id;
            }
        }

        return $ids;
    }

    public function canViewTeamMember(array $actor, int $employeeId): bool
    {
        if (Authorization::can($actor, 'app.admin') || ($actor['role_slug'] ?? '') === 'super_admin') {
            return true;
        }
        $actorEmployeeId = isset($actor['sales_employee_id']) ? (int) $actor['sales_employee_id'] : 0;
        if ($actorEmployeeId < 1) {
            return false;
        }
        if ($actorEmployeeId === $employeeId) {
            return true;
        }

        return in_array($employeeId, $this->downwardTeamIds($actorEmployeeId), true);
    }
}
