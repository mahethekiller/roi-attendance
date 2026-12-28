<x-admin-layout>
    @section('title', 'Manual Attendance Entry')

    <!-- Page Header & Navigation -->
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-6">
        <div>
            <div class="flex items-center gap-2 text-xs font-mono text-base-content/60 mb-1">
                <a href="{{ route('admin.dashboard') }}" class="hover:text-primary transition-colors">Dashboard</a>
                <span>/</span>
                <a href="{{ route('admin.attendances.index') }}" class="hover:text-primary transition-colors">Attendance Logs</a>
                <span>/</span>
                <span class="text-primary font-semibold">Manual Entry</span>
            </div>
            <div class="flex items-center gap-3">
                <div class="rounded-xl bg-warning/10 text-warning p-2 flex items-center justify-center">
                    <i data-lucide="calendar-plus" class="w-6 h-6"></i>
                </div>
                <div>
                    <h1 class="text-2xl font-bold text-base-content tracking-tight">Manual Attendance Entry</h1>
                    <p class="text-sm text-base-content/70 mt-0.5">Record manual check-in/out punches locally and optionally push to the Biometric Server.</p>
                </div>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <span class="badge badge-warning badge-soft gap-1.5 px-3 py-3 text-xs font-mono">
                <i data-lucide="shield-check" class="w-3.5 h-3.5"></i>
                Super Admin Only
            </span>
            <a href="{{ route('admin.attendances.index', ['date' => $defaultDate]) }}" class="btn btn-outline btn-sm sm:btn-md gap-2 shadow-xs">
                <i data-lucide="calendar-check" class="w-4 h-4"></i>
                <span>Attendance Logs</span>
            </a>
        </div>
    </div>

    <!-- Feedback Alerts -->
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

    @if(session('error'))
        <div class="alert alert-error shadow-xs mb-6" role="alert">
            <i data-lucide="alert-circle" class="w-5 h-5 shrink-0"></i>
            <span>{{ session('error') }}</span>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <!-- Left Column: Manual Entry Form -->
        <div class="lg:col-span-7">
            <div class="card bg-base-100 border border-base-200/60 shadow-xs">
                <div class="card-body p-6">
                    <div class="flex items-center justify-between border-b border-base-200/60 pb-3 mb-5">
                        <h2 class="font-bold text-base text-base-content flex items-center gap-2">
                            <i data-lucide="edit-3" class="w-4 h-4 text-primary"></i>
                            <span>Add / Update Attendance Record</span>
                        </h2>
                        <span class="text-xs font-mono text-base-content/50">TZ: Asia/Kolkata</span>
                    </div>

                    <form method="POST" action="{{ route('admin.attendances.manual.store') }}" class="space-y-5" id="manualAttendanceForm">
                        @csrf

                        <!-- Employee Quick Search & Selector -->
                        <fieldset class="fieldset">
                            <legend class="fieldset-legend text-xs font-bold uppercase tracking-wider text-base-content/70">
                                Select Employee <span class="text-error">*</span>
                            </legend>

                            <label class="input input-bordered input-sm flex items-center gap-2 w-full bg-base-200/40 mb-2">
                                <i data-lucide="search" class="w-3.5 h-3.5 text-base-content/50"></i>
                                <input type="search" id="employeeSearchInput" class="grow bg-transparent text-xs" placeholder="Quick filter employees by name, ID, card no, or company...">
                            </label>

                            <select name="employee_id" id="employee_id" class="select select-bordered w-full bg-base-100 text-base-content @error('employee_id') select-error @enderror" required>
                                <option value="">-- Choose Employee --</option>
                                @foreach($employees as $emp)
                                    @php
                                        $resolvedCode = !empty(trim((string) $emp->card_no)) ? trim((string) $emp->card_no) : trim((string) $emp->employee_id);
                                        $isRoi = empty($emp->company) || stripos($emp->company, 'ROI Mantra') !== false;
                                    @endphp
                                    <option value="{{ $emp->id }}"
                                            data-emp-id="{{ $emp->employee_id }}"
                                            data-card-no="{{ $emp->card_no ?: '' }}"
                                            data-resolved-code="{{ $resolvedCode }}"
                                            data-company="{{ $emp->company ?: 'ROI Mantra Private Limited' }}"
                                            data-target-table="{{ $isRoi ? 'attendances' : 'other_company_attendances' }}"
                                            {{ (string) old('employee_id') === (string) $emp->id ? 'selected' : '' }}>
                                        {{ $emp->full_name }} — {{ $emp->employee_id }} {{ $emp->card_no ? "(Card: {$emp->card_no})" : '(No Card)' }} {{ $emp->company ? "— {$emp->company}" : '' }}
                                    </option>
                                @endforeach
                            </select>
                            @error('employee_id')
                                <p class="fieldset-label text-error">{{ $message }}</p>
                            @enderror

                            <!-- Selected Employee Metadata Pill -->
                            <div id="selectedEmployeePreview" class="hidden mt-2 p-3 rounded-lg bg-base-200/60 border border-base-200 text-xs flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-3">
                                    <span>Server Emp Code: <strong id="previewEmpCode" class="font-mono text-primary">-</strong></span>
                                    <span>Company: <strong id="previewCompany" class="text-base-content">-</strong></span>
                                </div>
                                <span id="previewTargetTable" class="badge badge-info badge-soft badge-xs font-mono">attendances</span>
                            </div>
                        </fieldset>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                            <!-- Punch Date -->
                            <fieldset class="fieldset">
                                <legend class="fieldset-legend text-xs font-bold uppercase tracking-wider text-base-content/70">
                                    Punch Date <span class="text-error">*</span>
                                </legend>
                                <input type="date"
                                       name="punch_date"
                                       id="punch_date"
                                       value="{{ old('punch_date', $defaultDate) }}"
                                       class="input input-bordered w-full bg-base-100 text-base-content font-mono @error('punch_date') input-error @enderror"
                                       required>
                                @error('punch_date')
                                    <p class="fieldset-label text-error">{{ $message }}</p>
                                @enderror
                            </fieldset>

                            <!-- Attendance Status -->
                            <fieldset class="fieldset">
                                <legend class="fieldset-legend text-xs font-bold uppercase tracking-wider text-base-content/70">
                                    Status <span class="text-error">*</span>
                                </legend>
                                <select name="show_status" id="show_status" class="select select-bordered w-full bg-base-100 text-base-content @error('show_status') select-error @enderror" required>
                                    <option value="present" {{ old('show_status', 'present') === 'present' ? 'selected' : '' }}>Present</option>
                                    <option value="absent" {{ old('show_status') === 'absent' ? 'selected' : '' }}>Absent</option>
                                </select>
                                @error('show_status')
                                    <p class="fieldset-label text-error">{{ $message }}</p>
                                @enderror
                            </fieldset>
                        </div>

                        <!-- Time Pickers -->
                        <div id="timeFieldsContainer" class="space-y-4">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                                <fieldset class="fieldset">
                                    <legend class="fieldset-legend text-xs font-bold uppercase tracking-wider text-base-content/70">
                                        Check-In Time <span class="text-error" id="checkInRequiredStar">*</span>
                                    </legend>
                                    <input type="time"
                                           name="check_in_time"
                                           id="check_in_time"
                                           value="{{ old('check_in_time', '09:30') }}"
                                           class="input input-bordered w-full bg-base-100 text-base-content font-mono @error('check_in_time') input-error @enderror">
                                    @error('check_in_time')
                                        <p class="fieldset-label text-error">{{ $message }}</p>
                                    @enderror
                                </fieldset>

                                <fieldset class="fieldset">
                                    <legend class="fieldset-legend text-xs font-bold uppercase tracking-wider text-base-content/70">
                                        Check-Out Time (Optional)
                                    </legend>
                                    <input type="time"
                                           name="check_out_time"
                                           id="check_out_time"
                                           value="{{ old('check_out_time', '18:30') }}"
                                           class="input input-bordered w-full bg-base-100 text-base-content font-mono @error('check_out_time') input-error @enderror">
                                    @error('check_out_time')
                                        <p class="fieldset-label text-error">{{ $message }}</p>
                                    @enderror
                                </fieldset>
                            </div>

                            <!-- Live Shift Duration Preview -->
                            <div class="p-3 rounded-lg bg-base-200/50 border border-base-200 text-xs flex items-center justify-between">
                                <span class="text-base-content/70 flex items-center gap-1.5">
                                    <i data-lucide="clock" class="w-3.5 h-3.5 text-primary"></i>
                                    <span>Calculated Shift Duration:</span>
                                </span>
                                <span id="durationPreview" class="font-mono font-bold text-primary">9h 00m</span>
                            </div>
                        </div>

                        <!-- Notes -->
                        <fieldset class="fieldset">
                            <legend class="fieldset-legend text-xs font-bold uppercase tracking-wider text-base-content/70">
                                Reason / Notes (Optional)
                            </legend>
                            <input type="text"
                                   name="notes"
                                   id="notes"
                                   value="{{ old('notes') }}"
                                   maxlength="255"
                                   placeholder="e.g. Missed punch, WFH approved, client site visit"
                                   class="input input-bordered w-full bg-base-100 text-base-content @error('notes') input-error @enderror">
                            @error('notes')
                                <p class="fieldset-label text-error">{{ $message }}</p>
                            @enderror
                        </fieldset>

                        <!-- Safety & Server Push Options -->
                        <div class="space-y-3 pt-1">
                            <label class="label cursor-pointer justify-start gap-3 p-3 rounded-lg bg-base-200/50 border border-base-200">
                                <input type="checkbox" name="overwrite_existing" value="1" id="overwrite_existing" class="checkbox checkbox-sm checkbox-warning" {{ old('overwrite_existing') ? 'checked' : '' }}>
                                <div>
                                    <div class="text-xs font-semibold text-base-content">Overwrite existing record if present on this date</div>
                                    <div class="text-[11px] text-base-content/60">Prevents accidental replacement unless explicitly checked.</div>
                                </div>
                            </label>

                            <label id="pushBiometricWrapper" class="label cursor-pointer justify-start gap-3 p-3 rounded-lg bg-primary/5 border border-primary/25">
                                <input type="checkbox" name="push_to_biometric" value="1" id="push_to_biometric" class="checkbox checkbox-sm checkbox-primary" {{ old('push_to_biometric') ? 'checked' : '' }}>
                                <div>
                                    <div class="text-xs font-semibold text-base-content flex items-center gap-1.5">
                                        <span>Push to Biometric Server after saving</span>
                                        <span class="badge badge-primary badge-soft badge-xs font-mono">update_day_punches_api</span>
                                    </div>
                                    <div class="text-[11px] text-base-content/60">Inserts/updates punches directly on the remote Biometric Server. Local save is kept even if the server is offline.</div>
                                </div>
                            </label>
                        </div>

                        <!-- Submit Button -->
                        <div class="flex items-center justify-end gap-3 pt-4 border-t border-base-200/60">
                            <a href="{{ route('admin.attendances.index', ['date' => $defaultDate]) }}" class="btn btn-ghost">Cancel</a>
                            <button type="submit" class="btn btn-primary px-6 gap-2">
                                <i data-lucide="save" class="w-4 h-4"></i>
                                <span>Save Manual Attendance</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Right Column: Recent Manual Entries & Push to Server -->
        <div class="lg:col-span-5">
            <div class="card bg-base-100 border border-base-200/60 shadow-xs overflow-hidden">
                <div class="p-4 border-b border-base-200/60 flex items-center justify-between">
                    <h2 class="font-bold text-sm text-base-content flex items-center gap-2">
                        <i data-lucide="history" class="w-4 h-4 text-primary"></i>
                        <span>Recent Manual Entries</span>
                    </h2>
                    <span class="badge badge-neutral badge-soft badge-xs font-mono">{{ $recentEntries->count() }}</span>
                </div>

                <div class="divide-y divide-base-200/60">
                    @forelse($recentEntries as $entry)
                        @php
                            $meta = $entry->payload_summary ?? [];
                            $targetTable = $meta['target_table'] ?? 'attendances';
                            $recordId = $meta['record_id'] ?? null;
                            $pushKey = ($targetTable && $recordId) ? "{$targetTable}:{$recordId}" : null;
                            $pushLog = $pushKey ? ($latestPushByRecord[$pushKey] ?? null) : null;
                            $isPresent = ($meta['show_status'] ?? 'present') === 'present';
                            $hasPunchTime = !empty($meta['first_time']) || !empty($meta['last_time']);
                        @endphp
                        <div class="p-4 hover:bg-base-200/30 transition-colors space-y-2">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <div class="font-semibold text-sm text-base-content">
                                        {{ $meta['employee_name'] ?? 'Employee' }}
                                    </div>
                                    <div class="text-xs text-base-content/60 font-mono">
                                        {{ $meta['employee_id'] ?? '' }} &bull; Code: {{ $meta['emp_code'] ?? '-' }}
                                    </div>
                                </div>
                                @if($isPresent)
                                    <span class="badge badge-success badge-soft badge-xs font-medium">Present</span>
                                @else
                                    <span class="badge badge-error badge-soft badge-xs font-medium">Absent</span>
                                @endif
                            </div>

                            <div class="flex flex-wrap items-center gap-2 text-xs font-mono text-base-content/75">
                                <span class="badge badge-neutral badge-soft badge-xs">
                                    {{ $meta['punch_date'] ?? $entry->start_date?->format('Y-m-d') }}
                                </span>
                                @if($isPresent)
                                    <span>
                                        In: {{ !empty($meta['first_time']) ? \Carbon\Carbon::parse($meta['first_time'])->format('H:i') : '--:--' }}
                                    </span>
                                    <span>&rarr;</span>
                                    <span>
                                        Out: {{ !empty($meta['last_time']) ? \Carbon\Carbon::parse($meta['last_time'])->format('H:i') : '--:--' }}
                                    </span>
                                @endif
                            </div>

                            @if(!empty($meta['notes']))
                                <p class="text-xs text-base-content/60 italic">"{{ $meta['notes'] }}"</p>
                            @endif

                            <div class="flex items-center justify-between gap-2 pt-1">
                                <div>
                                    @if($pushLog && $pushLog->status === 'success')
                                        <span class="badge badge-success badge-soft badge-xs gap-1 font-mono">
                                            <i data-lucide="cloud-check" class="w-3 h-3"></i>
                                            Pushed to Server
                                        </span>
                                    @elseif($pushLog && $pushLog->status === 'failed')
                                        <span class="badge badge-error badge-soft badge-xs gap-1 font-mono" title="{{ $pushLog->message }}">
                                            <i data-lucide="cloud-off" class="w-3 h-3"></i>
                                            Push Failed
                                        </span>
                                    @else
                                        <span class="badge badge-ghost badge-soft badge-xs font-mono">
                                            Local Only
                                        </span>
                                    @endif
                                </div>

                                @if($isPresent && $hasPunchTime && $recordId)
                                    <form method="POST" action="{{ route('admin.attendances.manual.push') }}">
                                        @csrf
                                        <input type="hidden" name="target_table" value="{{ $targetTable }}">
                                        <input type="hidden" name="record_id" value="{{ $recordId }}">
                                        <button type="submit" class="btn btn-xs btn-outline btn-primary gap-1">
                                            <i data-lucide="upload-cloud" class="w-3 h-3"></i>
                                            <span>{{ ($pushLog && $pushLog->status === 'success') ? 'Re-Push' : 'Push to Server' }}</span>
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="p-8 text-center text-base-content/60 text-sm">
                            <i data-lucide="calendar-plus" class="w-8 h-8 mx-auto mb-2 text-base-content/30"></i>
                            <p>No manual attendance entries logged yet.</p>
                        </div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
        (function () {
            const searchInput = document.getElementById('employeeSearchInput');
            const empSelect = document.getElementById('employee_id');
            const allOptions = empSelect ? Array.from(empSelect.options) : [];
            const previewBox = document.getElementById('selectedEmployeePreview');
            const previewEmpCode = document.getElementById('previewEmpCode');
            const previewCompany = document.getElementById('previewCompany');
            const previewTargetTable = document.getElementById('previewTargetTable');

            const statusSelect = document.getElementById('show_status');
            const timeFieldsContainer = document.getElementById('timeFieldsContainer');
            const checkInInput = document.getElementById('check_in_time');
            const checkOutInput = document.getElementById('check_out_time');
            const durationPreview = document.getElementById('durationPreview');
            const pushCheckbox = document.getElementById('push_to_biometric');
            const pushWrapper = document.getElementById('pushBiometricWrapper');

            function updateEmployeePreview() {
                if (!empSelect || !previewBox) return;
                const selected = empSelect.options[empSelect.selectedIndex];
                if (!selected || !selected.value) {
                    previewBox.classList.add('hidden');
                    return;
                }
                previewEmpCode.textContent = selected.dataset.resolvedCode || '-';
                previewCompany.textContent = selected.dataset.company || '-';
                previewTargetTable.textContent = selected.dataset.targetTable || 'attendances';
                previewBox.classList.remove('hidden');
            }

            function filterEmployeeOptions() {
                if (!searchInput || !empSelect) return;
                const term = searchInput.value.trim().toLowerCase();
                allOptions.forEach(opt => {
                    if (!opt.value) return;
                    const text = opt.textContent.toLowerCase();
                    opt.hidden = term !== '' && !text.includes(term) && !opt.selected;
                });
            }

            function updateStatusUI() {
                const isPresent = statusSelect?.value === 'present';
                if (timeFieldsContainer) {
                    timeFieldsContainer.classList.toggle('opacity-50', !isPresent);
                }
                if (checkInInput) {
                    checkInInput.disabled = !isPresent;
                    checkInInput.required = isPresent;
                }
                if (checkOutInput) {
                    checkOutInput.disabled = !isPresent;
                }
                if (pushCheckbox && pushWrapper) {
                    pushCheckbox.disabled = !isPresent;
                    if (!isPresent) pushCheckbox.checked = false;
                    pushWrapper.classList.toggle('opacity-50', !isPresent);
                }
                updateDurationPreview();
            }

            function updateDurationPreview() {
                if (!durationPreview) return;
                if (statusSelect?.value !== 'present') {
                    durationPreview.textContent = 'Absent (0h 00m)';
                    return;
                }
                const inVal = checkInInput?.value;
                const outVal = checkOutInput?.value;
                if (!inVal || !outVal) {
                    durationPreview.textContent = 'Check-in only (open shift)';
                    return;
                }
                const [inH, inM] = inVal.split(':').map(Number);
                const [outH, outM] = outVal.split(':').map(Number);
                const diffMins = (outH * 60 + outM) - (inH * 60 + inM);
                if (diffMins <= 0) {
                    durationPreview.textContent = 'Invalid (Check-out must be after Check-in)';
                    return;
                }
                const h = Math.floor(diffMins / 60);
                const m = diffMins % 60;
                durationPreview.textContent = `${h}h ${String(m).padStart(2, '0')}m`;
            }

            if (searchInput) searchInput.addEventListener('input', filterEmployeeOptions);
            if (empSelect) empSelect.addEventListener('change', updateEmployeePreview);
            if (statusSelect) statusSelect.addEventListener('change', updateStatusUI);
            if (checkInInput) checkInInput.addEventListener('input', updateDurationPreview);
            if (checkOutInput) checkOutInput.addEventListener('input', updateDurationPreview);

            updateEmployeePreview();
            updateStatusUI();
        })();
    </script>
    @endpush
</x-admin-layout>
