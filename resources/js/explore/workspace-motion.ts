import type { ObjectDirective } from "vue";

const activeMotion = new WeakMap<HTMLElement, Animation>();

export function revealWorkspaceContent(element: HTMLElement | null | undefined, id: string, offset = 0) {
  if (!element || !element.getClientRects().length || matchMedia("(prefers-reduced-motion: reduce)").matches) return;
  activeMotion.get(element)?.cancel();
  const frames = offset
    ? [{ opacity: 0.5, translate: `0 ${offset}px` }, { opacity: 1, translate: "0 0" }]
    : [{ opacity: 0.55 }, { opacity: 1 }];
  const animation = element.animate(frames, { duration: 180, easing: "cubic-bezier(.2,.65,.3,1)" });
  animation.id = id;
  activeMotion.set(element, animation);
}

export const vDraftMotion: ObjectDirective<HTMLElement, string | undefined> = {
  updated(slot, { value, oldValue }) {
    if (value === oldValue) return;
    if (value) {
      revealWorkspaceContent(slot.querySelector("strong"), "workspace-draft-add", -5);
    } else {
      revealWorkspaceContent(slot.querySelector("input"), "workspace-draft-remove", 3);
    }
  },
};
