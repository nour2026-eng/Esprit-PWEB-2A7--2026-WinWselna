<?php
/**
 * View/emails/reset-code.php — HTML email "password reset code", in the site's colours.
 * Email clients ignore <style> sheets and external CSS: everything is inline and laid out with tables.
 * Expects: $firstName, $code (6 digits), $minutes
 */
$digits = str_split($code);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="color-scheme" content="light only">
<title>Your password reset code</title>
</head>
<body style="margin:0;padding:0;background:#F7F1E8;font-family:'Segoe UI',Inter,Arial,sans-serif;color:#33445C">
<div style="display:none;max-height:0;overflow:hidden">Your code is <?= e($code) ?>. It expires in <?= (int) $minutes ?> minutes.</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F7F1E8">
  <tr><td align="center" style="padding:32px 14px">

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px;background:#FFFFFF;border-radius:20px;overflow:hidden;box-shadow:0 10px 30px rgba(11,37,69,.08)">
      <!-- header -->
      <tr><td style="background:#0B2545;padding:26px 32px">
        <div style="font-family:Poppins,'Segoe UI',Arial,sans-serif;font-weight:800;font-size:24px;letter-spacing:.02em;color:#FFFFFF">WIN WSELNA<span style="color:#E70013">?</span></div>
        <div style="font-size:12px;color:#9FB3C8;letter-spacing:.04em">The state in your pocket · الدولة في جيبك</div>
      </td></tr>
      <!-- red / teal ribbon -->
      <tr><td style="height:4px;line-height:4px;font-size:0;background:#E70013;background-image:linear-gradient(90deg,#E70013 0%,#E70013 50%,#13A89E 50%,#13A89E 100%)">&nbsp;</td></tr>

      <!-- body -->
      <tr><td style="padding:34px 32px 10px">
        <div style="font-size:11px;font-weight:700;letter-spacing:.14em;text-transform:uppercase;color:#E70013">Account security</div>
        <h1 style="font-family:Poppins,'Segoe UI',Arial,sans-serif;font-size:24px;line-height:1.25;color:#0B2545;margin:8px 0 14px">Reset your password</h1>
        <p style="font-size:15px;line-height:1.6;margin:0 0 14px">Hello <b style="color:#0B2545"><?= e($firstName) ?></b>,</p>
        <p style="font-size:15px;line-height:1.6;margin:0 0 22px">We received a request to reset the password of your Win Wselna? account. Enter this code on the reset page:</p>

        <!-- the code -->
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" align="center" style="margin:0 auto 10px">
          <tr>
          <?php foreach ($digits as $i => $d): ?>
            <td style="padding:0 4px"><div style="width:46px;height:58px;line-height:58px;text-align:center;border-radius:12px;background:#F7F1E8;border:2px solid #E6DDCF;font-family:Poppins,'Segoe UI',Arial,sans-serif;font-size:28px;font-weight:800;color:#0B2545"><?= e($d) ?></div></td>
            <?php if ($i === 2): ?><td style="padding:0 4px;color:#9FB3C8;font-size:22px;font-weight:700">–</td><?php endif; ?>
          <?php endforeach; ?>
          </tr>
        </table>
        <p style="text-align:center;font-size:13px;color:#6B7A8F;margin:8px 0 26px">This code expires in <b style="color:#0B2545"><?= (int) $minutes ?> minutes</b> and can only be used once.</p>

        <!-- security notice -->
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#E3F6F4;border-radius:14px">
          <tr><td style="padding:14px 18px;font-size:13.5px;line-height:1.55;color:#0B7D75">
            <b>Didn't ask for this?</b> Ignore this email: your password will not change. Never share this code — our team will never ask you for it.
          </td></tr>
        </table>
      </td></tr>

      <!-- signature -->
      <tr><td style="padding:22px 32px 30px">
        <p style="font-size:14px;line-height:1.6;margin:0">Kind regards,<br><b style="color:#0B2545">The Win Wselna? team</b><br><span style="color:#6B7A8F">Aura Nova · Esprit School of Engineering</span></p>
      </td></tr>

      <!-- footer -->
      <tr><td style="background:#0B2545;padding:18px 32px;text-align:center">
        <p style="margin:0;font-size:12px;line-height:1.6;color:#9FB3C8">News · Projects · Reclamations · Transport · Events · Jobs<br>
        <a href="mailto:contact@winwselna.tn" style="color:#FFFFFF;text-decoration:none">contact@winwselna.tn</a> · 80 100 100</p>
      </td></tr>
    </table>

    <p style="max-width:560px;margin:16px auto 0;font-size:11.5px;line-height:1.5;color:#8A97A8;text-align:center">You receive this automatic email because a password reset was requested for your account on Win Wselna?. Please do not reply to it.</p>
  </td></tr>
</table>
</body>
</html>
