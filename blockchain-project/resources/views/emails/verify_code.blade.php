<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <title>验证码</title>
    <style>
        * {
            font-size: 16px;
            font-family: -apple-system, "Microsoft YaHei", "PingFang SC", "Helvetica Neue", Arial, sans-serif;
            color: #333;
        }
        .container {
            max-width: 480px;
            margin: 30px auto;
            padding: 24px;
            border: 1px solid #eee;
            border-radius: 8px;
        }
        .code {
            display: inline-block;
            font-size: 28px;
            font-weight: bold;
            color: #ff4d4f;
            letter-spacing: 6px;
            padding: 8px 16px;
            background: #fff2f0;
            border-radius: 6px;
            margin: 12px 0;
        }
        .tip {
            font-size: 13px;
            color: #999;
            margin-top: 16px;
        }
    </style>
</head>
<body>
<div class="container">
    <p>尊敬的用户，您好！</p>
    <p>您的邮箱验证码为：</p>
    <div class="code">{{ $code }}</div>
    <p>验证码 10 分钟内有效，请勿泄露给他人。</p>
    <p class="tip">如非本人操作，请忽略此邮件。</p>
</div>
</body>
</html>
