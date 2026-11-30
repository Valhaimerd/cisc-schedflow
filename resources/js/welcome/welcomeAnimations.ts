import { gsap } from "gsap";
import { ScrollTrigger } from "gsap/ScrollTrigger";
import Lenis from "lenis";

export function startWelcomeAnimations(root: HTMLElement, preference: MediaQueryList, signal: AbortSignal) {
  gsap.registerPlugin(ScrollTrigger);
  root.dataset.animationEngine = "gsap";
  const header = root.querySelector("header");
  const headerHeight = () => header?.offsetHeight ?? 0;
  const reveals = [...root.querySelectorAll<HTMLElement>(".reveal")];
  const steps = [...root.querySelectorAll<HTMLElement>("[data-step]")];
  const media = gsap.matchMedia(root);

  let lenis: Lenis | undefined;
  const tick = (time: number) => lenis?.raf(time * 1000);
  function startSmoothScroll() {
    if (preference.matches || lenis) return;
    lenis = new Lenis({
      autoRaf: false,
      lerp: 0.085,
      smoothWheel: true,
      syncTouch: false,
      anchors: { offset: -headerHeight() - 20 },
    });
    lenis.on("scroll", ScrollTrigger.update);
    gsap.ticker.add(tick);
    gsap.ticker.lagSmoothing(0);
    root.dataset.scrollEngine = "lenis";
  }

  function stopSmoothScroll() {
    if (!lenis) return;
    gsap.ticker.remove(tick);
    gsap.ticker.lagSmoothing(500, 33);
    lenis.destroy();
    lenis = undefined;
    delete root.dataset.scrollEngine;
  }

  preference.addEventListener(
    "change",
    (event) => {
      if (event.matches) stopSmoothScroll();
      else startSmoothScroll();
    },
    { signal },
  );
  window.addEventListener("pagehide", stopSmoothScroll, { signal });
  window.addEventListener(
    "pageshow",
    (event) => {
      if (event.persisted) startSmoothScroll();
    },
    { signal },
  );
  signal.addEventListener(
    "abort",
    () => {
      media.revert();
      stopSmoothScroll();
    },
    { once: true },
  );
  startSmoothScroll();

  // Media-query contexts automatically revert tweens on preference/layout changes.
  let heroIntroduced = false;
  media.add({ motion: "(prefers-reduced-motion: no-preference)", desktop: "(min-width: 761px)" }, (context) => {
    if (!context.conditions?.motion) return;
    const { desktop } = context.conditions;
    if (window.scrollY < 100 && !heroIntroduced) {
      heroIntroduced = true;
      gsap
        .timeline({ defaults: { duration: 0.8, ease: "power3.out" } })
        .from(".hero-copy > .eyebrow, .hero-description, .hero-actions, .hero-bottom", {
          y: 24,
          autoAlpha: 0,
          stagger: 0.1,
          clearProps: "opacity,visibility,transform",
        })
        .from(
          ".hero-line > span",
          {
            yPercent: 110,
            rotation: 3,
            autoAlpha: 0,
            duration: 1,
            stagger: 0.12,
            clearProps: "opacity,visibility,transform",
          },
          0.1,
        )
        .from(".hero-art", { y: 24, autoAlpha: 0, duration: 1, clearProps: "opacity,visibility,transform" }, 0.15)
        .from(
          ".floating-note",
          { y: 18, autoAlpha: 0, duration: 0.65, clearProps: "opacity,visibility,transform" },
          0.8,
        );
    }
    const sceneTimeline = gsap.timeline({
      scrollTrigger: {
        trigger: ".kinetic",
        start: () => "top " + headerHeight() + "px",
        end: "bottom bottom",
        scrub: 0.7,
        invalidateOnRefresh: true,
      },
    });
    sceneTimeline
      .fromTo(".kinetic-row-one", { xPercent: -25 }, { xPercent: 20, ease: "none" }, 0)
      .fromTo(".kinetic-row-two", { xPercent: 22 }, { xPercent: -20, ease: "none" }, 0)
      .fromTo(".kinetic-row-three", { xPercent: -18 }, { xPercent: 17, ease: "none" }, 0)
      .fromTo(".kinetic-orbit", { rotation: -45, scale: 0.8 }, { rotation: 135, scale: 1.2, ease: "none" }, 0)
      .fromTo(".label-room", { y: 40, rotation: -12 }, { y: -65, rotation: 10, ease: "none" }, 0)
      .fromTo(".label-class", { y: -30, rotation: 10 }, { y: 70, rotation: -12, ease: "none" }, 0)
      .fromTo(".label-time", { x: -20, y: 35 }, { x: 65, y: -45, ease: "none" }, 0)
      .to(".kinetic-meter span", { scaleX: 1, ease: "none" }, 0);
    gsap.utils.toArray<HTMLElement>(".hero-line").forEach((line, index) => {
      gsap.to(line, {
        xPercent: index % 2 === 0 ? -15 : 12,
        opacity: 0.2,
        ease: "none",
        scrollTrigger: { trigger: ".hero", start: "top top", end: "bottom top", scrub: 0.7 },
      });
    });
    gsap.utils.toArray<HTMLElement>(".button-primary").forEach((button) => {
      gsap.fromTo(
        button,
        { "--button-sheen": "-160%" },
        {
          "--button-sheen": "650%",
          ease: "none",
          scrollTrigger: { trigger: button, start: "top 90%", end: "bottom 15%", scrub: 0.6 },
        },
      );
    });

    reveals.forEach((element) => {
      gsap.from(element, {
        y: 28,
        autoAlpha: 0,
        duration: 0.8,
        ease: "power3.out",
        clearProps: "opacity,visibility,transform",
        scrollTrigger: { trigger: element, start: "top 91%", once: true },
      });
    });
    steps.forEach((step) => {
      gsap.from(step.children, {
        y: 22,
        autoAlpha: 0,
        stagger: 0.09,
        duration: 0.65,
        ease: "power2.out",
        clearProps: "opacity,visibility,transform",
        scrollTrigger: { trigger: step, start: desktop ? "top 76%" : "top 92%", once: true },
      });
    });
    if (desktop) {
      gsap.to(".orb", {
        y: 100,
        ease: "none",
        scrollTrigger: { trigger: ".hero", start: "top top", end: "bottom top", scrub: 1 },
      });
    }
  });

  // Follow the actual cursor position, like a drag without pressing a button.
  media.add(
    "(min-width: 761px) and (hover: hover) and (pointer: fine) and (prefers-reduced-motion: no-preference)",
    () => {
      const card = root.querySelector<HTMLElement>(".hero-art");
      const preview = root.querySelector<HTMLElement>(".preview-tilt");
      if (!card || !preview) return;
      // Give the preview more room while it follows the cursor.
      const hoverScale = 0.82;
      const options = { duration: 0.24, ease: "power3.out" };
      const xTo = gsap.quickTo(preview, "x", options);
      const yTo = gsap.quickTo(preview, "y", options);
      const scaleXTo = gsap.quickTo(preview, "scaleX", { duration: 0.3, ease: "power2.out" });
      const scaleYTo = gsap.quickTo(preview, "scaleY", { duration: 0.3, ease: "power2.out" });
      const follow = (event: PointerEvent) => {
        if (event.pointerType === "touch") return;
        const bounds = card.getBoundingClientRect();
        const rect = preview.getBoundingClientRect();
        // The unshifted center stays stable even while the wrapper is moving.
        const originX = rect.left + rect.width / 2 - Number(gsap.getProperty(preview, "x"));
        const originY = rect.top + rect.height / 2 - Number(gsap.getProperty(preview, "y"));
        const halfWidth = (preview.offsetWidth * hoverScale) / 2 + 12;
        const halfHeight = (preview.offsetHeight * hoverScale) / 2 + 12;
        const targetX = gsap.utils.clamp(bounds.left + halfWidth, bounds.right - halfWidth, event.clientX);
        const targetY = gsap.utils.clamp(bounds.top + halfHeight, bounds.bottom - halfHeight, event.clientY);
        scaleXTo(hoverScale);
        scaleYTo(hoverScale);
        xTo(targetX - originX);
        yTo(targetY - originY);
      };
      function reset() {
        xTo(0);
        yTo(0);
        scaleXTo(1);
        scaleYTo(1);
      }
      card.addEventListener("pointerenter", follow, { passive: true });
      card.addEventListener("pointermove", follow, { passive: true });
      card.addEventListener("pointerleave", reset);
      card.addEventListener("pointercancel", reset);
      window.addEventListener("blur", reset);
      window.addEventListener("resize", reset);
      return () => {
        card.removeEventListener("pointerenter", follow);
        card.removeEventListener("pointermove", follow);
        card.removeEventListener("pointerleave", reset);
        card.removeEventListener("pointercancel", reset);
        window.removeEventListener("blur", reset);
        window.removeEventListener("resize", reset);
        [xTo, yTo, scaleXTo, scaleYTo].forEach((to) => to.tween.kill());
        preview.style.removeProperty("transform");
      };
    },
  );

  ScrollTrigger.refresh();
  return {
    gsap,
    scrollToPosition(top: number) {
      if (!lenis) return false;
      lenis.scrollTo(top);
      return true;
    },
  };
}
