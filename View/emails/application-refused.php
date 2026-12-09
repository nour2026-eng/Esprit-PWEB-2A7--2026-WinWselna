<?php
/**
 * View/emails/application-refused.php — Win Jobs: "your application was not selected" (sent when an admin refuses it).
 * Same design as reset-code.php: inline styles and tables only (email clients ignore style sheets).
 * Expects: $firstName, $offerTitle, $projectTitle, $governorate, $contract, $salary (?float), $appliedAt, $offerUrl, $spaceUrl, $jobsUrl
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="color-scheme" content="light only">
<title>About your application</title>
</head>
<body style="margin:0;padding:0;background:#F7F1E8;font-family:'Segoe UI',Inter,Arial,sans-serif;color:#33445C">
<div style="display:none;max-height:0;overflow:hidden">An answer about your application for "<?= e($offerTitle) ?>".</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F7F1E8">
  <tr><td align="center" style="padding:32px 14px">

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px;background:#FFFFFF;border-radius:20px;overflow:hidden;box-shadow:0 10px 30px rgba(11,37,69,.08)">
      <!-- header -->
      <tr><td style="background:#0B2545;padding:26px 32px">
        <div style="font-family:Poppins,'Segoe UI',Arial,sans-serif;font-weight:800;font-size:24px;letter-spacing:.02em;color:#FFFFFF">WIN WSELNA<span style="color:#E70013">?</span></div>
        <div style="font-size:12px;color:#9FB3C8;letter-spacing:.04em">The state in your pocket · الدولة في جيبك</div>
      </td></tr>
      <tr><td style="height:4px;line-height:4px;font-size:0;background:#E70013;background-image:linear-gradient(90deg,#E70013 0%,#E70013 50%,#13A89E 50%,#13A89E 100%)">&nbsp;</td></tr>

      <!-- body -->
      <tr><td style="padding:34px 32px 10px">
        <div style="font-size:11px;font-weight:700;letter-spacing:.14em;text-transform:uppercase;color:#E70013">Win Jobs · Answer to your application</div>
        <h1 style="font-family:Poppins,'Segoe UI',Arial,sans-serif;font-size:24px;line-height:1.25;color:#0B2545;margin:8px 0 14px">Thank you for applying</h1>
        <p style="font-size:15px;line-height:1.6;margin:0 0 14px">Hello <b style="color:#0B2545"><?= e($firstName) ?></b>,</p>
        <p style="font-size:15px;line-height:1.6;margin:0 0 22px">Thank you for your interest and for the time you gave to your application sent on <b><?= e($appliedAt) ?></b>. After reviewing it, we are sorry to tell you that it was <b style="color:#C3001A">not selected</b> for this offer:</p>

        <!-- the offer -->
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F7F1E8;border-radius:14px;border:1px solid #E6DDCF">
          <tr><td style="padding:18px 20px">
            <div style="font-family:Poppins,'Segoe UI',Arial,sans-serif;font-size:18px;font-weight:700;color:#0B2545;margin:0 0 4px"><?= e($offerTitle) ?></div>
            <div style="font-size:13.5px;color:#6B7A8F"><?= e($projectTitle) ?> · <?= e($governorate) ?> · <?= e($contract) ?></div>
          </td></tr>
        </table>

        <p style="font-size:15px;line-height:1.6;margin:22px 0 22px">This decision is not a judgement on your value: many people applied and the number of positions is limited. Public projects publish new jobs regularly — we encourage you to apply again.</p>

        <table role="presentation" cellpadding="0" cellspacing="0" border="0" align="center" style="margin:0 auto 26px">
          <tr><td style="border-radius:999px;background:#0B2545"><a href="<?= e($jobsUrl) ?>" style="display:inline-block;padding:13px 26px;font-size:14px;font-weight:700;color:#FFFFFF;text-decoration:none;border-radius:999px">See the open job offers</a></td></tr>
        </table>

        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#E3F6F4;border-radius:14px">
          <tr><td style="padding:14px 18px;font-size:13.5px;line-height:1.55;color:#0B7D75">
            <b>Tip:</b> a clear one-page CV and a motivation that explains why you fit <i>this</i> job make a big difference. You can follow all your applications in <a href="<?= e($spaceUrl) ?>" style="color:#0B7D75;font-weight:700">My space</a>.
          </td></tr>
        </table>
      </td></tr>

      <!-- signature -->
      <tr><td style="padding:22px 32px 30px">
        <p style="font-size:14px;line-height:1.6;margin:0">We wish you the best for the next one,<br><b style="color:#0B2545">The Win Wselna? team</b><br><span style="color:#6B7A8F">Aura Nova · Esprit School of Engineering</span></p>
      </td></tr>

      <!-- footer -->
      <tr><td style="background:#0B2545;padding:18px 32px;text-align:center">
        <p style="margin:0;font-size:12px;line-height:1.6;color:#9FB3C8">News · Projects · Reclamations · Transport · Events · Jobs<br>
        <a href="mailto:contact@winwselna.tn" style="color:#FFFFFF;text-decoration:none">contact@winwselna.tn</a> · 80 100 100</p>
      </td></tr>
    </table>

    <p style="max-width:560px;margin:16px auto 0;font-size:11.5px;line-height:1.5;color:#8A97A8;text-align:center">You receive this automatic email because you applied to a job offer on Win Wselna? (<a href="<?= e($offerUrl) ?>" style="color:#8A97A8">see the offer</a>). Please do not reply to it.</p>
  </td></tr>
</table>
</body>
</html>
