<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Order;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminUserDeletionTest extends TestCase
{
    use RefreshDatabase;

    private function role(string $slug): Role
    {
        return Role::firstOrCreate(['slug' => $slug], ['name' => str($slug)->headline()]);
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->roles()->attach($this->role('administrator'));

        return $admin;
    }

    private function spamUser(): User
    {
        $user = User::factory()->create(['name' => 'NARETGR473204NERTHRRTH', 'email' => 'ingebert552253@nolettersbox.com']);
        $user->roles()->attach($this->role('customer'));

        return $user;
    }

    public function test_admin_sees_delete_button_for_customers_only(): void
    {
        $admin = $this->admin();
        $spam = $this->spamUser();

        $this->actingAs($admin)->get('/admin/users')
            ->assertOk()
            ->assertSee(route('admin.users.destroy', $spam), false)
            ->assertDontSee(route('admin.users.destroy', $admin), false);
    }

    public function test_admin_deletes_a_spam_user_with_audit_trail(): void
    {
        $admin = $this->admin();
        $spam = $this->spamUser();

        $this->actingAs($admin)
            ->from('/admin/users')
            ->delete("/admin/users/{$spam->id}")
            ->assertRedirect('/admin/users')
            ->assertSessionHas('status', 'User deleted.');

        $this->assertDatabaseMissing('users', ['id' => $spam->id]);
        $this->assertDatabaseMissing('role_user', ['user_id' => $spam->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'user.deleted',
            'user_id' => $admin->id,
            'entity_type' => User::class,
            'entity_id' => $spam->id,
        ]);
        $this->assertStringContainsString('nolettersbox.com', (string) json_encode(AuditLog::where('action', 'user.deleted')->first()->old_values));
    }

    public function test_non_admin_is_forbidden_from_deleting_users(): void
    {
        $customer = User::factory()->create();
        $customer->roles()->attach($this->role('customer'));
        $target = $this->spamUser();

        $this->actingAs($customer)->delete("/admin/users/{$target->id}")->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $target->id]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $target = $this->spamUser();

        $this->delete("/admin/users/{$target->id}")->assertRedirect('/login');

        $this->assertDatabaseHas('users', ['id' => $target->id]);
    }

    public function test_admin_cannot_delete_their_own_account(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->delete("/admin/users/{$admin->id}")->assertStatus(422);

        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_admin_cannot_delete_another_administrator(): void
    {
        $admin = $this->admin();
        $otherAdmin = $this->admin();

        $this->actingAs($admin)->delete("/admin/users/{$otherAdmin->id}")->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $otherAdmin->id]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'user.deleted']);
    }

    public function test_user_with_orders_is_kept_and_admin_is_told_to_suspend(): void
    {
        $admin = $this->admin();
        $buyer = $this->spamUser();
        $order = Order::create(['number' => 'DM-DEL-1', 'user_id' => $buyer->id, 'currency' => 'USD', 'subtotal' => 25, 'total' => 25, 'payment_status' => 'paid', 'status' => 'completed']);

        $this->actingAs($admin)
            ->from('/admin/users')
            ->delete("/admin/users/{$buyer->id}")
            ->assertRedirect('/admin/users')
            ->assertSessionHasErrors('user');

        $this->assertDatabaseHas('users', ['id' => $buyer->id]);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'user_id' => $buyer->id]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'user.deleted']);

        $this->actingAs($admin)->get('/admin/users')->assertSee('cannot be deleted', false);
    }
}
