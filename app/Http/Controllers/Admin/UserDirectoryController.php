<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class UserDirectoryController extends Controller
{
    public function index(): View
    {
        $users = User::with('roles')->when(request('q'), fn ($query, $term) => $query->where(fn ($q) => $q->where('name', 'like', '%'.$term.'%')->orWhere('email', 'like', '%'.$term.'%')))->when(request('role'), fn ($query, $role) => $query->whereHas('roles', fn ($q) => $q->where('slug', $role)))->latest()->paginate(25)->withQueryString();

        return view('admin.users.index', compact('users'));
    }

    public function updateStatus(User $user): RedirectResponse
    {
        $data = request()->validate(['status' => ['required', 'in:active,suspended']]);
        abort_if($user->id === auth()->id(), 422, 'You cannot change your own status.');
        $old = $user->status;
        $user->update(['status' => $data['status']]);
        AuditLog::create(['user_id' => auth()->id(), 'action' => 'user.status_changed', 'entity_type' => User::class, 'entity_id' => $user->id, 'old_values' => ['status' => $old], 'new_values' => ['status' => $data['status']], 'ip_address' => request()->ip(), 'user_agent' => request()->userAgent()]);

        return back()->with('status', 'User status updated.');
    }

    /**
     * Permanently delete an account with no marketplace history, typically a spam sign-up.
     * Accounts that own orders, licenses, listings, payouts or disputes are refused so that history stays intact.
     */
    public function destroy(User $user): RedirectResponse
    {
        abort_if($user->id === auth()->id(), 422, 'You cannot delete your own account.');
        abort_if($user->hasRole('administrator'), 403, 'Administrators cannot be deleted.');
        if ($user->hasMarketplaceHistory()) {
            return back()->withErrors(['user' => "{$user->name} has marketplace history (orders, licenses, products, payouts, support or disputes) and cannot be deleted. Suspend the account instead."]);
        }
        $snapshot = ['name' => $user->name, 'email' => $user->email, 'status' => $user->status, 'roles' => $user->roles()->pluck('slug')->all(), 'created_at' => $user->created_at?->toIso8601String()];
        try {
            DB::transaction(function () use ($user): void {
                DB::table('notifications')->where('notifiable_type', User::class)->where('notifiable_id', $user->id)->delete();
                DB::table('sessions')->where('user_id', $user->id)->delete();
                $user->delete();
            });
        } catch (QueryException) {
            return back()->withErrors(['user' => "{$user->name} is still referenced by marketplace records and cannot be deleted. Suspend the account instead."]);
        }
        AuditLog::create(['user_id' => auth()->id(), 'action' => 'user.deleted', 'entity_type' => User::class, 'entity_id' => $user->id, 'old_values' => $snapshot, 'new_values' => null, 'ip_address' => request()->ip(), 'user_agent' => request()->userAgent()]);

        return back()->with('status', 'User deleted.');
    }
}
