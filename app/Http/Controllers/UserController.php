<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\User;
use App\Notifications\TemporaryPasswordNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(): Response
    {
        /** @var User|null $currentUser */
        $currentUser = Auth::user();
        abort_unless($currentUser?->hasRole('ADMINISTRATOR'), 403);

        return response()->view('users.index', [
            'users' => User::query()->with('branch')->latest()->get(),
            'branches' => Branch::query()->orderBy('name')->get(),
        ])->header('Cache-Control', 'private, no-store, max-age=0');
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User|null $currentUser */
        $currentUser = Auth::user();
        abort_unless($currentUser?->hasRole('ADMINISTRATOR'), 403);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'email' => ['required', 'email', 'max:191', 'unique:users,email'],
            'role' => ['required', 'in:STAFF,RMEC,ADMINISTRATOR,VIEWER'],
            'branch_id' => [
                'nullable',
                Rule::requiredIf(fn () => $request->input('role') === 'STAFF'),
                'exists:branches,id',
            ],
            'password' => ['nullable', 'string', 'min:12', 'max:191'],
        ]);

        $temporaryPassword = ! empty($validated['password'])
            ? $validated['password']
            : Str::password(16);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => $validated['role'],
            'branch_id' => in_array($validated['role'], ['STAFF', 'VIEWER'], true) ? ($validated['branch_id'] ?? null) : null,
            'password' => $temporaryPassword,
            'must_change_password' => true,
            'temporary_password_expires_at' => now()->addDays(7),
        ]);
        AuditLog::record('USER_CREATED', $user, [
            'role' => $user->role,
            'branch_id' => $user->branch_id,
        ], 'user', "User account '{$user->name}' created");

        return $this->sendTemporaryPassword($user, $temporaryPassword, 'User created successfully. The user must change their temporary password upon first login.');
    }

    public function resetPassword(Request $request, User $user): Response|JsonResponse
    {
        /** @var User|null $currentUser */
        $currentUser = Auth::user();
        abort_unless($currentUser?->hasRole('ADMINISTRATOR'), 403);

        if ($user->id === $currentUser->id) {
            throw ValidationException::withMessages([
                'user' => 'You cannot reset your own password from user management. Please use Profile settings.',
            ]);
        }

        if (! $user->is_active || $user->isRegistrationPending()) {
            throw ValidationException::withMessages([
                'user' => 'Password resets are available only for active, approved accounts.',
            ]);
        }

        $validated = $request->validate([
            'password' => ['nullable', 'string', 'min:12', 'max:191'],
        ]);

        $temporaryPassword = ! empty($validated['password'])
            ? $validated['password']
            : Str::password(16);

        $user->forceFill([
            'password' => $temporaryPassword,
            'must_change_password' => true,
            'temporary_password_expires_at' => now()->addDays(7),
            'remember_token' => null,
        ])->save();
        Password::deleteToken($user);
        $user->revokeDatabaseSessions();

        AuditLog::record('TEMPORARY_PASSWORD_RESET', $user, [
            'reset_by' => $currentUser->id,
            'email' => $user->email,
        ], 'user', 'Temporary password reset for user');

        if ($request->expectsJson()) {
            return response()->json([
                'name' => $user->name,
                'email' => $user->email,
                'temporary_password' => $temporaryPassword,
                'expires_at' => $user->temporary_password_expires_at->format('M j, Y g:i A'),
            ])->header('Cache-Control', 'private, no-store, max-age=0');
        }

        return response()->view('users.temporary-password', [
            'user' => $user,
            'temporaryPassword' => $temporaryPassword,
        ])->header('Cache-Control', 'private, no-store, max-age=0');
    }

    private function sendTemporaryPassword(User $user, string $password, string $status): RedirectResponse
    {
        try {
            $user->notify(new TemporaryPasswordNotification($password));
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['user' => 'Email delivery failed. Use Reset password to generate a temporary password you can give directly to the user.']);
        }

        return back()->with('status', $status);
    }

    public function profile(): View
    {
        return view('users.profile', ['user' => Auth::user()]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'profile_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'current_password' => ['nullable', 'required_with:password', 'current_password'],
            'password' => ['nullable', 'confirmed', 'min:12'],
        ]);

        $user->name = $validated['name'];
        if ($request->hasFile('profile_photo')) {
            $oldPhotoPath = $user->profile_photo_path;
            $user->profile_photo_path = $request->file('profile_photo')->store('profile-photos', 'public');

            if ($oldPhotoPath !== null) {
                Storage::disk('public')->delete($oldPhotoPath);
            }
        }

        if (! empty($validated['password'])) {
            $user->password = Hash::make($validated['password']);
            $user->must_change_password = false;
            $user->temporary_password_expires_at = null;
            $user->activated_at = $user->activated_at ?? now();
            $user->remember_token = null;
            AuditLog::record('PASSWORD_CHANGED', $user, [], 'user', 'Password changed from profile settings');
        }

        $user->save();

        if (! empty($validated['password'])) {
            Password::deleteToken($user);
            $user->revokeDatabaseSessions($request->session()->getId());
            $request->session()->regenerate(true);
        }

        return back()->with('status', 'Profile updated.');
    }

    public function disable(User $user): RedirectResponse
    {
        /** @var User|null $currentUser */
        $currentUser = Auth::user();
        abort_unless($currentUser?->hasRole('ADMINISTRATOR'), 403);
        $user->forceFill(['is_active' => false, 'disabled_at' => now(), 'remember_token' => null])->save();
        Password::deleteToken($user);
        $user->revokeDatabaseSessions();
        AuditLog::record('USER_DISABLED', $user, [], 'user', "User account '{$user->name}' disabled");

        return back()->with('status', 'User disabled.');
    }

    public function confirmRegistration(User $user): RedirectResponse
    {
        /** @var User|null $currentUser */
        $currentUser = Auth::user();
        abort_unless($currentUser?->hasRole('ADMINISTRATOR'), 403);

        if (! $user->isRegistrationPending() || $user->isRegistrationExpired() || $user->disabled_at !== null || $user->branch_id === null) {
            return back()->withErrors([
                'user' => 'This account does not have a pending registration to confirm.',
            ]);
        }

        $user->forceFill([
            'registration_confirmed_at' => now(),
            'registration_expires_at' => null,
            'is_active' => true,
            'password' => Str::password(32),
            'must_change_password' => true,
            'temporary_password_expires_at' => null,
            'remember_token' => null,
        ])->save();
        $user->revokeDatabaseSessions();

        AuditLog::record('USER_REGISTRATION_CONFIRMED', $user, [
            'confirmed_by' => $currentUser->id,
        ], 'user', "Registration confirmed permanent for '{$user->name}'");

        try {
            $user->sendPasswordResetNotification(Password::createToken($user));
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['user' => 'Registration was approved. Email delivery failed. Use Reset password to give the user a temporary password directly.']);
        }

        return back()->with('status', "Registration for {$user->name} was approved and a password setup link was sent.");
    }

    public function unlockEdit(Request $request, User $user): RedirectResponse
    {
        /** @var User|null $currentUser */
        $currentUser = Auth::user();
        abort_unless($currentUser?->hasRole('ADMINISTRATOR'), 403);

        $validated = $request->validate([
            'hours' => ['nullable', 'integer', 'min:1', 'max:720'],
        ]);

        $hours = (int) ($validated['hours'] ?? 24);
        $expiresAt = now()->addHours($hours);

        $user->update([
            'is_edit_locked' => false,
            'edit_unlocked_until' => $expiresAt,
        ]);

        AuditLog::record('STAFF_EDIT_UNLOCKED', $user, [
            'hours' => $hours,
            'expires_at' => $expiresAt->toDateTimeString(),
        ], 'user', "Edit mode unlocked for '{$user->name}'");

        return back()->with('status', "Edit mode unlocked for {$user->name} until {$expiresAt->format('M d, Y h:i A')} (+{$hours}h).");
    }

    public function lockEdit(User $user): RedirectResponse
    {
        /** @var User|null $currentUser */
        $currentUser = Auth::user();
        abort_unless($currentUser?->hasRole('ADMINISTRATOR'), 403);

        $user->update([
            'is_edit_locked' => true,
            'edit_unlocked_until' => null,
        ]);

        AuditLog::record('STAFF_EDIT_LOCKED', $user, [], 'user', "Edit mode locked for '{$user->name}'");

        return back()->with('status', "Edit mode locked for {$user->name}. Editing is disabled.");
    }

    public function resetEditMode(User $user): RedirectResponse
    {
        /** @var User|null $currentUser */
        $currentUser = Auth::user();
        abort_unless($currentUser?->hasRole('ADMINISTRATOR'), 403);

        $user->update([
            'is_edit_locked' => false,
            'edit_unlocked_until' => null,
        ]);

        AuditLog::record('STAFF_EDIT_RESET_DEFAULT', $user, [], 'user', "Edit mode reset to default for '{$user->name}'");

        return back()->with('status', "Edit mode for {$user->name} reset to default 24-hour window.");
    }

    public function destroy(User $user): RedirectResponse
    {
        /** @var User|null $currentUser */
        $currentUser = Auth::user();
        abort_unless($currentUser?->hasRole('ADMINISTRATOR'), 403);

        if ($user->id === $currentUser->id) {
            return back()->withErrors([
                'user' => 'You cannot delete your own account.',
            ]);
        }

        if ($user->hasRole('ADMINISTRATOR') && User::where('role', 'ADMINISTRATOR')->count() <= 1) {
            return back()->withErrors([
                'user' => 'Cannot delete the only administrator account.',
            ]);
        }

        $userName = $user->name;
        $userEmail = $user->email;
        $userRole = $user->role;
        $photoPath = $user->profile_photo_path;

        AuditLog::record('USER_DELETED', $user, [
            'deleted_user_id' => $user->id,
            'name' => $userName,
            'email' => $userEmail,
            'role' => $userRole,
        ], 'user', "User account '{$userName}' deleted");

        if ($photoPath !== null) {
            Storage::disk('public')->delete($photoPath);
        }

        $user->delete();

        return back()->with('status', "User '{$userName}' ({$userEmail}) was permanently deleted.");
    }

    public function updateBranch(Request $request, User $user): RedirectResponse
    {
        /** @var User|null $currentUser */
        $currentUser = Auth::user();
        abort_unless($currentUser?->hasRole('ADMINISTRATOR'), 403);

        $validated = $request->validate([
            'branch_id' => ['nullable', Rule::requiredIf($user->hasRole('STAFF')), 'exists:branches,id'],
        ]);

        $user->update([
            'branch_id' => $validated['branch_id'] ?? null,
        ]);

        AuditLog::record('USER_BRANCH_UPDATED', $user, [
            'branch_id' => $user->branch_id,
            'branch_name' => $user->branch?->name,
        ], 'user', "Branch updated for '{$user->name}'");

        return back()->with('status', "Branch updated for {$user->name}.");
    }

    public function updateRole(Request $request, User $user): RedirectResponse
    {
        /** @var User|null $currentUser */
        $currentUser = Auth::user();
        abort_unless($currentUser?->hasRole('ADMINISTRATOR'), 403);

        if ($user->id === $currentUser->id) {
            return back()->withErrors([
                'user' => 'You cannot change your own role.',
            ]);
        }

        $validated = $request->validate([
            'role' => ['required', 'in:STAFF,RMEC,ADMINISTRATOR,VIEWER'],
        ]);

        $newRole = $validated['role'];
        if ($newRole === 'STAFF' && $user->branch_id === null) {
            return back()->withErrors(['role' => 'Assign a branch before changing this account to Staff.']);
        }
        $oldRole = $user->role;

        if ($oldRole === $newRole) {
            return back()->with('status', 'No role change was made.');
        }

        if ($oldRole === 'ADMINISTRATOR' && User::where('role', 'ADMINISTRATOR')->count() <= 1) {
            return back()->withErrors([
                'user' => 'Cannot demote the only administrator account.',
            ]);
        }

        $user->update([
            'role' => $newRole,
        ]);

        AuditLog::record('USER_ROLE_UPDATED', $user, [
            'old_role' => $oldRole,
            'new_role' => $newRole,
            'changed_by' => $currentUser->id,
        ], 'user', "User '{$user->name}' role changed from {$oldRole} to {$newRole}");

        $actionVerb = match (true) {
            $newRole === 'ADMINISTRATOR' => 'promoted to Administrator',
            $newRole === 'RMEC' && $oldRole === 'STAFF' => 'promoted to RMEC',
            $oldRole === 'ADMINISTRATOR' && $newRole === 'RMEC' => 'reassigned to RMEC',
            $newRole === 'VIEWER' => 'reassigned as Viewer',
            default => 'reassigned to Staff',
        };

        return back()->with('status', "User '{$user->name}' was successfully {$actionVerb}.");
    }
}
