<x-admin-layout>
    @php
        $summary = $result['summary'] ?? ['total' => 0, 'new' => 0, 'existing' => 0, 'conflict' => 0];
        $records = $result['records'] ?? [];
        $defaultTab = $summary['new'] > 0 ? 'new' : 'all';
    @endphp

    <!-- Page Header & Navigation -->
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-base-content tracking-tight">Sync Employees from API</h1>
            <p class="text-sm text-base-content/70 mt-0.5">
                Detect missing employees from the i2u2 directory (<span class="font-mono text-xs">{{ $result['company_name'] ?? "Company #{$companyId}" }}</span>) and sync new records locally.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('admin.employees.index') }}" class="btn btn-outline btn-sm sm:btn-md gap-2 shadow-xs">
                <i data-lucide="arrow-left" class="w-4 h-4"></i>
                <span>Employee Directory</span>
            </a>
            <a href="{{ route('admin.employees.sync', ['company_id' => $companyId]) }}" class="btn btn-primary btn-sm sm:btn-md gap-2 shadow-xs">
                <i data-lucide="refresh-cw" class="w-4 h-4"></i>
                <span>Refresh API</span>
            </a>
        </div>
    </div>

    <!-- Flash & API Status Alerts -->
    @if(session('success'))
        <div class="alert alert-success shadow-xs mb-6" role="alert">
            <i data-lucide="check-circle" class="w-5 h-5 shrink-0"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    @if(session('warning'))
        <div class="alert alert-warning shadow-xs mb-6" role="alert">
            <i data-lucide="alert-triangle" class="w-5 h-5 shrink-0"></i>
            <span>{{ session('warning') }}</span>
        </div>
    @endif

    @if(session('error') || $apiError)
        <div class="alert alert-error shadow-xs mb-6" role="alert">
            <i data-lucide="alert-circle" class="w-5 h-5 shrink-0"></i>
            <span>{{ session('error') ?? $apiError }}</span>
        </div>
    @endif

    <!-- Company Selector Card -->
    <div class="card bg-base-100 border border-base-200/60 shadow-xs mb-6">
        <div class="card-body p-4">
            <form method="GET" action="{{ route('admin.employees.sync') }}" class="flex flex-col sm:flex-row sm:items-end gap-3">
                <div class="flex-1">
                    <label for="company_id" class="text-[11px] font-semibold text-base-content/60 uppercase tracking-wider block mb-1">
                        Target Company (API company_id)
                    </label>
                    <select name="company_id" id="company_id" class="select select-bordered select-sm sm:select-md w-full bg-base-100 text-base-content">
                        @foreach($companies as $company)
                            <option value="{{ $company->id }}" {{ (int) $companyId === (int) $company->id ? 'selected' : '' }}>
                                #{{ $company->id }} — {{ $company->name }} {{ $company->code ? "({$company->code})" : '' }}
                            </option>
                        @endforeach
                        @if(!$companies->contains('id', $companyId))
                            <option value="{{ $companyId }}" selected>Company #{{ $companyId }}</option>
                        @endif
                    </select>
                </div>
                <div class="flex items-center gap-2">
                    <button type="submit" class="btn btn-primary btn-sm sm:btn-md gap-2">
                        <i data-lucide="radar" class="w-4 h-4"></i>
                        <span>Detect New Employees</span>
                    </button>
                </div>
                <div class="text-xs text-base-content/60 font-mono sm:pb-2.5 sm:pl-2">
                    Last checked: {{ $result['fetched_at'] ?? now('Asia/Kolkata')->format('M d, Y h:i A') }}
                </div>
            </form>
        </div>
    </div>

    <!-- KPI Summary Grid -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <div class="card bg-base-100 border border-base-200/60 shadow-xs">
            <div class="card-body p-4 flex flex-row items-center justify-between">
                <div>
                    <span class="text-xs font-medium text-base-content/60 uppercase tracking-wider">API Total</span>
                    <h3 class="text-2xl font-bold text-base-content mt-1">{{ $summary['total'] }}</h3>
                </div>
                <div class="p-3 bg-primary/10 text-primary rounded-xl">
                    <i data-lucide="cloud-download" class="w-6 h-6"></i>
                </div>
            </div>
        </div>

        <div class="card bg-base-100 border border-base-200/60 shadow-xs">
            <div class="card-body p-4 flex flex-row items-center justify-between">
                <div>
                    <span class="text-xs font-medium text-base-content/60 uppercase tracking-wider">New (Not Local)</span>
                    <h3 class="text-2xl font-bold text-success mt-1">{{ $summary['new'] }}</h3>
                </div>
                <div class="p-3 bg-success/10 text-success rounded-xl">
                    <i data-lucide="user-plus" class="w-6 h-6"></i>
                </div>
            </div>
        </div>

        <div class="card bg-base-100 border border-base-200/60 shadow-xs">
            <div class="card-body p-4 flex flex-row items-center justify-between">
                <div>
                    <span class="text-xs font-medium text-base-content/60 uppercase tracking-wider">Already Present</span>
                    <h3 class="text-2xl font-bold text-info mt-1">{{ $summary['existing'] }}</h3>
                </div>
                <div class="p-3 bg-info/10 text-info rounded-xl">
                    <i data-lucide="user-check" class="w-6 h-6"></i>
                </div>
            </div>
        </div>

        <div class="card bg-base-100 border border-base-200/60 shadow-xs">
            <div class="card-body p-4 flex flex-row items-center justify-between">
                <div>
                    <span class="text-xs font-medium text-base-content/60 uppercase tracking-wider">Conflicts / Warnings</span>
                    <h3 class="text-2xl font-bold text-warning mt-1">{{ $summary['conflict'] }}</h3>
                </div>
                <div class="p-3 bg-warning/10 text-warning rounded-xl">
                    <i data-lucide="alert-triangle" class="w-6 h-6"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Sync Form & Comparison Table -->
    <form id="employeeSyncForm" method="POST" action="{{ route('admin.employees.sync.store') }}">
        @csrf
        <input type="hidden" name="company_id" value="{{ $companyId }}">
        <input type="hidden" name="sync_mode" id="syncModeInput" value="selected">

        <div class="card bg-base-100 border border-base-200/60 shadow-xs overflow-hidden">
            <!-- Toolbar: Filter Tabs, Search & Sync Actions -->
            <div class="p-4 border-b border-base-200/60 flex flex-col xl:flex-row xl:items-center xl:justify-between gap-4">
                <div class="flex flex-wrap items-center gap-2">
                    <div role="tablist" class="tabs tabs-box bg-base-200/70 p-1">
                        <button type="button" role="tab" class="tab tab-sm filter-tab {{ $defaultTab === 'new' ? 'tab-active' : '' }}" data-filter="new">
                            New ({{ $summary['new'] }})
                        </button>
                        <button type="button" role="tab" class="tab tab-sm filter-tab {{ $defaultTab === 'all' ? 'tab-active' : '' }}" data-filter="all">
                            All ({{ $summary['total'] }})
                        </button>
                        <button type="button" role="tab" class="tab tab-sm filter-tab" data-filter="existing">
                            Present ({{ $summary['existing'] }})
                        </button>
                        <button type="button" role="tab" class="tab tab-sm filter-tab" data-filter="conflict">
                            Conflicts ({{ $summary['conflict'] }})
                        </button>
                    </div>

                    <label class="input input-bordered input-sm flex items-center gap-2 bg-base-100 text-base-content w-full sm:w-64">
                        <i data-lucide="search" class="w-4 h-4 text-base-content/50"></i>
                        <input type="search" id="syncTableSearch" class="grow" placeholder="Filter ID, name, email, card..." aria-label="Filter detected employees">
                    </label>
                </div>

                @if($summary['new'] > 0)
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="badge badge-neutral badge-soft font-mono text-xs" id="selectedCountBadge">
                            0 selected
                        </span>
                        <button type="button" id="syncSelectedBtn" class="btn btn-primary btn-sm gap-2" disabled onclick="submitSync('selected')">
                            <i data-lucide="check-square" class="w-4 h-4"></i>
                            <span>Sync Selected</span>
                        </button>
                        <button type="button" id="syncAllBtn" class="btn btn-success btn-sm gap-2" onclick="submitSync('all')">
                            <i data-lucide="download-cloud" class="w-4 h-4"></i>
                            <span>Sync All New ({{ $summary['new'] }})</span>
                        </button>
                    </div>
                @else
                    <div class="flex items-center gap-2">
                        <span class="badge badge-success badge-soft gap-1.5 py-3 px-3">
                            <i data-lucide="check-circle-2" class="w-4 h-4"></i>
                            <span>All API employees are already present locally</span>
                        </span>
                    </div>
                @endif
            </div>

            <!-- Table -->
            <div class="overflow-x-auto">
                <table class="table table-zebra w-full" id="syncEmployeesTable">
                    <thead>
                        <tr class="bg-base-200/50 text-base-content/70">
                            <th class="w-10">
                                <input type="checkbox" id="selectAllNewCheckbox" class="checkbox checkbox-sm checkbox-primary" aria-label="Select all visible new employees" {{ $summary['new'] === 0 ? 'disabled' : '' }}>
                            </th>
                            <th>Employee</th>
                            <th>Employee ID</th>
                            <th>Card No</th>
                            <th>Email</th>
                            <th>Company</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($records as $record)
                            @php
                                $firstInitial = strtoupper(substr($record['first_name'], 0, 1));
                                $lastInitial = strtoupper(substr($record['last_name'], 0, 1));
                                $initials = trim($firstInitial . $lastInitial) ?: 'EM';
                                $searchHaystack = strtolower(implode(' ', [
                                    $record['employee_id'],
                                    $record['full_name'],
                                    $record['email'],
                                    $record['card_no'] ?? '',
                                    $record['company_name'] ?? '',
                                ]));
                            @endphp
                            <tr class="sync-row hover:bg-base-200/40 transition-colors"
                                data-status="{{ $record['status'] }}"
                                data-search="{{ $searchHaystack }}">
                                <td>
                                    @if($record['status'] === 'new')
                                        <input type="checkbox"
                                               name="employee_ids[]"
                                               value="{{ $record['employee_id'] }}"
                                               class="checkbox checkbox-sm checkbox-primary sync-row-checkbox"
                                               aria-label="Select {{ $record['full_name'] }}">
                                    @else
                                        <input type="checkbox" class="checkbox checkbox-sm" disabled aria-label="Not selectable">
                                    @endif
                                </td>
                                <td>
                                    <div class="flex items-center gap-3">
                                        <div class="avatar placeholder">
                                            <div class="bg-primary/10 text-primary font-bold rounded-full w-9 h-9 text-xs">
                                                <span>{{ $initials }}</span>
                                            </div>
                                        </div>
                                        <div>
                                            <div class="font-semibold text-base-content">{{ $record['full_name'] }}</div>
                                            @if($record['status'] === 'conflict' && $record['conflict_reason'])
                                                <div class="text-xs text-warning mt-0.5">{{ $record['conflict_reason'] }}</div>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge badge-neutral badge-soft font-mono px-2 py-1">
                                        {{ $record['employee_id'] }}
                                    </span>
                                </td>
                                <td>
                                    @if($record['card_no'])
                                        <span class="badge badge-success badge-soft gap-1 font-mono">
                                            <i data-lucide="credit-card" class="w-3 h-3"></i>
                                            {{ $record['card_no'] }}
                                        </span>
                                    @else
                                        <span class="badge badge-ghost badge-soft text-base-content/60 font-mono">
                                            Unassigned{{ $record['raw_card_no'] === '0' ? ' (API: 0)' : '' }}
                                        </span>
                                    @endif
                                </td>
                                <td class="text-base-content/80 text-sm">{{ $record['email'] }}</td>
                                <td>
                                    @if($record['company_name'])
                                        <span class="badge badge-info badge-soft gap-1">
                                            <i data-lucide="building-2" class="w-3 h-3"></i>
                                            {{ $record['company_name'] }}
                                        </span>
                                    @else
                                        <span class="text-base-content/40 text-sm">—</span>
                                    @endif
                                </td>
                                <td>
                                    @if($record['status'] === 'new')
                                        <span class="badge badge-success badge-soft gap-1">
                                            <i data-lucide="sparkles" class="w-3 h-3"></i>
                                            New
                                        </span>
                                    @elseif($record['status'] === 'conflict')
                                        <span class="badge badge-warning badge-soft gap-1" title="{{ $record['conflict_reason'] }}">
                                            <i data-lucide="alert-triangle" class="w-3 h-3"></i>
                                            Conflict
                                        </span>
                                    @else
                                        <span class="badge badge-neutral badge-soft gap-1">
                                            <i data-lucide="check" class="w-3 h-3"></i>
                                            Present
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr id="apiEmptyRow">
                                <td colspan="7" class="text-center py-10 text-base-content/60">
                                    <i data-lucide="cloud-off" class="mb-2 mx-auto text-base-content/30 w-9 h-9"></i>
                                    <span>No employee records returned by the API for this company.</span>
                                </td>
                            </tr>
                        @endforelse
                        <tr id="filteredEmptyRow" class="hidden">
                            <td colspan="7" class="text-center py-10 text-base-content/60">
                                <i data-lucide="inbox" class="mb-2 mx-auto text-base-content/30 w-9 h-9"></i>
                                <span id="filteredEmptyText">No employees match the current filter.</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </form>

    @push('scripts')
    <script>
        (function () {
            let activeFilter = @json($defaultTab);
            const rows = Array.from(document.querySelectorAll('.sync-row'));
            const tabs = Array.from(document.querySelectorAll('.filter-tab'));
            const searchInput = document.getElementById('syncTableSearch');
            const selectAllCheckbox = document.getElementById('selectAllNewCheckbox');
            const rowCheckboxes = Array.from(document.querySelectorAll('.sync-row-checkbox'));
            const selectedCountBadge = document.getElementById('selectedCountBadge');
            const syncSelectedBtn = document.getElementById('syncSelectedBtn');
            const filteredEmptyRow = document.getElementById('filteredEmptyRow');
            const filteredEmptyText = document.getElementById('filteredEmptyText');
            const syncModeInput = document.getElementById('syncModeInput');
            const syncForm = document.getElementById('employeeSyncForm');

            function updateSelectionUI() {
                const checkedCount = rowCheckboxes.filter(cb => cb.checked).length;
                if (selectedCountBadge) {
                    selectedCountBadge.textContent = `${checkedCount} selected`;
                }
                if (syncSelectedBtn) {
                    syncSelectedBtn.disabled = checkedCount === 0;
                }

                if (selectAllCheckbox) {
                    const visibleNewCheckboxes = rows
                        .filter(r => !r.classList.contains('hidden') && r.dataset.status === 'new')
                        .map(r => r.querySelector('.sync-row-checkbox'))
                        .filter(Boolean);

                    if (visibleNewCheckboxes.length === 0) {
                        selectAllCheckbox.checked = false;
                        selectAllCheckbox.indeterminate = false;
                    } else {
                        const visibleChecked = visibleNewCheckboxes.filter(cb => cb.checked).length;
                        selectAllCheckbox.checked = visibleChecked === visibleNewCheckboxes.length;
                        selectAllCheckbox.indeterminate = visibleChecked > 0 && visibleChecked < visibleNewCheckboxes.length;
                    }
                }
            }

            function applyFilters() {
                const term = (searchInput?.value || '').trim().toLowerCase();
                let visibleCount = 0;

                rows.forEach(row => {
                    const statusMatch = activeFilter === 'all' || row.dataset.status === activeFilter;
                    const searchMatch = !term || (row.dataset.search || '').includes(term);
                    const shouldShow = statusMatch && searchMatch;

                    row.classList.toggle('hidden', !shouldShow);
                    if (shouldShow) visibleCount++;
                });

                if (filteredEmptyRow && rows.length > 0) {
                    filteredEmptyRow.classList.toggle('hidden', visibleCount > 0);
                    if (visibleCount === 0 && filteredEmptyText) {
                        filteredEmptyText.textContent = activeFilter === 'new' && !term
                            ? 'No new employees detected — all API records are already synced or flagged.'
                            : 'No employees match the current filter.';
                    }
                }

                updateSelectionUI();
            }

            tabs.forEach(tab => {
                tab.addEventListener('click', () => {
                    activeFilter = tab.dataset.filter;
                    tabs.forEach(t => t.classList.toggle('tab-active', t === tab));
                    applyFilters();
                });
            });

            if (searchInput) {
                searchInput.addEventListener('input', applyFilters);
            }

            if (selectAllCheckbox) {
                selectAllCheckbox.addEventListener('change', () => {
                    const checked = selectAllCheckbox.checked;
                    rows.forEach(row => {
                        if (!row.classList.contains('hidden') && row.dataset.status === 'new') {
                            const cb = row.querySelector('.sync-row-checkbox');
                            if (cb) cb.checked = checked;
                        }
                    });
                    updateSelectionUI();
                });
            }

            rowCheckboxes.forEach(cb => cb.addEventListener('change', updateSelectionUI));

            window.submitSync = function (mode) {
                if (!syncForm || !syncModeInput) return;
                syncModeInput.value = mode;
                syncForm.submit();
            };

            applyFilters();
        })();
    </script>
    @endpush
</x-admin-layout>
