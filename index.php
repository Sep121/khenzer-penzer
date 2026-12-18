<?php
require "app/core.php";
require "app/orders.php";
require "app/manage.php";
require "app/view.php";
if ($cfg["local"] && !in_array($_SERVER["REMOTE_ADDR"], ["::1", "127.0.0.1"])) {
    http_response_code(403);
    exit();
}
$prefix = parse_url($base, PHP_URL_PATH) ?: "";
// Loopback aliases are distinct origins for CSP, cookies and form submissions.
// Only use a known loopback name; never build production links from Host.
if ($cfg["local"]) {
    $host = strtolower($_SERVER["HTTP_HOST"] ?? "");
    if (preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(?::[0-9]{1,5})?$/D', $host, $match)) {
        $secure = !empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off";
        $port = (int) $_SERVER["SERVER_PORT"];
        $base = ($secure ? "https://" : "http://") . $match[1]
            . ($port === ($secure ? 443 : 80) ? "" : ":" . $port) . $prefix;
    }
}
$page = trim(
    substr(explode("?", $_SERVER["REQUEST_URI"])[0], strlen($prefix)),
    "/",
);
header(
    "Content-Security-Policy: default-src 'self'; base-uri 'none'; frame-ancestors 'none'; object-src 'none'; form-action 'self' https://payment.zarinpal.com https://sandbox.zarinpal.com",
);
header("Referrer-Policy: no-referrer");
header("X-Content-Type-Options: nosniff");
header("Cache-Control: no-store");
ini_set("session.use_strict_mode", 1);
session_name("KPSESSID");
session_set_cookie_params([
    "path" => $prefix . "/",
    "secure" => str_starts_with($base, "https:"),
    "httponly" => true,
    "samesite" => "Lax",
]);
session_start();
$_SESSION["csrf"] ??= token();
$me = row(
    "SELECT * FROM users WHERE id=? AND version=? AND blocked=0",
    $_SESSION["uid"] ?? 0,
    $_SESSION["version"] ?? 0,
);
$admin = !empty($me["admin"]);
$id = (int) ($_GET["id"] ?? 0);
$key = (string) ($_GET["t"] ?? "");
register_shutdown_function(function () {
    if (!empty($GLOBALS["mailPending"])) {
        session_write_close();
        sendMailQueue();
    }
});
try {
    expireOrders();
    if (in_array($page, ["admin", "account", "download"]) && !$me) {
        $_SESSION["after"] =
            $page === "download" ? "download?t=" . rawurlencode($key) : $page;
        go("login", "برای ادامه وارد حساب شوید.");
    }
    if ($page === "admin" && !$admin) {
        http_response_code(403);
        exit("دسترسی ندارید.");
    }
    if ($page === "download") {
        unset($_SESSION["after"]);
        download($key);
    }
    if ($page === "callback") {
        $authority = $_GET["Authority"] ?? "";
        $status = $_GET["Status"] ?? "";
        check(is_string($authority) && preg_match('/^[a-zA-Z0-9]{36}$/D', $authority)
            && in_array($status, ["OK", "NOK"], true), "اطلاعات بازگشت پرداخت معتبر نیست.");
        if ($status === "NOK") {
            q(
                "UPDATE payments SET state='cancelled' WHERE BINARY authority=? AND state='open'",
                $authority,
            );
            go("account", "پرداخت لغو شد.");
        }
        finishPayment($authority);
    }
    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        if (!hash_equals($_SESSION["csrf"], post("csrf"))) {
            http_response_code(403);
            exit("فرم منقضی شده است.");
        }
        $a = post("action");
        $id = (int) post("id");
        if ($page === "admin") {
            manage($a, $id);
        }
        if ($a === "add" || $a === "change") {
            $p = row("SELECT * FROM products WHERE id=? AND active=1", $id);
            $n =
                $a === "add"
                    ? ($_SESSION["cart"][$id] ?? 0) + 1
                    : num("qty", 99);
            if (!$n) {
                unset($_SESSION["cart"][$id]);
            } else {
                check(
                    $p &&
                        ($p["kind"] === "digital" || $p["stock"] >= $n) &&
                        $n <= 99,
                    "موجودی کافی نیست.",
                );
                $_SESSION["cart"][$id] = $p["kind"] === "digital" ? 1 : $n;
            }
            go("cart");
        }
        if ($a === "buy") {
            checkout();
        }
        if ($a === "pay" && $me) {
            startPayment($id);
        }
        accountAction($a);
        check(false);
    }
    if ($page !== "login") {
        unset($_SESSION["after"]);
    }
    if ($page === "search") {
        header("Content-Type: application/json");
        echo json_encode(
            q(
                "SELECT id,title,image FROM products WHERE active=1 AND title LIKE ? LIMIT 6",
                "%" . ($_GET["q"] ?? "") . "%",
            )->fetchAll(),
        );
        exit();
    }
    $cats = q("SELECT * FROM categories ORDER BY id")->fetchAll();
    $flash = $_SESSION["flash"] ?? "";
    unset($_SESSION["flash"]);
    ob_start();
    require "app/layout.php";
    ob_end_flush();
} catch (Throwable $e) {
    if (ob_get_level() > 0) {
        ob_clean();
    }
    if (!($e instanceof Validation)) {
        error_log(
            get_class($e) .
                " " .
                $e->getFile() .
                ":" .
                $e->getLine() .
                " " .
                $e->getCode(),
        );
    }
    $msg =
        $e instanceof Validation
            ? $e->getMessage()
            : "خطای داخلی، لطفاً دوباره تلاش کنید.";
    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        go(
            in_array($page, [
                "cart",
                "login",
                "register",
                "admin",
                "account",
                "forgot",
            ])
                ? ($page === "admin" && ($a ?? "") === "payment" ? "admin?tab=payment" : $page)
                : "",
            $msg,
        );
    }
    http_response_code(400);
    echo h($msg);
}
