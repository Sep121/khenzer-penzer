<?php

// Keep queued text and its original access tokens as the source for both MIME parts.
function storeEmailHtml(string $subject, string $plain, ?PHPMailer\PHPMailer\PHPMailer $mailer = null): string
{
    $font = "Vazir,Vazirmatn,'B Nazanin','B Yagut',Arial,sans-serif";
    $brand = h(opt("title"));
    $home = h(url());
    $regular = h(url("assets/Vazir-Regular.woff2"));
    $bold = h(url("assets/Vazir-Bold.woff2"));
    // Keep headings in Vazir even in clients that strip web fonts.
    $art = static function ($name, $label) use ($mailer) {
        $file = __DIR__ . "/../assets/mail-$name.png";
        $size = is_file($file) ? getimagesize($file) : false;
        if (!$mailer || !$size) return $label;
        $cid = "kp-$name@" . parse_url(url(), PHP_URL_HOST);
        if (!$mailer->addEmbeddedImage($file, $cid, "$name.png", "base64", "image/png")) return $label;
        $width = (int) round($size[0] / 3);
        return '<img src="cid:' . h($cid) . '" alt="' . $label . '" width="' . $width .
            '" style="max-width:100%;height:auto;vertical-align:middle;border:0">';
    };
    $wordmark = $brand === 'خنزر پنزر' ? $art('brand', $brand) : $brand;
    $heading = $subject === "تست ارسال" ? "test" : null;
    $button = static function ($path, $label) use ($font) {
        $href = h(url($path));
        return '<table role="presentation" dir="rtl" cellspacing="0" cellpadding="0" style="margin:18px 0"><tr>'
            . '<td bgcolor="#df2043" style="border-radius:11px;text-align:center;mso-padding-alt:12px 25px">'
            . '<a href="' . $href . '" style="display:inline-block;padding:12px 25px;color:#fff;text-decoration:none;font:700 16px/26px '
            . $font . '">' . h($label) . '</a></td></tr></table>';
    };
    $lines = explode("\n", str_replace("\r", "", $plain));
    $title = $subject;
    $content = '';
    $notice = 'این پیام به‌صورت خودکار از طرف فروشگاه ارسال شده است.';
    $route = static fn($line) => str_starts_with($line, url()) ? substr($line, strlen(url())) : '';
    $action = $route($lines[1] ?? '');
    if (preg_match('/^(verify|reset)\?t=[a-f0-9]{64}$/D', $action, $match)) {
        $verify = $match[1] === 'verify';
        $heading = $match[1];
        $title = $verify ? 'ایمیل خود را تأیید کنید' : 'رمز تازه انتخاب کنید';
        $content = $verify
            ? "به $brand خوش آمدید! برای تکمیل ثبت‌نام و شروع خرید، ایمیل خود را تأیید کنید."
            : 'درخواست تغییر رمز حساب شما را دریافت کردیم. برای انتخاب رمز تازه، دکمهٔ زیر را بزنید.';
        $content .= $button($action, $verify ? 'تأیید ایمیل' : 'تغییر رمز عبور');
        $content .= '<strong>این لینک یک ساعت اعتبار دارد.</strong>';
        $notice = 'اگر این درخواست را شما ثبت نکرده‌اید، این پیام را نادیده بگیرید.';
    } elseif ($route($lines[2] ?? '') === 'account' && str_starts_with($lines[0], 'سفارش شماره ')) {
        $title = 'پرداخت شما تأیید شد';
        $heading = 'receipt';
        $content = 'از خریدتان سپاسگزاریم.' .
            '<div style="background:#f4f6fa;padding:16px;border-radius:12px;margin:16px 0">' .
            h($lines[0]) . '<br><strong>مبلغ پرداختی &nbsp; ' . h($lines[1]) . '</strong></div>';
        $downloads = false;
        for ($i = 3; $i + 2 < count($lines); $i += 3) {
            $path = $route($lines[$i + 1]);
            if (!preg_match('/^download\?t=[a-f0-9]{64}$/D', $path)) {
                $content .= '<p>برای مشاهدهٔ فایل‌ها به بخش «دانلودهای من» در حساب خود بروید.</p>';
                break;
            }
            if (!$downloads) {
                $content .= '<p>برای دانلود، با همان حسابی که خرید کرده‌اید وارد شوید.</p>';
                $downloads = true;
            }
            $content .= '<div style="border-top:1px solid #e6e9ef;padding-top:15px"><strong>' .
                h($lines[$i]) . '</strong><br><span style="font-size:14px;color:#596579">' .
                h($lines[$i+2]) . ' به وقت تهران</span>' . $button($path, 'دانلود فایل') . '</div>';
        }
        $content .= '<a style="color:#bd1739" href="' . h(url('account')) . '">مشاهدهٔ سفارش در حساب من</a>';
    } else {
        $content = nl2br(h($plain)) . $button('', 'مشاهدهٔ فروشگاه');
    }
    $title = h($title);
    $headline = $heading ? $art($heading, $title) : $title;
    return <<<HTML
<!doctype html>
<html lang="fa" dir="rtl"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>$title</title>
<style>
@font-face{font-family:Vazir;font-style:normal;font-weight:400;src:url('$regular') format('woff2')}
@font-face{font-family:Vazir;font-style:normal;font-weight:700;src:url('$bold') format('woff2')}
@media(max-width:480px){.kp-pad{padding:22px 18px!important}.kp-title{font-size:21px!important}}
</style></head>
<body dir="rtl" style="margin:0;padding:0;background:#f4f5f8;color:#202431;font-family:$font">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#f4f5f8"><tr>
<td align="center" style="padding:28px 10px">
<table role="presentation" width="100%" dir="rtl" cellspacing="0" cellpadding="0" bgcolor="#ffffff" style="max-width:580px;border:1px solid #e3e6ee;border-radius:18px">
<tr><td class="kp-pad" align="right" style="padding:23px 34px;border-bottom:1px solid #eceef2;font-family:$font">
<a href="$home" style="text-decoration:none;font-weight:700;font-size:24px;color:#df2043">$wordmark</a>
<span style="color:#657084;font-size:13px">&nbsp; &nbsp; فروشگاه اینترنتی</span></td></tr>
<tr><td class="kp-pad" align="right" style="padding:30px 34px;font:400 16px/2 $font;overflow-wrap:anywhere">
<div style="width:44px;height:5px;background:#ffcd34;border-radius:4px"></div>
<h1 class="kp-title" style="font-family:$font;font-size:24px;line-height:1.6;margin:13px 0;color:#202431">$headline</h1>
$content
</td></tr>
<tr><td align="right" style="padding:18px 32px;border-top:1px solid #eceef2;font:400 13px/2 $font;color:#606b80">$notice</td></tr>
</table></td></tr></table></body></html>
HTML;
}
