(() => {
  const system = matchMedia("(prefers-color-scheme: dark)");
  const key = "kp-theme";
  let choice;
  try { choice = localStorage.getItem(key); } catch {}
  function apply() {
    const dark = choice ? choice === "dark" : system.matches;
    document.documentElement.dataset.theme = dark ? "dark" : "light";
    const button = document.getElementById("theme");
    if (button) {
      button.setAttribute("aria-pressed", String(dark));
      button.title = dark ? "روشن کردن صفحه" : "تاریک کردن صفحه";
    }
  }
  apply();
  system.addEventListener("change", apply);
  document.addEventListener("DOMContentLoaded", () => {
    apply();
    document.getElementById("theme").onclick = () => {
      choice = document.documentElement.dataset.theme === "dark" ? "light" : "dark";
      apply();
      try { localStorage.setItem(key, choice); } catch {}
    };
  });
})();
