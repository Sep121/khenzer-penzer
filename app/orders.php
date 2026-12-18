<?php
function cart($lock = false)
{
    $rows = [];
    $total = 0;
    $physical = false;
    $basket = $_SESSION["cart"] ?? [];
    ksort($basket);
    foreach ($basket as $id => $qty) {
        $p = row(
            "SELECT * FROM products WHERE id=? AND active=1" .
                ($lock ? " FOR UPDATE" : ""),
            $id,
        );
        if (!$p) {
            unset($_SESSION["cart"][$id]);
            check(!$lock, "سبد تغییر کرد. دوباره بررسی کنید.");
            continue;
        }
        if ($p["kind"] === "physical") {
            $physical = true;
            if ($lock) {
                check($p["stock"] >= $qty, "موجودی کافی نیست.");
            }
        } else {
            $qty = 1;
        }
        $p["qty"] = $qty;
        $p["sum"] = ($p["sale"] ?: $p["price"]) * $qty;
        $total += $p["sum"];
        $rows[] = $p;
    }
    $fee = $physical ? (int) opt("shipping") : 0;
    return [$rows, $total + $fee, $fee, $physical];
}
function expireOrders()
{
    foreach (
        q("SELECT id FROM orders WHERE status='pending' AND expires<=NOW()")
        as $o
    ) {
        tx(function () use ($o) {
            if (
                q(
                    "UPDATE orders SET status='expired' WHERE id=? AND status='pending' AND expires<=NOW()",
                    $o["id"],
                )->rowCount()
            ) {
                q(
                    "UPDATE products p JOIN items i ON p.id=i.pid SET p.stock=p.stock+i.qty WHERE i.oid=? AND i.file IS NULL",
                    $o["id"],
                );
            }
        });
    }
}
function checkout()
{
    global $me, $db;
    check($me && $me["verified"], "ابتدا ایمیل حساب خود را تأیید کنید.");
    check(paymentEnabled(), "درگاه هنوز فعال نشده است.");
    $customer = customerDetails($me);
    limit("checkout", 6);
    $id = tx(function () use ($me, $db, $customer) {
        [$rows, $total, $fee, $physical] = cart(true);
        check(
            $rows && $total === num("total", 9000000000000),
            "سبد یا قیمت تغییر کرده است. دوباره بررسی کنید.",
        );
        $address = "";
        if ($physical) {
            $address = $customer["name"] . " " . $customer["last_name"] . " | " .
                $customer["phone"] . " | " . $customer["address"] . " | کد پستی " . $customer["postal_code"];
        }
        saveCustomer($me["id"], $customer);
        q(
            "INSERT INTO orders(uid,total,shipping,address,stage,customer_snapshot,expires) VALUES(?,?,?,?,?,?,NOW()+INTERVAL 30 MINUTE)",
            $me["id"],
            $total,
            $fee,
            $address,
            $physical ? "آماده‌سازی" : "دانلودی",
            secret(json_encode($customer, JSON_THROW_ON_ERROR)),
        );
        $id = $db->lastInsertId();
        foreach ($rows as $p) {
            if (!$p["file"]) {
                q(
                    "UPDATE products SET stock=stock-? WHERE id=?",
                    $p["qty"],
                    $p["id"],
                );
            }
            q(
                "INSERT INTO items(oid,pid,title,price,qty,file,filename,days) VALUES(?,?,?,?,?,?,?,?)",
                $id,
                $p["id"],
                $p["title"],
                $p["sale"] ?: $p["price"],
                $p["qty"],
                $p["file"],
                $p["filename"],
                $p["days"],
            );
        }
        return $id;
    });
    unset($_SESSION["cart"]);
    startPayment($id);
}
function paymentEnabled()
{
    global $cfg;
    return opt("mode") === "live" ||
        ($cfg["local"] && in_array(opt("mode"), ["sandbox", "local"], true));
}
function paymentRequest($mode, $merchant, $tomans, $description)
{
    return gateway($mode, "request", [
        "merchant_id" => $merchant,
        "amount" => $tomans * 10,
        "currency" => "IRR",
        "description" => $description,
        "callback_url" => url("callback"),
    ]);
}
function validPaymentRequest($data, $mode)
{
    return ($data["code"] ?? 0) === 100 &&
        preg_match('/^[a-zA-Z0-9]{36}$/D', $data["authority"] ?? "") &&
        ($mode === "sandbox" ? $data["authority"][0] === "S" : $data["authority"][0] === "A");
}
function gateway($mode, $action, $payload)
{
    $host = $mode === "sandbox" ? "sandbox" : "payment";
    $ch = curl_init("https://$host.zarinpal.com/pg/v4/payment/$action.json");
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_HTTPHEADER => [
            "Content-Type: application/json",
            "Accept: application/json",
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
    ]);
    $httpBody = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $data = json_decode($httpBody ?: "{}", true);
    if ($status !== 200 || empty($data["data"])) {
        $code = (int) ($data["errors"]["code"] ?? 0);
        logEvent(
            "زرین پال $action $code HTTP $status cURL " . curl_errno($ch),
        );
        return ["error" => $code];
    }
    return $data["data"];
}
function startPayment($id)
{
    global $me, $base;
    $o = row(
        "SELECT * FROM orders WHERE id=? AND uid=? AND status='pending' AND expires>NOW()",
        $id,
        $me["id"],
    );
    check(
        $o && paymentEnabled(),
        "زمان پرداخت پایان یافته یا درگاه غیرفعال است.",
    );
    $p = row(
        "SELECT * FROM payments WHERE oid=? AND state IN ('open','checking') ORDER BY id DESC LIMIT 1",
        $id,
    );
    check(!$p || $p["mode"] === opt("mode"), "محیط پرداخت این سفارش تغییر کرده است.");
    if ($p && $p["state"] === "checking") {
        finishPayment($p["authority"]);
    }
    if (!$p) {
        $mode = opt("mode");
        if ($mode === "local") {
            check(
                $GLOBALS["cfg"]["local"] &&
                    in_array($_SERVER["REMOTE_ADDR"], ["::1", "127.0.0.1"]),
            );
            q(
                "INSERT INTO payments(oid,authority,mode,merchant,state) VALUES(?,?,'local','','open')",
                $id,
                token(),
            );
            $test = row("SELECT * FROM payments WHERE id=LAST_INSERT_ID()");
            settle($test, "TEST-" . $test["id"]);
            go("account", "شبیه‌سازی محلی انجام شد. وجهی دریافت نشد.");
        }
        $data = paymentRequest($mode, secret(opt("merchant"), true), $o["total"], "سفارش $id");
        if (!validPaymentRequest($data, $mode)) {
            go(
                "account",
                "اتصال به درگاه انجام نشد. از سفارش‌ها دوباره تلاش کنید.",
            );
        }
        $p = ["mode" => $mode, "authority" => $data["authority"]];
        q(
            "INSERT INTO payments(oid,authority,mode,merchant,state) VALUES(?,?,?,?,'open')",
            $id,
            $p["authority"],
            $mode,
            opt("merchant"),
        );
    }
    $host = $p["mode"] === "sandbox" ? "sandbox" : "payment";
    header(
        "Location: https://$host.zarinpal.com/pg/StartPay/" . $p["authority"],
        true,
        303,
    );
    exit();
}
function finishPayment($authority, $background = false)
{
    $p = row(
        "SELECT p.*,o.total FROM payments p JOIN orders o ON o.id=p.oid WHERE BINARY authority=?",
        $authority,
    );
    check($p && ($p["mode"] === "live" || ($GLOBALS["cfg"]["local"] && $p["mode"] === "sandbox")), "تراکنش یافت نشد.");
    if ($background && $p["state"] === "paid") {
        return;
    }
    if ($p["state"] === "paid") {
        go("account", "پرداخت قبلاً ثبت شده است.");
    }
    q(
        "UPDATE payments SET state='checking' WHERE id=? AND state='open'",
        $p["id"],
    );
    $v = gateway($p["mode"], "verify", [
        "merchant_id" => secret($p["merchant"], true),
        "amount" => $p["total"] * 10,
        "authority" => $authority,
    ]);
    if (!in_array($v["code"] ?? 0, [100, 101], true) || empty($v["ref_id"])) {
        if (($v["error"] ?? null) === -51) {
            q("UPDATE payments SET state='failed' WHERE id=? AND state='checking'", $p["id"]);
            if ($background) return;
            go("account", "پرداخت ناموفق بود. از سفارش‌ها دوباره تلاش کنید.");
        }
        if ($background) {
            return;
        }
        go("account", "تأیید پرداخت کامل نشد. وضعیت را دوباره بررسی کنید.");
    }
    $ok = settle($p, (string) $v["ref_id"]);
    if ($background) {
        return;
    }
    go("account", $ok ? "پرداخت تأیید شد." : "پرداخت نیاز به بررسی مدیر دارد.");
}
function settle($p, $ref)
{
    return tx(function () use ($p, $ref) {
        $o = row("SELECT * FROM orders WHERE id=? FOR UPDATE", $p["oid"]);
        $prev = row("SELECT * FROM payments WHERE id=? FOR UPDATE", $p["id"]);
        if ($prev["state"] === "paid") {
            return true;
        }
        if ($o["status"] !== "pending") {
            q(
                "UPDATE payments SET state='review',ref=? WHERE id=?",
                $ref,
                $p["id"],
            );
            logEvent("پرداخت دیرهنگام یا تکراری #" . $o["id"]);
            return false;
        }
        q("UPDATE payments SET state='paid',ref=? WHERE id=?", $ref, $p["id"]);
        q("UPDATE orders SET status='paid',paid=NOW() WHERE id=?", $o["id"]);
        foreach (
            q("SELECT id FROM items WHERE oid=? AND file IS NOT NULL", $o["id"])
            as $i
        ) {
            q(
                "UPDATE items SET access_key=?,deadline=DATE_ADD(NOW(),INTERVAL days DAY) WHERE id=?",
                token(),
                $i["id"],
            );
        }
        receipt($o["id"]);
        return true;
    });
}
function receipt($oid)
{
    $u = row(
        "SELECT u.email,o.total FROM orders o JOIN users u ON u.id=o.uid WHERE o.id=? AND o.status='paid'",
        $oid,
    );
    check($u);
    $body =
        "سفارش شماره $oid\n" .
        number_format($u["total"]) .
        " تومان\n" .
        url("account");
    foreach (
        q("SELECT * FROM items WHERE oid=? AND deadline>NOW()", $oid)
        as $i
    ) {
        $body .=
            "\n" .
            $i["title"] .
            "\n" .
            url("download?t=" . $i["access_key"]) .
            "\nاعتبار تا " .
            $i["deadline"];
    }
    queueMail($u["email"], "رسید خرید از " . opt("title"), $body);
}
function download($key)
{
    global $cfg, $me;
    $i = row(
        "SELECT i.* FROM items i JOIN orders o ON i.oid=o.id WHERE BINARY i.access_key=? AND o.uid=? AND o.status='paid' AND i.deadline>NOW()",
        $key,
        $me["id"],
    );
    if (!$i || !is_file($path = $cfg["files"] . "/" . $i["file"])) {
        http_response_code(403);
        exit("دسترسی ندارید یا مهلت دانلود تمام شده است.");
    }
    session_write_close();
    header("Content-Type: application/octet-stream");
    header(
        "Content-Disposition: attachment; filename*=UTF-8''" .
            rawurlencode($i["filename"]),
    );
    header("Content-Length: " . filesize($path));
    readfile($path);
    exit();
}
