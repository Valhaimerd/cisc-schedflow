import { catalog } from "./card-builder-catalog";
import { resourceKey } from "./class-schedule/external-schedule";
import type { PreviewCard, ScheduledEntry } from "./preview-schedule";
import { isManuallyBuilt } from "./schedule-sources";

export const duplicateCardNotice = "This card already exists";

export function cardEditSnapshot(cards: readonly PreviewCard[]): string {
  return JSON.stringify([...cards].sort((a, b) => a.id.localeCompare(b.id)), (_key, value: unknown) => {
    if (!value || typeof value !== "object" || Array.isArray(value)) return value;
    return Object.fromEntries(Object.entries(value).sort(([a], [b]) => a.localeCompare(b)));
  });
}

export type RequiredLabPlacementIssue = { course: string; section: string; group: string; parts: number[] };

export function requiredLabPlacementIssues(cards: readonly PreviewCard[], entries: readonly ScheduledEntry[]): RequiredLabPlacementIssue[] {
  const placed = indexPlacedParts(entries.filter(({ mode }) => mode === "schedule"));
  const groups = new Map<string, PreviewCard[]>();
  for (const card of cards) {
    if (card.mode !== "schedule") continue;
    const lectureId = card.lab?.lectureId ?? card.id;
    const group = groups.get(lectureId) ?? [];
    group.push(card);
    groups.set(lectureId, group);
  }

  const issues: RequiredLabPlacementIssue[] = [];
  for (const [lectureId, group] of groups) {
    if (!group.some(({ id }) => placed.has(id))) continue;
    const lecture = group.find(({ id }) => id === lectureId);
    const labs = group.filter(({ lab }) => lab);
    if (!labs.length && !lecture?.requiredLabComponentIds?.length) continue;
    const course = lecture?.subject ?? group[0].subject;
    if (!lecture) {
      const section = group[0].lab?.baseSection ?? group[0].section;
      issues.push({ course, section, group: "Lecture card missing", parts: [] });
    }
    if (lecture?.requiredLabComponentIds?.some((component) => !labs.some(({ componentId }) => componentId === component))) {
      issues.push({ course, section: lecture.section, group: "Required lab group missing", parts: [] });
    }
    for (const card of group) {
      const parts = card.parts.flatMap((_, index) => placed.get(card.id)?.has(index) ? [] : [index + 1]);
      if (parts.length) {
        issues.push({ course, section: card.section, group: card.lab ? card.label : "Lecture", parts });
      }
    }
  }
  return issues;
}

type CardIdentity = Pick<PreviewCard, "mode" | "section" | "subject" | "assessmentType">
  & Partial<Pick<PreviewCard, "lab" | "components" | "examSubject" | "label" | "subjectId" | "sectionId" | "componentId">>;

function duplicateKey(card: CardIdentity, useSubjectId = true) {
  const section = useSubjectId && (card.sectionId || card.components?.section) || resourceKey(card.section);
  if (!section || card.components?.subject === "") return;
  if (card.lab) return card.lab.groupId && JSON.stringify([card.mode, card.lab.lectureId, card.componentId, card.lab.groupId]);
  const subject = resourceKey(card.mode === "exam" ? card.examSubject ?? card.label ?? card.subject : card.subject);
  if (!subject) return;
  const course = catalog.subject.find((item) => item.kind === "subject" && (
    resourceKey(item.name) === subject || resourceKey(item.code).replaceAll(" ", "") === subject.replaceAll(" ", "")
  ));
  const subjectIdentity = useSubjectId && (card.componentId || card.subjectId) || resourceKey(course?.name ?? subject);
  return JSON.stringify([card.mode, section, subjectIdentity, card.assessmentType]);
}

export function hasMatchingCard(cards: readonly PreviewCard[], candidate: CardIdentity, exceptId?: string | null) {
  const subject = candidate.componentId || candidate.subjectId;
  const section = candidate.sectionId || candidate.components?.section;
  return !!duplicateKey(candidate) && cards.some((card) => {
    if (card.id === exceptId || card.mode !== candidate.mode || card.assessmentType !== candidate.assessmentType) return false;
    if (candidate.lab || card.lab) return duplicateKey(candidate) === duplicateKey(card);
    const cardSection = card.sectionId || card.components?.section;
    const sameSection = section && cardSection ? section === cardSection : resourceKey(card.section) === resourceKey(candidate.section);
    if (!sameSection) return false;
    const cardSubject = card.componentId || card.subjectId;
    if (subject && cardSubject) return subject === cardSubject;
    return duplicateKey({ ...card, section: candidate.section }, false) === duplicateKey(candidate, false);
  });
}

export function findDuplicateCardIds(cards: readonly PreviewCard[], entries: readonly ScheduledEntry[]) {
  const placed = new Set(entries.map(({ cardId }) => cardId));
  for (const card of cards) {
    if (card.lab && placed.has(card.id)) placed.add(card.lab.lectureId);
  }

  const priority = (card: PreviewCard) => placed.has(card.id) ? 2 : card.fixed ? 1 : 0;
  const originals = new Map<string, PreviewCard>();
  const duplicates = new Set<string>();
  // Saved cards are prepended. Scan the oldest first to keep the original on ties.
  for (const card of [...cards].reverse()) {
    const key = duplicateKey(card);
    if (!key) continue;
    const original = originals.get(key);
    if (!original || priority(card) > priority(original)) {
      if (original) duplicates.add(original.id);
      originals.set(key, card);
    } else {
      duplicates.add(card.id);
    }
  }
  for (const card of cards) {
    if (card.lab && duplicates.has(card.lab.lectureId)) duplicates.add(card.id);
  }
  return duplicates;
}

export const cardFilterLabels = {
  all: "All cards",
  unplaced: "Unplaced",
  partial: "Partly placed",
  placed: "Placed",
  manual: "Custom Cards",
} as const;

export const builtCardFilterLabels = {
  ...cardFilterLabels,
  manual: "Custom cards",
} as const;

export type CardFilter = keyof typeof cardFilterLabels;
export type PlacedParts = ReadonlyMap<string, ReadonlySet<number>>;

export function indexPlacedParts(entries: readonly ScheduledEntry[]) {
  const byCard = new Map<string, Set<number>>();
  for (const { cardId, part } of entries) {
    const parts = byCard.get(cardId) ?? new Set<number>();
    parts.add(part);
    byCard.set(cardId, parts);
  }
  return byCard;
}

export function placementStatus(card: PreviewCard, placedParts: PlacedParts) {
  const count = placedParts.get(card.id)?.size ?? 0;
  if (!count) return "unplaced";
  return count === card.parts.length ? "placed" : "partial";
}

export function placementLabel(card: PreviewCard, placedParts: PlacedParts) {
  const status = placementStatus(card, placedParts);
  if (status === "partial") return `${placedParts.get(card.id)?.size} of ${card.parts.length} placed`;
  return cardFilterLabels[status];
}

export function cardMatchesFilter(card: PreviewCard, placedParts: PlacedParts, filter: CardFilter) {
  if (filter === "manual") return isManuallyBuilt(card);
  return filter === "all" || filter === placementStatus(card, placedParts);
}
