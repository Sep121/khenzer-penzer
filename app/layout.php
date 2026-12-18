<?php if ($page === "cart") $cartView = cart(); ?>
<!doctype html>
<html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= h(opt("title")) ?> | فروشگاه اینترنتی</title>
<link rel="icon" href="<?= img(opt("logo") ?: "logo.svg") ?>">
<script src="<?= img("theme.js") ?>"></script>
<link rel="stylesheet" href="<?= img("site.css") ?>?v=4"><script defer src="<?= img(
    "site.js",
) ?>?v=2"></script></head>
<body><header><div class="wrap top">
<a class="brand" href="<?= url() ?>"><img src="<?= img(
    opt("logo") ?: "logo.svg",
) ?>" alt=""><?= h(opt("title")) ?></a>
<form class="search" action="<?= url("shop") ?>"><input name="q" value="<?= h(
    $_GET["q"] ?? "",
) ?>" placeholder="جستجو در خنزر پنزر..." aria-label="جستجوی کالا" autocomplete="off"><button aria-label="جستجو"><svg viewBox="0 0 24 24"><circle cx="10" cy="10" r="7"/><path d="M15 15L21 21"/></svg></button><div id="results"></div></form>
<?php
if ($admin) {
    linkTo("admin", "مدیریت", "admin-link");
}
linkTo(
    $me ? "account" : "login",
    $me ? "حساب من" : "ورود | ثبت‌نام",
    "outline",
);
?>
<button id="theme" type="button" aria-label="حالت تاریک">
<svg class="moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 13A9 9 0 0 1 11 3a9 9 0 1 0 10 10Z"/></svg>
<svg class="sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.5 1.5m11 11L19 19M5 19l1.5-1.5m11-11L19 5"/></svg>
</button>
<a class="basket" href="<?= url(
    "cart",
) ?>" aria-label="سبد خرید"><svg viewBox="0 0 24 24"><path d="M2 3h3l3 13h12l2-10H6M10 20a1 1 0 1 1-2 0 1 1 0 1 1 2 0M20 20a1 1 0 1 1-2 0 1 1 0 1 1 2 0"/></svg><em><?= fa(
    array_sum($_SESSION["cart"] ?? []),
) ?></em></a>
</div><nav class="wrap catalog" aria-label="دسته‌بندی کالاها">
<button type="button" class="category-toggle" aria-expanded="false" aria-controls="categories">☰ دسته‌بندی‌ها</button>
<div id="categories"><?php
linkTo("shop", "همه کالاها");
foreach ($cats as $c) {
    linkTo("shop?cat=" . $c["id"], $c["title"]);
}
?></div><?php linkTo("shop?discount=1", "٪  پیشنهادهای ویژه", "hot");
?></nav></header>
<main class="wrap">
<?php
if (opt("mode") === "local" && in_array($page, ["admin", "cart"])) {
    echo "<aside>حالت آزمایش محلی فعال است. پرداخت شبیه‌سازی می‌شود.</aside>";
}
if ($flash) {
    echo "<aside>" . h($flash) . "</aside>";
}
switch ($page): case "": ?>
<section class="hero">
<?php foreach (["", "2"] as $suffix):
    if (!opt("banner" . $suffix) || !row("SELECT id FROM products WHERE id=? AND active=1", (int) opt("link" . $suffix))) {
        continue;
    } ?>
<article><img src="<?= img(
    opt("banner" . $suffix),
) ?>" alt=""><div><b>منتخب خنزر پنزر</b><h1><?= h(
    opt("headline" . $suffix),
) ?></h1>
<?php linkTo(
    "product?id=" . (int) opt("link" . $suffix),
    "مشاهده محصول  ←",
    "btn",
); ?></div></article>
<?php
endforeach; ?>
</section>
<div class="line"><h2><span>٪</span> پیشنهادهای ویژه</h2><?php linkTo(
    "shop?discount=1",
    "مشاهده همه ←",
); ?></div>
<?php grid(
    q("SELECT * FROM products WHERE active=1 AND sale>0 ORDER BY id LIMIT 4"),
); ?>
<h2>تازه‌ترین محصولات</h2>
<?php grid(
    q("SELECT * FROM products WHERE active=1 ORDER BY id DESC LIMIT 4"),
); ?>
<h2>پرفروش‌ترین‌ها</h2>
<?php
grid(
    q(
        "SELECT p.* FROM products p LEFT JOIN (SELECT pid,SUM(qty) n FROM items JOIN orders ON oid=orders.id WHERE status='paid' GROUP BY pid) t ON p.id=pid WHERE active=1 ORDER BY n DESC,p.id LIMIT 4",
    ),
);
break;
case "shop":
        $cat = (int) ($_GET["cat"] ?? 0);
        $kind = $_GET["kind"] ?? "";
        $sort = $_GET["sort"] ?? "";
        $discount = isset($_GET["discount"]);
        $min = max(0, (int) ($_GET["min"] ?? 0));
        $max = (int) ($_GET["max"] ?? 0) ?: 99999999999;
        echo "<h1>" .
            ($discount ? "پیشنهادهای ویژه" : "همه کالاها") .
            '</h1><form class="row box">';
        field("q", "جستجو", $_GET["q"] ?? "");
        pick(
            "cat",
            "دسته",
            [0 => "همه"] + array_column($cats, "title", "id"),
            $cat,
        );
        pick(
            "kind",
            "نوع",
            ["" => "همه", "digital" => "دانلودی", "physical" => "فیزیکی"],
            $kind,
        );
        field("min", "از تومان", $min, "number");
        field("max", "تا تومان", $_GET["max"] ?? "", "number");
        pick(
            "sort",
            "ترتیب",
            ["" => "جدیدترین", "asc" => "ارزان‌ترین", "desc" => "گران‌ترین"],
            $sort,
        );
        if ($discount) {
            hidden("discount", 1);
        }
        endForm("اعمال");
        $order =
            ["asc" => "cost ASC", "desc" => "cost DESC"][$sort] ?? "id DESC";
        grid(
            q(
                "SELECT *,IF(sale>0,sale,price) cost FROM products WHERE active=1 AND title LIKE ? AND (?=0 OR cat=?) AND (?='' OR kind=?) AND (?=0 OR sale>0) HAVING cost BETWEEN ? AND ? ORDER BY $order",
                "%" . ($_GET["q"] ?? "") . "%",
                $cat,
                $cat,
                $kind,
                $kind,
                (int) $discount,
                $min,
                $max,
            ),
        );
        break;
    case "product":

        $p = row("SELECT * FROM products WHERE active=1 AND id=?", $id);
        if (!$p) {
            http_response_code(404);
            echo "کالا پیدا نشد.";
            break;
        }
        ?>
<section class="box split"><div><img class="mainImg" src="<?= img(
    $p["image"],
) ?>" alt="">
<?php foreach (
    array_filter([$p["image"], $p["extra"], $p["third"]])
    as $image
) {
    echo '<button class="thumb"><img src="' .
        img($image) .
        '" alt="تصویر محصول"></button>';
} ?></div>
<div><h1><?= h($p["title"]) ?></h1><p><?= nl2br(
    h($p["details"]),
) ?></p><p><?= nl2br(h($p["spec"])) ?></p>
<p><?= $p["file"]
    ? "فایل " .
        h(pathinfo($p["filename"], PATHINFO_EXTENSION)) .
        " · " .
        fa(round(filesize($cfg["files"] . "/" . $p["file"]) / 1024, 1)) .
        " کیلوبایت · اعتبار دانلود " .
        fa($p["days"]) .
        " روز"
    : "وزن " . fa($p["weight"]) . " گرم · موجودی " . fa($p["stock"]) ?></p>
<div><?php pricing($p); ?></div><br>
<?php if ($p["file"] || $p["stock"]) {
    button("add", $id, "افزودن به سبد خرید");
} else {
    echo "ناموجود";
} ?></div></section>
<h2>محصولات مرتبط</h2>
<?php
grid(
    q(
        "SELECT * FROM products WHERE active=1 AND cat=? AND id<>? LIMIT 4",
        $p["cat"],
        $id,
    ),
);
break;

    case "cart":
        [$rows, $total, $fee, $physical] = $cartView;
        echo "<h1>سبد خرید</h1>";
        if (!$rows) {
            echo "سبد شما خالی است. ";
            linkTo("shop", "دیدن کالاها");
            break;
        }
        foreach ($rows as $p) {
            echo '<div class="box row"><img class="mini" src="' .
                img($p["image"]) .
                '" alt=""><b>' .
                h($p["title"]) .
                "</b><strong>" .
                money($p["sum"]) .
                "</strong>";
            if (!$p["file"]) {
                form("change", $p["id"], "row");
                field("qty", "تعداد", $p["qty"], "number", 'min="1" max="99"');
                endForm("تغییر");
            }
            form("change", $p["id"], "inline");
            hidden("qty", 0);
            endForm("حذف");
            echo "</div>";
        }
        echo "<h3>هزینه ارسال " .
            money($fee) .
            " · جمع کل " .
            money($total) .
            "</h3>";
        if (!paymentEnabled()) {
            echo "<aside>پرداخت آنلاین فعلاً غیرفعال است. سبد خرید شما محفوظ می‌ماند.</aside>";
        }
        if (!$me) {
            linkTo("login", "ورود و ادامه خرید", "btn");
        } elseif (!$me["verified"]) {
            linkTo("resend", "تأیید ایمیل برای ادامه");
        } else {
            form(paymentEnabled() ? "buy" : "profile", 0, "box stack");
            echo '<h2>مشخصات خریدار</h2><small>برای ثبت سفارش همهٔ مشخصات لازم است. اطلاعات شما برای خرید بعدی در حساب ذخیره می‌شود.</small>';
            hidden("total", $total);
            addressFields($me);
            if (!paymentEnabled()) {
                endForm("ذخیره مشخصات");
            } else endForm(
                opt("mode") === "local"
                    ? "شبیه‌سازی پرداخت بدون دریافت وجه"
                    : "پرداخت با زرین‌پال",
            );
        }
        break;
    case "admin":
        require "app/admin.php";
        break;
    case "account":
    case "login":
    case "register":
    case "forgot":
    case "verify":
    case "reset":
    case "resend":
        require "app/account.php";
        break;
    default:
        http_response_code(404);
        echo "صفحه پیدا نشد.";
endswitch;
?>
</main>
<footer><div class="wrap line"><b><?= h(opt("title")) ?></b><span><?= h(
    opt("contact"),
) ?></span><?php linkTo(
    "account",
    "پیگیری سفارش",
); ?></div></footer></body></html>
