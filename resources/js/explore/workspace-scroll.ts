import Lenis from "lenis";

type Axis = "vertical" | "horizontal";

export function smoothWorkspaceScroll(workspace: HTMLElement) {
  const preference = matchMedia("(prefers-reduced-motion: reduce)");
  let active: { wrapper: HTMLElement; axis: Axis; lenis: Lenis } | undefined;
  let frame = 0;

  function release() {
    cancelAnimationFrame(frame);
    frame = 0;
    active?.lenis.destroy();
    active = undefined;
  }

  function tick(time: number) {
    frame = 0;
    if (!active?.wrapper.isConnected) return release();
    active.lenis.raf(time);
    if (active.lenis.isScrolling === "smooth") frame = requestAnimationFrame(tick);
  }

  function activate(event: WheelEvent | TouchEvent) {
    if (preference.matches || event.ctrlKey || ("touches" in event && event.touches.length !== 1)) return release();
    const path = event.composedPath();
    if (path.some((node) => node instanceof HTMLElement && node.matches("select, textarea, [contenteditable=true]"))) return release();
    const horizontalInput = "deltaX" in event && (Math.abs(event.deltaX) > Math.abs(event.deltaY) || event.shiftKey);
    for (const node of path) {
      if (node === workspace) break;
      if (!(node instanceof HTMLElement)) continue;
      const overflowsY = node.scrollHeight > node.clientHeight;
      const overflowsX = node.scrollWidth > node.clientWidth;
      if (!overflowsY && !overflowsX) continue;
      const style = getComputedStyle(node);
      const vertical = overflowsY && /^(auto|scroll)$/.test(style.overflowY);
      const horizontal = overflowsX && /^(auto|scroll)$/.test(style.overflowX);
      if (horizontalInput ? !horizontal : !vertical && !("touches" in event && horizontal)) continue;

      const axis = horizontalInput || !vertical ? "horizontal" : "vertical";
      if (active?.wrapper === node && active.axis === axis) return;
      release();
      const lenis = new Lenis({
        wrapper: node, content: node, orientation: axis, gestureOrientation: axis === "horizontal" ? "both" : axis,
        syncTouch: true, lerp: 0.17, naiveDimensions: true, autoResize: false, overscroll: false,
        virtualScroll: ({ event, deltaX, deltaY }) => !("touches" in event)
          || event.touches.length <= 1 && (axis === "vertical" || Math.abs(deltaX) >= Math.abs(deltaY)),
      });
      lenis.on("virtual-scroll", () => {
        if (!frame) frame = requestAnimationFrame(tick);
      });
      active = { wrapper: node, axis, lenis };
      return;
    }
    release();
  }

  const capture = { capture: true, passive: true };
  workspace.addEventListener("wheel", activate, capture);
  workspace.addEventListener("touchstart", activate, capture);
  preference.addEventListener("change", release);
  return () => {
    workspace.removeEventListener("wheel", activate, true);
    workspace.removeEventListener("touchstart", activate, true);
    preference.removeEventListener("change", release);
    release();
  };
}
