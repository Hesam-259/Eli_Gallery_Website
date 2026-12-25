<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.admin')]
#[Title('مدیران و نقش‌ها')]
class Staff extends Component
{
    use AuthorizesAdmin;

    public bool $showForm = false;

    public ?int $editingId = null;

    public array $form = [];

    public ?int $editingRoleId = null;

    public array $rolePermissions = [];

    public string $roleName = '';

    public function create(): void
    {
        $this->authorizeAdmin('staff.manage');
        $this->resetErrorBag();
        $this->editingId = null;
        $this->form = ['name' => '', 'email' => '', 'mobile' => '', 'role_id' => '', 'is_active' => true, 'password' => ''];
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $this->authorizeAdmin('staff.manage');
        $this->resetErrorBag();
        $admin = User::where('is_admin', true)->findOrFail($id);
        $this->editingId = $admin->id;
        $this->form = ['name' => $admin->name, 'email' => $admin->email, 'mobile' => $admin->mobile, 'role_id' => $admin->role_id, 'is_active' => $admin->is_active, 'password' => ''];
        $this->showForm = true;
    }

    public function save(AuditService $audit): void
    {
        $this->authorizeAdmin('staff.manage');
        $this->resetErrorBag();
        $data = $this->validate([
            'form.name' => ['required', 'string', 'max:100'],
            'form.email' => ['required', 'email', 'max:190', 'unique:users,email'.($this->editingId ? ','.$this->editingId : '')],
            'form.mobile' => ['nullable', 'string', 'max:20'],
            'form.role_id' => ['required', 'integer', 'exists:roles,id'],
            'form.password' => [$this->editingId ? 'nullable' : 'required', 'string', 'min:10'],
            'form.is_active' => ['boolean'],
        ], ['form.password.min' => 'رمز عبور باید حداقل ۱۰ کاراکتر باشد.', 'form.password.required' => 'رمز عبور را وارد کنید.']);
        $role = Role::findOrFail($data['form']['role_id']);
        if ($this->editingId && $this->editingId === auth()->id() && $role->slug !== 'super-admin') {
            $this->addError('form.role_id', 'نمی‌توانید نقش مدیر ارشد را از حساب خودتان بردارید.');

            return;
        }
        $payload = [
            'name' => $data['form']['name'], 'email' => $data['form']['email'], 'mobile' => $data['form']['mobile'] ?: null,
            'role_id' => $role->id, 'is_active' => (bool) ($this->form['is_active'] ?? false), 'is_admin' => true,
        ];
        if (! empty($data['form']['password'])) {
            $payload['password'] = $data['form']['password'];
        }
        if ($this->editingId) {
            $admin = User::where('is_admin', true)->findOrFail($this->editingId);
            if ($admin->id === auth()->id() && empty($this->form['is_active'])) {
                $this->addError('form.is_active', 'نمی‌توانید حساب خودتان را غیرفعال کنید.');

                return;
            }
            $admin->update($payload);
        } else {
            $admin = User::create($payload + ['email_verified_at' => now()]);
        }
        $audit->log('admin.save', 'User', $admin->id, ['email' => $admin->email, 'role' => $role->slug]);
        $this->showForm = false;
        $this->dispatch('toast', message: 'حساب مدیر ذخیره شد.', type: 'success');
    }

    public function toggleActive(int $id, AuditService $audit): void
    {
        $this->authorizeAdmin('staff.manage');
        $admin = User::where('is_admin', true)->findOrFail($id);
        if ($admin->id === auth()->id()) {
            $this->dispatch('toast', message: 'نمی‌توانید حساب خودتان را غیرفعال کنید.', type: 'error');

            return;
        }
        $admin->update(['is_active' => ! $admin->is_active]);
        if (! $admin->is_active) {
            DB::table('sessions')->where('user_id', $admin->id)->delete();
        }
        $audit->log('admin.toggle_active', 'User', $admin->id, ['is_active' => $admin->is_active]);
    }

    public function editRole(int $id): void
    {
        $this->authorizeAdmin('staff.manage');
        $role = Role::with('permissions')->findOrFail($id);
        $this->editingRoleId = $role->id;
        $this->roleName = $role->name;
        $this->rolePermissions = $role->permissions->pluck('id')->all();
    }

    public function saveRole(AuditService $audit): void
    {
        $this->authorizeAdmin('staff.manage');
        if (! $this->editingRoleId) {
            return;
        }
        $role = Role::findOrFail($this->editingRoleId);
        if ($role->slug === 'super-admin') {
            $this->dispatch('toast', message: 'نقش مدیر ارشد همیشه همه دسترسی‌ها را دارد و قابل تغییر نیست.', type: 'error');

            return;
        }
        $this->validate(['rolePermissions' => ['array'], 'rolePermissions.*' => ['integer', 'exists:permissions,id']]);
        $role->permissions()->sync($this->rolePermissions);
        $audit->log('role.permissions', 'Role', $role->id, ['count' => count($this->rolePermissions)]);
        $this->dispatch('toast', message: 'دسترسی‌های نقش ذخیره شد.', type: 'success');
    }

    public function render()
    {
        $this->authorizeAdmin('staff.manage');
        $admins = User::where('is_admin', true)->with('role')->orderBy('id')->get();
        $roles = Role::withCount(['permissions', 'users'])->orderBy('id')->get();
        $permissions = Permission::orderBy('group')->orderBy('id')->get()->groupBy('group');
        $editingRole = $this->editingRoleId ? Role::find($this->editingRoleId) : null;

        return view('livewire.admin.staff', compact('admins', 'roles', 'permissions', 'editingRole'));
    }
}
