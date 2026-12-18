const fs = require("fs");
async function grab(file, url) {
  const r = await fetch(url);
  if (!r.ok) throw Error(url + " " + r.status);
  fs.writeFileSync(file, Buffer.from(await r.arrayBuffer()));
  console.log(file);
}
for (const dir of ["assets", "private/mailer"])
  fs.mkdirSync(dir, { recursive: true });
for (const f of ["PHPMailer.php", "Exception.php", "SMTP.php", "LICENSE"])
  grab(
    "private/mailer/" + f,
    "https://raw.githubusercontent.com/PHPMailer/PHPMailer/v7.5.0/" +
      (f == "LICENSE" ? "" : "src/") +
      f,
  ).catch(console.error);
grab(
  "assets/font.woff2",
  "https://cdn.jsdelivr.net/gh/rastikerdar/vazirmatn@v33.003/fonts/webfonts/Vazirmatn%5Bwght%5D.woff2",
).catch(console.error);
grab(
  "assets/OFL.txt",
  "https://raw.githubusercontent.com/rastikerdar/vazirmatn/master/OFL.txt",
).catch(console.error);
[
  "1505740420928-5e560c06d30e",
  "1542291026-7eec264c27ff",
  "1523275335684-37898b6baf30",
  "1516035069371-29a1b244cc32",
  "1544816155-12df9643f363",
  "1517842645767-c639042777db",
  "1550745165-9bc0b252726f",
  "1497215728101-856f4ea42174",
].forEach((id, i) =>
  grab(
    "assets/p" + i + ".jpg",
    "https://images.unsplash.com/photo-" + id + "?w=900&q=85",
  ).catch(console.error),
);
