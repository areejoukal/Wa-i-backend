<!DOCTYPE html>
<html dir="rtl" lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إعادة تعيين كلمة المرور</title>
    <style>
        body {
            font-family: 'Cairo', Tahoma, Arial, sans-serif;
            background-color: #2C4A4A;
            margin: 0;
            padding: 20px;
        }
        .container {
            max-width: 600px;
            margin: 0 auto;
            background: white;
            border-radius: 20px;
            padding: 40px;
            text-align: center;
        }
        h1 { color: #2C4A4A; margin-bottom: 20px; }
        p { color: #555; line-height: 1.6; margin-bottom: 20px; }
        .btn {
            background-color: #2C4A4A;
            color: white;
            padding: 12px 30px;
            text-decoration: none;
            border-radius: 25px;
            display: inline-block;
            margin: 20px 0;
        }
        .footer {
            font-size: 12px;
            color: #999;
            margin-top: 30px;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>🔐 وعي</h1>
        <h2>إعادة تعيين كلمة المرور</h2>
        <p>لقد تلقينا طلباً لإعادة تعيين كلمة المرور لحسابك. انقر على الرابط أدناه لإكمال العملية:</p>
        
        <a href="{{ env('APP_URL') }}/reset-password.html?token={{ $token }}&email={{ $email }}" class="btn">
            إعادة تعيين كلمة المرور
        </a>
        
        <p>إذا لم تطلب إعادة تعيين كلمة المرور، يرجى تجاهل هذا البريد الإلكتروني.</p>
        <p>هذا الرابط صالح لمدة 60 دقيقة فقط.</p>
        
        <div class="footer">
            <p>© 2026 وعي - جميع الحقوق محفوظة</p>
        </div>
    </div>
</body>
</html>