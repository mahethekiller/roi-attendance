<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class EmployeeApiSyncService
{
    /**
     * Fetch employees from the external i2u2 API and compare with local records.
     */
    public function fetchAndCompare(int $companyId): array
    {
        $url = config('services.i2u2.employee_list_url', 'https://i2u2.i2k2.in/api/employee_list');
        $password = config('services.i2u2.password', '254032');

        try {
            $response = Http::timeout(20)->get($url, [
                'password' => $password,
                'company_id' => $companyId,
            ]);

            if (!$response->successful()) {
                $message = "API responded with HTTP status {$response->status()}.";
                Log::warning('Employee API fetch failed', [
                    'company_id' => $companyId,
                    'status' => $response->status(),
                ]);

                return $this->errorResult($companyId, $message);
            }

            $payload = $response->json();

            if (!is_array($payload) || (!empty($payload) && !array_is_list($payload))) {
                $apiMsg = is_array($payload) ? ($payload['message'] ?? $payload['error'] ?? null) : null;
                $message = $apiMsg ?: 'Unexpected non-list JSON response from employee API.';

                return $this->errorResult($companyId, $message);
            }
        } catch (\Throwable $e) {
            Log::error('Employee API connection error', [
                'company_id' => $companyId,
                'error' => $e->getMessage(),
            ]);

            return $this->errorResult($companyId, 'Unable to connect to the Employee API: ' . $e->getMessage());
        }

        return $this->classifyPayload($payload, $companyId);
    }

    /**
     * Classify remote API records into new, existing, or conflict against the local DB.
     */
    protected function classifyPayload(array $payload, int $companyId): array
    {
        $localEmployees = Employee::all([
            'id',
            'employee_id',
            'card_no',
            'first_name',
            'last_name',
            'email',
            'company',
            'company_id',
        ]);

        $byEmpId = [];
        $byEmail = [];
        $byCardNo = [];

        foreach ($localEmployees as $emp) {
            $empKey = strtolower(trim((string) $emp->employee_id));
            if ($empKey !== '') {
                $byEmpId[$empKey] = $emp;
            }

            $emailKey = strtolower(trim((string) $emp->email));
            if ($emailKey !== '') {
                $byEmail[$emailKey] = $emp;
            }

            $cardKey = trim((string) $emp->card_no);
            if ($cardKey !== '' && $cardKey !== '0') {
                $byCardNo[$cardKey] = $emp;
            }
        }

        $localCompany = Company::find($companyId);
        $companiesByName = Company::all()->keyBy(fn ($c) => strtolower(trim((string) $c->name)));

        $batchEmpIds = [];
        $batchEmails = [];
        $batchCards = [];

        $records = [];
        $counts = [
            'total' => 0,
            'new' => 0,
            'existing' => 0,
            'conflict' => 0,
        ];

        foreach ($payload as $row) {
            if (!is_array($row)) {
                continue;
            }

            $empId = trim((string) ($row['employee_id'] ?? ''));
            if ($empId === '') {
                continue;
            }

            $counts['total']++;

            $rawCard = trim((string) ($row['card_no'] ?? ''));
            $cardNo = ($rawCard === '' || $rawCard === '0') ? null : $rawCard;

            $firstName = trim((string) ($row['first_name'] ?? ''));
            if ($firstName === '') {
                $firstName = 'Employee';
            }

            $lastName = trim((string) ($row['last_name'] ?? ''));

            $email = strtolower(trim((string) ($row['email'] ?? '')));
            if ($email === '') {
                $sanitized = preg_replace('/[^A-Za-z0-9]/', '', $empId) ?: 'emp';
                $email = strtolower($sanitized) . '@company.local';
            }

            $remoteCompanyName = trim((string) ($row['company_name'] ?? ''));
            $resolvedCompany = $localCompany
                ?? ($remoteCompanyName !== '' ? $companiesByName->get(strtolower($remoteCompanyName)) : null);

            $companyName = $remoteCompanyName !== '' ? $remoteCompanyName : ($resolvedCompany?->name ?? null);
            $resolvedCompanyId = $resolvedCompany?->id;

            $empKey = strtolower($empId);
            $existingEmployee = $byEmpId[$empKey] ?? null;

            $status = 'new';
            $conflictReason = null;

            if ($existingEmployee) {
                $status = 'existing';
                $counts['existing']++;
            } else {
                $conflicts = [];

                if (isset($batchEmpIds[$empKey])) {
                    $conflicts[] = "Duplicate Employee ID '{$empId}' in API payload";
                }
                if (isset($byEmail[$email])) {
                    $conflicts[] = "Email '{$email}' already used by {$byEmail[$email]->employee_id}";
                } elseif (isset($batchEmails[$email])) {
                    $conflicts[] = "Duplicate Email '{$email}' in API payload (conflicts with {$batchEmails[$email]})";
                }

                if ($cardNo !== null) {
                    if (isset($byCardNo[$cardNo])) {
                        $conflicts[] = "Card No '{$cardNo}' already assigned to {$byCardNo[$cardNo]->employee_id}";
                    } elseif (isset($batchCards[$cardNo])) {
                        $conflicts[] = "Duplicate Card No '{$cardNo}' in API payload (conflicts with {$batchCards[$cardNo]})";
                    }
                }

                if (!empty($conflicts)) {
                    $status = 'conflict';
                    $conflictReason = implode('; ', $conflicts);
                    $counts['conflict']++;
                } else {
                    $counts['new']++;
                    $batchEmpIds[$empKey] = $empId;
                    $batchEmails[$email] = $empId;
                    if ($cardNo !== null) {
                        $batchCards[$cardNo] = $empId;
                    }
                }
            }

            $records[] = [
                'employee_id' => $empId,
                'card_no' => $cardNo,
                'raw_card_no' => $rawCard,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'full_name' => trim("{$firstName} {$lastName}"),
                'email' => $email,
                'company_name' => $companyName,
                'company_id' => $resolvedCompanyId,
                'status' => $status,
                'conflict_reason' => $conflictReason,
                'local_employee_id' => $existingEmployee?->id,
                'local_card_no' => $existingEmployee?->card_no,
            ];
        }

        // Order: new first, then conflict, then existing
        $priority = ['new' => 0, 'conflict' => 1, 'existing' => 2];
        usort($records, fn ($a, $b) => ($priority[$a['status']] ?? 9) <=> ($priority[$b['status']] ?? 9));

        return [
            'success' => true,
            'message' => 'Employee list fetched and compared successfully.',
            'company_id' => $companyId,
            'company_name' => $localCompany?->name ?? ($records[0]['company_name'] ?? "Company #{$companyId}"),
            'summary' => $counts,
            'records' => $records,
            'fetched_at' => now('Asia/Kolkata')->format('M d, Y h:i A'),
        ];
    }

    /**
     * Sync selected (or all) newly detected employees into the local database.
     */
    public function syncEmployees(int $companyId, array $selectedEmployeeIds = [], bool $syncAllNew = false): array
    {
        $comparison = $this->fetchAndCompare($companyId);

        if (!$comparison['success']) {
            return [
                'success' => false,
                'imported' => 0,
                'skipped' => 0,
                'message' => $comparison['message'],
            ];
        }

        $newRecords = collect($comparison['records'])->where('status', 'new');

        if ($syncAllNew) {
            $toSync = $newRecords;
        } else {
            $selectedMap = collect($selectedEmployeeIds)
                ->map(fn ($id) => strtolower(trim((string) $id)))
                ->filter()
                ->flip();

            $toSync = $newRecords->filter(
                fn ($row) => $selectedMap->has(strtolower($row['employee_id']))
            );
        }

        if ($toSync->isEmpty()) {
            return [
                'success' => true,
                'imported' => 0,
                'skipped' => 0,
                'message' => 'No eligible new employees were selected to sync.',
            ];
        }

        $imported = 0;
        $skipped = 0;

        DB::transaction(function () use ($toSync, &$imported, &$skipped) {
            foreach ($toSync as $row) {
                // Re-verify uniqueness inside transaction
                $exists = Employee::whereRaw('LOWER(employee_id) = ?', [strtolower($row['employee_id'])])
                    ->orWhereRaw('LOWER(email) = ?', [strtolower($row['email'])])
                    ->when($row['card_no'] !== null, fn ($q) => $q->orWhere('card_no', $row['card_no']))
                    ->exists();

                if ($exists) {
                    $skipped++;
                    continue;
                }

                // Match existing unlinked user if present; do not auto-create portal User accounts
                $existingUser = User::where('email', $row['email'])->first();
                $userId = ($existingUser && !Employee::where('user_id', $existingUser->id)->exists())
                    ? $existingUser->id
                    : null;

                Employee::create([
                    'user_id' => $userId,
                    'employee_id' => $row['employee_id'],
                    'card_no' => $row['card_no'],
                    'first_name' => $row['first_name'],
                    'last_name' => $row['last_name'],
                    'email' => $row['email'],
                    'company' => $row['company_name'],
                    'company_id' => $row['company_id'],
                ]);

                $imported++;
            }
        });

        $skippedText = $skipped > 0 ? " ({$skipped} skipped due to conflicts)" : '';

        return [
            'success' => true,
            'imported' => $imported,
            'skipped' => $skipped,
            'message' => "{$imported} new employee(s) synced successfully.{$skippedText}",
        ];
    }

    protected function errorResult(int $companyId, string $message): array
    {
        return [
            'success' => false,
            'message' => $message,
            'company_id' => $companyId,
            'company_name' => Company::find($companyId)?->name ?? "Company #{$companyId}",
            'summary' => [
                'total' => 0,
                'new' => 0,
                'existing' => 0,
                'conflict' => 0,
            ],
            'records' => [],
            'fetched_at' => now('Asia/Kolkata')->format('M d, Y h:i A'),
        ];
    }
}
