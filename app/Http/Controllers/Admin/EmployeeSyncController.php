<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\EmployeeApiSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EmployeeSyncController extends Controller
{
    public function __construct(
        protected EmployeeApiSyncService $syncService
    ) {
    }

    /**
     * Display the Employee API Sync & New Employee Detection page.
     */
    public function index(Request $request): View
    {
        $defaultCompanyId = (int) config('services.i2u2.default_company_id', 2);
        $companyId = (int) $request->input('company_id', $defaultCompanyId);
        if ($companyId <= 0) {
            $companyId = $defaultCompanyId;
        }

        $companies = Company::orderBy('id')->get();
        $result = $this->syncService->fetchAndCompare($companyId);

        return view('admin.employees.sync', [
            'companies' => $companies,
            'companyId' => $companyId,
            'result' => $result,
            'apiError' => $result['success'] ? null : $result['message'],
        ]);
    }

    /**
     * Sync selected or all newly detected employees from the external API.
     */
    public function sync(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'company_id' => ['required', 'integer', 'min:1'],
            'sync_mode' => ['required', 'string', 'in:selected,all'],
            'employee_ids' => ['nullable', 'array'],
            'employee_ids.*' => ['string', 'max:100'],
        ]);

        $companyId = (int) $validated['company_id'];
        $syncAllNew = $validated['sync_mode'] === 'all';
        $selectedIds = $validated['employee_ids'] ?? [];

        if (!$syncAllNew && empty($selectedIds)) {
            return redirect()
                ->route('admin.employees.sync', ['company_id' => $companyId])
                ->with('error', 'Please select at least one new employee to sync.');
        }

        $syncResult = $this->syncService->syncEmployees($companyId, $selectedIds, $syncAllNew);

        if (!$syncResult['success']) {
            return redirect()
                ->route('admin.employees.sync', ['company_id' => $companyId])
                ->with('error', $syncResult['message']);
        }

        $flashType = $syncResult['imported'] > 0 ? 'success' : 'warning';

        return redirect()
            ->route('admin.employees.sync', ['company_id' => $companyId])
            ->with($flashType, $syncResult['message']);
    }
}
