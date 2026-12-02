import { computed, onMounted, onUnmounted, shallowRef, type Ref } from "vue";

type Point = { x: number; y: number };
function clamp(n: number, min: number, max: number) { return Math.max(min, Math.min(n, max)); }

export function useTukiAnchor(home: Ref<HTMLElement | null>) {
  const frame = shallowRef({ x: 0, y: 0, width: 0, height: 0 });
  const origin = shallowRef<Point>({ x: 8, y: 8 });
  const relative = shallowRef<Point | null>(null);
  const size = computed(() => frame.value.width < 600 ? 42 : 52);
  const point = computed(() => {
    const f = frame.value;
    return {
      x: clamp(relative.value ? f.x + relative.value.x * (f.width - size.value) : origin.value.x, f.x + 8, f.x + f.width - size.value - 8),
      y: clamp(relative.value ? f.y + relative.value.y * (f.height - size.value) : origin.value.y, f.y + 8, f.y + f.height - size.value - 8),
    };
  });
  const launcherStyle = computed(() => ({ left: point.value.x + "px", top: point.value.y + "px", width: size.value + "px", height: size.value + "px" }));
  const panelStyle = computed(() => {
    const f = frame.value, at = point.value, mobile = f.width < 600;
    const width = Math.min(420, f.width - (mobile ? 16 : 24));
    const height = Math.min(540, f.height - (mobile ? 16 : 142));
    const x = at.x + size.value + 8 + width <= f.x + f.width - 12 ? at.x + size.value + 8 : at.x - width - 8;
    return { width: width + "px", height: height + "px",
      left: (mobile ? f.x + 8 : clamp(x, f.x + 12, f.x + f.width - width - 12)) + "px",
      top: (mobile ? f.y + f.height - height - 8 : clamp(at.y + size.value - height, f.y + 68, f.y + f.height - height - 70)) + "px" };
  });

  let observer: ResizeObserver | undefined;
  let capture: { pointer: number; start: Point; anchor: Point; moved: boolean } | undefined;
  let suppressClick = false;
  function update() {
    const v = window.visualViewport;
    frame.value = { x: v?.offsetLeft ?? 0, y: v?.offsetTop ?? 0, width: v?.width ?? innerWidth, height: v?.height ?? innerHeight };
    const rect = home.value?.getBoundingClientRect();
    if (rect) origin.value = { x: rect.x, y: rect.y };
  }
  function remember() {
    try { localStorage.setItem("schedflow-tuki-position", JSON.stringify(relative.value)); } catch { /* Position still applies to this page. */ }
  }
  function dock(edge: "left" | "right" | "home") {
    relative.value = edge === "home" ? null : { x: edge === "left" ? 0 : 1, y: .78 };
    remember();
  }
  function down(event: PointerEvent) {
    if (!event.isPrimary || event.button !== 0) return;
    suppressClick = false;
    capture = { pointer: event.pointerId, start: { x: event.clientX, y: event.clientY }, anchor: point.value, moved: false };
    (event.currentTarget as HTMLElement).setPointerCapture(event.pointerId);
  }
  function move(event: PointerEvent) {
    if (capture?.pointer !== event.pointerId) return;
    const dx = event.clientX - capture.start.x, dy = event.clientY - capture.start.y;
    if (!capture.moved && Math.hypot(dx, dy) < 6) return;
    capture.moved = true;
    const f = frame.value;
    relative.value = { x: clamp((capture.anchor.x + dx - f.x) / (f.width - size.value), 0, 1),
      y: clamp((capture.anchor.y + dy - f.y) / (f.height - size.value), 0, 1) };
  }
  function up(event: PointerEvent) {
    if (capture?.pointer !== event.pointerId) return;
    suppressClick = capture.moved;
    if (capture.moved) remember();
    capture = undefined;
  }
  function clicked(event: MouseEvent) {
    if (event.detail > 0 && suppressClick) { suppressClick = false; return false; }
    return true;
  }

  onMounted(() => {
    try {
      const stored = JSON.parse(localStorage.getItem("schedflow-tuki-position") ?? "null");
      if (stored && Number.isFinite(stored.x) && Number.isFinite(stored.y)) relative.value = stored;
    } catch { /* Use the theme control as the default anchor. */ }
    update();
    observer = new ResizeObserver(update);
    if (home.value?.parentElement) observer.observe(home.value.parentElement);
    window.addEventListener("resize", update);
    window.visualViewport?.addEventListener("resize", update);
    window.visualViewport?.addEventListener("scroll", update);
    document.addEventListener("animationend", update);
  });
  onUnmounted(() => {
    observer?.disconnect();
    window.removeEventListener("resize", update);
    window.visualViewport?.removeEventListener("resize", update);
    window.visualViewport?.removeEventListener("scroll", update);
    document.removeEventListener("animationend", update);
  });
  return { launcherStyle, panelStyle, ready: computed(() => frame.value.width > 0), dock, down, move, up, clicked };
}
