<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'MUBAS Claims')</title>
</head>
<body style="margin: 0; padding: 0; background: #eef2fb; font-family: Arial, Helvetica, sans-serif; color: #374151; font-size: 15px; line-height: 1.6;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background: #eef2fb;">
        <tr>
            <td align="center" style="padding: 24px 12px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width: 520px; background: #ffffff; border-radius: 8px; overflow: hidden;">
                    <tr>
                        <td style="background: #1c1669; padding: 20px 28px; color: #ffffff; font-size: 18px; font-weight: bold; line-height: 1.3;">
                            MUBAS Claims
                            <div style="font-size: 12px; font-weight: normal; color: #cfd3f0;">Payment Claims System</div>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 28px;">
                            @yield('content')

                            @hasSection('actionUrl')
                                <p style="margin: 24px 0;">
                                    <a href="@yield('actionUrl')" style="display: inline-block; background: #1c1669; color: #ffffff; text-decoration: none; padding: 12px 24px; border-radius: 6px; font-weight: bold;">@yield('actionText')</a>
                                </p>
                                <p style="font-size: 12px; color: #6b7280; word-break: break-all;">
                                    If the button does not work, copy this link into your browser:<br>
                                    <a href="@yield('actionUrl')" style="color: #148bc2;">@yield('actionUrl')</a>
                                </p>
                            @endif

                            @yield('footnote')
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 16px 28px; background: #f6f7fb; font-size: 12px; color: #6b7280;">
                            Malawi University of Business and Applied Sciences (MUBAS)
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
