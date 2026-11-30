import { onBeforeUnmount, onMounted, type Ref } from "vue";
import { setupTravelingCta } from "./travelingCta";
import type { startWelcomeAnimations } from "./welcomeAnimations";

export function useWelcomeMotion(welcome: Readonly<Ref<HTMLElement | null>>) {
  const lifecycle = new AbortController();
  const { signal } = lifecycle;
  let motion: ReturnType<typeof startWelcomeAnimations> | undefined;

  onMounted(async () => {
    const root = welcome.value;
    if (!root) return;

    const preference = matchMedia("(prefers-reduced-motion: reduce)");
    setupScrollProgress(root, signal);
    setupTravelingCta(root, preference, signal, () => motion?.gsap);

    try {
      const { startWelcomeAnimations } = await import("./welcomeAnimations");
      if (!signal.aborted) motion = startWelcomeAnimations(root, preference, signal);
    } catch {
      if (!signal.aborted) setupNativeReveals(root, preference, signal);
    }
  });

  onBeforeUnmount(() => lifecycle.abort());

  function scrollToPosition(top: number) {
    if (motion?.scrollToPosition(top)) return;
    const reduced = matchMedia("(prefers-reduced-motion: reduce)").matches;
    window.scrollTo({ top, behavior: reduced ? "instant" : "smooth" });
  }

  return { scrollToPosition };
}

function setupScrollProgress(root: HTMLElement, signal: AbortSignal) {
  const progress = root.querySelector<HTMLElement>("#scroll-progress");
  if (!progress) return;

  let frame = 0;
  const update = () => {
    frame = 0;
    const range = document.documentElement.scrollHeight - innerHeight;
    const percent = range > 0 ? Math.min(100, Math.max(0, scrollY / range * 100)) : 0;
    progress.style.width = `${percent}%`;
  };
  function scheduleUpdate() {
    if (!frame) frame = requestAnimationFrame(update);
  }

  window.addEventListener("scroll", scheduleUpdate, { passive: true, signal });
  window.addEventListener("resize", scheduleUpdate, { signal });
  signal.addEventListener("abort", () => cancelAnimationFrame(frame), { once: true });
  update();
}

function setupNativeReveals(root: HTMLElement, preference: MediaQueryList, signal: AbortSignal) {
  root.dataset.animationEngine = "native";
  if (preference.matches || !("IntersectionObserver" in window)) return;

  root.classList.add("motion");
  const observer = new IntersectionObserver((entries) => {
    entries.forEach(({ isIntersecting, target }) => {
      if (!isIntersecting) return;
      target.classList.add("visible");
      observer.unobserve(target);
    });
  }, { threshold: 0.12 });

  function stop() {
    root.classList.remove("motion");
    observer.disconnect();
  }

  root.querySelectorAll(".reveal").forEach((element) => observer.observe(element));
  preference.addEventListener("change", (event) => {
    if (event.matches) stop();
  }, { signal });
  signal.addEventListener("abort", stop, { once: true });
}
