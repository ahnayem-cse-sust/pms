<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Location;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(Request $r)
    {
        $users = User::with(['roles', 'department', 'designation'])
            ->when($r->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%$s%")
                ->orWhere('email', 'like', "%$s%")->orWhere('employee_id', 'like', "%$s%")
                ->orWhereHas('designation', fn ($d) => $d->where('name', 'like', "%$s%"))))
            ->when($r->department_id, fn ($q, $v) => $q->where('department_id', $v))
            ->when(in_array($r->user_type, array_keys(User::TYPES), true), fn ($q) => $q->where('user_type', $r->user_type))
            ->when($r->role_id, fn ($q, $v) => $q->whereHas('roles', fn ($x) => $x->where('roles.id', $v)))
            ->orderBy('name')->paginate(25)->withQueryString();
        return view('admin.users.index', ['typeCounts' => User::selectRaw('user_type, COUNT(*) as n')->groupBy('user_type')->pluck('n', 'user_type'), 'users' => $users, 'roles' => Role::orderBy('name')->get(), 'departments' => \App\Models\Department::orderBy('name')->get(['id', 'name'])]);
    }

    public function create()
    {
        return view('admin.users.form', $this->lookups() + ['user' => new User(['is_active' => true])]);
    }

    public function store(Request $r)
    {
        $login = $this->isLoginType($r);
        $d = $r->validate($this->rules(null, $login) + ($login ? [
            'password' => array_merge(['required', 'confirmed'], $this->passwordRule()),
        ] : []), $this->messages());
        $roleIds = [];
        if ($login) {
            $this->guardRoleIds($d['role_ids']);
            $d['password_changed_at'] = now();
            $roleIds = $d['role_ids'];
        }
        unset($d['role_ids']);
        $d['email'] = filled($d['email'] ?? null) ? $d['email'] : null;
        $d['whatsapp'] = filled($d['whatsapp'] ?? null) ? $d['whatsapp'] : null;
        $user = User::create($d + ['is_active' => $login ? $r->boolean('is_active') : true, 'is_department_head' => $r->boolean('is_department_head'), 'show_in_attendance' => $login && $r->boolean('show_in_attendance')]);
        $user->roles()->sync($roleIds);
        AuditLog::record('user.created', $user, null, collect($d)->except('password')->all() + ['role_ids' => $roleIds]);
        return redirect()->route('admin.users.index')->with('ok', 'User created.');
    }

    public function show(User $user)
    {
        // Every account (System Administrators included) can be viewed; editing stays guarded.
        $user->load(['roles', 'department', 'designation', 'location']);

        return view('admin.users.show', [
            'user' => $user,
            'permGroups' => $this->permissionSummary($user),
            'canEditPermissions' => $this->canEditPermissions($user),
            'canManage' => $this->actorIsAdmin() || ! $user->roles->contains(fn ($r) => $this->isPrivileged($r)),
            'blockers' => auth()->user()->can('user.delete') ? $this->deleteBlockers($user) : [],
        ]);
    }

    /** Separate screen for a user's individual permissions (Inherit / Allow / Deny). */
    public function permissions(User $user)
    {
        $this->guardTarget($user);
        abort_unless($this->canEditPermissions($user), 403, 'These permissions cannot be edited.');

        return view('admin.users.permissions', ['user' => $user]);
    }

    public function updatePermissions(Request $r, User $user)
    {
        $this->guardTarget($user);
        abort_unless($this->canEditPermissions($user), 403, 'These permissions cannot be edited.');

        $old = ['extra_permissions' => $user->extra_permissions, 'denied_permissions' => $user->denied_permissions];
        $r->merge(['perm_form' => 1]);
        $this->saveOverrides($r, $user);
        $user->refresh();
        AuditLog::record('user.permissions_updated', $user, $old, ['extra_permissions' => $user->extra_permissions, 'denied_permissions' => $user->denied_permissions]);

        return redirect()->route('admin.users.show', $user)->with('ok', 'Permissions updated.');
    }

    /** Individual permissions are edited by whoever can update roles - never on yourself, never on a System Administrator. */
    protected function canEditPermissions(User $user): bool
    {
        return auth()->user()->can('role.update') && $user->id !== auth()->id() && ! $user->isRole('admin');
    }

    /**
     * Every permission, grouped like the edit screen, with what applies to this user: [label, allowed?, source].
     * Source is 'individual' (allowed or denied for this user only), 'role' (granted by a role) or '' (not granted).
     * System Administrator-only permissions are hidden from everyone else.
     */
    protected function permissionSummary(User $user): array
    {
        $hidden = $this->actorIsAdmin() ? [] : config('itsm.privileged_permissions', []);
        $groups = [];
        foreach (config('itsm.permission_catalog') as $group => $items) {
            foreach ($items as $key => $label) {
                if (in_array($key, $hidden, true)) continue;
                $allowed = $user->hasPermission($key);
                $override = $user->permissionOverride($key);
                $source = $override !== '' && ! ($allowed && $user->isRole('admin') && $override === 'deny') ? 'individual' : ($allowed ? 'role' : '');
                $groups[$group][] = [$label, $allowed, $source];
            }
        }

        return $groups;
    }

    public function edit(User $user)
    {
        $this->guardTarget($user);
        return view('admin.users.form', $this->lookups() + ['user' => $user]);
    }

    public function update(Request $r, User $user)
    {
        $this->guardTarget($user);
        $self = $user->id === auth()->id();
        if ($self && $this->actorIsAdmin()) {
            // A System Administrator may change their other roles, but can never drop the System Administrator role.
            $adminId = Role::where('slug', 'admin')->value('id');
            $r->merge(['role_ids' => array_values(array_unique(array_merge((array) $r->input('role_ids', []), [$adminId])))]);
        } elseif ($self) {
            // Everyone else keeps their own roles as they are.
            $r->merge(['role_ids' => $user->roles->pluck('id')->all()]);
        }
        $login = $this->isLoginType($r);
        if ($self && ! $login) {
            throw ValidationException::withMessages(['user_type' => 'You cannot change your own account to a Staff Group.']);
        }
        $d = $r->validate($this->rules($user, $login) + ($login ? [
            'password' => array_merge([$user->password ? 'nullable' : 'required', 'confirmed'], $this->passwordRule()),
        ] : []), $this->messages());
        if ($login) $this->guardRoleIds($d['role_ids']);
        $d['email'] = filled($d['email'] ?? null) ? $d['email'] : null;
        $d['whatsapp'] = filled($d['whatsapp'] ?? null) ? $d['whatsapp'] : null;
        if (! $login) {
            // A Staff Group record has no sign-in: drop password and roles.
            $d['password'] = null;
            $d['role_ids'] = [];
        }
        if (! $login) {
            // nothing to keep
        } elseif (blank($d['password'] ?? null)) {
            unset($d['password']);
        } else {
            $d['password_changed_at'] = now();
        }
        $d['is_active'] = $login ? $r->boolean('is_active') : true;
        $d['is_department_head'] = $r->boolean('is_department_head');
        $d['show_in_attendance'] = $login && $r->boolean('show_in_attendance');

        // Nobody can deactivate their own account.
        if ($self) {
            $d['is_active'] = true;
        }
        $roleIds = array_map('intval', $d['role_ids']);
        unset($d['role_ids']);
        $oldRoleIds = $user->roles->pluck('id')->all();

        $old = $user->only(array_keys(collect($d)->except('password', 'password_changed_at')->all()));
        $user->update($d);
        $user->roles()->sync($roleIds);
        if ($r->boolean('unlock')) {
            $user->update(['locked_until' => null, 'failed_logins' => 0]);
        }
        AuditLog::record('user.updated', $user, $old + ['role_ids' => $oldRoleIds], collect($d)->except('password', 'password_changed_at')->all() + ['role_ids' => $roleIds]);
        return redirect()->route('admin.users.show', $user)->with('ok', 'User updated.');
    }

    /** Delete a user (System Administrator only). Refused for yourself and for anyone who already has records. */
    public function destroy(User $user)
    {
        $this->guardTarget($user);
        if ($user->id === auth()->id()) {
            return back()->with('error', 'You cannot delete your own account.');
        }
        $blockers = $this->deleteBlockers($user);
        if ($blockers) {
            return back()->with('error', $user->name.' has '.implode(', ', $blockers).' and cannot be deleted. Disable the account instead (untick Active).');
        }

        $snapshot = $user->only(['name', 'email', 'employee_id', 'department_id', 'designation_id', 'location_id', 'is_active']) + ['role_ids' => $user->roles->pluck('id')->all()];
        try {
            DB::transaction(function () use ($user, $snapshot) {
                DB::table('notifications')->where('notifiable_type', $user->getMorphClass())->where('notifiable_id', $user->id)->delete();
                AuditLog::record('user.deleted', $user, $snapshot, null);
                $user->roles()->detach();
                $user->delete();
            });
        } catch (QueryException $e) {
            // Something we do not know about still points at this user.
            return back()->with('error', $user->name.' is still referenced by other records and cannot be deleted. Disable the account instead (untick Active).');
        }
        if ($user->avatar_path) {
            Storage::disk('local')->delete($user->avatar_path);
        }

        return redirect()->route('admin.users.index')->with('ok', $user->name.' was deleted.');
    }

    /**
     * What stops this user from being deleted: any history that would be left without its person.
     * Login history, the audit log and request history keep their rows (the user link is simply cleared).
     *
     * @return string[]  e.g. ['requests', 'inventory records']
     */
    protected function deleteBlockers(User $user): array
    {
        $uses = [
            'requests' => [['tickets', ['requester_id', 'created_by', 'assigned_to', 'closed_by', 'updated_by']]],
            'request assignments' => [['ticket_assignments', ['employee_id', 'assigned_by']], ['ticket_assignment_log', ['assigned_to', 'assigned_from', 'assigned_by']]],
            'work updates' => [['ticket_work_updates', ['user_id']]],
            'comments or notes' => [['ticket_comments', ['user_id']], ['ticket_internal_notes', ['user_id']]],
            'attachments' => [['ticket_attachments', ['uploaded_by']]],
            'inventory records' => [['inv_movements', ['holder_user_id', 'created_by']]],
        ];
        $found = [];
        foreach ($uses as $label => $tables) {
            foreach ($tables as [$table, $columns]) {
                if (! Schema::hasTable($table)) continue;
                $columns = array_values(array_filter($columns, fn ($c) => Schema::hasColumn($table, $c)));
                if (! $columns) continue;
                $q = DB::table($table)->where(function ($w) use ($columns, $user) {
                    foreach ($columns as $c) $w->orWhere($c, $user->id);
                });
                if ($q->exists()) {
                    $found[] = $label;
                    break;
                }
            }
        }

        return $found;
    }

    /** Individual permissions (Inherit / Allow / Deny per permission). Only users who can manage roles may change them. */
    protected function saveOverrides(Request $r, User $user, bool $self = false): bool
    {
        if (! auth()->user()->can('role.update') || $self || $user->isRole('admin') || ! $r->has('perm_form')) {
            return false;
        }
        $valid = collect(config('itsm.permission_catalog'))->map(fn ($g) => array_keys($g))->flatten()->all();
        $input = (array) $r->input('perm', []);
        $allow = [];
        $deny = [];
        foreach ($valid as $key) {
            $v = $input[$key] ?? '';
            // Only a System Administrator may hand out role/settings/audit management to a single user
            if ($v === 'allow' && ! $this->actorIsAdmin() && in_array($key, config('itsm.privileged_permissions', []), true)) continue;
            if ($v === 'allow') $allow[] = $key;
            if ($v === 'deny') $deny[] = $key;
        }
        // Allowing a sidebar menu (or anything with prerequisites) also allows what it needs, unless that was denied on purpose.
        $requires = config('itsm.permission_requires', []);
        for ($i = 0; $i < count($allow); $i++) {
            foreach ($requires[$allow[$i]] ?? [] as $dep) {
                if (! in_array($dep, $allow, true) && ! in_array($dep, $deny, true)) $allow[] = $dep;
            }
        }
        $user->forceFill(['extra_permissions' => $allow ?: null, 'denied_permissions' => $deny ?: null])->save();

        return true;
    }

    /** Every field is mandatory when creating a user; when editing, older users may have blanks. */
    protected function isLoginType(Request $r): bool
    {
        // a request without a type is a Management user (as before)
        $r->merge(['user_type' => $r->input('user_type') ?: 'management']);

        return $r->input('user_type', 'management') === 'management';
    }

    protected function rules(?User $user = null, bool $login = true): array
    {
        $req = $user ? 'nullable' : 'required';
        // Staff Group 1 / 2: email and WhatsApp are optional and nobody signs in, so no roles.
        $contact = $login ? $req : 'nullable';

        return [
            'user_type' => ['required', Rule::in(array_keys(User::TYPES))],
            'name' => 'required|string|max:150',
            'email' => [$login ? 'required' : 'nullable', 'email', Rule::unique('users', 'email')->ignore($user?->id)],
            'employee_id' => [$req, 'string', 'max:30', Rule::unique('users', 'employee_id')->ignore($user?->id)],
            'whatsapp' => [$contact, 'string', 'max:30', 'regex:/^\+?[0-9][0-9\s\-]{6,19}$/'],
            'role_ids' => $login ? 'required|array|min:1' : 'nullable|array',
            'role_ids.*' => 'exists:roles,id',
            'department_id' => [$req, 'exists:departments,id'],
            'designation_id' => [$req, 'exists:designations,id'],
            'location_id' => [$req, 'exists:locations,id'],
        ];
    }

    protected function messages(): array
    {
        return [
            'whatsapp.regex' => 'Enter a valid WhatsApp number, e.g. +8801XXXXXXXXX.',
            'role_ids.required' => 'Select at least one role.',
            'role_ids.min' => 'Select at least one role.',
        ];
    }

    // ---- System Administrator protection (IT Admin can manage users, but not System Administrators) ----

    protected function actorIsAdmin(): bool
    {
        return auth()->user()->isRole('admin');
    }

    /** Roles the current user may hand out (System Administrator is hidden from everyone else). */
    protected function assignableRoles()
    {
        return Role::orderBy('name')->get()
            ->when(! $this->actorIsAdmin(), fn ($c) => $c->reject(fn ($role) => $this->isPrivileged($role)))->values();
    }

    /** The System Administrator role, or any role carrying a privileged permission (role/settings/audit management). */
    protected function isPrivileged(Role $role): bool
    {
        return $role->slug === 'admin'
            || count(array_intersect($role->permissions ?? [], config('itsm.privileged_permissions', []))) > 0;
    }

    protected function privilegedRoleIds(): array
    {
        return Role::get()->filter(fn ($r) => $this->isPrivileged($r))->pluck('id')->all();
    }

    protected function guardTarget(User $user): void
    {
        abort_if(! $this->actorIsAdmin() && $user->roles->contains(fn ($r) => $this->isPrivileged($r)), 403, 'Only a System Administrator can manage this account.');
    }

    protected function guardRoleIds(array $ids): void
    {
        $blocked = Role::whereIn('id', $ids)->get()->contains(fn ($role) => $this->isPrivileged($role));
        if (! $this->actorIsAdmin() && $blocked) {
            throw ValidationException::withMessages(['role_ids' => 'You are not allowed to assign that role.']);
        }
    }

    protected function passwordRule(): array
    {
        return ['string', 'max:255'];
    }

    protected function lookups(): array
    {
        return [
            'roles' => $this->assignableRoles(),
            'departments' => Department::orderBy('name')->get(),
            'designations' => Designation::orderBy('name')->get(),
            'locations' => Location::orderBy('name')->get(),
        ];
    }
}
