<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * FR-05: admin creates, edits and deactivates users and sets their role.
 */
class UserController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q'));
        $role = $request->query('role');
        $status = $request->query('status');

        $users = User::query()
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$search}%")
                ->orWhere('nrp_nip', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")))
            ->when(in_array($role, User::ROLES, true), fn ($q) => $q->where('role', $role))
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return view('admin.users.index', compact('users', 'search', 'role', 'status'));
    }

    public function create(): View
    {
        return view('admin.users.create', ['user' => new User(['role' => User::ROLE_STUDENT, 'locale' => 'id', 'is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $user = User::create($data);

        activity('user.created', $user, 'Created '.$user->role.' '.$user->name.' ('.$user->nrp_nip.')');

        return redirect()->route('admin.users.index')->with('status', __('User :name created.', ['name' => $user->name]));
    }

    public function edit(User $user): View
    {
        return view('admin.users.edit', compact('user'));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $this->validated($request, $user);

        if (empty($data['password'])) {
            unset($data['password']);
        }

        // An admin cannot remove their own admin role or lock themselves out.
        if ($user->is($request->user())) {
            $data['role'] = User::ROLE_ADMIN;
            $data['is_active'] = true;
        }

        $user->update($data);
        activity('user.updated', $user, 'Updated '.$user->name.' ('.$user->nrp_nip.')');

        return redirect()->route('admin.users.index')->with('status', __('User :name saved.', ['name' => $user->name]));
    }

    public function toggleActive(Request $request, User $user): RedirectResponse
    {
        abort_if($user->is($request->user()), 422, __('You cannot deactivate your own account.'));

        $user->update(['is_active' => ! $user->is_active]);
        activity($user->is_active ? 'user.activated' : 'user.deactivated', $user, ($user->is_active ? 'Activated ' : 'Deactivated ').$user->name);

        return back()->with('status', $user->is_active
            ? __(':name is active again.', ['name' => $user->name])
            : __(':name has been deactivated.', ['name' => $user->name]));
    }

    protected function validated(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'nrp_nip' => ['required', 'string', 'max:30', 'regex:/^[0-9A-Za-z.\-]+$/', Rule::unique('users')->ignore($user?->id)],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users')->ignore($user?->id)],
            'role' => ['required', Rule::in(User::ROLES)],
            'locale' => ['required', Rule::in(array_keys(config('moodie.locales')))],
            'password' => [$user ? 'nullable' : 'required', 'confirmed', Password::min(8)],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
