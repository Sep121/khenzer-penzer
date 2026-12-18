<?php
if (PHP_SAPI !== "cli") {
    exit();
}
require __DIR__ . "/core.php";
require "app/orders.php";
require "app/view.php";
function expect($ok, $msg)
{
    if (!$ok) {
        throw new Exception($msg);
    }
    echo "OK $msg\n";
}
function http($path, $fields = null, $status = 200)
{
    global $jar, $csrf;
    $c = curl_init(url($path));
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_COOKIEFILE => $jar,
        CURLOPT_COOKIEJAR => $jar,
        CURLOPT_TIMEOUT => 10,
    ];
    if ($fields !== null) {
        $opts[CURLOPT_POSTFIELDS] = http_build_query(
            $fields + ["csrf" => $csrf],
        );
    }
    curl_setopt_array($c, $opts);
    $body = curl_exec($c);
    curl_setopt($c, CURLOPT_COOKIELIST, "FLUSH");
    expect(
        curl_getinfo($c, CURLINFO_HTTP_CODE) === $status,
        explode("?", $path)[0] . " " . $status,
    );
    if (preg_match('/name="csrf" value="([a-f0-9]+)"/', $body, $matches)) {
        $csrf = $matches[1];
    }
    return $body;
}
if (!$cfg["local"] || opt("smtp") || !in_array(opt("mode"), ["off", "local"])) {
    exit("Requires local mode without SMTP\n");
}
$mode = opt("mode");
$jar = tempnam("private", "test");
$email = token() . "@example.test";
$pass = token();
$start = row("SELECT stock FROM products WHERE id=1")["stock"];
try {
    $live = ["code" => 100, "authority" => "A" . str_repeat("0", 35)];
    $sandbox = ["code" => 100, "authority" => "S" . str_repeat("0", 35)];
    expect(validPaymentRequest($live, "live") && validPaymentRequest($sandbox, "sandbox"), "authority format");
    expect(!validPaymentRequest($sandbox, "live") && !validPaymentRequest(["error" => -11], "live"), "reject sandbox and inactive terminal");
    http("callback?Authority=" . $live["authority"] . "&Status=invalid", null, 400);
    expect(dateFa("2026-03-21 00:00:00") === fa("1405/01/01 00:00"), "Jalali");
    http("private/config.php", null, 403);
    http("register");
    http(
        "register",
        ["action" => "register", "email" => $email, "pass" => $pass],
        303,
    );
    $uid = row("SELECT id FROM users WHERE email=?", $email)["id"];
    expect($uid, "register");
    $body = secret(
        row("SELECT body FROM mail WHERE recipient=?", $email)["body"],
        true,
    );
    preg_match("/verify\?t=(\w+)/", $body, $match);
    http("verify", ["action" => "verify", "t" => $match[1]], 303);
    http(
        "login",
        ["action" => "login", "email" => $email, "pass" => $pass],
        303,
    );
    http("account");
    http("admin", null, 403);
    http("cart", ["csrf" => "bad", "action" => "add", "id" => 1], 403);
    put("mode", "local");
    http("product?id=7", ["action" => "add", "id" => 7], 303);
    $cart = http("cart");
    expect(
        str_contains($cart, 'name="address"') &&
            str_contains($cart, 'name="national_id"') &&
            str_contains($cart, 'value="49000"'),
        "digital only",
    );
    $fields = [
        "action" => "buy",
        "name" => "مشتری",
        "last_name" => "آزمایشی",
        "email" => $email,
        "phone" => "۰۹۱۲۰۰۰۰۰۰۰",
        "national_id" => "۰۰۱۲۳۴۵۶۷۹",
        "postal_code" => "١٢٣٤٥٦٧٨٩٠",
        "address" => "آدرس آزمایشی برای ارسال",
    ];
    foreach (["national_id" => "0012345678", "phone" => "1234", "postal_code" => "", "email" => "fake@example.test", "last_name" => "", "address" => "", "name" => ""] as $k => $bad) {
        http("cart", [$k => $bad, "total" => 49000] + $fields, 303);
        expect(!row("SELECT id FROM orders WHERE uid=?", $uid), "reject invalid $k");
    }
    http("account", ["action" => "profile"] + $fields, 303);
    $profile = http("account");
    expect(str_contains($profile, "******5679") && !str_contains($profile, "0012345679"), "masked ID");
    unset($fields["national_id"]);
    http("product?id=1", ["action" => "add", "id" => 1], 303);
    $cart = http("cart");
    $total = 1190000 + 49000 + opt("shipping");
    expect(str_contains($cart, 'value="' . $total . '"'), "mixed shipping");
    http("cart", $fields + ["total" => 1], 303);
    expect(!row("SELECT * FROM orders WHERE uid=?", $uid), "price validation");
    http("cart", $fields + ["total" => $total], 303);
    $o = row("SELECT * FROM orders WHERE uid=?", $uid);
    expect(($o["status"] ?? "") === "paid", "paid");
    $snapshot = json_decode(secret($o["customer_snapshot"], true), true);
    expect($snapshot["national_id"] === "0012345679" && $snapshot["phone"] === "09120000000" &&
        $snapshot["postal_code"] === "1234567890" && str_contains($o["address"], "1234567890"), "order customer details");
    $p = row("SELECT * FROM payments WHERE oid=?", $o["id"]);
    expect(str_contains(http("account"), $p["ref"]), "payment reference visible");
    settle($p, "duplicate");
    expect(
        q(
            "SELECT COUNT(*) FROM mail WHERE recipient=?",
            $email,
        )->fetchColumn() === 2,
        "idempotent receipt",
    );
    $i = row(
        "SELECT *,TIMESTAMPDIFF(HOUR,NOW(),deadline) hours_left FROM items WHERE oid=? AND file IS NOT NULL",
        $o["id"],
    );
    expect($i["hours_left"] >= 71, "72 hours");
    $path = "download?t=" . $i["access_key"];
    expect(
        http($path) === file_get_contents($cfg["files"] . "/" . $i["file"]),
        "buyer download",
    );
    http("private/files/" . $i["file"], null, 403);
    $other = $email . ".other";
    q(
        "INSERT INTO users(email,pass) VALUES(?,?)",
        $other,
        password_hash($pass, PASSWORD_DEFAULT),
    );
    http(
        "login",
        ["action" => "login", "email" => $other, "pass" => $pass],
        303,
    );
    http("account");
    http($path, null, 403);
    http(
        "login",
        ["action" => "login", "email" => $email, "pass" => $pass],
        303,
    );
    http("account");
    q("UPDATE items SET deadline=NOW()-INTERVAL 1 SECOND WHERE id=?", $i["id"]);
    http($path, null, 403);
    http("account", ["action" => "logout"], 303);
    http($path, null, 303);
    expect(
        row("SELECT stock FROM products WHERE id=1")["stock"] === $start - 1,
        "single stock decrement",
    );
    q(
        "UPDATE orders SET status='pending',expires=NOW()-INTERVAL 1 MINUTE WHERE id=?",
        $o["id"],
    );
    expireOrders();
    expireOrders();
    expect(
        row("SELECT stock FROM products WHERE id=1")["stock"] === $start,
        "expire once",
    );
} finally {
    put("mode", $mode);
    if (!empty($uid)) {
        foreach (
            q("SELECT id,status FROM orders WHERE uid=?", $uid)
            as $order
        ) {
            if ($order["status"] !== "expired") {
                q(
                    "UPDATE products p JOIN items i ON p.id=i.pid SET p.stock=p.stock+i.qty WHERE i.oid=? AND i.file IS NULL",
                    $order["id"],
                );
            }
            q("DELETE FROM items WHERE oid=?", $order["id"]);
            q("DELETE FROM payments WHERE oid=?", $order["id"]);
        }
        q("DELETE FROM orders WHERE uid=?", $uid);
        q("DELETE FROM users WHERE email IN (?,?)", $email, $email . ".other");
    }
    q("DELETE FROM mail WHERE recipient=?", $email);
    unlink($jar);
}
