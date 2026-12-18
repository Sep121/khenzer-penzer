<?php
function fa($v)
{
    return strtr(
        (string) $v,
        array_combine(range(0, 9), mb_str_split("۰۱۲۳۴۵۶۷۸۹")),
    );
}
function money($v)
{
    return fa(number_format($v)) . " تومان";
}
function dateFa($date)
{
    if (!$date) {
        return "—";
    }
    $ts = strtotime($date);
    $year = (int) date("Y", $ts);
    $y = $year - 1600;
    $m = (int) date("n", $ts);
    $z = $y + ($m > 2 ? 1 : 0);
    $d =
        365 * $y +
        intdiv($z + 3, 4) -
        intdiv($z + 99, 100) +
        intdiv($z + 399, 400) -
        80 +
        date("j", $ts) +
        [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334][$m - 1];
    $j = 979 + 33 * intdiv($d, 12053);
    $d %= 12053;
    $j += 4 * intdiv($d, 1461);
    $d %= 1461;
    if ($d > 365) {
        $j += intdiv($d - 1, 365);
        $d = ($d - 1) % 365;
    }
    $month = $d < 186 ? 1 + intdiv($d, 31) : 7 + intdiv($d - 186, 30);
    $day = 1 + ($d < 186 ? $d % 31 : ($d - 186) % 30);
    return fa(sprintf("%04d/%02d/%02d ", $j, $month, $day) . date("H:i", $ts));
}
function img($name)
{
    return h(url("assets/" . $name));
}
function linkTo($path, $label, $class = "")
{
    echo '<a class="' .
        h($class) .
        '" href="' .
        h(url($path)) .
        '">' .
        h($label) .
        "</a>";
}
function hidden($k, $v)
{
    echo '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">';
}
function form($a, $id = 0, $class = "stack")
{
    global $tab;
    echo '<form method="post" class="' .
        $class .
        '"' .
        ($a === "product" || $a === "store"
            ? ' enctype="multipart/form-data"'
            : "") .
        ">";
    hidden("csrf", $_SESSION["csrf"]);
    hidden("action", $a);
    hidden("id", $id);
    hidden("tab", $tab ?? "");
}
function endForm($title = "ذخیره")
{
    echo "<button>" . h($title) . "</button></form>";
}
function button($a, $id, $title)
{
    form($a, $id, "inline");
    endForm($title);
}
function field($name, $label, $value = "", $type = "text", $attrs = "")
{
    echo "<label>" .
        h($label) .
        '<input type="' .
        $type .
        '" name="' .
        $name .
        '" value="' .
        h($value) .
        '" ' .
        $attrs .
        "></label>";
}
function area($name, $label, $value = "")
{
    echo "<label>" .
        $label .
        '<textarea name="' .
        $name .
        '">' .
        h($value) .
        "</textarea></label>";
}
function pick($name, $label, $options, $value)
{
    echo "<label>" . $label . '<select name="' . $name . '">';
    foreach ($options as $k => $v) {
        echo '<option value="' .
            h($k) .
            '" ' .
            ((string) $value === (string) $k ? "selected" : "") .
            ">" .
            h($v) .
            "</option>";
    }
    echo "</select></label>";
}
function pricing($p)
{
    if ($p["sale"]) {
        echo "<s>" .
            money($p["price"]) .
            "</s> <em>" .
            fa(round(100 - ($p["sale"] * 100) / $p["price"])) .
            "٪</em> ";
    }
    echo "<strong>" . money($p["sale"] ?: $p["price"]) . "</strong>";
}
function grid($products)
{
    echo '<div class="grid">';
    $count = 0;
    foreach ($products as $p) {
        $count++;
        echo '<a class="card" href="' .
            url("product?id=" . $p["id"]) .
            '"><img loading="lazy" src="' .
            img($p["image"]) .
            '" alt=""><small>' .
            ($p["kind"] === "digital"
                ? "↓ دانلودی"
                : ($p["stock"]
                    ? "کالای فیزیکی"
                    : "ناموجود")) .
            "</small><b>" .
            h($p["title"]) .
            "</b><div>";
        pricing($p);
        echo "</div></a>";
    }
    echo "</div>";
    if (!$count) {
        echo "<p>محصولی یافت نشد.</p>";
    }
}
function addressFields($u)
{
    if (isset($_SESSION["customerDraft"])) {
        $draft = json_decode(secret($_SESSION["customerDraft"], true), true);
        unset($_SESSION["customerDraft"]);
        if (($draft[0] ?? null) === $u["id"]) {
            $u = $draft[1] + $u;
        }
    }
    $saved = secret($u["national_id"] ?? "", true);
    $digits = 'dir="ltr" inputmode="numeric" pattern="[0-9۰-۹٠-٩]{10}" maxlength="10"';
    echo '<div class="customer-fields">';
    field("name", "نام", $u["name"], "text", 'required maxlength="100" autocomplete="given-name"');
    field("last_name", "نام خانوادگی", $u["last_name"] ?? "", "text", 'required maxlength="100" autocomplete="family-name"');
    field("phone", "شماره موبایل", $u["phone"], "tel", 'dir="ltr" required autocomplete="tel-national" placeholder="09123456789" maxlength="11" pattern="[0۰٠][9۹٩][0-9۰-۹٠-٩]{9}"');
    field("national_id", $saved ? "کد ملی جدید (اختیاری)" : "کد ملی", "", "text",
        $digits . ' autocomplete="off" ' . ($saved ? 'placeholder="******' . h(substr($saved, -4)) . '"' : 'required placeholder="۱۰ رقم"'));
    field("postal_code", "کد پستی", $u["postal_code"] ?? "", "text", $digits . ' required autocomplete="postal-code" placeholder="۱۰ رقم"');
    field("email", "ایمیل حساب", $u["email"], "email", 'dir="ltr" required readonly autocomplete="email"');
    echo '</div><label>نشانی پستی کامل<textarea name="address" required minlength="10" maxlength="1000" autocomplete="street-address" placeholder="استان، شهر، خیابان، کوچه، پلاک و واحد">' .
        h($u["address"]) . '</textarea></label>';
    if ($saved) echo '<small>برای حفظ کد ملی ثبت‌شده، کادر کد ملی جدید را خالی بگذارید.</small>';
}
function summaryItems($o)
{
    foreach (q("SELECT * FROM items WHERE oid=?", $o["id"]) as $i) {
        echo "<p>" .
            h($i["title"]) .
            " × " .
            fa($i["qty"]) .
            " · " .
            money($i["price"] * $i["qty"]) .
            "</p>";
    }
    echo "<p>ارسال " .
        money($o["shipping"]) .
        " · " .
        h($o["address"]) .
        "</p>";
}
function statusFa($s)
{
    return [
        "pending" => "در انتظار پرداخت",
        "paid" => "پرداخت شده",
        "expired" => "منقضی",
    ][$s] ?? $s;
}
