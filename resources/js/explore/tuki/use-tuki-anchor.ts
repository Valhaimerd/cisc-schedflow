import { computed, onMounted, onUnmounted, shallowRef, type Ref } from "vue";

type Point = { x: number; y: number };
const gap = 8;
function clamp(n: number, min: number, max: number) { return Math.max(min, Math.min(n, max)); }

function boxStyle({ x, y }: Point, width: number, height = width) {
  return { left: x + "px", top: y + "px", width: width + "px", height: height + "px" };
}

export function useTukiAnchor(open: Ref<boolean>, topControl: () => HTMLElement | null | undefined, launcher: Ref<HTMLElement | null>) {
  const frame = shallowRef({ x: 0, y: 0, width: 0, height: 0 });
  const toolbarBottom = shallowRef(0);
  const launcherTop = shallowRef(0);
  const position = shallowRef<Point | null>(null);
  const narrow = computed(() => frame.value.width < 600);
  const diameter = computed(() => narrow.value ? 58 : 68);
  const inset = computed(() => narrow.value ? 8 : 12);
  const start = computed(() => ({ x: frame.value.x + (narrow.value ? 8 : 32),
    y: narrow.value ? frame.value.y + 8 : Math.max(frame.value.y + 96, toolbarBottom.value + 16) }));
  const panelSize = computed(() => {
    const f = frame.value, margin = inset.value;
    const bubbleSpace = diameter.value + gap + 2 * margin;
    const aboveLauncher = launcherTop.value - f.y - bubbleSpace;
    const availableHeight = narrow.value ? f.height - bubbleSpace : f.height - 142;
    const height = narrow.value && aboveLauncher >= 220 ? Math.min(availableHeight, aboveLauncher) : availableHeight;
    return { width: Math.min(420, f.width - 2 * margin), height: Math.max(0, Math.min(540, height)) };
  });

  function clampBubble({ x, y }: Point) {
    const f = frame.value, size = diameter.value;
    return { x: clamp(x, f.x + gap, f.x + f.width - size - gap),
      y: clamp(y, f.y + gap, f.y + f.height - size - gap) };
  }
  function clampPanel({ x, y }: Point) {
    const f = frame.value, { width, height } = panelSize.value, margin = inset.value;
    return { x: clamp(x, f.x + margin, f.x + f.width - width - margin),
      y: clamp(y, f.y + margin, f.y + f.height - height - margin) };
  }
  const panelPoint = computed(() => {
    const { x, y } = start.value, offset = diameter.value + gap;
    return clampPanel(position.value ?? (narrow.value ? { x, y: y + offset } : { x: x + offset, y }));
  });
  const bubblePoint = computed(() => clampBubble(position.value ?? start.value));
  const bubbleStyle = computed(() => boxStyle(bubblePoint.value, diameter.value));
  const panelStyle = computed(() => boxStyle(panelPoint.value, panelSize.value.width, panelSize.value.height));

  let capture: { target: "bubble" | "panel"; pointer: number; start: Point; anchor: Point; moved: boolean } | undefined;
  let suppressClick = false;
  function update() {
    const v = window.visualViewport;
    frame.value = { x: v?.offsetLeft ?? 0, y: v?.offsetTop ?? 0, width: v?.width ?? innerWidth, height: v?.height ?? innerHeight };
    toolbarBottom.value = topControl()?.getBoundingClientRect().bottom ?? 0;
    launcherTop.value = launcher.value?.getBoundingClientRect().top ?? 0;
  }
  function down(event: PointerEvent, target: "bubble" | "panel") {
    if (capture || !event.isPrimary || event.button !== 0) return;
    if (target === "panel" && (event.target as Element).closest("button")) return;
    suppressClick = false;
    capture = { target, pointer: event.pointerId, start: { x: event.clientX, y: event.clientY },
      anchor: target === "panel" ? panelPoint.value : bubblePoint.value, moved: false };
    (event.currentTarget as HTMLElement).setPointerCapture(event.pointerId);
  }
  function move(event: PointerEvent) {
    if (capture?.pointer !== event.pointerId) return;
    const dx = event.clientX - capture.start.x, dy = event.clientY - capture.start.y;
    if (!capture.moved && Math.hypot(dx, dy) < 6) return;
    capture.moved = true;
    const point = { x: capture.anchor.x + dx, y: capture.anchor.y + dy };
    position.value = capture.target === "panel" ? clampPanel(point) : clampBubble(point);
  }
  function up(event: PointerEvent) {
    if (capture?.pointer !== event.pointerId) return;
    suppressClick = capture.target === "bubble" && capture.moved;
    capture = undefined;
  }
  function nudge(x: number, y: number) {
    const at = open.value ? panelPoint.value : bubblePoint.value;
    const point = { x: at.x + x, y: at.y + y };
    position.value = open.value ? clampPanel(point) : clampBubble(point);
  }
  function cancelDrag() {
    capture = undefined;
  }
  function collapse() {
    cancelDrag();
    position.value = panelPoint.value;
  }
  function clicked(event: MouseEvent) {
    if (event.detail > 0 && suppressClick) { suppressClick = false; return false; }
    return true;
  }

  onMounted(() => {
    update();
    window.addEventListener("resize", update);
    window.visualViewport?.addEventListener("resize", update);
    window.visualViewport?.addEventListener("scroll", update);
  });
  onUnmounted(() => {
    window.removeEventListener("resize", update);
    window.visualViewport?.removeEventListener("resize", update);
    window.visualViewport?.removeEventListener("scroll", update);
  });
  return { bubbleStyle, panelStyle, down, move, up, clicked, nudge, cancelDrag, collapse, update };
}
