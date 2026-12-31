<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Mail\GuestOrderVerificationCodeMail;
use App\Models\Cart;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Mail\OrderPlacedMail;
use App\Notifications\OrderPlacedNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class OrderController extends Controller
{
    private const DELIVERY_TIME_SLOTS = [
        '09:00-12:00',
        '09:00-21:00',
        '14:00-16:00',
        '16:00-18:00',
        '18:00-20:00',
        '19:00-21:00',
    ];

    private const FREE_SHIPPING_THRESHOLD = 10000;
    private const DELIVERY_FEE = 1000;

    // No promotions exist yet. Any future discount must be worked out here on
    // the server, never taken from the request.
    private const DISCOUNT = 0;

    /*
    |--------------------------------------------------------------------------
    | Get Logged-in User Orders
    |--------------------------------------------------------------------------
    */

    public function index(Request $request)
    {
        $user = $request->user();

        $orders = Order::with([
            'items.product.images',
            'items.variant',
        ])
            ->where('user_id', $user->id)
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Orders fetched successfully.',
            'data' => $orders,
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | Store Order
    |--------------------------------------------------------------------------
    */

    public function store(Request $request)
    {
        $user = $request->user();

        if (!$user) {
            return $this->storeGuest($request);
        }

        /*
        |--------------------------------------------------------------------------
        | Validate Request
        |--------------------------------------------------------------------------
        */

        $validated = $request->validate([
            'delivery_date' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:' . now()->addDays(2)->toDateString(),
            ],
            'delivery_time' => [
                'required',
                'string',
                'in:' . implode(',', self::DELIVERY_TIME_SLOTS),
            ],
        ]);


        /*
        |--------------------------------------------------------------------------
        | Start Database Transaction
        |--------------------------------------------------------------------------
        */

        DB::beginTransaction();

        try {

            /*
            |--------------------------------------------------------------------------
            | Get User Cart
            |--------------------------------------------------------------------------
            */

            $cartItems = Cart::with([
                'product',
                'variant',
            ])
                ->where('user_id', $user->id)
                ->get();


            /*
            |--------------------------------------------------------------------------
            | Check Cart
            |--------------------------------------------------------------------------
            */

            if ($cartItems->isEmpty()) {

                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'message' => 'Your cart is empty.',
                ], 400);
            }


            /*
            |--------------------------------------------------------------------------
            | Calculate Subtotal
            |--------------------------------------------------------------------------
            */

            $subtotal = 0;


            foreach ($cartItems as $item) {

                /*
                |--------------------------------------------------------------------------
                | Check Product
                |--------------------------------------------------------------------------
                */

                if (!$item->product) {

                    throw new \Exception(
                        "Product not found for cart item ID: {$item->id}"
                    );
                }


                /*
                |--------------------------------------------------------------------------
                | Check Variant
                |--------------------------------------------------------------------------
                */

                if ($item->variant_id && !$item->variant) {

                    throw new \Exception(
                        "Variant not found for cart item ID: {$item->id}"
                    );
                }


                /*
                |--------------------------------------------------------------------------
                | Get Price
                |--------------------------------------------------------------------------
                |
                | Variant price has priority.
                | If variant has no price, use product price.
                |
                */

                $price = $item->variant?->price
                    ?? $item->product->price;


                /*
                |--------------------------------------------------------------------------
                | Calculate Item Total
                |--------------------------------------------------------------------------
                */

                $subtotal += $price * $item->quantity;
            }


            /*
            |--------------------------------------------------------------------------
            | Shipping
            |--------------------------------------------------------------------------
            */

            $shipping = $this->calculateShipping($subtotal);


            /*
            |--------------------------------------------------------------------------
            | Discount
            |--------------------------------------------------------------------------
            */

            $discount = self::DISCOUNT;


            /*
            |--------------------------------------------------------------------------
            | Calculate Total
            |--------------------------------------------------------------------------
            */

            $tax = round($subtotal * 0.08, 2);
            $total = $subtotal + $shipping - $discount + $tax;


            /*
            |--------------------------------------------------------------------------
            | Prevent Negative Total
            |--------------------------------------------------------------------------
            */

            if ($total < 0) {
                $total = 0;
            }


            /*
            |--------------------------------------------------------------------------
            | Create Order
            |--------------------------------------------------------------------------
            */

            $order = Order::create([
                'user_id' => $user->id,
                'subtotal' => $subtotal,
                'shipping' => $shipping,
                'discount' => $discount,
                'tax' => $tax,
                'total' => $total,
                'delivery_date' => $validated['delivery_date'],
                'delivery_time' => $validated['delivery_time'],
                'status' => 'pending',
            ]);


            /*
            |--------------------------------------------------------------------------
            | Create Order Items + Update Stock
            |--------------------------------------------------------------------------
            */

            foreach ($cartItems as $item) {

                /*
                |--------------------------------------------------------------------------
                | Get Price
                |--------------------------------------------------------------------------
                */

                $price = $item->variant?->price
                    ?? $item->product->price;


                /*
                |--------------------------------------------------------------------------
                | Check Quantity
                |--------------------------------------------------------------------------
                */

                if ($item->quantity < 1) {

                    throw new \Exception(
                        "Invalid quantity for cart item ID: {$item->id}"
                    );
                }


                /*
                |--------------------------------------------------------------------------
                | Variant Product
                |--------------------------------------------------------------------------
                */

                if ($item->variant_id) {

                    /*
                    |--------------------------------------------------------------------------
                    | Lock Variant Row
                    |--------------------------------------------------------------------------
                    |
                    | Prevents two customers from buying the
                    | same last stock at the same time.
                    |
                    */

                    $variant = $item->product
                        ->variants()
                        ->where('id', $item->variant_id)
                        ->lockForUpdate()
                        ->first();


                    /*
                    |--------------------------------------------------------------------------
                    | Variant Not Found
                    |--------------------------------------------------------------------------
                    */

                    if (!$variant) {

                        throw new \Exception(
                            "Variant not found for product: {$item->product->id}"
                        );
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | Check Variant Stock
                    |--------------------------------------------------------------------------
                    */

                    if ($variant->stock < $item->quantity) {

                        throw new \Exception(
                            "Insufficient stock for SKU: {$variant->sku}. "
                            . "Available: {$variant->stock}, "
                            . "Requested: {$item->quantity}"
                        );
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | Decrease Variant Stock
                    |--------------------------------------------------------------------------
                    */

                    $variant->decrement(
                        'stock',
                        $item->quantity
                    );


                    /*
                    |--------------------------------------------------------------------------
                    | Decrease Product Stock
                    |--------------------------------------------------------------------------
                    */

                    $item->product->decrement(
                        'stock',
                        $item->quantity
                    );
                }


                /*
                |--------------------------------------------------------------------------
                | Product Without Variant
                |--------------------------------------------------------------------------
                */

                else {

                    /*
                    |--------------------------------------------------------------------------
                    | Lock Product Row
                    |--------------------------------------------------------------------------
                    */

                    $product = $item->product
                        ->newQuery()
                        ->where('id', $item->product_id)
                        ->lockForUpdate()
                        ->first();


                    /*
                    |--------------------------------------------------------------------------
                    | Check Product Stock
                    |--------------------------------------------------------------------------
                    */

                    if (!$product) {

                        throw new \Exception(
                            "Product not found: {$item->product_id}"
                        );
                    }


                    if ($product->stock < $item->quantity) {

                        throw new \Exception(
                            "Insufficient stock for product: "
                            . "{$product->name}. "
                            . "Available: {$product->stock}, "
                            . "Requested: {$item->quantity}"
                        );
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | Decrease Product Stock
                    |--------------------------------------------------------------------------
                    */

                    $product->decrement(
                        'stock',
                        $item->quantity
                    );
                }


                /*
                |--------------------------------------------------------------------------
                | Create Order Item
                |--------------------------------------------------------------------------
                */

                $order->items()->create([
                    'product_id' => $item->product_id,
                    'variant_id' => $item->variant_id,
                    'quantity' => $item->quantity,
                    'price' => $price,
                ]);


                /*
                |--------------------------------------------------------------------------
                | Update Sales Count
                |--------------------------------------------------------------------------
                |
                | Example:
                |
                | Current sales_count = 5
                | Customer buys quantity = 3
                |
                | New sales_count = 8
                |
                */

                $item->product->increment(
                    'sales_count',
                    $item->quantity
                );
            }


            /*
            |--------------------------------------------------------------------------
            | Empty User Cart
            |--------------------------------------------------------------------------
            */

            Cart::where('user_id', $user->id)
                ->delete();

            $order->load('user');
            $adminEmails = $this->notifyAdminsAboutOrder($order);

            /*
            |--------------------------------------------------------------------------
            | Commit Transaction
            |--------------------------------------------------------------------------
            */

            DB::commit();


            /*
            |--------------------------------------------------------------------------
            | Load Complete Order
            |--------------------------------------------------------------------------
            */

            $order->load([
                'user',
                'items.product.images',
                'items.variant',
            ]);

            $emailsSent = $this->sendOrderEmails($order, $adminEmails);

            /*
            |--------------------------------------------------------------------------
            | Return Success Response
            |--------------------------------------------------------------------------
            */

            return response()->json([
                'success' => true,
                'message' => 'Order placed successfully.',
                'email_notifications_sent' => $emailsSent,
                'data' => $order,
            ], 201);


        } catch (\Throwable $e) {

            /*
            |--------------------------------------------------------------------------
            | Rollback Transaction
            |--------------------------------------------------------------------------
            */

            DB::rollBack();


            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    public function sendGuestOrderVerificationCode(Request $request)
    {
        $validated = $request->validate([
            'guest_email' => 'required|email|max:255',
        ]);

        $email = strtolower(trim($validated['guest_email']));
        $code = (string) random_int(100000, 999999);
        $now = now();

        DB::table('guest_order_email_verifications')->updateOrInsert(
            ['email' => $email],
            [
                'code_hash' => Hash::make($code),
                'attempts' => 0,
                'expires_at' => $now->copy()->addMinutes(10),
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );

        try {
            Mail::to($email)->send(new GuestOrderVerificationCodeMail($email, $code));
        } catch (\Throwable $exception) {
            Log::error('Guest order verification email could not be sent.', [
                'exception' => $exception->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Could not send the verification code. Please try again.',
            ], 503);
        }

        return response()->json([
            'success' => true,
            'message' => 'A verification code has been sent to your email. It expires in 10 minutes.',
        ]);
    }

    public function storeGuest(Request $request)
    {
        $validated = $request->validate([
            'guest_email' => 'required|email|max:255',
            'verification_code' => 'required|digits:6',
            'guest_phone' => 'required|string|max:30',
            'delivery_address' => 'required|string|max:500',
            'delivery_date' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:' . now()->addDays(2)->toDateString(),
            ],
            'delivery_time' => [
                'required',
                'string',
                'in:' . implode(',', self::DELIVERY_TIME_SLOTS),
            ],
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.variant_id' => 'nullable|integer|exists:product_variants,id',
            'items.*.quantity' => 'required|integer|min:1',
        ]);

        DB::beginTransaction();

        try {
            $guestEmail = strtolower(trim($validated['guest_email']));
            $verification = DB::table('guest_order_email_verifications')
                ->where('email', $guestEmail)
                ->lockForUpdate()
                ->first();

            if (!$verification) {
                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'message' => 'Verify your email before placing the order.',
                ], 422);
            }

            if (now()->greaterThanOrEqualTo($verification->expires_at)) {
                DB::table('guest_order_email_verifications')
                    ->where('email', $guestEmail)
                    ->delete();
                DB::commit();

                return response()->json([
                    'success' => false,
                    'message' => 'The verification code has expired. Request a new code.',
                ], 422);
            }

            if (!Hash::check($validated['verification_code'], $verification->code_hash)) {
                $attempts = $verification->attempts + 1;

                if ($attempts >= 5) {
                    DB::table('guest_order_email_verifications')
                        ->where('email', $guestEmail)
                        ->delete();
                } else {
                    DB::table('guest_order_email_verifications')
                        ->where('email', $guestEmail)
                        ->update([
                            'attempts' => $attempts,
                            'updated_at' => now(),
                        ]);
                }

                DB::commit();

                return response()->json([
                    'success' => false,
                    'message' => $attempts >= 5
                        ? 'Too many incorrect codes. Request a new code.'
                        : 'The verification code is incorrect.',
                ], 422);
            }

            DB::table('guest_order_email_verifications')
                ->where('email', $guestEmail)
                ->delete();

            $guestUser = User::firstOrCreate(
                ['email' => $guestEmail],
                [
                    'name' => 'Guest',
                    'password' => bcrypt(Str::random(24)),
                    'email_verified_at' => now(),
                    'phone_number' => $validated['guest_phone'],
                    'address' => $validated['delivery_address'],
                ]
            );

            if (!$guestUser->email_verified_at) {
                $guestUser->update(['email_verified_at' => now()]);
            }

            if ($guestUser->phone_number !== $validated['guest_phone']) {
                $guestUser->update(['phone_number' => $validated['guest_phone']]);
            }

            if ($guestUser->address !== $validated['delivery_address']) {
                $guestUser->update(['address' => $validated['delivery_address']]);
            }

            $subtotal = 0;
            $cartItems = [];

            foreach ($validated['items'] as $itemData) {
                $product = Product::with('variants')->findOrFail($itemData['product_id']);
                $variant = null;

                if (!empty($itemData['variant_id'])) {
                    $variant = ProductVariant::where('id', $itemData['variant_id'])
                        ->where('product_id', $product->id)
                        ->firstOrFail();
                }

                $price = $variant?->price ?? $product->price;
                $quantity = (int) $itemData['quantity'];

                if ($variant) {
                    if ($variant->stock < $quantity) {
                        throw new \Exception("Insufficient stock for product: {$product->name}.");
                    }
                    $variant->decrement('stock', $quantity);
                    $product->decrement('stock', $quantity);
                } else {
                    if ($product->stock < $quantity) {
                        throw new \Exception("Insufficient stock for product: {$product->name}.");
                    }
                    $product->decrement('stock', $quantity);
                }

                $subtotal += $price * $quantity;
                $cartItems[] = ['product_id' => $product->id, 'variant_id' => $variant?->id, 'quantity' => $quantity, 'price' => $price];
            }

            $shipping = $this->calculateShipping($subtotal);
            $discount = self::DISCOUNT;
            $tax = round($subtotal * 0.08, 2);
            $total = max(0, $subtotal + $shipping - $discount + $tax);

            $order = Order::create([
                'user_id' => $guestUser->id,
                'subtotal' => $subtotal,
                'shipping' => $shipping,
                'discount' => $discount,
                'tax' => $tax,
                'total' => $total,
                'delivery_date' => $validated['delivery_date'],
                'delivery_time' => $validated['delivery_time'],
                'status' => 'pending',
            ]);

            foreach ($cartItems as $item) {
                $order->items()->create([
                    'product_id' => $item['product_id'],
                    'variant_id' => $item['variant_id'],
                    'quantity' => $item['quantity'],
                    'price' => $item['price'],
                ]);

                $product = Product::find($item['product_id']);
                if ($product) {
                    $product->increment('sales_count', $item['quantity']);
                }
            }

            $order->load('user');
            $adminEmails = $this->notifyAdminsAboutOrder($order);

            DB::commit();

            $order->load(['user', 'items.product.images', 'items.variant']);
            $emailsSent = $this->sendOrderEmails($order, $adminEmails);

            return response()->json([
                'success' => true,
                'message' => 'Guest order placed successfully.',
                'email_notifications_sent' => $emailsSent,
                'data' => $order,
            ], 201);
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    private function notifyAdminsAboutOrder(Order $order): array
    {
        $admins = User::where('role', 'admin')->get();

        $admins
            ->each(fn (User $admin) => $admin->notify(new OrderPlacedNotification($order)));

        return $admins->pluck('email')->filter()->all();
    }

    private function calculateShipping(float $subtotal): int
    {
        return $subtotal < self::FREE_SHIPPING_THRESHOLD
            ? self::DELIVERY_FEE
            : 0;
    }

    private function sendOrderEmails(Order $order, array $adminEmails): bool
    {
        $mailer = config('mail.default');

        if (
            $mailer === 'log' ||
            ($mailer === 'array' && !app()->environment('testing'))
        ) {
            Log::warning('Order invoice emails are not delivered by the configured mailer.', [
                'order_id' => $order->id,
                'mailer' => $mailer,
            ]);

            return false;
        }

        if (config('mail.admin_address')) {
            $adminEmails[] = config('mail.admin_address');
        }

        $recipients = collect([$order->user->email, ...$adminEmails])
            ->filter()
            ->unique()
            ->values();

        $allSent = true;

        foreach ($recipients as $recipient) {
            try {
                Mail::to($recipient)->send(new OrderPlacedMail($order));
            } catch (\Throwable $exception) {
                $allSent = false;

                Log::error('Order invoice email could not be sent.', [
                    'order_id' => $order->id,
                    'exception' => $exception->getMessage(),
                ]);
            }
        }

        return $allSent;
    }
}

