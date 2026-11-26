<x-admin-layout>
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-base-content tracking-tight">Edit Company: {{ $company->name }}</h1>
            <p class="text-sm text-base-content/70 mt-0.5">Update entity details, status, or organization code.</p>
        </div>
        <div>
            <a href="{{ route('admin.companies.index') }}" class="btn btn-outline btn-sm gap-2">
                <i data-lucide="arrow-left" class="w-4 h-4"></i>
                <span>Back to Companies</span>
            </a>
        </div>
    </div>

    <div class="flex justify-center">
        <div class="w-full max-w-2xl">
            <div class="card bg-base-100 border border-base-200/60 shadow-xs">
                <div class="card-body p-6 sm:p-8">
                    <form method="POST" action="{{ route('admin.companies.update', $company) }}" class="space-y-5">
                        @csrf
                        @method('PUT')

                        <!-- Company Name -->
                        <fieldset class="fieldset">
                            <legend class="fieldset-legend text-xs font-bold uppercase tracking-wider text-base-content/70">Company Name <span class="text-error">*</span></legend>
                            <label class="input input-bordered flex items-center gap-2 w-full @error('name') input-error @enderror">
                                <i data-lucide="building" class="w-4 h-4 text-base-content/50 shrink-0"></i>
                                <input type="text" name="name" id="name" class="grow bg-transparent" value="{{ old('name', $company->name) }}" required autofocus>
                            </label>
                            @error('name')
                                <p class="fieldset-label text-error">{{ $message }}</p>
                            @enderror
                        </fieldset>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                            <!-- Company Code -->
                            <fieldset class="fieldset">
                                <legend class="fieldset-legend text-xs font-bold uppercase tracking-wider text-base-content/70">Company Code (Optional)</legend>
                                <label class="input input-bordered flex items-center gap-2 w-full @error('code') input-error @enderror">
                                    <i data-lucide="hash" class="w-4 h-4 text-base-content/50 shrink-0"></i>
                                    <input type="text" name="code" id="code" class="grow bg-transparent font-mono uppercase" placeholder="e.g. ROIM, I2K2" value="{{ old('code', $company->code) }}">
                                </label>
                                @error('code')
                                    <p class="fieldset-label text-error">{{ $message }}</p>
                                @enderror
                            </fieldset>

                            <!-- Status -->
                            <fieldset class="fieldset">
                                <legend class="fieldset-legend text-xs font-bold uppercase tracking-wider text-base-content/70">Status <span class="text-error">*</span></legend>
                                <select name="status" id="status" class="select select-bordered w-full @error('status') select-error @enderror" required>
                                    <option value="active" {{ old('status', $company->status) === 'active' ? 'selected' : '' }}>Active</option>
                                    <option value="inactive" {{ old('status', $company->status) === 'inactive' ? 'selected' : '' }}>Inactive</option>
                                </select>
                                @error('status')
                                    <p class="fieldset-label text-error">{{ $message }}</p>
                                @enderror
                            </fieldset>
                        </div>

                        <!-- Description -->
                        <fieldset class="fieldset">
                            <legend class="fieldset-legend text-xs font-bold uppercase tracking-wider text-base-content/70">Description / Notes (Optional)</legend>
                            <textarea name="description" id="description" rows="3" class="textarea textarea-bordered w-full @error('description') textarea-error @enderror" placeholder="Optional notes, branch details, or legal registration info...">{{ old('description', $company->description) }}</textarea>
                            @error('description')
                                <p class="fieldset-label text-error">{{ $message }}</p>
                            @enderror
                        </fieldset>

                        @if($company->employees_count > 0)
                            <div class="alert alert-info shadow-xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                                <div class="flex items-start sm:items-center gap-2">
                                    <i data-lucide="info" class="w-5 h-5 shrink-0"></i>
                                    <span class="text-xs">
                                        <strong>{{ $company->employees_count }} employee(s)</strong> are assigned to this company. Changing the company name will automatically synchronize all assigned employee profiles.
                                    </span>
                                </div>
                                @can('employees.delete')
                                    <button type="button" class="btn btn-error btn-xs sm:btn-sm gap-1.5 shrink-0" onclick="document.getElementById('edit_delete_company_employees_modal').showModal()">
                                        <i data-lucide="user-x" class="w-3.5 h-3.5"></i>
                                        <span>Delete Employees</span>
                                    </button>
                                @endcan
                            </div>
                        @endif

                        <!-- Form Action Buttons -->
                        <div class="flex items-center justify-end gap-3 pt-4 border-t border-base-200/60">
                            <a href="{{ route('admin.companies.index') }}" class="btn btn-ghost">Cancel</a>
                            <button type="submit" class="btn btn-primary px-6 gap-2">
                                <i data-lucide="check-circle" class="w-4 h-4"></i>
                                <span>Update Company</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    @if($company->employees_count > 0)
        @can('employees.delete')
            <dialog id="edit_delete_company_employees_modal" class="modal modal-bottom sm:modal-middle">
                <div class="modal-box bg-base-100 border border-base-200">
                    <h3 class="font-bold text-lg text-error flex items-center gap-2">
                        <i data-lucide="user-x" class="w-5 h-5"></i>
                        Delete Company Employees
                    </h3>
                    <p class="py-3 text-sm text-base-content/80">
                        You are about to permanently delete all <strong class="text-base-content font-mono">{{ $company->employees_count }}</strong> employee(s) assigned to
                        <strong class="text-base-content">"{{ $company->name }}"</strong>.
                    </p>
                    <div class="alert alert-warning shadow-xs mb-4">
                        <i data-lucide="alert-triangle" class="w-5 h-5 shrink-0"></i>
                        <span class="text-xs">
                            This removes all employee profiles in this company and linked non-admin user accounts. Historical attendance logs are preserved.
                        </span>
                    </div>
                    <form method="POST" action="{{ route('admin.companies.employees.destroy', $company) }}">
                        @csrf
                        @method('DELETE')
                        <label class="label cursor-pointer justify-start gap-3 p-3 rounded-lg bg-base-200/60 border border-base-200 mb-4">
                            <input type="checkbox" name="confirm_delete" value="1" id="edit_confirm_del_emp_cb" class="checkbox checkbox-sm checkbox-error" required>
                            <span class="label-text text-xs text-base-content">
                                I understand this will permanently delete all {{ $company->employees_count }} employee(s) in this company.
                            </span>
                        </label>
                        <div class="modal-action">
                            <button type="button" class="btn btn-ghost btn-sm sm:btn-md" onclick="document.getElementById('edit_delete_company_employees_modal').close()">Cancel</button>
                            <button type="submit" id="edit_confirm_del_emp_btn" class="btn btn-error btn-sm sm:btn-md gap-2" disabled>
                                <i data-lucide="trash-2" class="w-4 h-4"></i>
                                <span>Delete All Employees</span>
                            </button>
                        </div>
                    </form>
                </div>
                <form method="dialog" class="modal-backdrop">
                    <button>close</button>
                </form>
            </dialog>
            <script>
                (function () {
                    const cb = document.getElementById('edit_confirm_del_emp_cb');
                    const btn = document.getElementById('edit_confirm_del_emp_btn');
                    if (cb && btn) {
                        cb.addEventListener('change', () => { btn.disabled = !cb.checked; });
                    }
                })();
            </script>
        @endcan
    @endif
</x-admin-layout>
