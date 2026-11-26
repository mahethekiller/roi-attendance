<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class EmployeeDeletionService
{
    /**
     * Delete employees matching the given query along with eligible linked non-admin user accounts.
     *
     * @return array{deleted_employees: int, deleted_users: int}
     */
    public function deleteByQuery(Builder $query): array
    {
        $employees = (clone $query)->get(['id', 'user_id']);

        if ($employees->isEmpty()) {
            return [
                'deleted_employees' => 0,
                'deleted_users' => 0,
            ];
        }

        $employeeIds = $employees->pluck('id')->all();
        $candidateUserIds = $employees->pluck('user_id')->filter()->unique()->values()->all();

        $deletedUsers = 0;

        DB::transaction(function () use ($employeeIds, $candidateUserIds, &$deletedUsers) {
            Employee::whereIn('id', $employeeIds)->delete();

            if (!empty($candidateUserIds)) {
                $currentUserId = Auth::id();

                $eligibleUserIds = User::whereIn('id', $candidateUserIds)
                    ->when($currentUserId, fn ($q) => $q->where('id', '!=', $currentUserId))
                    ->get()
                    ->reject(fn (User $user) => $user->hasAnyRole(['super-admin', 'admin']))
                    ->pluck('id')
                    ->all();

                if (!empty($eligibleUserIds)) {
                    $deletedUsers = User::whereIn('id', $eligibleUserIds)->delete();
                }
            }
        });

        return [
            'deleted_employees' => count($employeeIds),
            'deleted_users' => $deletedUsers,
        ];
    }
}
