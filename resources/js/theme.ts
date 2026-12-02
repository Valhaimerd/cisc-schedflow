import { readonly, shallowRef } from "vue";

export type Theme = "light" | "dark";

const preferenceKey = "schedflow.theme";
const systemDark = window.matchMedia("(prefers-color-scheme: dark)");

export function currentTheme(): Theme {
  const saved = document.documentElement.dataset.theme;
  return saved === "light" || saved === "dark" ? saved : systemDark.matches ? "dark" : "light";
}

const activeTheme = shallowRef(currentTheme());
export const theme = readonly(activeTheme);

function syncTheme() {
  activeTheme.value = currentTheme();
  document.querySelector<HTMLMetaElement>('meta[name="theme-color"]')?.setAttribute(
    "content", activeTheme.value === "dark" ? "#151617" : "#f1f6ef",
  );
}

systemDark.addEventListener("change", syncTheme);

export function setTheme(choice: Theme): void {
  document.documentElement.dataset.theme = choice;
  syncTheme();
  try {
    localStorage.setItem(preferenceKey, choice);
  } catch {
    // The root attribute keeps the choice for this page when storage is unavailable.
  }
}
