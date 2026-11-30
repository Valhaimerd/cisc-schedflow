import type { gsap } from "gsap";

export function setupTravelingCta(
  root: HTMLElement,
  preference: MediaQueryList,
  signal: AbortSignal,
  getGsap: () => typeof gsap | undefined,
) {
  const header = root.querySelector("header");
  const hero = root.querySelector<HTMLAnchorElement>('[data-cta-place="hero"]');
  const nav = root.querySelector<HTMLAnchorElement>('[data-cta-place="nav"]');
  const bottom = root.querySelector<HTMLAnchorElement>('[data-cta-place="bottom"]');
  if (!header || !hero || !nav || !bottom) return;

  const slots = [hero, nav, bottom];
  let active = hero;
  let destination = hero;
  let flight: HTMLDivElement | undefined;
  let tween: gsap.core.Tween | undefined;
  let frame = 0;
  let scrollFrame = 0;
  let focusAfter = false;
  root.classList.add("cta-managed");

  function showOnly(target: HTMLAnchorElement) {
    slots.forEach((slot) => {
      const visible = slot === target;
      slot.setAttribute("aria-hidden", String(!visible));
      if (visible) slot.removeAttribute("tabindex");
      else slot.tabIndex = -1;
    });
    root.dataset.ctaLocation = target.dataset.ctaPlace;
  }

  const choose = () => {
    const headerBottom = header.getBoundingClientRect().bottom;
    const first = hero.getBoundingClientRect();
    const last = bottom.getBoundingClientRect();
    if (first.bottom > headerBottom + 4 && first.top < innerHeight) return hero;
    if (last.top < innerHeight - last.height * 0.65 && last.bottom > headerBottom + 4) return bottom;
    return nav;
  };

  function cancelFlight() {
    tween?.kill();
    tween = undefined;
    cancelAnimationFrame(frame);
    flight?.remove();
    flight = undefined;
  }

  function focusActive() {
    if (focusAfter) active.focus({ preventScroll: true });
    focusAfter = false;
  }

  function move(target: HTMLAnchorElement) {
    if (target === destination) return;
    const source = flight ?? active;
    const start = source.getBoundingClientRect();
    const startFont = parseFloat(getComputedStyle(source).fontSize);
    focusAfter ||= slots.some((slot) => slot === document.activeElement);
    cancelFlight();
    destination = target;

    const finish = () => {
      cancelFlight();
      active = target;
      showOnly(active);
      focusActive();
    };

    if (preference.matches) {
      finish();
      return;
    }

    slots.forEach((slot) => {
      slot.setAttribute("aria-hidden", "true");
      slot.tabIndex = -1;
    });
    const indicator = document.createElement("div");
    indicator.className = "cta-flight";
    indicator.setAttribute("aria-hidden", "true");
    const label = document.createElement("span");
    label.className = "cta-flight-label";
    label.textContent = "Explore CISC Schedflow";
    const arrow = document.createElement("span");
    arrow.className = "cta-flight-arrow";
    arrow.textContent = "↗";
    indicator.append(label, arrow);
    root.append(indicator);
    flight = indicator;
    root.dataset.ctaLocation = `moving-to-${target.dataset.ctaPlace}`;

    function draw(progress: number) {
      // Read the destination again so the flight can follow ongoing scrolling.
      const end = target.getBoundingClientRect();
      const targetStyle = getComputedStyle(target);
      const blend = (from: number, to: number) => `${from + (to - from) * progress}px`;
      Object.assign(indicator.style, {
        left: blend(start.left, end.left),
        top: blend(start.top, end.top),
        width: blend(start.width, end.width),
        height: blend(start.height, end.height),
        fontSize: blend(startFont, parseFloat(targetStyle.fontSize)),
        borderRadius: blend(5, parseFloat(targetStyle.borderRadius) || 5),
      });
    }

    draw(0);
    const animator = getGsap();
    if (animator) {
      const state = { progress: 0 };
      tween = animator.to(state, {
        progress: 1,
        duration: 0.72,
        ease: "power3.inOut",
        onUpdate: () => draw(state.progress),
        onComplete: finish,
      });
      return;
    }

    const began = performance.now();
    function tick(now: number) {
      const elapsed = Math.min(1, (now - began) / 720);
      draw(elapsed < 0.5 ? 4 * elapsed ** 3 : 1 - (-2 * elapsed + 2) ** 3 / 2);
      if (elapsed < 1) frame = requestAnimationFrame(tick);
      else finish();
    }
    frame = requestAnimationFrame(tick);
  }

  function schedule() {
    if (scrollFrame) return;
    scrollFrame = requestAnimationFrame(() => {
      scrollFrame = 0;
      move(choose());
    });
  }

  function settle() {
    cancelFlight();
    active = destination = choose();
    showOnly(active);
    focusActive();
  }

  settle();
  window.addEventListener("scroll", schedule, { passive: true, signal });
  window.addEventListener("resize", settle, { signal });
  window.addEventListener("pageshow", settle, { signal });
  preference.addEventListener("change", settle, { signal });
  signal.addEventListener("abort", () => {
    cancelFlight();
    cancelAnimationFrame(scrollFrame);
  }, { once: true });
}
