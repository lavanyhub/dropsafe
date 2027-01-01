<?php use DropSafe\Core\View; ?><!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title><?= View::e($subject) ?></title></head>
<body style="margin:0;background:#E9EDF2;font-family:Arial,sans-serif;color:#11131A">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:24px 12px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff">
<tr><td style="background:#11131A;color:#ffffff;padding:18px 28px;font-size:20px;font-weight:bold">nomara</td></tr>
<tr><td style="padding:32px 28px"><h1 style="margin:0 0 16px;font-size:26px;line-height:1.2"><?= View::e($subject) ?></h1>
<p style="font-size:16px;line-height:1.5;margin:0 0 20px">Hello <?= View::e($first) ?>,<br><br><?= View::e($text) ?></p>
<p style="margin:0 0 28px"><a href="<?= View::e($url) ?>" style="background:#2340D9;color:#ffffff;padding:14px 24px;font-size:16px;font-weight:bold;text-decoration:none;display:inline-block"><?= View::e($label) ?></a></p>
<?php if ($order !== null) : ?><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-top:2px solid #11131A;font-size:15px"><?php foreach ($lines as $l) : ?><tr><td style="padding:10px 0;border-bottom:1px solid #D9DDE4"><?= (int) $l['qty'] ?> × <?= View::e("{$l['name']}, {$l['colour']}") ?></td><td align="right" style="padding:10px 0;border-bottom:1px solid #D9DDE4"><?= View::inr((int) $l['unit_price'] * (int) $l['qty']) ?></td></tr><?php endforeach ?><tr><td style="padding:12px 0;font-weight:bold">Total</td><td align="right" style="padding:12px 0;font-weight:bold"><?= View::inr((int) $order['total']) ?></td></tr></table>
<?php endif ?><p style="font-size:13px;color:#565D6B;margin:20px 0 0"><?= $order !== null ? 'Order ' . View::e($order['public_id']) . '. ' : '' ?><?php if ($stop !== null) : ?><a href="<?= View::e($stop) ?>" style="color:#565D6B">Stop these emails</a><?php endif ?></p>
</td></tr></table></td></tr></table></body></html>
