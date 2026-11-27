<?php

namespace Tests\Feature\Api;

use App\Models\Order;
use App\Models\ShippingService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminOrderStatsApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_order_statistics(): void
    {
        $admin = User::create([
            'name' => 'Admin Toko',
            'email' => 'admin@example.com',
            'password' => 'password123',
            'role' => 'admin',
        ]);

        $customer = User::create([
            'name' => 'Pelanggan',
            'email' => 'customer@example.com',
            'password' => 'password123',
            'role' => 'customer',
        ]);

        $shipping = ShippingService::create([
            'courier' => 'JNE',
            'service' => 'REG',
            'eta' => '2-3 hari',
            'cost' => 20000,
            'is_active' => true,
        ]);

        Order::create([
            'code' => 'ORD-TEST-001',
            'user_id' => $customer->id,
            'shipping_service_id' => $shipping->id,
            'recipient_name' => 'Pelanggan',
            'phone' => '081234567890',
            'address' => 'Purwokerto',
            'shipping_courier' => 'JNE',
            'shipping_service' => 'REG',
            'shipping_eta' => '2-3 hari',
            'subtotal' => 200000,
            'shipping_cost' => 20000,
            'grand_total' => 220000,
            'status' => 'completed',
            'ordered_at' => now(),
        ]);

        Order::create([
            'code' => 'ORD-TEST-002',
            'user_id' => $customer->id,
            'shipping_service_id' => $shipping->id,
            'recipient_name' => 'Pelanggan',
            'phone' => '081234567890',
            'address' => 'Purwokerto',
            'shipping_courier' => 'JNE',
            'shipping_service' => 'REG',
            'shipping_eta' => '2-3 hari',
            'subtotal' => 100000,
            'shipping_cost' => 20000,
            'grand_total' => 120000,
            'status' => 'pending',
            'ordered_at' => now(),
        ]);

        Sanctum::actingAs($admin, ['admin']);

        $response = $this->getJson('/api/v1/admin/orders/stats');

        $response->assertOk()
            ->assertJsonPath('data.total_orders', 2)
            ->assertJsonPath('data.total_revenue', 220000)
            ->assertJsonPath('data.by_status.completed', 1)
            ->assertJsonPath('data.by_status.pending', 1);
    }

    public function test_customer_cannot_access_admin_order_statistics(): void
    {
        $customer = User::create([
            'name' => 'Pelanggan',
            'email' => 'customer@example.com',
            'password' => 'password123',
            'role' => 'customer',
        ]);

        Sanctum::actingAs($customer, ['customer']);

        $response = $this->getJson('/api/v1/admin/orders/stats');

        $response->assertForbidden();
    }
}
