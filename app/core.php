<?php
chdir(dirname(__DIR__));
ini_set("display_errors", "0");
date_default_timezone_set("Asia/Tehran");
$cfg = require "private/config.php";
$base = $cfg["url"];
$db = new PDO(
    "mysql:host=127.0.0.1;dbname=khenzer;charset=utf8mb4",
    "kp_store",
    $cfg["password"],
    [
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ],
);
$db->exec("SET time_zone='+03:30'");
function q($sql, ...$a)
{
    global $db;
    $s = $db->prepare($sql);
    $s->execute($a);
    return $s;
}
function row($sql, ...$a)
{
    return q($sql, ...$a)->fetch();
}
function tx($fn)
{
    global $db;
    $db->beginTransaction();
    try {
        $v = $fn();
        $db->commit();
        return $v;
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}
$settings = q("SELECT * FROM settings")->fetchAll(PDO::FETCH_KEY_PAIR);
function opt($k)
{
    global $settings;
    return $settings[$k] ?? "";
}
function put($k, $v)
{
    global $settings;
    $settings[$k] = $v;
    q("REPLACE INTO settings VALUES(?,?)", $k, $v);
}
function secret($v, $decode = false)
{
    global $cfg;
    if (!$v) {
        return "";
    }
    $key = hex2bin($cfg["key"]);
    if ($decode) {
        $b = base64_decode($v);
        return openssl_decrypt(
            substr($b, 28),
            "aes-256-gcm",
            $key,
            OPENSSL_RAW_DATA,
            substr($b, 0, 12),
            substr($b, 12, 16),
        );
    }
    $iv = random_bytes(12);
    $b = openssl_encrypt($v, "aes-256-gcm", $key, OPENSSL_RAW_DATA, $iv, $tag);
    return base64_encode($iv . $tag . $b);
}
function logEvent($v)
{
    q("INSERT INTO events(actor,event) VALUES(?,?)", $_SESSION["uid"] ?? 0, $v);
}
function token()
{
    return bin2hex(random_bytes(32));
}
function h($v)
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
}
function url($path = "")
{
    global $base;
    return "$base/$path";
}
function go($path = "", $msg = "")
{
    if ($msg) {
        $_SESSION["flash"] = $msg;
    }
    header("Location: " . url($path), true, 303);
    exit();
}
class Validation extends Exception {}
function check($ok, $msg = "اطلاعات واردشده معتبر نیست.")
{
    if (!$ok) {
        throw new Validation($msg);
    }
}
function post($k, $max = 5000)
{
    $v = $_POST[$k] ?? "";
    check(is_string($v) && mb_strlen($v) <= $max);
    return trim($v);
}
function num($k, $max = 99999999999)
{
    $n = post($k);
    check(ctype_digit($n) && $n <= $max);
    return (int) $n;
}
function limit($label, $max = 10)
{
    $k = hash("sha256", $_SERVER["REMOTE_ADDR"] . $label);
    q(
        "INSERT INTO throttle VALUES(?,1,NOW()+INTERVAL 10 MINUTE) ON DUPLICATE KEY UPDATE n=IF(until_at<NOW(),1,n+1),until_at=IF(until_at<NOW(),NOW()+INTERVAL 10 MINUTE,until_at)",
        $k,
    );
    check(
        row("SELECT n FROM throttle WHERE k=?", $k)["n"] <= $max,
        "تلاش بیش از حد، ده دقیقه دیگر امتحان کنید.",
    );
}
function queueMail($to, $title, $text)
{
    q(
        "INSERT INTO mail(recipient,subject,body) VALUES(?,?,?)",
        $to,
        $title,
        secret($text),
    );
    $GLOBALS["mailPending"] = true;
}
function sendMailQueue()
{
    $localMta = !empty($GLOBALS["cfg"]["postfix"]) && !opt("smtp");
    if (!$localMta && !opt("smtp")) {
        return;
    }
    foreach (["Exception", "SMTP", "PHPMailer"] as $lib) {
        require_once "private/mailer/$lib.php";
    }
    foreach (
        q(
            "SELECT * FROM mail WHERE sent IS NULL AND next_try<=NOW() AND attempts<6 ORDER BY id LIMIT 10",
        )
        as $m
    ) {
        if (
            !q(
                "UPDATE mail SET attempts=attempts+1,next_try=NOW()+INTERVAL 5 MINUTE WHERE id=? AND sent IS NULL AND next_try<=NOW()",
                $m["id"],
            )->rowCount()
        ) {
            continue;
        }
        try {
            $mail = new PHPMailer\PHPMailer\PHPMailer(true);
            if ($localMta) {
                $mail->isSendmail();
                $mail->Hostname = "mail." . substr(strrchr(opt("from"), "@"), 1);
            } else {
                $mail->isSMTP();
            }
            $mail->Timeout = 6;
            $mail->CharSet = "UTF-8";
            $mail->Host = opt("smtp");
            $mail->Port = (int) opt("port");
            $mail->SMTPSecure = opt("tls");
            $mail->SMTPAuth = true;
            $mail->Username = opt("username");
            $mail->Password = secret(opt("password"), true);
            $mail->setFrom(opt("from"), opt("title"));
            $mail->addAddress($m["recipient"]);
            $mail->Subject = $m["subject"];
            require_once __DIR__ . "/email.php";
            $plain = secret($m["body"], true);
            if (!is_string($plain) || $plain === "") {
                throw new RuntimeException("Invalid email body");
            }
            $mail->isHTML(true);
            $mail->AltBody = $plain;
            $mail->Body = storeEmailHtml($m["subject"], $plain, $mail);
            $mail->send();
            q("UPDATE mail SET sent=NOW(),body='' WHERE id=?", $m["id"]);
        } catch (Throwable) {
            logEvent("خطای ارسال ایمیل #" . $m["id"]);
        }
    }
}
function authMail($u, $purpose)
{
    $t = token();
    $label = $purpose === "reset" ? "تغییر رمز عبور" : "تأیید ایمیل";
    q(
        "UPDATE users SET token=?,purpose=?,until_at=NOW()+INTERVAL 1 HOUR WHERE id=?",
        hash("sha256", $t),
        $purpose,
        $u["id"],
    );
    queueMail(
        $u["email"],
        $label,
        $label . "\n" . url("$purpose?t=$t") . "\nاعتبار یک ساعت",
    );
}
function customerDigits($value)
{
    return strtr($value, array_combine(
        mb_str_split("۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩"),
        str_split("01234567890123456789")
    ));
}
function validNationalId($id)
{
    if (!preg_match('/^[0-9]{10}$/D', $id) || count(count_chars($id, 1)) === 1) {
        return false;
    }
    $sum = 0;
    for ($i = 0; $i < 9; $i++) {
        $sum += (int) $id[$i] * (10 - $i);
    }
    $r = $sum % 11;
    return (int) $id[9] === ($r < 2 ? $r : 11 - $r);
}
function customerDetails($user)
{
    $data = [
        "name" => post("name", 100),
        "last_name" => post("last_name", 100),
        "phone" => customerDigits(post("phone", 20)),
        "postal_code" => customerDigits(post("postal_code", 20)),
        "address" => post("address", 1000),
        "email" => $user["email"],
    ];
    // Keep non-ID fields for one redisplay after a validation error.
    $_SESSION["customerDraft"] = secret(json_encode([$user["id"], $data], JSON_THROW_ON_ERROR));
    foreach (["name", "last_name"] as $field) {
        check(preg_match('/\p{L}/u', $data[$field]), "نام و نام خانوادگی را جداگانه وارد کنید.");
    }
    check(preg_match('/^09[0-9]{9}$/D', $data["phone"]), "شماره موبایل باید ۱۱ رقم باشد و با ۰۹ شروع شود.");
    check(preg_match('/^[0-9]{10}$/D', $data["postal_code"]), "کد پستی را با ۱۰ رقم وارد کنید.");
    check(mb_strlen($data["address"]) >= 10, "نشانی پستی کامل را وارد کنید.");
    check(post("email", 190) === $user["email"], "ایمیل باید با ایمیل حساب شما یکسان باشد.");
    $id = customerDigits(post("national_id", 20));
    if ($id === "" && !empty($user["national_id"])) {
        $id = secret($user["national_id"], true);
    }
    check(validNationalId($id), "کد ملی ۱۰ رقمی معتبر وارد کنید.");
    $data["national_id"] = $id;
    unset($_SESSION["customerDraft"]);
    return $data;
}
function saveCustomer($uid, $data)
{
    q(
        "UPDATE users SET name=?,last_name=?,phone=?,national_id=?,address=?,postal_code=? WHERE id=?",
        $data["name"], $data["last_name"], $data["phone"], secret($data["national_id"]),
        $data["address"], $data["postal_code"], $uid
    );
}
function accountAction($a)
{
    global $me, $db;
    if ($a === "logout") {
        $_SESSION = [];
        session_destroy();
        go();
    }
    if (in_array($a, ["login", "register", "forgot", "resend"])) {
        limit($a);
        $email = strtolower(post("email", 190));
        check(filter_var($email, FILTER_VALIDATE_EMAIL));
        $u = row("SELECT * FROM users WHERE email=?", $email);
        if ($a === "login") {
            check(
                $u &&
                    !$u["blocked"] &&
                    password_verify($_POST["pass"], $u["pass"]),
                "ایمیل یا رمز اشتباه است.",
            );
            session_regenerate_id(true);
            $_SESSION["uid"] = $u["id"];
            $_SESSION["version"] = $u["version"];
            $_SESSION["csrf"] = token();
            go(
                $_SESSION["after"] ??
                    ($u["admin"]
                        ? "admin"
                        : (!empty($_SESSION["cart"])
                            ? "cart"
                            : "account")),
            );
        }
        if ($a === "register" && !$u) {
            $hash = newPass();
            q("INSERT INTO users(email,pass) VALUES(?,?)", $email, $hash);
            $u = ["id" => $db->lastInsertId(), "email" => $email];
            authMail($u, "verify");
        } elseif ($u && $a === "forgot") {
            authMail($u, "reset");
        } elseif ($u && $a === "resend" && !$u["verified"]) {
            authMail($u, "verify");
        }
        go(
            "login",
            "در صورت معتبر بودن درخواست، لینک برای ارسال در صف قرار گرفت.",
        );
    }
    if (in_array($a, ["reset", "verify"])) {
        $hash = hash("sha256", post("t"));
        $set =
            $a === "reset"
                ? "pass=?,version=version+1,verified=1"
                : "verified=1";
        $args = $a === "reset" ? [newPass()] : [];
        check(
            q(
                "UPDATE users SET $set,token=NULL WHERE token=? AND purpose=? AND until_at>NOW()",
                ...array_merge($args, [$hash, $a]),
            )->rowCount(),
            "لینک نامعتبر یا منقضی است.",
        );
        go("login", "عملیات موفق بود.");
    }
    if ($a === "password" && $me) {
        limit("password");
        check(
            password_verify($_POST["current"], $me["pass"]),
            "رمز فعلی درست نیست.",
        );
        q(
            "UPDATE users SET pass=?,token=NULL,version=version+1 WHERE id=?",
            newPass(),
            $me["id"],
        );
        $_SESSION = [];
        session_destroy();
        go("login");
    }
    if ($a === "profile" && $me) {
        saveCustomer($me["id"], customerDetails($me));
        go($GLOBALS["page"] === "cart" ? "cart" : "account", "مشخصات مشتری ذخیره شد.");
    }
}
function newPass()
{
    $p = $_POST["pass"] ?? "";
    check(
        is_string($p) && mb_strlen($p) >= 10 && strlen($p) <= 72,
        "رمز باید حداقل ۱۰ کاراکتر و حداکثر ۷۲ بایت باشد.",
    );
    return password_hash($p, PASSWORD_DEFAULT);
}
