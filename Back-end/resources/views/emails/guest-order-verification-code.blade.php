<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify your guest order email</title>
</head>
<body style="margin:0;background:#f5f5f4;color:#292524;font-family:Arial,sans-serif;">
    <div style="max-width:560px;margin:32px auto;padding:0 16px;">
        <div style="overflow:hidden;border:1px solid #e7e5e4;border-radius:16px;background:#fff;">
            <div style="padding:28px 32px;background:#1c1917;color:#fff;">
                <p style="margin:0 0 8px;color:#a7f3d0;font-size:12px;font-weight:bold;letter-spacing:2px;text-transform:uppercase;">
                    Sarima Super Mart
                </p>
                <h1 style="margin:0;font-size:24px;">Verify your order email</h1>
            </div>
            <div style="padding:28px 32px;">
                <p style="margin:0;line-height:1.6;">
                    Confirm that you can receive your order invoice at {{ $email }} by entering this code at checkout:
                </p>
                <div style="margin:24px 0;padding:18px;border-radius:12px;background:#ecfdf5;text-align:center;">
                    <span style="color:#047857;font-size:32px;font-weight:bold;letter-spacing:10px;">
                        {{ $code }}
                    </span>
                </div>
                <p style="margin:0;color:#78716c;font-size:14px;line-height:1.6;">
                    This code expires in 10 minutes. Your order will not be placed until your email is verified.
                </p>
            </div>
        </div>
    </div>
</body>
</html>
