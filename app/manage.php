<?php
function upload($key, $old, $img = true)
{
    global $cfg;
    $f = $_FILES[$key] ?? null;
    if (!$f || $f["error"] === UPLOAD_ERR_NO_FILE) {
        return $old;
    }
    check(!$f["error"] && $f["size"] > 0, "آپلود ناموفق بود.");
    $tmp = $f["tmp_name"];
    $id = token();
    if ($img) {
        $size = getimagesize($tmp);
        check(
            $f["size"] < 8000000 && $size && $size[0] * $size[1] < 12000000,
            "تصویر معتبر زیر ۸ مگابایت انتخاب کنید.",
        );
        $im = imagecreatefromstring(file_get_contents($tmp));
        check($im && imagejpeg($im, "assets/$id.jpg", 88));
        return "$id.jpg";
    }
    check(
        mb_strlen($f["name"]) <= 190 &&
            move_uploaded_file($tmp, $cfg["files"] . "/" . $id),
    );
    return $id;
}
function manage($a, $id)
{
    global $cfg, $me;
    switch ($a) {
        // products.active: 1 published, 0 hidden, -1 trashed. Keep order references intact.
        case "trashProduct":
        case "restoreProduct":
            $trash = $a === "trashProduct";
            if ($trash) {
                check(post("confirm") === "yes", "حذف را تأیید کنید.");
            }
            tx(function () use ($trash, $id, $a) {
                $sql = $trash
                    ? "UPDATE products SET active=-1 WHERE id=? AND active IN (0,1)"
                    : "UPDATE products SET active=0 WHERE id=? AND active=-1";
                check(q($sql, $id)->rowCount() === 1, "وضعیت کالا تغییر کرده است.");
                logEvent($a . " #" . $id);
            });
            go("admin?tab=products", $trash
                ? "کالا به سطل زباله منتقل شد."
                : "کالا به صورت مخفی بازگردانده شد.");
            break;
        case "product":
            $old = $id ? row("SELECT * FROM products WHERE id=? AND active>=0", $id) : [];
            check(!$id || $old);
            $kind = post("kind");
            check(
                in_array($kind, ["physical", "digital"]) &&
                    (!$id || $old["kind"] === $kind),
            );
            $digital = $kind === "digital";
            $price = num("price");
            $sale = num("sale");
            $days = num("days", 3650);
            check(
                post("title", 150) && $price > 0 && $sale < $price && $days > 0,
                "عنوان، قیمت، تخفیف یا مدت معتبر نیست.",
            );
            $file = $digital
                ? upload("file", $old["file"] ?? null, false)
                : null;
            check(!$digital || $file, "فایل محصول را انتخاب کنید.");
            $name = $file
                ? ($file === ($old["file"] ?? null)
                    ? $old["filename"]
                    : basename($_FILES["file"]["name"]))
                : null;
            $images = [];
            foreach (["image", "extra", "third"] as $k) {
                $images[] = upload($k, $old[$k] ?? null);
            }
            check($images[0], "تصویر اصلی لازم است.");
            $fields =
                "title=?,cat=?,kind=?,price=?,sale=?,stock=?,weight=?,details=?,spec=?,image=?,extra=?,third=?,file=?,filename=?,days=?,active=?";
            $values = [
                post("title"),
                num("cat"),
                $kind,
                $price,
                $sale,
                $digital ? 0 : num("stock", 1000000),
                num("weight", 1000000),
                post("details"),
                post("spec"),
                ...$images,
                $file,
                $name,
                $days,
                (int) isset($_POST["active"]),
            ];
            if ($id) {
                $values[] = $id;
            }
            q(
                $id
                    ? "UPDATE products SET $fields WHERE id=? AND active>=0"
                    : "INSERT INTO products SET $fields",
                ...$values,
            );
            break;
        case "category":
            $t = post("title", 90);
            check($t);
            if ($id) {
                q("UPDATE categories SET title=? WHERE id=?", $t, $id);
            } else {
                q("INSERT INTO categories(title) VALUES(?)", $t);
            }
            break;
        case "store":
            foreach (["title", "contact", "headline", "headline2"] as $k) {
                put($k, post($k, 150));
            }
            foreach (["logo", "banner", "banner2"] as $k) {
                put($k, upload($k, opt($k)));
            }
            foreach (["shipping", "link", "link2"] as $k) {
                put($k, (string) num($k));
            }
            break;
        case "payment":
            $mode = post("mode");
            check(
                in_array($mode, ["off", "live"], true) ||
                    ($cfg["local"] && in_array($mode, ["local", "sandbox"], true)),
            );
            if ($mode === "off") {
                put("mode", "off");
                break;
            }
            $merchant = post("merchant") ?: secret(opt("merchant"), true);
            check(
                in_array($mode, ["off", "local"]) ||
                    preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/iD', $merchant),
                "مرچنت‌کد ۳۶ کاراکتری زرین‌پال را با خط تیره‌ها وارد کنید.",
            );
            check(
                $mode !== "live" || str_starts_with($cfg["url"], "https://"),
                "درگاه واقعی به آدرس HTTPS نیاز دارد.",
            );
            if ($mode === "live") {
                $probe = paymentRequest("live", $merchant, 10000, "بررسی اتصال فروشگاه");
                if (!validPaymentRequest($probe, "live")) {
                    $code = $probe["error"] ?? 0;
                    $reason = match ($code) {
                        -9 => "پارامترهای درخواست پذیرفته نشد.",
                        -10 => "مرچنت‌کد یا IP سرور را بررسی کنید.",
                        -11 => "زرین‌پال هنوز درگاه را فعال نکرده است.",
                        -12 => "تعداد درخواست‌ها زیاد است. بعداً امتحان کنید.",
                        -14, -18 => "دامنهٔ ثبت‌شده در زرین‌پال با سایت مطابقت ندارد.",
                        default => "اتصال یا پاسخ زرین‌پال را در رویدادها بررسی کنید.",
                    };
                    go("admin?tab=payment", "$reason کد $code · تنظیمات قبلی حفظ شد.");
                }
            }
            tx(function () use ($merchant, $mode) {
                put("merchant", secret($merchant));
                put("mode", $mode);
            });
            if ($mode === "live") {
                logEvent("فعال‌سازی زرین‌پال");
                go("admin?tab=payment", "زرین‌پال درخواست را پذیرفت. پرداخت واقعی فعال شد.");
            }
            break;
        case "smtp":
            check(
                filter_var(post("from"), FILTER_VALIDATE_EMAIL) &&
                    filter_var(
                        post("smtp"),
                        FILTER_VALIDATE_DOMAIN,
                        FILTER_FLAG_HOSTNAME,
                    ) &&
                    in_array(post("tls"), ["tls", "ssl"]) &&
                    num("port", 65535),
            );
            foreach (["smtp", "from", "port", "username", "tls"] as $k) {
                put($k, post($k, 190));
            }
            if (post("password")) {
                put("password", secret(post("password")));
            }
            break;
        case "adminEmail":
            check(
                filter_var(post("email", 190), FILTER_VALIDATE_EMAIL) &&
                    password_verify($_POST["current"], $me["pass"]),
            );
            q("UPDATE users SET email=? WHERE id=?", post("email"), $me["id"]);
            break;
        case "test":
            check(opt("smtp") || !empty($cfg["postfix"]));
            queueMail($me["email"], "تست ارسال", "ارتباط ایمیل برقرار است.");
            break;
        case "retry":
            q(
                "UPDATE mail SET attempts=0,next_try=NOW() WHERE id=? AND sent IS NULL",
                $id,
            );
            $GLOBALS["mailPending"] = true;
            break;
        case "resendOrder":
            receipt($id);
            break;
        case "extend":
            q(
                "UPDATE items SET access_key=?,deadline=DATE_ADD(GREATEST(NOW(),COALESCE(deadline,NOW())),INTERVAL days DAY) WHERE id=? AND file IS NOT NULL",
                token(),
                $id,
            );
            break;
        case "revoke":
            q("UPDATE items SET deadline=NULL,access_key=NULL WHERE id=?", $id);
            break;
        case "ship":
            check(
                in_array(post("stage"), [
                    "آماده‌سازی",
                    "ارسال شده",
                    "تحویل شده",
                ]),
            );
            q(
                "UPDATE orders SET stage=?,tracking=? WHERE id=? AND status='paid' AND address<>''",
                post("stage"),
                post("tracking", 100),
                $id,
            );
            break;
        case "block":
            q(
                "UPDATE users SET blocked=1-blocked,version=version+1 WHERE id=? AND admin=0",
                $id,
            );
            break;
        default:
            check(false);
    }
    logEvent($a . " #" . $id);
    go("admin?tab=" . rawurlencode(post("tab", 20)), "درخواست ثبت شد.");
}
