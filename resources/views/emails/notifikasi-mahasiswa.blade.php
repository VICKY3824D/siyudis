<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $judul }}</title>
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px; }
        .header { background-color: #4CAF50; color: white; padding: 20px; text-align: center; border-radius: 5px; }
        .content { background-color: #f9f9f9; padding: 20px; margin-top: 20px; border-radius: 5px; }
        .footer { margin-top: 20px; font-size: 12px; color: #777; text-align: center; }
    </style>
</head>
<body>
    <div class="header">
        <h2>{{ $judul }}</h2>
    </div>
    <div class="content">
        <p>{!! nl2br(e($pesan)) !!}</p>
        <p>Silakan masuk ke SIYUDIS untuk melihat detailnya.</p>
    </div>
    <div class="footer">
        <p>Email ini dikirim otomatis oleh SIYUDIS. Mohon tidak membalas email ini.</p>
    </div>
</body>
</html>
