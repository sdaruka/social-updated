<!DOCTYPE html>
<html>
<head>
    <title>Order Confirmation</title>
</head>
<body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333;">
    <div style="max-width: 600px; margin: 0 auto; padding: 20px;">
        <h2 style="color: #0d6efd;">Thank you for your purchase!</h2>
        
        <p>Hi {{ $order->user->name }},</p>
        
        <p>We have successfully received your payment for the <strong>{{ $order->plan->name }}</strong> plan.</p>
        
        <div style="background-color: #f8f9fa; padding: 15px; border-radius: 5px; margin: 20px 0;">
            <p style="margin: 0;"><strong>Order ID:</strong> #{{ $order->id }}</p>
            <p style="margin: 0;"><strong>Amount Paid:</strong> {{ $order->currency }} {{ number_format($order->amount, 2) }}</p>
            <p style="margin: 0;"><strong>Payment Method:</strong> {{ ucfirst($order->gateway) }}</p>
            <p style="margin: 0;"><strong>Date:</strong> {{ $order->created_at->format('M d, Y h:i A') }}</p>
        </div>

        <p>You can view your invoice directly on your dashboard.</p>
        
        <a href="{{ route('dashboard') }}" style="display: inline-block; background-color: #0d6efd; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;">Go to Dashboard</a>
        
        <p style="margin-top: 30px; font-size: 12px; color: #777;">
            If you have any questions, please contact our support team.<br>
            &copy; {{ date('Y') }} Social Bhumis. All rights reserved.
        </p>
    </div>
</body>
</html>
