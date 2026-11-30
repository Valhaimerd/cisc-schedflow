function isBackdrop(event: MouseEvent) {
  const dialog = event.currentTarget;
  if (!(dialog instanceof HTMLDialogElement) || event.target !== dialog) return false;
  const bounds = dialog.getBoundingClientRect();
  return event.clientX < bounds.left || event.clientX >= bounds.right
    || event.clientY < bounds.top || event.clientY >= bounds.bottom;
}

export function dialogBackdrop(dismiss: () => void, busy: () => boolean = () => false) {
  let pressedOutside = false;
  return {
    pointerdown(event: PointerEvent) {
      pressedOutside = event.button === 0 && !busy() && isBackdrop(event);
    },
    pointercancel() {
      pressedOutside = false;
    },
    click(event: MouseEvent) {
      const dismissFromBackdrop = pressedOutside && isBackdrop(event) && !busy();
      pressedOutside = false;
      if (dismissFromBackdrop) dismiss();
    },
  };
}
