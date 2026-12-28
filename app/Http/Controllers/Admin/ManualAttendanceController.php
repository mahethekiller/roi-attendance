<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreManualAttendanceRequest;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\OtherCompanyAttendance;
use App\Models\SyncLog;
use App\Services\BiometricPunchPushService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ManualAttendanceController extends Controller
{
    /**
     * Display the Super-Admin-only Manual Attendance Entry page.
     */
    public function create(Request $request): View
    {
        $employees = Employee::orderBy('first_name')
            ->get(['id', 'employee_id', 'card_no', 'first_name', 'last_name', 'company', 'company_id']);

        $requestedDate = $request->input('date');
        $defaultDate = ($requestedDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', $requestedDate))
            ? $requestedDate
            : Carbon::now('Asia/Kolkata')->format('Y-m-d');

        $recentEntries = SyncLog::where('trigger_type', 'manual_entry')
            ->latest()
            ->limit(12)
            ->get();

        $latestPushByRecord = SyncLog::where('trigger_type', 'manual_entry_push')
            ->latest()
            ->limit(60)
            ->get()
            ->reduce(function (array $carry, SyncLog $log) {
                $summary = $log->payload_summary ?? [];
                $table = $summary['target_table'] ?? null;
                $recordId = $summary['record_id'] ?? null;

                if ($table && $recordId) {
                    $key = "{$table}:{$recordId}";
                    if (!isset($carry[$key])) {
                        $carry[$key] = $log;
                    }
                }

                return $carry;
            }, []);

        return view('admin.attendances.manual', compact(
            'employees',
            'defaultDate',
            'recentEntries',
            'latestPushByRecord'
        ));
    }

    /**
     * Store (or overwrite) a manual attendance entry and optionally push to the Biometric Server.
     */
    public function store(StoreManualAttendanceRequest $request, BiometricPunchPushService $pushService): RedirectResponse
    {
        $validated = $request->validated();
        $employee = Employee::findOrFail($validated['employee_id']);

        $punchDate = $validated['punch_date'];
        $showStatus = $validated['show_status'];
        $overwrite = $request->boolean('overwrite_existing');
        $pushToServer = $request->boolean('push_to_biometric');

        $cardNo = !empty(trim((string) $employee->card_no))
            ? trim((string) $employee->card_no)
            : trim((string) $employee->employee_id);
        $badgeNumber = trim((string) $employee->employee_id);

        $isRoiMantra = empty($employee->company) || stripos($employee->company, 'ROI Mantra') !== false;
        $targetTable = $isRoiMantra ? 'attendances' : 'other_company_attendances';

        $checkInCarbon = null;
        $checkOutCarbon = null;

        if ($showStatus === 'present') {
            $checkInCarbon = Carbon::parse("{$punchDate} {$validated['check_in_time']}:00", 'Asia/Kolkata');
            if (!empty($validated['check_out_time'])) {
                $checkOutCarbon = Carbon::parse("{$punchDate} {$validated['check_out_time']}:00", 'Asia/Kolkata');
            }
        }

        $existingQuery = $isRoiMantra ? Attendance::query() : OtherCompanyAttendance::query();
        $existing = $existingQuery->where(function ($q) use ($cardNo, $badgeNumber) {
            $q->where('card_no', $cardNo)
                ->orWhere('badgenumber', $badgeNumber);
        })->whereDate('punch_date', $punchDate)->first();

        if ($existing && !$overwrite) {
            return redirect()
                ->route('admin.attendances.manual.create', ['date' => $punchDate])
                ->withInput()
                ->with('error', "An attendance record already exists for {$employee->full_name} on {$punchDate}. Check 'Overwrite existing record' to replace it.");
        }

        $record = DB::transaction(function () use (
            $isRoiMantra,
            $existing,
            $employee,
            $cardNo,
            $badgeNumber,
            $punchDate,
            $checkInCarbon,
            $checkOutCarbon,
            $showStatus,
            $validated,
            $targetTable,
            $request
        ) {
            $attributes = [
                'card_no' => $cardNo,
                'badgenumber' => $badgeNumber,
                'punch_date' => $punchDate,
                'check_in_datetime' => $checkInCarbon?->format('Y-m-d H:i:s'),
                'check_in_time' => $checkInCarbon?->format('H:i:s'),
                'check_out_datetime' => $checkOutCarbon?->format('Y-m-d H:i:s'),
                'check_out_time' => $checkOutCarbon?->format('H:i:s'),
                'show_status' => $showStatus,
            ];

            if (!$isRoiMantra) {
                $attributes['employee_name'] = $employee->full_name;
                $attributes['company_name'] = $employee->company ?: 'External Company';
            }

            $action = $existing ? 'updated' : 'created';

            if ($existing) {
                $existing->update($attributes);
                $savedRecord = $existing->fresh();
            } else {
                $savedRecord = $isRoiMantra
                    ? Attendance::create($attributes)
                    : OtherCompanyAttendance::create($attributes);
            }

            SyncLog::create([
                'trigger_type' => 'manual_entry',
                'start_date' => $punchDate,
                'end_date' => $punchDate,
                'status' => 'success',
                'imported_count' => $action === 'created' ? 1 : 0,
                'updated_count' => $action === 'updated' ? 1 : 0,
                'message' => "Manual attendance {$action} for {$employee->full_name} ({$badgeNumber}) on {$punchDate} [{$showStatus}] by " . (Auth::user()?->name ?? 'Super Admin'),
                'payload_summary' => [
                    'user_id' => Auth::id(),
                    'user_name' => Auth::user()?->name,
                    'ip_address' => $request->ip(),
                    'employee_db_id' => $employee->id,
                    'employee_id' => $employee->employee_id,
                    'employee_name' => $employee->full_name,
                    'company' => $employee->company,
                    'emp_code' => $cardNo,
                    'target_table' => $targetTable,
                    'record_id' => $savedRecord->id,
                    'punch_date' => $punchDate,
                    'show_status' => $showStatus,
                    'first_time' => $checkInCarbon?->format('Y-m-d H:i:s'),
                    'last_time' => $checkOutCarbon?->format('Y-m-d H:i:s'),
                    'notes' => $validated['notes'] ?? null,
                    'action' => $action,
                ],
            ]);

            return $savedRecord;
        });

        $baseMessage = "Manual attendance saved for {$employee->full_name} on {$punchDate}.";

        if ($showStatus === 'present' && $pushToServer) {
            $pushResult = $this->performServerPush(
                $pushService,
                $cardNo,
                $punchDate,
                $checkInCarbon?->format('Y-m-d H:i:s'),
                $checkOutCarbon?->format('Y-m-d H:i:s'),
                $targetTable,
                $record->id,
                $employee->full_name,
                $request->ip()
            );

            if ($pushResult['success']) {
                return redirect()
                    ->route('admin.attendances.manual.create', ['date' => $punchDate])
                    ->with('success', "{$baseMessage} Pushed to Biometric Server: {$pushResult['message']}");
            }

            return redirect()
                ->route('admin.attendances.manual.create', ['date' => $punchDate])
                ->with('warning', "{$baseMessage} However, Biometric Server push failed: {$pushResult['message']}");
        }

        return redirect()
            ->route('admin.attendances.manual.create', ['date' => $punchDate])
            ->with('success', $baseMessage);
    }

    /**
     * Push an existing saved attendance record to the remote Biometric Server.
     */
    public function pushToServer(Request $request, BiometricPunchPushService $pushService): RedirectResponse
    {
        $validated = $request->validate([
            'target_table' => ['required', 'string', 'in:attendances,other_company_attendances'],
            'record_id' => ['required', 'integer', 'min:1'],
        ]);

        $targetTable = $validated['target_table'];
        $record = $targetTable === 'attendances'
            ? Attendance::with('employee')->findOrFail($validated['record_id'])
            : OtherCompanyAttendance::with('employee')->findOrFail($validated['record_id']);

        $dateStr = $record->punch_date?->format('Y-m-d') ?? Carbon::now('Asia/Kolkata')->format('Y-m-d');
        $empCode = trim((string) ($record->card_no ?: $record->badgenumber));
        $empName = $record->employee?->full_name ?? ($record->employee_name ?? $empCode);

        $firstTime = $record->check_in_datetime
            ? $record->check_in_datetime->format('Y-m-d H:i:s')
            : (!empty($record->check_in_time) ? "{$dateStr} {$record->check_in_time}" : null);

        $lastTime = $record->check_out_datetime
            ? $record->check_out_datetime->format('Y-m-d H:i:s')
            : (!empty($record->check_out_time) ? "{$dateStr} {$record->check_out_time}" : null);

        if (empty($firstTime) && empty($lastTime)) {
            return redirect()
                ->route('admin.attendances.manual.create', ['date' => $dateStr])
                ->with('error', "Cannot push record #{$record->id} for {$empName}: no check-in or check-out timestamp is set.");
        }

        $pushResult = $this->performServerPush(
            $pushService,
            $empCode,
            $dateStr,
            $firstTime,
            $lastTime,
            $targetTable,
            $record->id,
            $empName,
            $request->ip()
        );

        if ($pushResult['success']) {
            return redirect()
                ->route('admin.attendances.manual.create', ['date' => $dateStr])
                ->with('success', "Pushed attendance for {$empName} ({$dateStr}) to Biometric Server: {$pushResult['message']}");
        }

        return redirect()
            ->route('admin.attendances.manual.create', ['date' => $dateStr])
            ->with('error', "Biometric Server push failed for {$empName} ({$dateStr}): {$pushResult['message']}");
    }

    /**
     * Execute the Biometric Server push and record an audit log entry.
     */
    protected function performServerPush(
        BiometricPunchPushService $pushService,
        string $empCode,
        string $dateStr,
        ?string $firstTime,
        ?string $lastTime,
        string $targetTable,
        int $recordId,
        string $empName,
        ?string $ipAddress
    ): array {
        $result = $pushService->pushDayPunch($empCode, $dateStr, $firstTime, $lastTime, 'MANUAL_ENTRY');

        SyncLog::create([
            'trigger_type' => 'manual_entry_push',
            'start_date' => $dateStr,
            'end_date' => $dateStr,
            'status' => $result['success'] ? 'success' : 'failed',
            'imported_count' => 0,
            'updated_count' => $result['success'] ? 1 : 0,
            'message' => "Biometric Server push for {$empName} ({$empCode}) on {$dateStr}: " . ($result['success'] ? 'Success' : $result['message']),
            'payload_summary' => [
                'user_id' => Auth::id(),
                'user_name' => Auth::user()?->name,
                'ip_address' => $ipAddress,
                'target_table' => $targetTable,
                'record_id' => $recordId,
                'emp_code' => $empCode,
                'date' => $dateStr,
                'first_time' => $firstTime,
                'last_time' => $lastTime,
                'http_status' => $result['http_status'],
                'api_response' => $result['data'],
            ],
        ]);

        return $result;
    }
}
