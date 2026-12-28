<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>{{ $title }}</title>
</head>
<body style="margin:0;padding:0;background:#f2f4f8;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1e293b;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f2f4f8;padding:24px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;">
                <tr>
                    <td style="background:#0b1f3a;border-radius:12px 12px 0 0;padding:20px 28px;">
                        <table role="presentation" cellpadding="0" cellspacing="0">
                            <tr>
                                <td width="36" height="36" align="center" style="width:36px;height:36px;background:#234c85;border-radius:9px;color:#ffffff;font-size:18px;font-weight:800;line-height:36px;">P</td>
                                <td style="padding-left:12px;color:#ffffff;font-size:16px;font-weight:600;">{{ $appName }}</td>
                            </tr>
                        </table>
                    </td>
                </tr>
                <tr>
                    <td style="background:#ffffff;padding:28px;border:1px solid #e2e8f0;border-top:0;border-radius:0 0 12px 12px;">
                        <p style="margin:0 0 4px;font-size:14px;color:#64748b;">Merhaba {{ $name }},</p>
                        <h1 style="margin:0 0 16px;font-size:20px;line-height:1.3;color:#0b1f3a;">{{ $title }}</h1>

                        @foreach ($lines as $line)
                            <p style="margin:0 0 12px;font-size:15px;line-height:1.55;">{{ $line }}</p>
                        @endforeach

                        @if (! empty($buttonLabel) && ! empty($url))
                            <table role="presentation" cellpadding="0" cellspacing="0" style="margin:20px 0 8px;">
                                <tr>
                                    <td style="background:#234c85;border-radius:8px;">
                                        <a href="{{ $url }}" style="display:inline-block;padding:12px 22px;color:#ffffff;font-size:15px;font-weight:600;text-decoration:none;">{{ $buttonLabel }}</a>
                                    </td>
                                </tr>
                            </table>
                            <p style="margin:12px 0 0;font-size:12px;line-height:1.5;color:#64748b;">Düğme çalışmazsa bu adresi tarayıcınıza yapıştırın:<br><span style="word-break:break-all;">{{ $url }}</span></p>
                        @endif

                        @if (! empty($footnote))
                            <p style="margin:20px 0 0;padding-top:16px;border-top:1px solid #e2e8f0;font-size:13px;line-height:1.5;color:#64748b;">{{ $footnote }}</p>
                        @endif
                    </td>
                </tr>
                <tr>
                    <td style="padding:16px 8px;text-align:center;font-size:12px;line-height:1.5;color:#94a3b8;">
                        Bu e-posta {{ $appName }} tarafından otomatik gönderildi.
                        @if (! empty($showPreferences))
                            <br>Bildirim tercihlerinizi <a href="{{ $preferencesUrl }}" style="color:#64748b;">Hesabım</a> sayfasından değiştirebilirsiniz.
                        @endif
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
