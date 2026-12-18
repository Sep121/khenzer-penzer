<?php
if ($page !== "account") {
    $title = [
        "login" => "ورود",
        "register" => "ثبت‌نام",
        "forgot" => "بازیابی رمز",
        "verify" => "تأیید ایمیل",
        "reset" => "تغییر رمز",
        "resend" => "ارسال دوباره لینک تأیید",
    ][$page];
    echo '<section class="box narrow"><h1>' . $title . "</h1>";
    form($page);
    if (in_array($page, ["verify", "reset"])) {
        hidden("t", $key);
    } else {
        field("email", "ایمیل", "", "email", "required");
    }
    if (in_array($page, ["login", "register", "reset"])) {
        field(
            "pass",
            $page === "login" ? "رمز عبور" : "رمز عبور (حداقل ۱۰ کاراکتر)",
            "",
            "password",
            "required",
        );
    }
    endForm($title);
    echo '<div class="row">';
    foreach (
        [
            "login" => "ورود",
            "register" => "ثبت‌نام",
            "forgot" => "فراموشی رمز",
            "resend" => "تأیید ایمیل",
        ]
        as $path => $title
    ) {
        if ($page !== $path) {
            linkTo($path, $title);
        }
    }
    echo "</div></section>";
    return;
}
echo '<div class="line"><h2>' . h($me["email"]) . "</h2>";
button("logout", 0, "خروج");
echo "</div>";
if (!$me["verified"]) {
    linkTo("resend", "برای خرید ایمیل خود را تأیید کنید.");
}
echo "<h2>دانلودهای من</h2>";
foreach (
    q(
        "SELECT i.*,deadline>NOW() valid FROM items i JOIN orders o ON i.oid=o.id WHERE uid=? AND status='paid' AND file IS NOT NULL",
        $me["id"],
    )
    as $i
) {
    echo '<div class="box line">' . h($i["title"]);
    if ($i["valid"]) {
        linkTo(
            "download?t=" . $i["access_key"],
            "دانلود تا " . dateFa($i["deadline"]),
            "btn",
        );
    } else {
        echo "پایان دسترسی";
    }
    echo "</div>";
}
echo "<h2>سفارش‌های من</h2>";
foreach (
    q("SELECT * FROM orders WHERE uid=? ORDER BY id DESC", $me["id"])
    as $o
) {
    echo '<section class="box"><b>#' .
        fa($o["id"]) .
        " · " .
        dateFa($o["created"]) .
        " · " .
        money($o["total"]) .
        " · " .
        statusFa($o["status"]) .
        "</b>";
    summaryItems($o);
    if ($o["status"] === "paid") {
        echo h($o["stage"] . " " . $o["tracking"]);
        $payment = row("SELECT ref FROM payments WHERE oid=? AND state='paid'", $o["id"]);
        if ($payment) echo '<p>شماره پیگیری پرداخت <bdi>' . h($payment["ref"]) . '</bdi></p>';
    }
    if ($o["status"] === "pending" && paymentEnabled()) {
        button("pay", $o["id"], "ادامه یا بررسی پرداخت");
    }
    echo "</section>";
}
echo "<h2>مشخصات و آدرس پیش‌فرض</h2>";
form("profile", 0, "stack box");
addressFields($me);
endForm();
echo "<h2>تغییر رمز عبور</h2>";
form("password", 0, "stack box");
field("current", "رمز فعلی", "", "password", "required");
field("pass", "رمز جدید (حداقل ۱۰ کاراکتر)", "", "password", "required");
endForm("تغییر رمز و خروج");
