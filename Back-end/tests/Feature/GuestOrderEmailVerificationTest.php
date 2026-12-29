<?php

namespace Tests\Feature;

use App\Mail\GuestOrderVerificationCodeMail;
use App\Mail\OrderPlacedMail;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class GuestOrderEmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_must_verify_email_before_order_is_created(): void
    {
        Mail::fake();

        $product = Product::create([
            'product_name' => 'Rice',
            'description' => 'Premium rice',
            'price' => 500,
            'category' => 'Rice',
            'stock' => 10,
        ]);

        $this->postJson('/api/guest-orders/verification/send', [
            'guest_email' => 'guest@example.com',
        ])->assertOk()
            ->assertJsonPath('success', true);

        $code = null;
        Mail::assertSent(
            GuestOrderVerificationCodeMail::class,
            function (GuestOrderVerificationCodeMail $mail) use (&$code) {
                $code = $mail->code;

                return true;
            }
        );

        self::assertNotNull($code);

        $orderData = [
            'guest_email' => 'guest@example.com',
            'verification_code' => '000000',
            'guest_phone' => '0123456789',
            'delivery_address' => 'Dhaka',
            'delivery_date' => now()->addDays(2)->toDateString(),
            'delivery_time' => '09:00-12:00',
            'items' => [
                [
                    'product_id' => $product->id,
                    'variant_id' => null,
                    'quantity' => 1,
                ],
            ],
        ];

        $this->postJson('/api/guest-orders', $orderData)
            ->assertUnprocessable();

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock' => 10,
        ]);

        $orderData['verification_code'] = $code;

        $this->postJson('/api/guest-orders', $orderData)
            ->assertCreated()
            ->assertJsonPath('success', true);

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseMissing('guest_order_email_verifications', [
            'email' => 'guest@example.com',
        ]);

        Mail::assertSent(OrderPlacedMail::class);
    }
}
