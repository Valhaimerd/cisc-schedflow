import { computed, shallowRef } from "vue";
import type { PreviewEntry, ScheduleDrop, ScheduledEntry } from "./preview-schedule";

export type PlacementIssue = { message: string; section?: string };
type MovePlan = { issue?: PlacementIssue; updated?: ScheduledEntry[]; swapped?: boolean };

export function clickedScheduleBackground(event: MouseEvent) {
  return event.target instanceof Element
    && !event.target.closest("button, input, select, textarea, label, a, .week-drop-column, .library-card");
}

type Options = {
  entries: () => readonly ScheduledEntry[];
  canMove: (entry: PreviewEntry) => boolean;
  validate: (entry: ScheduledEntry, otherEntries: readonly ScheduledEntry[]) => PlacementIssue | undefined;
  update: (entries: ScheduledEntry[]) => string;
};

function atSlot(entry: ScheduledEntry, { day, start, date, venue }: ScheduleDrop): ScheduledEntry {
  return {
    ...entry, day, start, end: start + (entry.end - entry.start),
    ...(date ? { date } : {}),
    ...(venue ? { roomId: venue.id, roomLabel: venue.name } : {}),
  };
}

export function useScheduleMove({ entries, canMove, validate, update }: Options) {
  const dragged = shallowRef<string | null>(null);
  const picked = shallowRef<string | null>(null);
  const moving = computed(() => entries().find((entry) => entry.id === (dragged.value ?? picked.value) && canMove(entry)));
  const minutes = computed(() => moving.value ? (moving.value.end - moving.value.start) * 60 : undefined);
  const dragMinutes = computed(() => dragged.value ? minutes.value : undefined);
  const pickMinutes = computed(() => picked.value ? minutes.value : undefined);

  function drag(entry: PreviewEntry | null) {
    if (entry && !canMove(entry)) return;
    if (entry) picked.value = null;
    dragged.value = entry?.id ?? null;
  }

  function pick(entry: PreviewEntry) {
    if (canMove(entry)) picked.value = entry.id;
  }

  function cancel() {
    dragged.value = null;
    picked.value = null;
  }

  function plan(target: ScheduleDrop): MovePlan | undefined {
    const source = moving.value;
    if (!source) return;
    const other = entries().find((entry) => entry.id === target.swapId && entry.id !== source.id);
    if (other && !canMove(other)) return { issue: { message: "This booking is read-only and cannot be swapped." } };
    if (!other && source.day === target.day && source.start === target.start
      && (!target.date || source.date === target.date) && (!target.venue || source.roomId === target.venue.id)) return {};

    const moved = atSlot(source, other ?? target);
    const swapped = other && atSlot(other, source);
    const rest = entries().filter(({ id }) => id !== source.id && id !== other?.id);
    const issue = validate(moved, swapped ? [...rest, swapped] : rest)
      ?? (swapped && validate(swapped, [...rest, moved]));
    if (issue) return { issue: other ? { ...issue, message: `Swap blocked. ${issue.message}` } : issue };
    return {
      swapped: !!other,
      updated: entries().map((entry) => entry.id === moved.id ? moved : swapped && entry.id === swapped.id ? swapped : entry),
    };
  }

  function issueAt(target: ScheduleDrop) {
    return plan(target)?.issue?.message ?? "";
  }

  function place(target: ScheduleDrop) {
    const result = plan(target);
    if (result?.issue) return result;
    const message = result?.updated ? update(result.updated) : "";
    cancel();
    return message ? { issue: { message } } : result;
  }

  function outsideCalendar(event: DragEvent) {
    return !!dragged.value && !!moving.value && event.target instanceof Element
      && !!event.target.closest(".editor-workspace") && !event.target.closest(".editor-calendar");
  }

  function allowUnplace(event: DragEvent) {
    if (!outsideCalendar(event)) return;
    event.preventDefault();
    if (event.dataTransfer) event.dataTransfer.dropEffect = "move";
  }

  function unplace(event: DragEvent) {
    const entry = moving.value;
    if (!entry || !outsideCalendar(event)) return;
    event.preventDefault();
    const message = update(entries().filter(({ id }) => id !== entry.id));
    cancel();
    return message ? { issue: { message } } : { issue: undefined };
  }

  return { moving, dragMinutes, pickMinutes, drag, pick, cancel, issueAt, place, allowUnplace, unplace };
}
