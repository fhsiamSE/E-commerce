<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order invoice #{{ $order->id }}</title>
</head>
<body style="margin:0;background:#f5f5f4;color:#292524;font-family:Arial,sans-serif;">
    <div style="max-width:680px;margin:32px auto;padding:0 16px;">
        <div style="overflow:hidden;border:1px solid #e7e5e4;border-radius:16px;background:#fff;">
            <div style="padding:28px 32px;background:#1c1917;color:#fff;">
                <p style="margin:0 0 8px;color:#d6d3d1;font-size:12px;letter-spacing:2px;text-transform:uppercase;">
                    Order invoice
                </p>
                <h1 style="margin:0;font-size:25px;">Thank you for your order</h1>
                <p style="margin:10px 0 0;color:#d6d3d1;">Order #{{ $order->id }}</p>
            </div>

            <div style="padding:28px 32px;">
                <p style="margin:0 0 20px;line-height:1.6;">
                    Hello {{ $order->user->name }}, your order has been received and is being processed.
                </p>

                <table role="presentation" style="width:100%;margin-bottom:24px;border-collapse:collapse;">
                    <tr>
                        <td style="padding:8px 0;color:#78716c;">Order date</td>
                        <td style="padding:8px 0;text-align:right;">{{ $order->created_at->format('M d, Y') }}</td>
                    </tr>
                    <tr>
                        <td style="padding:8px 0;color:#78716c;">Delivery date</td>
                        <td style="padding:8px 0;text-align:right;">{{ $order->delivery_date }}</td>
                    </tr>
                    <tr>
                        <td style="padding:8px 0;color:#78716c;">Delivery time</td>
                        <td style="padding:8px 0;text-align:right;">{{ $order->delivery_time }}</td>
                    </tr>
                    <tr>
                        <td style="padding:8px 0;color:#78716c;">Email</td>
                        <td style="padding:8px 0;text-align:right;">{{ $order->user->email }}</td>
                    </tr>
                    @if ($order->user->phone_number)
                        <tr>
                            <td style="padding:8px 0;color:#78716c;">Phone</td>
                            <td style="padding:8px 0;text-align:right;">{{ $order->user->phone_number }}</td>
                        </tr>
                    @endif
                    @if ($order->user->address)
                        <tr>
                            <td style="padding:8px 0;color:#78716c;">Delivery address</td>
                            <td style="padding:8px 0;text-align:right;">{{ $order->user->address }}</td>
                        </tr>
                    @endif
                </table>

                <table role="presentation" style="width:100%;border-collapse:collapse;">
                    <thead>
                        <tr style="border-top:1px solid #e7e5e4;border-bottom:1px solid #e7e5e4;">
                            <th style="padding:12px 4px;text-align:left;font-size:12px;color:#78716c;">ITEM</th>
                            <th style="padding:12px 4px;text-align:center;font-size:12px;color:#78716c;">QTY</th>
                            <th style="padding:12px 4px;text-align:right;font-size:12px;color:#78716c;">TOTAL</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($order->items as $item)
                            <tr style="border-bottom:1px solid #f5f5f4;">
                                <td style="padding:14px 4px;">
                                    <strong>{{ $item->product->product_name ?? $item->product->name ?? 'Product' }}</strong>
                                    @if ($item->variant?->size)
                                        <br><span style="color:#78716c;font-size:12px;">Size: {{ $item->variant->size }}</span>
                                    @endif
                                    <br><span style="color:#78716c;font-size:12px;">¥{{ number_format($item->price, 2) }} each</span>
                                </td>
                                <td style="padding:14px 4px;text-align:center;">{{ $item->quantity }}</td>
                                <td style="padding:14px 4px;text-align:right;">¥{{ number_format($item->price * $item->quantity, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <table role="presentation" style="width:100%;margin-top:20px;border-collapse:collapse;">
                    <tr>
                        <td style="padding:6px 0;color:#78716c;">Subtotal</td>
                        <td style="padding:6px 0;text-align:right;">¥{{ number_format($order->subtotal, 2) }}</td>
                    </tr>
                    <tr>
                        <td style="padding:6px 0;color:#78716c;">Shipping</td>
                        <td style="padding:6px 0;text-align:right;">¥{{ number_format($order->shipping, 2) }}</td>
                    </tr>
                    <tr>
                        <td style="padding:6px 0;color:#78716c;">Discount</td>
                        <td style="padding:6px 0;text-align:right;">-¥{{ number_format($order->discount, 2) }}</td>
                    </tr>
                    <tr>
                        <td style="padding:6px 0;color:#78716c;">Tax</td>
                        <td style="padding:6px 0;text-align:right;">¥{{ number_format($order->tax ?? 0, 2) }}</td>
                    </tr>
                    <tr>
                        <td style="padding:10px 0;border-top:1px solid #e7e5e4;font-size:18px;font-weight:bold;">Total</td>
                        <td style="padding:10px 0;border-top:1px solid #e7e5e4;text-align:right;font-size:18px;font-weight:bold;">¥{{ number_format($order->total, 2) }}</td>
                    </tr>
                </table>
            </div>

            <div style="padding:18px 32px;background:#fafaf9;color:#78716c;font-size:12px;">
                If you have questions about this order, please contact our support team.
            </div>
        </div>
    </div>
</body>
</html>
