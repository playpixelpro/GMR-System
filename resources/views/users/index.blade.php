@extends('layouts.app')

@section('title', 'User Management')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-semibold">User Management</h1>
        <p class="mt-1 text-sm text-base-content/70">Create accounts with temporary passwords, manage user access, and control staff data edit permissions.</p>
    </div>

    @if (session('status'))
        <x-alert-box type="success" :message="session('status')" dismissible class="mb-4" />
    @endif
    @if (isset($errors) && $errors->any())
        <x-alert-box type="error" dismissible class="mb-4">
            @if ($errors->count() === 1)
                {{ $errors->first() }}
            @else
                <ul class="list-disc pl-4 space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
        </x-alert-box>
    @endif

    <form method="POST" action="{{ route('users.store') }}" class="grid gap-3 rounded-lg border border-base-content/10 bg-base-100 p-4 md:grid-cols-6 items-end">
        @csrf
        <div class="space-y-1">
            <label class="text-xs font-semibold text-base-content/70">Name</label>
            <input class="input w-full" name="name" value="{{ old('name') }}" placeholder="Full Name" required>
        </div>
        <div class="space-y-1">
            <label class="text-xs font-semibold text-base-content/70">Email</label>
            <input class="input w-full" type="email" name="email" value="{{ old('email') }}" placeholder="user@example.com" required>
        </div>
        <div class="space-y-1">
            <label class="text-xs font-semibold text-base-content/70">Role</label>
            <select class="select w-full" name="role" id="user-role-select" required>
                <option value="STAFF" {{ old('role', 'STAFF') === 'STAFF' ? 'selected' : '' }}>Staff</option>
                <option value="RMEC" {{ old('role') === 'RMEC' ? 'selected' : '' }}>RMEC</option>
                <option value="ADMINISTRATOR" {{ old('role') === 'ADMINISTRATOR' ? 'selected' : '' }}>Administrator</option>
                <option value="VIEWER" {{ old('role') === 'VIEWER' ? 'selected' : '' }}>Viewer</option>
            </select>
        </div>
        <div class="space-y-1" id="user-branch-wrapper">
            <label class="text-xs font-semibold text-base-content/70">
                Assigned Branch <span class="text-error" id="branch-star">*</span>
            </label>
            <select class="select w-full" name="branch_id" id="user-branch-select">
                <option value="">Select branch</option>
                @foreach ($branches as $branch)
                    <option value="{{ $branch->id }}" {{ (string) old('branch_id') === (string) $branch->id ? 'selected' : '' }}>{{ $branch->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="space-y-1">
            <label class="text-xs font-semibold text-base-content/70">Temporary Password</label>
            <div class="relative">
                <input class="input w-full pe-10" type="password" name="password" placeholder="Leave blank to auto-generate" minlength="12" autocomplete="new-password">
                <button type="button" class="absolute inset-y-0 end-0 flex items-center pe-3 text-base-content/60 hover:text-base-content focus:outline-none cursor-pointer" data-password-toggle aria-label="Toggle password visibility">
                    <span class="icon-[tabler--eye] size-5 password-eye-open"></span>
                    <span class="icon-[tabler--eye-off] size-5 password-eye-closed hidden"></span>
                </button>
            </div>
        </div>
        <div>
            <button class="btn btn-primary w-full inline-flex items-center justify-center gap-1.5" type="submit">
                <span class="icon-[tabler--user-plus] size-4"></span>
                <span>Create user</span>
            </button>
        </div>
        <div class="md:col-span-6 text-xs text-base-content/60">
            * The user will be required to change this temporary password upon their first login. Staff users are assigned per branch.
        </div>
    </form>

    <div class="overflow-x-auto rounded-lg border border-base-content/10 bg-base-100">
        <table class="table">
            <thead>
                <tr>
                    <th>User</th>
                    <th>Role</th>
                    <th>Assigned Branch</th>
                    <th>Status</th>
                    <th>Edit Mode (24h Window)</th>
                    <th>Edit Permissions</th>
                    <th>Account Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($users as $user)
                    <tr>
                        <td>
                            <div class="font-medium text-base-content">{{ $user->name }}</div>
                            <div class="text-xs text-base-content/60">{{ $user->email }}</div>
                        </td>
                        <td>
                            @if ($user->id === auth()->id())
                                <span class="badge badge-soft {{ $user->role === 'ADMINISTRATOR' ? 'badge-primary' : ($user->role === 'RMEC' ? 'badge-secondary' : ($user->role === 'VIEWER' ? 'badge-info' : 'badge-neutral')) }} text-xs inline-flex items-center gap-1" title="Current user (cannot change own role)">
                                    <span class="icon-[tabler--lock] size-3"></span>
                                    <span>{{ $user->role }} (You)</span>
                                </span>
                            @else
                                <form method="POST" action="{{ route('users.role', $user) }}" class="flex items-center gap-1">
                                    @csrf
                                    @method('PATCH')
                                    <select name="role" data-current-role="{{ $user->role }}" data-role-confirm data-user-name="{{ $user->name }}"
                                            class="select select-xs select-bordered font-medium w-36 {{ $user->role === 'ADMINISTRATOR' ? 'text-primary font-semibold' : ($user->role === 'RMEC' ? 'text-secondary font-semibold' : ($user->role === 'VIEWER' ? 'text-info font-semibold' : 'text-base-content')) }}"
                                            title="Promote or reassign user role">
                                        <option value="STAFF" @selected($user->role === 'STAFF')>Staff</option>
                                        <option value="RMEC" @selected($user->role === 'RMEC')>RMEC</option>
                                        <option value="ADMINISTRATOR" @selected($user->role === 'ADMINISTRATOR')>Administrator</option>
                                        <option value="VIEWER" @selected($user->role === 'VIEWER')>Viewer</option>
                                    </select>
                                </form>
                            @endif
                        </td>
                        <td>
                            @if ($user->role === 'STAFF')
                                <form method="POST" action="{{ route('users.branch', $user) }}" class="flex items-center gap-1">
                                    @csrf
                                    @method('PATCH')
                                    <select name="branch_id" class="select select-xs select-bordered w-36" onchange="this.form.submit()" title="Change staff branch">
                                        <option value="" disabled @selected($user->branch_id === null)>Assign a branch</option>
                                        @foreach ($branches as $branch)
                                            <option value="{{ $branch->id }}" @selected($user->branch_id === $branch->id)>{{ $branch->name }}</option>
                                        @endforeach
                                    </select>
                                </form>
                            @elseif ($user->id !== auth()->id())
                                <form method="POST" action="{{ route('users.branch', $user) }}" class="flex items-center gap-1">
                                    @csrf
                                    @method('PATCH')
                                    <select name="branch_id" class="select select-xs select-bordered w-36" onchange="this.form.submit()" title="Change assigned branch">
                                        <option value="">{{ $user->hasRole('VIEWER') ? 'All Branches' : 'Unassigned' }}</option>
                                        @foreach ($branches as $branch)
                                            <option value="{{ $branch->id }}" @selected($user->branch_id === $branch->id)>{{ $branch->name }}</option>
                                        @endforeach
                                    </select>
                                </form>
                            @else
                                <span class="text-xs text-base-content/50">All Branches</span>
                            @endif
                        </td>
                        <td>
                            @if ($user->isRegistrationExpired())
                                <div class="space-y-0.5">
                                    <span class="badge badge-soft badge-error text-xs font-semibold inline-flex items-center gap-1">
                                        <span class="icon-[tabler--clock-off] size-3.5"></span>
                                        <span>Registration expired</span>
                                    </span>
                                    <div class="text-[11px] text-error/80">Expired {{ $user->registration_expires_at?->format('M d, Y h:i A') }}</div>
                                </div>
                            @elseif ($user->isRegistrationPending())
                                <div class="space-y-0.5">
                                    <span class="badge badge-soft badge-warning text-xs font-semibold inline-flex items-center gap-1">
                                        <span class="icon-[tabler--clock] size-3.5"></span>
                                        <span>Pending confirmation</span>
                                    </span>
                                    <div class="text-[11px] text-warning/80">Expires {{ $user->registration_expires_at?->format('M d, Y h:i A') }}</div>
                                </div>
                            @elseif (! $user->is_active)
                                <span class="badge badge-soft badge-error text-xs">Disabled</span>
                            @elseif ($user->isAwaitingActivation())
                                <span class="badge badge-soft badge-warning text-xs">Awaiting activation</span>
                            @else
                                <span class="badge badge-soft badge-success text-xs">Active</span>
                            @endif
                        </td>
                        <td>
                            @if ($user->hasRole('ADMINISTRATOR'))
                                <span class="badge badge-soft badge-neutral text-xs">Unrestricted</span>
                            @elseif ($user->isEditLocked())
                                <div class="space-y-0.5">
                                    <span class="badge badge-soft badge-error text-xs font-semibold inline-flex items-center gap-1">
                                        <span class="icon-[tabler--lock] size-3.5"></span>
                                        <span>Locked by Admin</span>
                                    </span>
                                    <div class="text-[11px] text-error/80">Edits blocked completely</div>
                                </div>
                            @elseif ($user->isEditOverrideActive())
                                <div class="space-y-0.5">
                                    <span class="badge badge-soft badge-success text-xs font-semibold inline-flex items-center gap-1">
                                        <span class="icon-[tabler--lock-open] size-3.5"></span>
                                        <span>Unlocked by Admin</span>
                                    </span>
                                    <div class="text-[11px] text-success/90">
                                        Until {{ $user->edit_unlocked_until?->format('M d, Y h:i A') }} ({{ $user->edit_unlocked_until?->diffForHumans() }})
                                    </div>
                                </div>
                            @else
                                <div class="space-y-0.5">
                                    <span class="badge badge-soft badge-info text-xs font-medium inline-flex items-center gap-1">
                                        <span class="icon-[tabler--clock] size-3.5"></span>
                                        <span>Standard (24h)</span>
                                    </span>
                                    <div class="text-[11px] text-base-content/60">Self-edits lock 24h after save</div>
                                </div>
                            @endif
                        </td>
                        <td>
                            @if ($user->hasRole('ADMINISTRATOR'))
                                <span class="text-xs text-base-content/40">—</span>
                            @else
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    @if ($user->isEditLocked())
                                        <form method="POST" action="{{ route('users.unlock-edit', $user) }}">
                                            @csrf
                                            <input type="hidden" name="hours" value="24">
                                            <button class="btn btn-xs btn-outline btn-success inline-flex items-center gap-1" type="submit" title="Unlock edit mode for 24 hours">
                                                <span class="icon-[tabler--lock-open] size-3.5"></span>
                                                <span>Unlock (+24h)</span>
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('users.reset-edit-mode', $user) }}">
                                            @csrf
                                            <button class="btn btn-xs btn-ghost text-base-content/60 hover:text-base-content" type="submit" title="Reset to standard 24h window">
                                                Reset to standard
                                            </button>
                                        </form>
                                    @elseif ($user->isEditOverrideActive())
                                        <form method="POST" action="{{ route('users.lock-edit', $user) }}">
                                            @csrf
                                            <button class="btn btn-xs btn-outline btn-error inline-flex items-center gap-1" type="submit" title="Lock edit mode immediately">
                                                <span class="icon-[tabler--lock] size-3.5"></span>
                                                <span>Lock Edit</span>
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('users.unlock-edit', $user) }}">
                                            @csrf
                                            <input type="hidden" name="hours" value="24">
                                            <button class="btn btn-xs btn-outline btn-primary inline-flex items-center gap-1" type="submit" title="Extend unlock window for 24 hours from now">
                                                <span class="icon-[tabler--plus] size-3.5"></span>
                                                <span>Extend (+24h)</span>
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('users.reset-edit-mode', $user) }}">
                                            @csrf
                                            <button class="btn btn-xs btn-ghost text-base-content/60 hover:text-base-content" type="submit" title="Reset to standard 24h window">
                                                Reset to standard
                                            </button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('users.unlock-edit', $user) }}">
                                            @csrf
                                            <input type="hidden" name="hours" value="24">
                                            <button class="btn btn-xs btn-outline btn-success inline-flex items-center gap-1" type="submit" title="Authorize editing past 24h window (+24 hours from now)">
                                                <span class="icon-[tabler--lock-open] size-3.5"></span>
                                                <span>Unlock (+24h)</span>
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('users.lock-edit', $user) }}">
                                            @csrf
                                            <button class="btn btn-xs btn-outline btn-error inline-flex items-center gap-1" type="submit" title="Lock edit mode immediately even if 24h window is not yet expired">
                                                <span class="icon-[tabler--lock] size-3.5"></span>
                                                <span>Lock Edit</span>
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            @endif
                        </td>
                        <td>
                            <div class="flex items-center gap-2 flex-wrap">
                                @if ($user->is_active && ! $user->isRegistrationPending() && $user->id !== auth()->id())
                                    <button class="btn btn-xs btn-outline btn-primary inline-flex items-center gap-1" type="button" data-open-reset-modal="reset-pwd-modal-{{ $user->id }}" title="Generate a temporary password">
                                        <span class="icon-[tabler--key] size-3.5"></span>
                                        <span>Reset password</span>
                                    </button>
                                @endif
                                @if ($user->isRegistrationPending() && ! $user->isRegistrationExpired() && $user->disabled_at === null && $user->branch_id !== null && $user->id !== auth()->id())
                                    <form method="POST" action="{{ route('users.confirm-registration', $user) }}">
                                        @csrf
                                        <button class="btn btn-xs btn-outline btn-success inline-flex items-center gap-1" type="submit" title="Approve registration and email a password setup link">
                                            <span class="icon-[tabler--shield-check] size-3.5"></span>
                                            <span>Approve registration</span>
                                        </button>
                                    </form>
                                @endif
                                @if ($user->is_active && $user->id !== auth()->id())
                                    <form method="POST" action="{{ route('users.disable', $user) }}">
                                        @csrf
                                        <button class="btn btn-xs btn-warning btn-outline inline-flex items-center gap-1" type="submit" title="Disable user access">
                                            <span class="icon-[tabler--user-off] size-3.5"></span>
                                            <span>Disable</span>
                                        </button>
                                    </form>
                                @endif
                                @if ($user->id !== auth()->id())
                                    <form method="POST" action="{{ route('users.destroy', $user) }}" onsubmit="return confirm('Are you sure you want to permanently delete user \x27{{ addslashes($user->name) }}\x27 ({{ addslashes($user->email) }})? This action cannot be undone.')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn-xs btn-error btn-outline inline-flex items-center gap-1" type="submit" title="Permanently delete user">
                                            <span class="icon-[tabler--trash] size-3.5"></span>
                                            <span>Delete</span>
                                        </button>
                                    </form>
                                @endif
                            </div>

                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

@foreach ($users as $user)
    @if ($user->is_active && ! $user->isRegistrationPending() && $user->id !== auth()->id())
        <div id="reset-pwd-modal-{{ $user->id }}" class="reset-password-modal fixed inset-0 z-50 hidden items-center justify-center bg-black/60 backdrop-blur-xs p-4" role="dialog" aria-modal="true" aria-labelledby="reset-modal-title-{{ $user->id }}">
            <div class="relative w-full max-w-md rounded-xl border border-base-content/10 bg-base-100 p-5 shadow-2xl space-y-4 animate-in fade-in zoom-in-95 duration-200">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                        <div class="grid size-9 place-items-center rounded-full bg-primary/10 text-primary">
                            <span class="icon-[tabler--key] size-5"></span>
                        </div>
                        <div>
                            <h3 id="reset-modal-title-{{ $user->id }}" class="text-sm font-bold text-base-content">Reset User Password</h3>
                            <p class="text-xs text-base-content/60">{{ $user->name }} ({{ $user->email }})</p>
                        </div>
                    </div>
                    <button type="button" class="btn btn-xs btn-circle btn-ghost" data-close-reset-modal aria-label="Close dialog">✕</button>
                </div>

                <p class="text-xs text-base-content/70">Resetting signs the user out and displays a temporary password for you to share with them. They must replace it at their next sign-in.</p>

                <form method="POST" action="{{ route('users.reset-password', $user) }}" class="space-y-3" data-password-reset>
                    @csrf
                    <div class="space-y-1">
                        <label class="text-xs font-semibold text-base-content/70">Temporary Password (optional)</label>
                        <div class="relative">
                            <input class="input input-sm w-full pe-9" type="password" name="password" placeholder="Leave blank to auto-generate" minlength="12" autocomplete="new-password">
                            <button type="button" class="absolute inset-y-0 end-0 flex items-center pe-2.5 text-base-content/60 hover:text-base-content focus:outline-none cursor-pointer" data-password-toggle aria-label="Toggle password visibility">
                                <span class="icon-[tabler--eye] size-4 password-eye-open"></span>
                                <span class="icon-[tabler--eye-off] size-4 password-eye-closed hidden"></span>
                            </button>
                        </div>
                        <span class="text-[11px] text-base-content/50">Leave empty to auto-generate a secure 16-character password.</span>
                    </div>

                    <p class="hidden text-sm text-error" role="alert" data-reset-error></p>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-base-content/10">
                        <button type="button" class="btn btn-xs btn-ghost" data-close-reset-modal>Cancel</button>
                        <button type="submit" class="btn btn-xs btn-primary inline-flex items-center gap-1.5">
                            <span class="icon-[tabler--refresh] size-3.5"></span>
                            <span>Generate & Reset</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
@endforeach

<div id="role-change-confirm-modal" class="fixed inset-0 z-[60] hidden items-center justify-center bg-black/60 p-4 backdrop-blur-xs" role="dialog" aria-modal="true" aria-labelledby="role-change-confirm-title" aria-describedby="role-change-confirm-message">
    <div class="w-full max-w-md space-y-5 rounded-xl border border-base-content/10 bg-base-100 p-6 text-base-content shadow-2xl">
        <div class="flex items-start gap-3">
            <div class="grid size-10 shrink-0 place-items-center rounded-full bg-warning/15 text-warning">
                <span class="icon-[tabler--user-shield] size-5"></span>
            </div>
            <div>
                <h2 id="role-change-confirm-title" class="text-lg font-semibold">Confirm role change</h2>
                <p id="role-change-confirm-message" class="mt-1 text-sm text-base-content/70"></p>
            </div>
        </div>
        <div class="flex justify-end gap-2">
            <button type="button" id="role-change-cancel" class="btn btn-ghost btn-sm">Cancel</button>
            <button type="button" id="role-change-confirm" class="btn btn-primary btn-sm">Change role</button>
        </div>
    </div>
</div>

    <div id="temporary-password-dialog" class="fixed inset-0 z-[60] hidden items-center justify-center bg-black/60 p-4 backdrop-blur-xs" role="dialog" aria-modal="true" aria-labelledby="temporary-password-title">
        <div class="w-full max-w-lg space-y-4 rounded-xl border border-base-content/10 bg-base-100 p-6 text-base-content shadow-2xl">
            <div>
                <h2 id="temporary-password-title" class="text-lg font-semibold">Temporary password for <span data-reset-name></span></h2>
                <p class="mt-1 text-sm text-base-content/70" data-reset-email></p>
            </div>

            <p class="text-sm">This password is shown only on this confirmation. Share it privately with the user. They must change it at their next sign-in.</p>

            <div class="space-y-1">
                <label for="temporary-password-result" class="text-sm font-semibold">Temporary password</label>
                <input id="temporary-password-result" type="text" class="input input-bordered w-full font-mono" readonly autocomplete="off">
                <p class="text-xs text-base-content/70">Expires <span data-reset-expiry></span>.</p>
            </div>

            <div class="flex justify-end">
                <button type="button" class="btn btn-primary btn-sm" data-close-temporary-password>Done</button>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const roleSelect = document.getElementById('user-role-select');
            const branchSelect = document.getElementById('user-branch-select');
            const branchStar = document.getElementById('branch-star');
            if (roleSelect && branchSelect) {
                const updateBranchRequirement = () => {
                    const isStaff = roleSelect.value === 'STAFF';
                    branchSelect.required = isStaff;
                    if (branchStar) {
                        branchStar.style.display = isStaff ? 'inline' : 'none';
                    }
                    if (roleSelect.value === 'RMEC' || roleSelect.value === 'ADMINISTRATOR') {
                        branchSelect.value = '';
                    }
                };
                roleSelect.addEventListener('change', updateBranchRequirement);
                updateBranchRequirement();
            }

            const roleChangeModal = document.getElementById('role-change-confirm-modal');
            const roleChangeMessage = document.getElementById('role-change-confirm-message');
            const roleChangeCancel = document.getElementById('role-change-cancel');
            const roleChangeConfirm = document.getElementById('role-change-confirm');
            let pendingRoleSelect = null;

            function closeRoleChangeModal(restoreRole = true) {
                roleChangeModal.classList.add('hidden');
                roleChangeModal.classList.remove('flex');

                if (restoreRole && pendingRoleSelect) {
                    pendingRoleSelect.value = pendingRoleSelect.dataset.currentRole;
                    pendingRoleSelect.focus();
                }

                pendingRoleSelect = null;
            }

            document.querySelectorAll('[data-role-confirm]').forEach(select => {
                select.addEventListener('change', () => {
                    if (select.value === select.dataset.currentRole) return;

                    pendingRoleSelect = select;
                    const selectedRole = select.selectedOptions[0]?.textContent.trim() || select.value;
                    roleChangeMessage.textContent = `Are you sure you want to change the role of '${select.dataset.userName}' from ${select.dataset.currentRole} to ${selectedRole}?`;
                    roleChangeModal.classList.remove('hidden');
                    roleChangeModal.classList.add('flex');
                    roleChangeCancel.focus();
                });
            });

            roleChangeCancel.addEventListener('click', () => closeRoleChangeModal());
            roleChangeConfirm.addEventListener('click', () => {
                if (!pendingRoleSelect) return;

                const form = pendingRoleSelect.form;
                pendingRoleSelect.dataset.currentRole = pendingRoleSelect.value;
                closeRoleChangeModal(false);
                form.requestSubmit();
            });
            roleChangeModal.addEventListener('click', event => {
                if (event.target === roleChangeModal) closeRoleChangeModal();
            });
            document.addEventListener('keydown', event => {
                if (event.key === 'Escape' && !roleChangeModal.classList.contains('hidden')) {
                    event.preventDefault();
                    closeRoleChangeModal();
                }
            });

            const resultDialog = document.getElementById('temporary-password-dialog');
            const resultPassword = document.getElementById('temporary-password-result');
            let resetTrigger;

            function closeResultDialog() {
                resultDialog.classList.add('hidden');
                resultDialog.classList.remove('flex');
                resultPassword.value = '';
                resetTrigger?.focus();
            }

            resultDialog.querySelector('[data-close-temporary-password]').addEventListener('click', closeResultDialog);
            resultDialog.addEventListener('click', event => {
                if (event.target === resultDialog) closeResultDialog();
            });

            window.addEventListener('pagehide', () => {
                resultPassword.value = '';
                resultDialog.classList.add('hidden');
                resultDialog.classList.remove('flex');
            });

            document.querySelectorAll('[data-open-reset-modal]').forEach(btn => {
                btn.addEventListener('click', function () {
                    const modalId = this.getAttribute('data-open-reset-modal');
                    const modal = document.getElementById(modalId);
                    if (modal) {
                        resetTrigger = this;
                        modal.classList.remove('hidden');
                        modal.classList.add('flex');
                        modal.querySelector('input[name="password"]')?.focus();
                    }
                });
            });

            document.querySelectorAll('.reset-password-modal').forEach(modal => {
                const form = modal.querySelector('[data-password-reset]');
                const submit = form.querySelector('[type="submit"]');
                const error = form.querySelector('[data-reset-error]');

                function closeResetModal(restoreFocus = true) {
                    if (submit.disabled) return;

                    modal.classList.add('hidden');
                    modal.classList.remove('flex');
                    form.reset();
                    error.textContent = '';
                    error.classList.add('hidden');

                    if (restoreFocus) resetTrigger?.focus();
                }

                modal.querySelectorAll('[data-close-reset-modal]').forEach(closeBtn => {
                    closeBtn.addEventListener('click', () => closeResetModal());
                });

                modal.addEventListener('click', (event) => {
                    if (event.target === modal) closeResetModal();
                });

                document.addEventListener('keydown', (event) => {
                    if (event.key === 'Escape' && !modal.classList.contains('hidden')) {
                        closeResetModal();
                    }
                    if (event.key === 'Escape' && !resultDialog.classList.contains('hidden')) {
                        closeResultDialog();
                    }
                });

                form.addEventListener('submit', async (event) => {
                    event.preventDefault();
                    if (submit.disabled) return;

                    submit.disabled = true;
                    error.textContent = '';
                    error.classList.add('hidden');

                    try {
                        const response = await fetch(form.action, {
                            method: 'POST',
                            body: new FormData(form),
                            headers: {
                                Accept: 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            cache: 'no-store',
                        });

                        if (response.status === 422) {
                            const validation = await response.json();
                            error.textContent = validation.errors?.password?.[0] ?? validation.errors?.user?.[0] ?? validation.message;
                            error.classList.remove('hidden');
                            return;
                        }

                        if (!response.ok) throw new Error(`Password reset failed (${response.status}).`);

                        if (!response.headers.get('content-type')?.includes('application/json')) {
                            throw new Error('The server did not return the temporary password confirmation.');
                        }

                        const result = await response.json();
                        resultDialog.querySelector('[data-reset-name]').textContent = result.name;
                        resultDialog.querySelector('[data-reset-email]').textContent = result.email;
                        resultDialog.querySelector('[data-reset-expiry]').textContent = result.expires_at;
                        resultPassword.value = result.temporary_password;

                        submit.disabled = false;
                        closeResetModal(false);
                        resultDialog.classList.remove('hidden');
                        resultDialog.classList.add('flex');
                        resultDialog.querySelector('[data-close-temporary-password]')?.focus();
                    } catch (exception) {
                        resultPassword.value = '';
                        error.textContent = exception.message || 'The reset confirmation could not be loaded. Check your session and try again.';
                        error.classList.remove('hidden');
                    } finally {
                        submit.disabled = false;
                    }
                });
            });
        });
    </script>
@endsection
