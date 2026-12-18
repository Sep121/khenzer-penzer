const one = (s) => document.querySelector(s);
const menu = one(".category-toggle");
menu.onclick = () => {
  menu.setAttribute("aria-expanded", String(menu.getAttribute("aria-expanded") !== "true"));
};
document.addEventListener("keydown", (e) => {
  if (e.key === "Escape" && menu.getAttribute("aria-expanded") === "true") {
    menu.setAttribute("aria-expanded", "false");
    menu.focus();
  }
});
const trashDialog = one("#trash-dialog");
if (trashDialog) {
  document.querySelectorAll("[data-product]").forEach((button) => {
    button.onclick = () => {
      trashDialog.querySelector("b").textContent = button.dataset.title;
      trashDialog.querySelector('[name="id"]').value = button.dataset.product;
      trashDialog.showModal();
    };
  });
  trashDialog.querySelector(".cancel").onclick = () => trashDialog.close();
}
const slides = document.querySelectorAll(".hero article");
let slide = 0;
function next() {
  slides[slide].hidden = true;
  slide = (slide + 1) % slides.length;
  slides[slide].hidden = false;
}
if (slides.length > 1) {
  slides[1].hidden = true;
  const b = document.createElement("button");
  b.textContent = "←";
  b.ariaLabel = "بنر بعدی";
  b.onclick = next;
  one(".hero").append(b);
  if (!matchMedia("(prefers-reduced-motion: reduce)").matches)
    setInterval(next, 6500);
}
document
  .querySelectorAll(".thumb")
  .forEach(
    (b) => (b.onclick = () => (one(".mainImg").src = b.firstElementChild.src)),
  );
if (one("#physical")) {
  const kind = one("[name=kind]");
  kind.onchange = () => {
    for (const t of ["physical", "digital"])
      one("#" + t).hidden = kind.value !== t;
  };
  kind.onchange();
}
const input = one(".search input"),
  results = one("#results");
let timer,
  seq = 0;
input.oninput = () => {
  clearTimeout(timer);
  const n = ++seq;
  results.replaceChildren();
  if (!input.value.trim()) return;
  timer = setTimeout(async () => {
    const data = await fetch("search?q=" + encodeURIComponent(input.value))
      .then((r) => r.json())
      .catch(() => []);
    if (seq !== n) return;
    for (const p of data) {
      const a = document.createElement("a");
      a.textContent = p.title;
      a.href = "product?id=" + p.id;
      results.append(a);
    }
  }, 220);
};
document.addEventListener("click", (e) => {
  if (!e.target.closest(".search")) results.replaceChildren();
});
document.addEventListener("keydown", (e) => {
  if (e.key === "Escape") results.replaceChildren();
});
