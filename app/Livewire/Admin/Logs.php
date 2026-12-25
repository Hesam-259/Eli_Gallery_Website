<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\AdminAuditLog;
use App\Models\LoginEvent;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.admin')]
#[Title('رویدادها و گزارش امنیتی')]
class Logs extends Component
{
    use AuthorizesAdmin, WithPagination;

    public function render()
    {
        $this->authorizeAdmin('logs.view');
        $audit = AdminAuditLog::with('user')->latest('id')->paginate(20, ['*'], 'audit_page');
        $logins = LoginEvent::with('user')->latest('id')->paginate(20, ['*'], 'login_page');

        return view('livewire.admin.logs', compact('audit', 'logins'));
    }
}
