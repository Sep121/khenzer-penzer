<?php
$tab = $_GET["tab"] ?? "home";
echo '<h1>مدیریت فروشگاه</h1><nav class="tabs">';
foreach (
    [
        "home" => "گزارش",
        "products" => "کالاها",
        "orders" => "سفارش‌ها",
        "users" => "کاربران",
        "store" => "فروشگاه",
        "payment" => "زرین‌پال",
        "smtp" => "ایمیل",
        "events" => "رویدادها",
    ]
    as $k => $label
) {
    linkTo("admin?tab=$k", $label, $k === $tab ? "hot" : "");
}
echo "</nav>";
switch ($tab) {
    case "home":
        $s = row(
            "SELECT COUNT(*) n,COALESCE(SUM(total),0) income FROM orders WHERE status='paid'",
        );
        echo '<section class="box"><h2>فروش ' .
            money($s["income"]) .
            "</h2>" .
            fa($s["n"]) .
            " سفارش پرداخت شده · " .
            fa(q("SELECT COUNT(*) FROM users")->fetchColumn()) .
            " کاربر<h3>فروش روزانه در ۳۰ روز گذشته</h3>";
        $days = q(
            "SELECT DATE(paid) d,SUM(total) total FROM orders WHERE paid>NOW()-INTERVAL 30 DAY GROUP BY DATE(paid) ORDER BY d",
        )->fetchAll();
        foreach ($days as $day) {
            echo "<p>" .
                mb_substr(dateFa($day["d"]), 0, 10) .
                ' <meter max="' .
                max(array_column($days, "total")) .
                '" value="' .
                $day["total"] .
                '"></meter> ' .
                money($day["total"]) .
                "</p>";
        }
        if (!$days) {
            echo "هنوز فروشی ثبت نشده است.";
        }
        echo "</section><h2>موجودی کمتر از پنج</h2>";
        grid(
            q(
                "SELECT * FROM products WHERE kind='physical' AND stock<5 AND active=1",
            ),
        );
        break;
    case "products":
        $trash = isset($_GET["trash"]);
        echo '<div class="line">';
        if ($trash) {
            echo '<h2>سطل زباله</h2>';
            linkTo("admin?tab=products", "بازگشت به کالاها");
        } else {
            linkTo("admin?tab=edit", "+ افزودن محصول", "btn");
            $count = q("SELECT COUNT(*) FROM products WHERE active=-1")->fetchColumn();
            linkTo("admin?tab=products&trash=1", "سطل زباله (" . fa($count) . ")");
        }
        echo '</div>';
        $where = $trash ? "active=-1" : "active>=0";
        $products = q("SELECT * FROM products WHERE $where ORDER BY id DESC")->fetchAll();
        if (!$products) echo $trash ? "<p>سطل زباله خالی است.</p>" : "<p>کالایی ثبت نشده است.</p>";
        foreach ($products as $p) {
            echo '<div class="box product-row"><img class="mini" src="' .
                img($p["image"]) .
                '" alt=""><div>#' .
                fa($p["id"]) .
                " " .
                h($p["title"]) .
                " · " .
                ($trash ? "حذف‌شده" : ($p["active"] ? "فعال" : "مخفی")) .
                " · " .
                money($p["sale"] ?: $p["price"]);
            echo '</div><div class="product-actions">';
            if ($trash) {
                button("restoreProduct", $p["id"], "بازگردانی به حالت مخفی");
            } else {
                linkTo("admin?tab=edit&id=" . $p["id"], "ویرایش", "outline");
                echo '<button type="button" class="remove" data-product="' . $p["id"] . '" data-title="' . h($p["title"]) . '">حذف</button>';
            }
            echo "</div></div>";
        }
        if ($trash) break;
        echo '<dialog id="trash-dialog" aria-labelledby="trash-title"><h2 id="trash-title">حذف کالا</h2>
            <p>«<b></b>» به سطل زباله منتقل شود؟</p>
            <p>سوابق سفارش‌ها و دسترسی خریداران به دانلود حفظ می‌شود.</p>';
        form("trashProduct", 0, "row");
        echo '<button type="button" class="cancel" autofocus>انصراف</button>
            <button name="confirm" value="yes">تأیید حذف</button></form></dialog>';
        echo "<h2>دسته‌بندی‌ها</h2>";
        foreach (array_merge([["id" => 0, "title" => ""]], $cats) as $c) {
            form("category", $c["id"], "row");
            field("title", "عنوان", $c["title"]);
            endForm($c["id"] ? "تغییر" : "افزودن");
        }
        break;
    case "edit":
        $tab = "products";
        $p = $id ? row("SELECT * FROM products WHERE id=? AND active>=0", $id) : [];
        if ($id && !$p) {
            echo "<p>این کالا حذف شده یا وجود ندارد.</p>";
            break;
        }
        form("product", $id, "box stack");
        if ($id) {
            hidden("kind", $p["kind"]);
            echo $p["file"] ? "دانلودی" : "فیزیکی";
        } else {
            pick(
                "kind",
                "نوع محصول",
                ["physical" => "فیزیکی", "digital" => "دانلودی"],
                "physical",
            );
        }
        field("title", "عنوان", $p["title"] ?? "", "text", "required");
        pick(
            "cat",
            "دسته‌بندی",
            array_column($cats, "title", "id"),
            $p["cat"] ?? 0,
        );
        foreach (
            [
                "price" => "قیمت (تومان)",
                "sale" => "قیمت با تخفیف (صفر یعنی بدون تخفیف)",
            ]
            as $k => $label
        ) {
            field($k, $label, $p[$k] ?? 0, "number", 'min="0" required');
        }
        echo '<div id="physical">';
        field("stock", "موجودی آزاد", $p["stock"] ?? 0, "number");
        field("weight", "وزن به گرم", $p["weight"] ?? 0, "number");
        echo '</div><div id="digital">';
        field("file", "فایل فروشی " . ($p["filename"] ?? ""), "", "file");
        field("days", "اعتبار دانلود به روز", $p["days"] ?? 3, "number");
        echo "</div>";
        area("details", "توضیحات", $p["details"] ?? "");
        area("spec", "مشخصات", $p["spec"] ?? "");
        foreach (
            [
                "image" => "تصویر اصلی",
                "extra" => "تصویر دوم",
                "third" => "تصویر سوم",
            ]
            as $k => $label
        ) {
            field($k, $label, "", "file", 'accept="image/*"');
        }
        echo '<label><input type="checkbox" name="active" ' .
            ($p["active"] ?? 1 ? "checked" : "") .
            "> نمایش در فروشگاه</label>";
        endForm();
        break;
    case "store":
        form("store", 0, "stack box");
        foreach (
            [
                "title" => "نام فروشگاه",
                "contact" => "اطلاعات تماس",
                "shipping" => "کرایه ثابت (تومان)",
                "headline" => "تیتر اول",
                "link" => "شماره محصول اول",
                "headline2" => "تیتر دوم",
                "link2" => "شماره محصول دوم",
            ]
            as $k => $label
        ) {
            field(
                $k,
                $label,
                opt($k) === "" ? ($k === "link2" ? 0 : "") : opt($k),
                in_array($k, ["shipping", "link", "link2"]) ? "number" : "text",
            );
        }
        foreach (
            ["logo" => "لوگو", "banner" => "بنر اول", "banner2" => "بنر دوم"]
            as $k => $label
        ) {
            field($k, $label, "", "file");
        }
        endForm();
        break;
    case "orders":
        foreach (
            q(
                "SELECT o.*,u.email FROM orders o JOIN users u ON o.uid=u.id ORDER BY o.id DESC",
            )
            as $o
        ) {
            echo '<div class="box">#' .
                fa($o["id"]) .
                " · " .
                dateFa($o["created"]) .
                " · " .
                h($o["email"]) .
                " · " .
                money($o["total"]) .
                " · " .
                statusFa($o["status"]);
            summaryItems($o);
            if (!empty($o["customer_snapshot"])) {
                $buyer = json_decode(secret($o["customer_snapshot"], true), true);
                if ($buyer) {
                    echo '<details><summary>مشخصات خریدار هنگام سفارش</summary><p>' .
                        h($buyer["name"] . " " . $buyer["last_name"] . " · " . $buyer["phone"] . " · " . $buyer["email"]) .
                        '</p><p>کد ملی <bdi dir="ltr">******' . h(substr($buyer["national_id"], -4)) .
                        '</bdi></p><p>' . h($buyer["address"] . " · کد پستی " . $buyer["postal_code"]) . '</p></details>';
                }
            }
            if ($o["status"] === "paid") {
                if ($o["address"]) {
                    form("ship", $o["id"], "row");
                    $list = ["آماده‌سازی", "ارسال شده", "تحویل شده"];
                    pick(
                        "stage",
                        "وضعیت",
                        array_combine($list, $list),
                        $o["stage"],
                    );
                    field("tracking", "کد رهگیری", $o["tracking"]);
                    endForm();
                }
                foreach (
                    q(
                        "SELECT * FROM items WHERE oid=? AND file IS NOT NULL",
                        $o["id"],
                    )
                    as $i
                ) {
                    echo "<p>" .
                        h($i["title"]) .
                        " · " .
                        dateFa($i["deadline"]) .
                        "</p>";
                    button("extend", $i["id"], "تمدید");
                    button("revoke", $i["id"], "لغو دانلود");
                }
                button("resendOrder", $o["id"], "ارسال مجدد رسید");
            }
            echo "</div>";
        }
        break;
    case "users":
        foreach (q("SELECT * FROM users ORDER BY id DESC") as $u) {
            echo '<div class="box line">' .
                h($u["name"] . " " . ($u["last_name"] ?? "") . " · " . $u["email"] . " · " . $u["phone"]) .
                " · " .
                ($u["verified"] ? "تأیید شده" : "تأیید نشده");
            if (!$u["admin"]) {
                button(
                    "block",
                    $u["id"],
                    $u["blocked"] ? "رفع مسدودی" : "مسدود کردن",
                );
            }
            echo "</div>";
        }
        break;
    case "payment":
        $production = !$cfg["local"];
        echo '<p>وضعیت فعلی درگاه · ' . (paymentEnabled() ? (opt("mode") === "live" ? "واقعی" : "آزمایشی") : "غیرفعال") . '</p>';
        form("payment", 0, "box stack");
        if ($production) {
            hidden("mode", "live");
            echo '<p>مرچنت‌کد درگاه همین دامنه را وارد کنید. برای بررسی اتصال، یک درخواست پرداخت واقعی به مبلغ ۱۰٬۰۰۰ تومان ساخته می‌شود. هیچ سفارش یا برداشتی انجام نمی‌شود. پس از پذیرش درخواست، پرداخت برای مشتریان فعال خواهد شد.</p>';
        } else pick(
            "mode",
            "وضعیت درگاه",
            ["off" => "غیرفعال", "sandbox" => "آزمایشی", "live" => "واقعی"] +
                ($cfg["local"]
                    ? ["local" => "شبیه‌سازی محلی بدون دریافت وجه"]
                    : []),
            opt("mode"),
        );
        field(
            "merchant",
            "مرچنت‌کد زرین‌پال (Merchant ID)" . (opt("merchant") ? " · برای حفظ شناسهٔ ذخیره‌شده خالی بگذارید" : ""),
            "",
            "password",
            'autocomplete="new-password"',
        );
        echo '<div>آدرس بازگشت <bdi dir="ltr">' . h(url("callback")) . '</bdi></div>';
        endForm($production ? "بررسی و فعال‌سازی پرداخت واقعی" : "ذخیره");
        if ($production && paymentEnabled()) {
            form("payment", 0, "inline");
            hidden("mode", "off");
            endForm("غیرفعال کردن درگاه");
        }
        echo "<h2>تراکنش‌ها</h2>";
        foreach (q("SELECT * FROM payments ORDER BY id DESC") as $p) {
            echo '<p class="box">سفارش #' .
                fa($p["oid"]) .
                " · " .
                dateFa($p["created"]) .
                " · " .
                h(
                    $p["state"] .
                        " " .
                        $p["mode"] .
                        " " .
                        $p["ref"] .
                        " " .
                        $p["authority"],
                ) .
                "</p>";
        }
        break;
    case "smtp":
        form("adminEmail", 0, "box stack");
        field("email", "ایمیل مدیر", $me["email"], "email");
        field("current", "رمز فعلی مدیر", "", "password");
        endForm("تغییر ایمیل مدیر");
        form("smtp", 0, "box stack");
        foreach (
            [
                "smtp" => "سرور SMTP",
                "port" => "پورت",
                "username" => "نام کاربری",
                "from" => "ایمیل فرستنده",
            ]
            as $k => $label
        ) {
            field($k, $label, opt($k));
        }
        field(
            "password",
            "رمز جدید SMTP",
            "",
            "password",
            'autocomplete="new-password"',
        );
        pick(
            "tls",
            "رمزنگاری",
            ["tls" => "STARTTLS", "ssl" => "SMTPS"],
            opt("tls"),
        );
        endForm();
        button("test", 0, "ارسال آزمایشی به ایمیل مدیر");
        foreach (q("SELECT * FROM mail ORDER BY id DESC LIMIT 100") as $m) {
            echo '<div class="box line">' .
                h($m["recipient"] . " · " . $m["subject"]) .
                " · " .
                ($m["sent"] ? "ارسال شد" : "تلاش‌ها " . fa($m["attempts"]));
            if (!$m["sent"]) {
                button("retry", $m["id"], "تلاش دوباره");
            }
            echo "</div>";
        }
        break;
    case "events":
        foreach (
            q("SELECT * FROM events ORDER BY id DESC LIMIT 150")
            as $event
        ) {
            echo "<p>" .
                dateFa($event["created"]) .
                " · #" .
                fa($event["actor"]) .
                " · " .
                h($event["event"]) .
                "</p>";
        }
}
