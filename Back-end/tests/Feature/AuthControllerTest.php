<?php

namespace Tests\Feature;

use App\Mail\EmailVerificationCodeMail;
use App\Models\Country;
use App\Models\User;
use App\Models\Product;
use App\Models\Ad;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AuthControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_creates_a_user_with_valid_data(): void
    {
        Mail::fake();

        $response = $this->postJson('/api/register', [
            'name' => 'Ali',
            'email' => 'ali@example.com',
            'phone_number' => '0123456789',
            'address' => 'Dhaka',
            'password' => '12345678',
            'confirm_password' => '12345678',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('verification_required', true)
            ->assertJsonPath('verification_email_sent', true)
            ->assertJsonPath('email', 'ali@example.com');

        $this->assertDatabaseHas('users', [
            'email' => 'ali@example.com',
            'email_verified_at' => null,
        ]);

        Mail::assertSent(EmailVerificationCodeMail::class);
    }

    public function test_user_must_verify_email_before_login_and_can_verify_with_code(): void
    {
        Mail::fake();

        $this->postJson('/api/register', [
            'name' => 'Ali',
            'email' => 'ali@example.com',
            'phone_number' => '0123456789',
            'address' => 'Dhaka',
            'password' => '12345678',
            'confirm_password' => '12345678',
        ])->assertCreated();

        $code = null;
        Mail::assertSent(
            EmailVerificationCodeMail::class,
            function (EmailVerificationCodeMail $mail) use (&$code) {
                $code = $mail->code;

                return true;
            }
        );

        $this->postJson('/api/login', [
            'email' => 'ali@example.com',
            'password' => '12345678',
        ])->assertForbidden()
            ->assertJsonPath('email_not_verified', true);

        $this->postJson('/api/email/verification/verify', [
            'email' => 'ali@example.com',
            'code' => $code,
        ])->assertOk();

        $this->assertNotNull(
            User::where('email', 'ali@example.com')->first()->email_verified_at
        );

        $this->postJson('/api/login', [
            'email' => 'ali@example.com',
            'password' => '12345678',
        ])->assertOk()
            ->assertJsonStructure(['token']);
    }

    public function test_invalid_email_verification_code_does_not_verify_user(): void
    {
        Mail::fake();

        $this->postJson('/api/register', [
            'name' => 'Ali',
            'email' => 'ali@example.com',
            'phone_number' => '0123456789',
            'address' => 'Dhaka',
            'password' => '12345678',
            'confirm_password' => '12345678',
        ])->assertCreated();

        $this->postJson('/api/email/verification/verify', [
            'email' => 'ali@example.com',
            'code' => '000000',
        ])->assertUnprocessable();

        $this->assertNull(
            User::where('email', 'ali@example.com')->first()->email_verified_at
        );
    }

    public function test_products_are_filtered_by_category_slug(): void
    {
        Product::create([
            'product_name' => 'Men Shirt',
            'description' => 'A men product',
            'price' => 99.99,
            'category' => 'Men',
            'stock' => 10,
        ]);

        Product::create([
            'product_name' => 'Women Shirt',
            'description' => 'A women product',
            'price' => 129.99,
            'category' => 'Woman',
            'stock' => 10,
        ]);

        $response = $this->getJson('/api/products?category=men');

        $response->assertOk();
        $this->assertCount(1, $response->json('data.data'));
        $this->assertSame('Men Shirt', $response->json('data.data.0.product_name'));

        Product::create([
            'product_name' => 'Chicken Breast',
            'description' => 'Fresh chicken',
            'price' => 299.99,
            'category' => 'Chicken',
            'stock' => 10,
        ]);

        Product::create([
            'product_name' => 'Beef Steak',
            'description' => 'Fresh beef',
            'price' => 499.99,
            'category' => 'Beef',
            'stock' => 10,
        ]);

        $groupedResponse = $this->getJson('/api/products?category[]=chicken&category[]=beef&category[]=mutton');

        $groupedResponse->assertOk();
        $this->assertCount(2, $groupedResponse->json('data.data'));
    }

    public function test_admin_can_create_product_with_category_string_and_variants(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $country = Country::firstOrCreate(['code' => 'bd'], ['name' => 'Bangladesh']);

        $response = $this->actingAs($admin, 'sanctum')->postJson('/api/products', [
            'product_name' => 'Rice 5kg',
            'description' => 'Premium rice',
            'price' => 1200,
            'category' => 'Rice',
            'countries' => [$country->code],
            'stock' => 25,
            'variants' => [
                [
                    'size' => '5kg',
                    'sku' => 'RICE-5KG-001',
                    'stock' => 25,
                    'price' => 1200,
                ],
            ],
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('message', 'Product created successfully');

        $this->assertDatabaseHas('products', [
            'product_name' => 'Rice 5kg',
            'category' => 'Rice',
        ]);
    }

    public function test_admin_can_create_an_ad(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);
        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='
        );

        $response = $this->actingAs($admin, 'sanctum')->post('/api/admin/ads', [
            'image' => UploadedFile::fake()->createWithContent('banner.png', $png),
            'title' => 'Fresh deals',
            'subtitle' => 'Save on everyday essentials',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('message', 'Ad created successfully.');

        $this->assertDatabaseHas('ads', [
            'title' => 'Fresh deals',
            'subtitle' => 'Save on everyday essentials',
        ]);
    }

    public function test_admin_can_update_and_delete_an_ad(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);
        $ad = Ad::create([
            'image' => 'ads/old.png',
            'title' => 'Old title',
            'subtitle' => 'Old subtitle',
        ]);
        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='
        );

        $updateResponse = $this->actingAs($admin, 'sanctum')->post(
            "/api/admin/ads/{$ad->id}",
            [
                'image' => UploadedFile::fake()->createWithContent('updated.png', $png),
                'title' => 'New title',
                'subtitle' => 'New subtitle',
            ]
        );

        $updateResponse->assertOk();
        $this->assertDatabaseHas('ads', [
            'id' => $ad->id,
            'title' => 'New title',
        ]);

        $deleteResponse = $this->actingAs($admin, 'sanctum')->delete(
            "/api/admin/ads/{$ad->id}"
        );

        $deleteResponse->assertOk();
        $this->assertDatabaseMissing('ads', ['id' => $ad->id]);
    }
}
