<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    private function product(): Product
    {
        $product = Product::create([
            'product_name' => 'Rice',
            'price' => 500,
            'category' => 'Rice',
            'stock' => 10,
        ]);
        $product->variants()->create(['size' => '5kg', 'sku' => 'RICE-5', 'stock' => 10, 'price' => 500]);

        return $product;
    }

    public function test_only_admins_can_change_products(): void
    {
        $id = $this->product()->id;

        $this->postJson('/api/products', [])->assertUnauthorized();
        $this->putJson("/api/products/{$id}", [])->assertUnauthorized();
        $this->deleteJson("/api/products/{$id}")->assertUnauthorized();

        $this->actingAs(User::factory()->create(['role' => 'customer']), 'sanctum');
        $this->postJson('/api/products', [])->assertForbidden();
        $this->putJson("/api/products/{$id}", [])->assertForbidden();
        $this->deleteJson("/api/products/{$id}")->assertForbidden();
        $this->assertDatabaseHas('products', ['id' => $id]);

        $this->actingAs(User::factory()->create(['role' => 'admin']), 'sanctum');
        $this->putJson("/api/products/{$id}", [])->assertUnprocessable();
        $this->deleteJson("/api/products/{$id}")->assertOk();
        $this->assertDatabaseMissing('products', ['id' => $id]);
    }

    public function test_products_stay_publicly_viewable(): void
    {
        $id = $this->product()->id;

        foreach (['', '/new', '/popular', '/top-selling', "/{$id}"] as $path) {
            $this->getJson("/api/products{$path}")->assertOk();
        }
    }

    public function test_customer_order_ignores_discount_from_request(): void
    {
        Mail::fake();
        $user = User::factory()->create(['role' => 'customer']);
        $product = $this->product();
        Cart::create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'variant_id' => $product->variants()->first()->id,
            'quantity' => 1,
        ]);

        $this->actingAs($user, 'sanctum')->postJson('/api/orders', [
            'discount' => 999999,
            'delivery_date' => now()->addDays(2)->toDateString(),
            'delivery_time' => '09:00-12:00',
        ])->assertCreated();

        // 500 + 1000 delivery + 8% tax
        $this->assertDatabaseHas('orders', ['discount' => 0, 'total' => 1540]);
    }

    public function test_guest_order_ignores_discount_from_request(): void
    {
        Mail::fake();
        $product = $this->product();
        DB::table('guest_order_email_verifications')->insert([
            'email' => 'guest@example.com',
            'code_hash' => Hash::make('123456'),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(10),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson('/api/guest-orders', [
            'discount' => 999999,
            'guest_email' => 'guest@example.com',
            'verification_code' => '123456',
            'guest_phone' => '0123456789',
            'delivery_address' => 'Dhaka',
            'delivery_date' => now()->addDays(2)->toDateString(),
            'delivery_time' => '09:00-12:00',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertCreated();

        $this->assertDatabaseHas('orders', ['discount' => 0, 'total' => 1540]);
    }

    public function test_seeder_creates_admin_only_from_config_and_never_resets_password(): void
    {
        config(['app.seed_admin' => ['email' => null, 'password' => null]]);
        $this->app->detectEnvironment(fn () => 'production');
        (new UserSeeder)->run();
        $this->assertDatabaseCount('users', 0);

        config(['app.seed_admin' => ['email' => 'admin@example.com', 'password' => 'first-password']]);
        (new UserSeeder)->run();
        config(['app.seed_admin.password' => 'second-password']);
        (new UserSeeder)->run();

        $this->assertDatabaseCount('users', 1);
        $admin = User::where('role', 'admin')->sole();
        $this->assertTrue(Hash::check('first-password', $admin->password));
    }
}
