<script setup lang="ts">
import { useScheduleFaculty } from "./schedule-directory";
import { computed, nextTick, reactive, shallowRef, useTemplateRef, watch } from "vue";
import { rooms } from "../../../lib/rooms";
import BuilderCatalog from "./BuilderCatalog.vue";
import { vDraftMotion } from "./workspace-motion";
import BuiltCardTile from "./BuiltCardTile.vue";
import CardDetailsPreview from "./CardDetailsPreview.vue";
import PlacedCardLocate from "./PlacedCardLocate.vue";
import {
  catalogDetails, catalogItemOrigin, catalogItemSource, catalogKinds, catalogLabels, catalogSourceLabels, catalogSummary, resolveCatalogInput,
  type CatalogItem, type CatalogKind, type CatalogSourceFilter,
} from "./card-builder-catalog";
import { builtCardFilterLabels, cardEditSnapshot, cardMatchesFilter, duplicateCardNotice, hasMatchingCard, indexPlacedParts, type CardFilter } from "./card-placement";
import { inactiveSectionIssue, isCiscServiceSubject, resolveClassOffering, type ClassCatalog } from "./class-builder";
import { classFacultySubjectProblem, hasCiscClassDetails, instructorNames, isCiscSubject, isMappedRoom, resolveExternalVenue, sectionNames } from "./class-schedule/external-resources";
import { resourceKey, sameResource, updateExternalPlacements } from "./class-schedule/external-schedule";
import { belongsToBuiltCard, scheduleRoomName, totalMinutes, type CardSaveResult, type PreviewCard, type ScheduledEntry, type TimetableMode } from "./preview-schedule";

const scheduleFaculty = useScheduleFaculty();
const props = defineProps<{
  leftOpen: boolean;
  rightOpen: boolean;
  mode: TimetableMode;
  term: number;
  classCatalog: ClassCatalog;
  cards: PreviewCard[];
  termEntries: ScheduledEntry[];
  scheduleLocked: boolean;
  lockedCardIds: ReadonlySet<string>;
  duplicateCardIds: ReadonlySet<string>;
  termClosed: boolean;
  saveCards: (term: number, cards: readonly PreviewCard[]) => CardSaveResult | Promise<CardSaveResult>;
  cardRemovalIssue: (id: string) => string;
  removeCard: (id: string) => string | Promise<string>;
}>();
const emit = defineEmits<{
  locate: [entry: ScheduledEntry, trigger: HTMLElement];
  selectCard: [selection: { id: string; label: string } | null];
  showLeft: [];
  showRight: [];
  close: [side: "left" | "right"];
}>();

const category = shallowRef<CatalogKind>("faculty");
const catalogQuery = shallowRef("");
const sourceFilter = shallowRef<CatalogSourceFilter>("all");
const draftTerm = shallowRef(props.term);
const saveError = shallowRef("");
const draftError = useTemplateRef<HTMLElement>("draftError");
const activeSave = shallowRef<{ term: number; cards: PreviewCard[] } | null>(null);
const builtQuery = shallowRef("");
const emptyBuiltFilters = { section: "", faculty: "", status: "all" as CardFilter };
const builtFilters = reactive({ ...emptyBuiltFilters });
const draft = shallowRef<Partial<Record<CatalogKind, CatalogItem>>>({});
type Faculty = Extract<CatalogItem, { kind: "faculty" }>;
type Subject = Extract<CatalogItem, { kind: "subject" }>;
type DraftSlot = { kind: CatalogKind; label: string; item?: CatalogItem; lab?: number };
type DraftField = DraftSlot | { kind: "settings"; label: string };
const draftId = shallowRef(crypto.randomUUID());
const manualDraft = reactive({ faculty: "", subject: "", section: "", labs: [] as string[] });
const draftRoom = shallowRef("");
const draftVenue = shallowRef("");
const draftMinutes = shallowRef<number>();
const totalTimeOptions = [
  { minutes: 60, label: "1:00" },
  { minutes: 90, label: "1:30" },
  { minutes: 120, label: "2:00" },
  { minutes: 150, label: "2:30" },
  { minutes: 180, label: "3:00" },
];
const labSuffixes = ["", "x", "y"];
const labFaculty = shallowRef<(Faculty | undefined)[]>([]);
const groupIds = shallowRef<string[]>([]);
const facultyTarget = shallowRef<number | undefined>();
const editingId = shallowRef<string | null>(null);
const editSnapshot = shallowRef("");
const selectedId = shallowRef<string | null>(null);
const dragged = shallowRef<{ item: CatalogItem; source: "catalog" | "draft"; lab?: number } | null>(null);
const catalogSearch = useTemplateRef<HTMLInputElement>("catalogSearch");
const builtSearch = useTemplateRef<HTMLInputElement>("builtSearch");
const builtList = useTemplateRef<HTMLDivElement>("builtList");
const builtResults = useTemplateRef<HTMLDivElement>("builtResults");

const loadingSubjects = computed(() => props.classCatalog.subjects);

function loadingSummary(item: CatalogItem) {
  const summary = catalogSummary(item);
  return item.kind === "subject" && isCiscServiceSubject(item) ? summary + " · CISC service subject" : summary;
}

function loadingSource(item: CatalogItem) {
  if (item.kind === "section") return item.programs.includes("BSIT") ? "internal" : "external";
  return catalogItemSource(item);
}

const shownCatalog = computed(() => {
  const query = catalogQuery.value.trim().toLowerCase();
  const items = { faculty: scheduleFaculty.value, subject: loadingSubjects.value, section: props.classCatalog.sections }[category.value];
  return items.filter((item) =>
    matchesCurriculum(item)
    && (sourceFilter.value === "all" || loadingSource(item) === sourceFilter.value)
    && `${item.name} ${loadingSummary(item)}`.toLowerCase().includes(query),
  ).map((item) => ({
    id: item.id, name: item.name, item,
    details: item.kind === "subject" && isCiscServiceSubject(item)
      ? [...catalogDetails(item), ["Source", "CISC service subject"]] as [string, string][]
      : catalogDetails(item),
    origin: catalogItemOrigin(item),
    blue: loadingSource(item) === "external",
    added: catalogTarget(item)?.id === item.id, duplicate: catalogDuplicate(item),
  }));
});
const draftFields = computed<DraftField[]>(() => [
  ...catalogKinds.map((kind) => ({ kind, label: kind === "faculty" && labFaculty.value.length ? "Lecture instructor" : catalogLabels[kind], item: draft.value[kind] })),
  { kind: "settings", label: "Placement details" },
  ...labFaculty.value.map((item, lab) => ({ kind: "faculty" as const, label: `Lab ${lab + 1} instructor`, item, lab })),
]);
const builtCards = computed(() => props.cards.filter((card) => card.mode === props.mode && card.components));
const eligibleCards = computed(() => props.cards.filter(({ id }) => !props.duplicateCardIds.has(id)));
const placedParts = computed(() => indexPlacedParts(props.termEntries));
const builtOptions = computed(() => {
  const cards = builtCards.value;
  return {
    sections: [...new Set(cards.map(({ section }) => section).filter(Boolean))].sort(),
    faculty: [...new Set(cards.map(({ instructor }) => instructor).filter(Boolean))].sort(),
  };
});
const labsByLecture = computed(() => {
  const groups = new Map<string, PreviewCard[]>();
  for (const card of props.cards) {
    if (!card.lab) continue;
    const labs = groups.get(card.lab.lectureId) ?? [];
    labs.push(card);
    groups.set(card.lab.lectureId, labs);
  }
  return groups;
});
const shownCards = computed(() => {
  const query = builtQuery.value.trim().toLowerCase();
  const { section, faculty, status } = builtFilters;
  return builtCards.value.filter((card) =>
    (!section || card.section === section)
    && (!faculty || card.instructor === faculty)
    && cardMatchesFilter(card, placedParts.value, status)
    && `${card.label} ${card.subject} ${card.instructor} ${card.section} ${card.externalVenue?.name ?? (card.roomId ? scheduleRoomName(card.roomId) : "")}`.toLowerCase().includes(query),
  );
});
const pendingCards = computed(() => activeSave.value?.term === props.term ? activeSave.value.cards : []);
const pendingIds = computed(() => new Set(pendingCards.value.map(({ id }) => id)));
const displayedCards = computed(() => [...pendingCards.value, ...shownCards.value.filter(({ id }) => !pendingIds.value.has(id))]);
const selectedCard = computed(() => shownCards.value.find((card) => card.id === selectedId.value));
watch(selectedCard, (card) => emit("selectCard", card ? { id: card.id, label: [card.label, card.section].filter(Boolean).join(" · ") } : null));
const selectedLecture = computed(() => {
  const card = selectedCard.value;
  return card?.lab ? builtCards.value.find(({ id }) => id === card.lab?.lectureId) : card;
});
const selectedHasLabs = computed(() => !!selectedLecture.value && labsFor(selectedLecture.value.id).length > 0);
const removeIssue = computed(() => selectedLecture.value ? props.cardRemovalIssue(selectedLecture.value.id) : "");
const removeError = shallowRef("");
const removing = shallowRef<{ id: string; term: number; group: boolean } | null>(null);
const removingGroupId = computed(() => removing.value?.term === props.term ? removing.value.id : "");
watch(selectedId, () => { removeError.value = ""; });
const editingCard = computed(() => builtCards.value.find(({ id }) => id === editingId.value));
const staleEditIssue = computed(() => {
  if (!editSnapshot.value || activeSave.value || draftTerm.value !== props.term) return "";
  const card = editingCard.value;
  if (!card) return "This class group was removed while you were editing. Cancel this edit to continue.";
  return editSnapshot.value === cardEditSnapshot([card, ...labsFor(card.id)])
    ? "" : "This class group changed while you were editing. Reopen it to use the latest details.";
});
const editHasPlacements = computed(() => !!editingCard.value && hasPlacements(editingCard.value.id));
const editingSourceLocked = computed(() => !!editingCard.value && groupLocked(editingCard.value.id));
const editBlocked = computed(() => editingSourceLocked.value || (editHasPlacements.value && (!editingCard.value || !canEditPlacements(editingCard.value.id))));
const selectedHasPlacements = computed(() => !!selectedLecture.value && hasPlacements(selectedLecture.value.id));
const selectedSourceLocked = computed(() => !!selectedLecture.value && groupLocked(selectedLecture.value.id));
const selectedEditBlocked = computed(() => props.termClosed || selectedSourceLocked.value
  || (selectedHasPlacements.value && (!selectedLecture.value || !canEditPlacements(selectedLecture.value.id))));
const chosenSubject = computed(() => {
  const item = draft.value.subject;
  if (item?.kind === "subject") {
    if (editingCard.value?.components?.subject === item.id) return item;
    return loadingSubjects.value.find(({ id }) => id === item.id) ?? item;
  }
  const match = subjectMatch.value;
  return match.status === "eligible" && match.item.kind === "subject" ? scopedSubject(match.item) : undefined;
});
const typedSubject = computed(() => !!manualDraft.subject.trim());
const typedTotal = computed({
  get: () => editHasPlacements.value && editingCard.value
    ? totalMinutes(editingCard.value) : draftMinutes.value ?? chosenSubject.value?.minutes ?? 60,
  set: (minutes: number) => { draftMinutes.value = minutes; },
});
const draftTimeOptions = computed(() => {
  const additional = [...new Set([chosenSubject.value?.minutes, typedTotal.value])].flatMap((minutes) => {
    if (!minutes || totalTimeOptions.some((option) => option.minutes === minutes)) return [];
    return [{ minutes, label: `${Math.floor(minutes / 60)}:${String(minutes % 60).padStart(2, "0")}` }];
  });
  return [...totalTimeOptions, ...additional].sort((first, second) => first.minutes - second.minutes);
});
const chosenSection = computed(() => {
  const item = draft.value.section;
  return props.classCatalog.sections.find(({ id, name }) => item ? id === item.id : sameResource(name, manualDraft.section));
});
const subjectMatch = computed(() => resolveCatalogInput(manualDraft.subject, props.classCatalog.references,
  new Set(loadingSubjects.value.filter((item) => eligibleSubject(item)).map(({ id }) => id))));

function eligibleSubject(subject: Subject, section = chosenSection.value) {
  return !section || resolveClassOffering(props.classCatalog, subject.id, section.id, "schedule").status === "eligible";
}

function scopedSubject(subject: Subject) {
  if (!chosenSection.value) return subject;
  const result = resolveClassOffering(props.classCatalog, subject.id, chosenSection.value.id, "schedule");
  if (result.status !== "eligible" || result.offering?.minutes === undefined) return subject;
  return { ...subject, minutes: result.offering.minutes };
}
const chosenFaculty = computed(() => draft.value.faculty ?? scheduleFaculty.value.find(({ name }) => sameResource(name, manualDraft.faculty)));
const requiresCatalogSubject = computed(() => !!chosenFaculty.value);
const draftDetails = computed(() => ({
  subject: chosenSubject.value?.name ?? manualDraft.subject.trim(),
  instructor: chosenFaculty.value?.name ?? knownName(manualDraft.faculty, props.classCatalog.instructors ?? instructorNames),
  section: chosenSection.value?.name ?? draft.value.section?.name ?? knownName(manualDraft.section, sectionNames),
}));
const requiresCatalogFaculty = computed(() => chosenSubject.value
  ? !chosenSubject.value.custom && !chosenSubject.value.external
  : isCiscSubject(draftDetails.value.subject, props.classCatalog.subjects));
const labInstructors = computed(() => labFaculty.value.map((item, index) =>
  item?.name ?? knownName(manualDraft.labs[index] ?? "", props.classCatalog.instructors ?? instructorNames),
));
const labFacultyProblems = computed(() => labInstructors.value.map((instructor) =>
  facultyProblemFor(instructor),
));
const draftHasComponents = computed(() => Object.values(draftDetails.value).some(Boolean));
const hasCiscMatch = computed(() => isCiscServiceSubject(chosenSubject.value)
  || hasCiscClassDetails({ ...draftDetails.value, externalSubject: chosenSubject.value?.external }, props.classCatalog));
const needsRoom = computed(() => !hasCiscMatch.value && Object.values(draftDetails.value).every(Boolean));
const externalVenue = computed(() => {
  if (needsRoom.value || sameResource(draftVenue.value, "Internal")) return undefined;
  const venue = resolveExternalVenue(draftVenue.value);
  return venue.id && !isMappedRoom(venue.id) ? venue : undefined;
});
const mappedDraftVenue = computed(() => {
  const { id } = resolveExternalVenue(draftVenue.value);
  return isMappedRoom(id) ? id : undefined;
});
const draftCards = computed(makeDraftCards);
function facultyProblemFor(instructor: string) {
  return chosenSubject.value?.custom ? "" : classFacultySubjectProblem(instructor, draftDetails.value.subject, requiresCatalogFaculty.value, scheduleFaculty.value.map(({ name }) => name));
}
const facultySubjectProblem = computed(() => facultyProblemFor(draftDetails.value.instructor));
const draftProblem = computed(() => {
  if (draftHasComponents.value && draftTerm.value !== props.term) return "Return to the term where you started this card.";
  if (staleEditIssue.value) return staleEditIssue.value;
  if (duplicatePair(draftDetails.value.section, draftDetails.value.subject, chosenSubject.value?.id)) return duplicateCardNotice;
  const sectionIssue = inactiveSectionIssue(props.classCatalog, draftDetails.value.section);
  if (sectionIssue && !sameResource(editingCard.value?.section ?? "", draftDetails.value.section)) return sectionIssue;
  const editing = editingCard.value;
  const subject = chosenSubject.value;
  const keepsSubject = !!subject && editing?.components?.subject === subject.id && sameResource(editing.section, draftDetails.value.section);
  const typed = subjectMatch.value;
  if (!keepsSubject && typed.status === "ambiguous") return `Choose a subject code. Matches: ${typed.items.map((item) => item.kind === "subject" ? item.code : item.name).join(", ")}.`;
  if (!keepsSubject && typed.status === "unavailable") {
    const match = typed.items[0];
    return chosenSection.value ? unavailableReason(match.id, chosenSection.value.id) : "This subject is unavailable in the selected term.";
  }
  if (subject && !keepsSubject && !loadingSubjects.value.some(({ id }) => id === subject.id)) return "This subject is unavailable in the selected term.";
  if (!keepsSubject && isCiscServiceSubject(subject) && !chosenSection.value) return "Choose an active section for this CISC service subject.";
  if (editing?.standardTemplate && !draftDetails.value.instructor) return "Assign faculty before completing this card.";
  if (facultySubjectProblem.value) return facultySubjectProblem.value;
  const invalidLab = labFacultyProblems.value.findIndex(Boolean);
  if (invalidLab >= 0) return `Lab ${invalidLab + 1}. ${labFacultyProblems.value[invalidLab]}`;
  if (subject?.labMinutes && draftDetails.value.section && labInstructors.value.some((name) => !name)) {
    return "Assign an instructor to every lab before completing the class.";
  }
  const candidate = draftCards.value[0];
  if (!candidate) return "";
  if (!keepsSubject && subject && draftDetails.value.section && !chosenSection.value) return "Choose an active section for this catalog subject.";
  if (!keepsSubject && subject && chosenSection.value && !eligibleSubject(subject)) return unavailableReason(subject.id, chosenSection.value.id);
  if (!editing || !editHasPlacements.value || editBlocked.value) return "";
  if (candidate.roomId !== editing.roomId || candidate.externalVenue?.id !== editing.externalVenue?.id) {
    return "Unplace the affected bookings before changing the venue.";
  }
  const ids = new Set(props.cards.filter((card) => belongsToBuiltCard(card, editing.id)).map(({ id }) => id));
  return updateExternalPlacements(draftCards.value, ids, props.termEntries).issue;
});
function unavailableReason(subjectId: string, sectionId: string) {
  const result = resolveClassOffering(props.classCatalog, subjectId, sectionId, "schedule");
  return result.status === "eligible" ? "" : result.reason;
}
const canBuild = computed(() => !props.termClosed && !editBlocked.value && (hasCiscMatch.value || (needsRoom.value && !!draftRoom.value))
  && !!draftCards.value.length && !draftProblem.value);

watch(needsRoom, (needed) => {
  if (draftTerm.value !== props.term) return;
  if (needed) draftVenue.value = "";
  else draftRoom.value = "";
});

watch(typedSubject, (typed) => {
  if (!typed) draftMinutes.value = undefined;
});

watch([() => props.term, () => props.mode], () => {
  if (!draftHasComponents.value) clearDraft();
  selectedId.value = null;
});

watch(builtOptions, ({ sections, faculty }) => {
  if (!sections.includes(builtFilters.section)) builtFilters.section = "";
  if (!faculty.includes(builtFilters.faculty)) builtFilters.faculty = "";
});

watch(() => chosenSubject.value?.id, () => {
  if (draftTerm.value !== props.term) return;
  labFaculty.value = chosenSubject.value?.labMinutes && props.mode === "schedule" ? [undefined, undefined] : [];
  groupIds.value = labFaculty.value.map((_, index) => `${draftId.value}-lab-${index + 1}`);
  manualDraft.labs = [];
  facultyTarget.value = undefined;
}, { flush: "sync" });

function selectCategory(kind: CatalogKind) {
  category.value = kind;
  catalogQuery.value = "";
}

function labsFor(id: string) {
  return labsByLecture.value.get(id) ?? [];
}

function hasPlacements(id: string) {
  return props.cards.some((card) => belongsToBuiltCard(card, id) && placedParts.value.has(card.id));
}

function groupLocked(id: string) {
  return props.cards.some((card) => belongsToBuiltCard(card, id) && props.lockedCardIds.has(card.id));
}

function canEditPlacements(id: string) {
  const group = props.cards.filter((card) => belongsToBuiltCard(card, id));
  return !props.scheduleLocked && !props.termEntries.some((entry) => entry.source !== "partner" && group.some((card) => card.id === entry.cardId));
}

function labSection(base: string, index: number) {
  return `${base}${labSuffixes[index]}`;
}

function matchesCurriculum(item: CatalogItem) {
  if (props.mode !== "schedule") return true;
  if (item.kind === "subject") return (item.custom || !item.external || !requiresCatalogSubject.value) && eligibleSubject(item);
  if (item.kind === "section") return !chosenSubject.value || eligibleSubject(chosenSubject.value, item);
  return true;
}

function duplicatePair(section: string, subject: string, subjectId?: string) {
  return hasMatchingCard(eligibleCards.value, { mode: props.mode, section, subject, subjectId }, editingId.value);
}

function catalogDuplicate(item: CatalogItem) {
  if (item.kind === "section") return duplicatePair(item.name, draftDetails.value.subject, chosenSubject.value?.id);
  if (item.kind === "subject") return duplicatePair(draftDetails.value.section, item.name, item.id);
  return false;
}

function clearDraft() {
  draftTerm.value = props.term;
  editSnapshot.value = "";
  saveError.value = "";
  draft.value = {};
  draftRoom.value = "";
  draftVenue.value = "";
  draftMinutes.value = undefined;
  Object.assign(manualDraft, { faculty: "", subject: "", section: "", labs: [] });
  draftId.value = crypto.randomUUID();
  labFaculty.value = [];
  groupIds.value = [];
  facultyTarget.value = undefined;
  dragged.value = null;
}

function normalizeDraftVenue() {
  draftVenue.value = externalVenue.value?.name ?? (mappedDraftVenue.value ? scheduleRoomName(mappedDraftVenue.value) : "");
}

function promote(kind: CatalogKind, lab?: number) {
  if (draftTerm.value !== props.term) return;
  const value = lab === undefined ? manualDraft[kind] : manualDraft.labs[lab] ?? "";
  const saved = editingCard.value;
  const previous = lab === undefined
    ? kind === "faculty" ? saved?.instructor : saved?.[kind]
    : saved && labsFor(saved.id).find(({ id }) => id === groupIds.value[lab])?.instructor;
  if (saved && previous && sameResource(value, previous)) return;
  const candidates = { subject: props.classCatalog.references, section: props.classCatalog.sections, faculty: scheduleFaculty.value }[kind];
  const options = kind === "subject" ? loadingSubjects.value : candidates;
  const match = resolveCatalogInput(value, candidates, new Set(options.filter(matchesCurriculum).map(({ id }) => id)));
  if (match.status === "eligible") assignComponent(match.item, lab);
}

function assignComponent(item: CatalogItem, lab?: number) {
  if (editBlocked.value || !matchesCurriculum(item) || catalogDuplicate(item)) return;
  if (lab !== undefined) {
    if (item.kind === "faculty" && lab < labFaculty.value.length) {
      labFaculty.value = labFaculty.value.map((faculty, index) => index === lab ? item : faculty);
      manualDraft.labs[lab] = "";
    }
    return;
  }
  draft.value = { ...draft.value, [item.kind]: item };
  manualDraft[item.kind] = "";
}

function catalogTarget(item: CatalogItem) {
  return item.kind === "faculty" && facultyTarget.value !== undefined ? labFaculty.value[facultyTarget.value] : draft.value[item.kind];
}

function removeComponent(kind: CatalogKind, lab?: number) {
  if (lab !== undefined) {
    labFaculty.value = labFaculty.value.map((faculty, index) => index === lab ? undefined : faculty);
    manualDraft.labs[lab] = "";
    return;
  }
  const remaining = { ...draft.value };
  delete remaining[kind];
  draft.value = remaining;
}

function addLab() {
  if (editHasPlacements.value || labFaculty.value.length >= labSuffixes.length) return;
  labFaculty.value = [...labFaculty.value, undefined];
  groupIds.value = [...groupIds.value, crypto.randomUUID()];
}

function removeLab(lab: number) {
  if (editHasPlacements.value || labFaculty.value.length <= 1) return;
  labFaculty.value = labFaculty.value.filter((_, index) => index !== lab);
  groupIds.value = groupIds.value.filter((_, index) => index !== lab);
  manualDraft.labs.splice(lab, 1);
  facultyTarget.value = undefined;
}

function startDrag(event: DragEvent, item: CatalogItem, source: "catalog" | "draft", lab?: number) {
  if (source === "catalog" && catalogDuplicate(item)) {
    event.preventDefault();
    return;
  }
  dragged.value = { item, source, lab };
  if (event.dataTransfer) {
    event.dataTransfer.effectAllowed = source === "catalog" ? "copy" : "move";
    event.dataTransfer.setData("text/plain", item.name);
  }
}

function canDrop(slot: DraftSlot) {
  const drag = dragged.value;
  return !editBlocked.value && drag?.source === "catalog" && drag.item.kind === slot.kind
    && matchesCurriculum(drag.item) && !catalogDuplicate(drag.item);
}

function dropOnDraft(slot: DraftSlot) {
  if (dragged.value && canDrop(slot)) assignComponent(dragged.value.item, slot.lab);
  dragged.value = null;
}

function dropOnCatalog() {
  if (dragged.value?.source === "draft") removeComponent(dragged.value.item.kind, dragged.value.lab);
  dragged.value = null;
}

async function focusBuiltCard() {
  await nextTick();
  const selectedButton = builtList.value?.querySelector<HTMLButtonElement>('[aria-pressed="true"]');
  (selectedButton ?? builtSearch.value)?.focus();
}

function knownName(value: string, names: string[]) {
  return names.find((name) => sameResource(name, value)) ?? value.trim().replace(/\s+/g, " ");
}

function makeDraftCards(): PreviewCard[] {
  const existing = editingCard.value;
  const id = existing?.id ?? draftId.value;
  const subject = chosenSubject.value;
  const section = chosenSection.value;
  const { subject: subjectName, instructor, section: sectionName } = draftDetails.value;
  const title = subjectName || instructor || sectionName;
  const instructors = labInstructors.value;
  if (!title || (instructors.length && (!sectionName || instructors.some((name) => !name)))) return [];

  const components = {
    faculty: chosenFaculty.value?.id ?? "",
    subject: subject?.id ?? (subjectName ? "custom:" + resourceKey(subjectName) : ""),
    section: section?.id ?? "",
  };
  const minutes = typedSubject.value ? typedTotal.value : subject ? scopedSubject(subject).minutes : 60;
  const keepParts = existing && (editHasPlacements.value
    || (existing.components?.subject === components.subject && (!typedSubject.value || totalMinutes(existing) === minutes)));
  const parts = keepParts ? existing.parts : [minutes];
  const manualFields = catalogKinds.filter((kind) => !draft.value[kind] && manualDraft[kind].trim());
  const externalSubjectFor = (name: string, facultyId: string) => subject?.custom
    ? name && !facultyId ? true : undefined
    : subject?.external;
  const lecture: PreviewCard = {
    id,
    mode: props.mode,
    instructor,
    subject: title,
    subjectId: subject?.id,
    sectionId: section?.id,
    requiredLabComponentIds: subject?.labMinutes ? [subject.labComponentId ?? subject.id + ":lab"] : undefined,
    externalSubject: externalSubjectFor(instructor, components.faculty),
    label: subject?.code ?? title,
    section: sectionName,
    students: section?.students ?? null,
    parts,
    components,
    manualFields,
    roomId: needsRoom.value ? draftRoom.value || undefined : mappedDraftVenue.value,
    externalVenue: externalVenue.value,
    typedSubject: typedSubject.value || undefined,
  };
  const labMinutes = subject?.labMinutes;
  const labs: PreviewCard[] = labMinutes ? instructors.map((name, index) => {
    const labName = `Lab${labSuffixes[index]}`;
    const labId = groupIds.value[index] ?? `${id}-lab-${index + 1}`;
    const component = props.classCatalog.references.find(({ id }) => id === subject?.labComponentId);
    const faculty = scheduleFaculty.value.find((item) => item.name === name)?.id ?? "";
    const labManualFields: CatalogKind[] = manualFields.filter((kind) => kind !== "faculty");
    if (!labFaculty.value[index] && manualDraft.labs[index]?.trim()) labManualFields.push("faculty");
    return {
      id: labId,
      mode: lecture.mode,
      instructor: name,
      subject: `${subjectName}, ${labName}`,
      subjectId: lecture.subjectId,
      externalSubject: externalSubjectFor(name, faculty),
      label: labsFor(id).find(({ id }) => id === labId)?.label ?? (component ? `${component.code}${index ? ` ${labName}` : ""}` : `${lecture.label} ${labName}`),
      section: labSection(sectionName, index),
      students: null,
      parts: [labMinutes],
      sectionId: lecture.sectionId,
      componentId: lecture.requiredLabComponentIds?.[0],
      components: { ...components, faculty },
      manualFields: labManualFields,
      lab: { lectureId: id, baseSection: sectionName, groupId: labId },
      roomId: lecture.roomId,
      externalVenue: lecture.externalVenue,
    };
  }) : [];
  return [lecture, ...labs];
}

async function saveDraft() {
  if (activeSave.value || removing.value || staleEditIssue.value) return;
  for (const kind of catalogKinds) promote(kind);
  labFaculty.value.forEach((_, index) => promote("faculty", index));
  if (!canBuild.value) return;
  const term = draftTerm.value;
  const cards = draftCards.value;
  saveError.value = "";
  activeSave.value = { term, cards };
  emit("showRight");
  void nextTick(() => builtResults.value?.scrollTo({ top: 0 }));
  try {
    const result = await props.saveCards(term, cards);
    if (!result.ok) {
      saveError.value = result.reason;
      await nextTick();
      draftError.value?.focus({ preventScroll: true });
      return;
    }
    clearDraft();
    editingId.value = null;
    if (props.term !== term) return;
    builtQuery.value = "";
    Object.assign(builtFilters, emptyBuiltFilters);
    selectedId.value = cards[0].id;
    emit("showRight");
    void focusBuiltCard();
  } finally {
    activeSave.value = null;
  }
}

async function editCard(id: string) {
  if (props.termClosed || activeSave.value || removing.value) return;
  const selection = builtCards.value.find((card) => card.id === id);
  const card = selection?.lab ? builtCards.value.find(({ id }) => id === selection.lab?.lectureId) : selection;
  if (!card?.components || groupLocked(card.id) || (hasPlacements(card.id) && !canEditPlacements(card.id))) return;
  clearDraft();
  const { faculty, subject, section } = card.components;
  const labs = labsFor(card.id);
  editSnapshot.value = cardEditSnapshot([card, ...labs]);
  const course = props.classCatalog.references.find(({ id }) => id === subject);
  const savedSubject: Subject | undefined = card.externalSubject || course ? {
    ...course, id: subject, kind: "subject", name: card.subject, code: card.label, programs: course?.programs ?? [],
    units: course?.units ?? totalMinutes(card) / 60, minutes: totalMinutes(card),
    external: course?.custom ? undefined : card.externalSubject,
    labMinutes: labs[0] ? totalMinutes(labs[0]) : card.standardTemplate ? course?.labMinutes : undefined,
    labComponentId: card.requiredLabComponentIds?.[0] ?? labs[0]?.componentId,
  } : undefined;
  draft.value = {
    faculty: card.manualFields?.includes("faculty") ? undefined : scheduleFaculty.value.find((item) => item.id === faculty),
    subject: card.typedSubject ? undefined : savedSubject,
    section: card.manualFields?.includes("section") ? undefined : props.classCatalog.sections.find((item) => item.id === section),
  };
  Object.assign(manualDraft, {
    faculty: draft.value.faculty ? "" : card.instructor,
    subject: draft.value.subject || !subject ? "" : card.subject,
    section: draft.value.section ? "" : card.section,
  });
  draftRoom.value = card.roomId ?? "";
  draftVenue.value = card.externalVenue?.name ?? (card.roomId && !needsRoom.value ? scheduleRoomName(card.roomId) : "");
  if (typedSubject.value) draftMinutes.value = totalMinutes(card);
  if (card.standardTemplate && savedSubject?.labMinutes && !labs.length) {
    labFaculty.value = [undefined];
    manualDraft.labs = [""];
    groupIds.value = [`${card.id}-lab-1`];
  } else {
    labFaculty.value = chosenSubject.value?.labMinutes && props.mode === "schedule"
      ? labs.map((lab) => lab.manualFields?.includes("faculty") ? undefined
        : scheduleFaculty.value.find((item): item is Faculty => item.kind === "faculty" && item.id === lab.components?.faculty))
      : [];
    manualDraft.labs = labs.map(({ instructor }) => instructor);
    groupIds.value = labs.map(({ id }) => id);
  }
  const labIndex = labs.findIndex((lab) => lab.id === selection?.id);
  facultyTarget.value = labIndex < 0 ? undefined : labIndex;
  if (labIndex >= 0) selectCategory("faculty");
  editingId.value = card.id;
  selectedId.value = selection?.id ?? card.id;
  emit("showLeft");
  await nextTick();
  catalogSearch.value?.focus();
}

function cancelEdit() {
  clearDraft();
  editingId.value = null;
  emit("showRight");
  void focusBuiltCard();
}

defineExpose({ editCard });

async function removeSelected() {
  const card = selectedLecture.value;
  if (!card || removeIssue.value || removing.value || activeSave.value) return;
  const term = props.term;
  removeError.value = "";
  removing.value = { id: card.id, term, group: selectedHasLabs.value };
  try {
    const failure = await props.removeCard(card.id);
    if (props.term !== term) return;
    if (failure) {
      removeError.value = failure;
      return;
    }
    if (editingId.value === card.id) {
      editingId.value = null;
      clearDraft();
    }
    if (!selectedCard.value || belongsToBuiltCard(selectedCard.value, card.id)) {
      selectedId.value = shownCards.value.find((item) => !belongsToBuiltCard(item, card.id))?.id ?? null;
    }
    void focusBuiltCard();
  } finally {
    removing.value = null;
  }
}
</script>

<template>
  <div class="map-overlays">
    <Transition name="workspace-panel">
    <section
      v-show="leftOpen"
      :inert="!leftOpen"
      id="editor-left-panel"
      class="editor-map-panel left builder-panel"
      aria-labelledby="faculty-loading-title"
      @keydown.esc.stop="emit('close', 'left')"
    >
      <header class="builder-header">
        <h2 id="faculty-loading-title">Faculty Loading Cards</h2>
        <div class="builder-filters">
          <input ref="catalogSearch" v-model="catalogQuery" type="search" aria-label="Search catalog" placeholder="Search catalog" />
          <select v-model="sourceFilter" aria-label="Catalog source">
            <option v-for="(label, value) in catalogSourceLabels" :key="value" :value="value">{{ label }}</option>
          </select>
        </div>
        <div class="builder-categories" role="group" aria-label="Component type">
          <button
            v-for="kind in catalogKinds"
            :key="kind"
            type="button"
            :aria-pressed="category === kind"
            @click="selectCategory(kind)"
          >{{ catalogLabels[kind] }}</button>
        </div>
      </header>

      <BuilderCatalog
        :class="{ 'drop-ready': dragged?.source === 'draft' }"
        :items="shownCatalog" :category="category" :open="leftOpen" :locked="termClosed || editBlocked || !!activeSave"
        empty="No catalog matches for this draft."
        @dragover.prevent
        @drop.prevent="dropOnCatalog"
        @dragstart="(event, { item }) => startDrag(event, item, 'catalog')"
        @dragend="dragged = null"
        @add="({ item }) => assignComponent(item, item.kind === 'faculty' ? facultyTarget : undefined)"
      />

      <p v-if="termClosed" class="builder-draft">This term is locked.</p>
      <section
        v-else
        class="builder-draft"
        aria-label="Draft card"
      >
        <h3>{{ editingId ? "Edit card" : "Build Schedule Card" }}</h3>
        <p v-if="editBlocked" class="builder-empty">{{ editingSourceLocked ? 'Unlock external sources to edit this card.' : scheduleLocked ? 'Unlock the schedule to edit this card.' : 'Remove this card’s room-editor placements before editing it.' }}</p>
        <div class="draft-scroll" role="group" aria-label="Schedule card fields" tabindex="0" :inert="!!activeSave">
          <div class="draft-components">
            <template v-for="slot in draftFields" :key="slot.label">
              <template v-if="slot.kind === 'settings'">
                <label v-if="!needsRoom" class="draft-component">
                  <span class="draft-slot-label">Venue</span>
                  <input
                    v-model="draftVenue"
                    aria-label="Venue"
                    placeholder="Internal by Default"
                    maxlength="100"
                    :disabled="editHasPlacements"
                    @blur="normalizeDraftVenue"
                  />
                  <small v-if="externalVenue" class="draft-field-note">External venue</small>
                </label>
                <label v-else class="draft-component">
                  <span class="draft-slot-label">CISC room</span>
                  <select v-model="draftRoom" :disabled="editHasPlacements" required>
                    <option value="" disabled>Choose a room</option>
                    <option v-for="room in rooms" :key="room.id" :value="room.id">{{ room.name }}</option>
                  </select>
                </label>
                <label v-if="typedSubject" class="draft-component">
                  <span class="draft-slot-label">Total time</span>
                  <select v-model="typedTotal" :disabled="editHasPlacements">
                    <option v-for="{ minutes, label } in draftTimeOptions" :key="minutes" :value="minutes">{{ label }}</option>
                  </select>
                </label>
              </template>
              <template v-else>
                <div v-if="slot.lab === 0" class="draft-lab-toolbar">
                  <div>
                    <h3>Lab groups</h3>
                    <p>Select a slot, then use Add.</p>
                  </div>
                  <button type="button" :disabled="editHasPlacements || labFaculty.length >= labSuffixes.length" @click="addLab">Add lab</button>
                </div>
                <div
                  v-draft-motion="slot.item?.id"
                  class="draft-component draft-drop-target"
                  :class="{
                    filled: slot.item,
                    'draft-field-wide': slot.kind === 'section' && typedSubject,
                    'drop-ready': canDrop(slot),
                    targeted: slot.kind === 'faculty' && labFaculty.length && facultyTarget === slot.lab,
                  }"
                  role="group"
                  :aria-label="slot.label"
                  :draggable="!!slot.item"
                  @dragstart="slot.item && startDrag($event, slot.item, 'draft', slot.lab)"
                  @dragend="dragged = null"
                  @dragover="canDrop(slot) && $event.preventDefault()"
                  @drop.prevent.stop="dropOnDraft(slot)"
                >
                  <button
                    v-if="slot.kind === 'faculty' && labFaculty.length"
                    type="button"
                    class="draft-target"
                    :aria-label="`Target ${slot.label}`"
                    :aria-pressed="facultyTarget === slot.lab"
                    @click="facultyTarget = slot.lab"
                  >
                    <span class="draft-slot-label">{{ slot.lab === undefined ? 'Lecture' : `Lab ${slot.lab + 1}` }}</span>
                    <strong v-if="slot.item">{{ slot.item.name }}</strong>
                    <span v-if="slot.lab !== undefined && draftDetails.section" class="draft-slot-label">{{ labSection(draftDetails.section, slot.lab) }}</span>
                  </button>
                  <template v-else>
                    <span class="draft-slot-label">{{ slot.label }}</span>
                    <strong v-if="slot.item">{{ slot.item.name }}</strong>
                  </template>
                  <template v-if="!slot.item">
                    <input
                      v-if="slot.lab !== undefined"
                      v-model="manualDraft.labs[slot.lab]" @blur="promote('faculty', slot.lab)"
                      :aria-label="slot.label"
                      :aria-invalid="!!labFacultyProblems[slot.lab]"
                      :placeholder="requiresCatalogFaculty ? 'Needs CISC faculty' : 'Type a name'"
                      maxlength="80"
                      :disabled="editBlocked || requiresCatalogFaculty"
                    />
                    <input
                      v-else
                      v-model="manualDraft[slot.kind]" @blur="promote(slot.kind)"
                      :aria-label="slot.label"
                      :aria-invalid="!!facultySubjectProblem && (slot.kind === 'faculty' && requiresCatalogFaculty || slot.kind === 'subject' && requiresCatalogSubject)"
                      :placeholder="slot.kind === 'subject' && requiresCatalogSubject
                        ? 'Needs a CISC-related subject' : slot.kind === 'faculty' && requiresCatalogFaculty
                          ? 'Needs CISC faculty' : `Type ${slot.kind === 'faculty' ? 'a name' : 'a ' + slot.kind}`"
                      maxlength="80"
                      :disabled="editBlocked || (slot.kind === 'subject' && requiresCatalogSubject) || (slot.kind === 'faculty' && requiresCatalogFaculty)"
                    />
                  </template>
                  <button
                    v-if="slot.item"
                    type="button"
                    class="remove-component"
                    :aria-label="`Remove ${slot.item.name}${slot.lab !== undefined ? ' from lab ' + (slot.lab + 1) : ''}`"
                    @click="removeComponent(slot.kind, slot.lab)"
                  >×</button>
                  <button
                    v-if="slot.lab !== undefined"
                    type="button"
                    class="remove-lab"
                    :disabled="editHasPlacements || labFaculty.length <= 1"
                    :aria-label="`Remove lab ${slot.lab + 1}`"
                    @click="removeLab(slot.lab)"
                  >Remove lab</button>
                </div>
              </template>
            </template>
          </div>
        </div>
        <p v-if="draftProblem || saveError" id="class-draft-error" ref="draftError" class="builder-empty draft-error" role="alert" tabindex="-1">{{ draftProblem || saveError }}</p>
        <div class="builder-actions">
          <span class="builder-save-status" role="status">{{ activeSave ? (editingId ? 'Saving class edits…' : 'Building class cards…') : '' }}</span>
          <button v-if="editingId" type="button" :disabled="!!activeSave" @click="cancelEdit">Cancel</button>
          <button v-else type="button" :disabled="!draftHasComponents || !!activeSave" @click="clearDraft()">Clear</button>
          <button type="button" class="builder-primary" :disabled="!canBuild || !!removing" :aria-disabled="activeSave ? true : undefined"
            :aria-busy="activeSave ? true : undefined" :aria-describedby="draftProblem || saveError ? 'class-draft-error' : undefined" @click="saveDraft">
            {{ editingId ? "Edit" : "Build" }}<span v-if="activeSave" class="card-save-spinner" aria-hidden="true"></span>
          </button>
        </div>
      </section>
    </section>
    </Transition>

    <slot name="center" />

    <Transition name="workspace-panel">
    <section
      v-show="rightOpen"
      :inert="!rightOpen"
      id="editor-right-panel"
      class="editor-map-panel right builder-panel"
      aria-labelledby="loaded-faculty-title"
      @keydown.esc.stop="emit('close', 'right')"
    >
      <header class="builder-header">
        <h2 id="loaded-faculty-title">Loaded Faculty Cards</h2>
        <input ref="builtSearch" v-model="builtQuery" type="search" aria-label="Search loaded cards" placeholder="Search loaded cards" />
        <div class="built-card-filters loaded-card-filters" role="group" aria-label="Loaded card filters">
          <select v-model="builtFilters.section" aria-label="Filter loaded cards by section">
            <option value="">Section</option>
            <option v-for="name in builtOptions.sections" :key="name">{{ name }}</option>
          </select>
          <select v-model="builtFilters.faculty" aria-label="Filter loaded cards by faculty">
            <option value="">Faculty</option>
            <option v-for="name in builtOptions.faculty" :key="name">{{ name }}</option>
          </select>
          <select v-model="builtFilters.status" aria-label="Filter loaded cards by status">
            <option v-for="(label, value) in builtCardFilterLabels" :key="value" :value="value">{{ label }}</option>
          </select>
        </div>
      </header>
      <div ref="builtResults" class="builder-scroll built-card-results">
        <p v-if="!displayedCards.length" class="builder-empty">{{ builtCards.length ? "No cards match your search or filter." : "No loaded cards yet." }}</p>
        <CardDetailsPreview v-else v-slot="{ trigger }" :open="rightOpen" :items="displayedCards" side="left" preview-on-tap>
        <div ref="builtList" class="built-card-grid">
          <BuiltCardTile
            v-for="card in displayedCards"
            :key="card.id"
            :card="card"
            :code="card.label"
            :person="card.instructor"
            :venue="card.externalVenue?.name ?? (card.roomId ? scheduleRoomName(card.roomId) : 'Internal')"
            :placed-parts="placedParts"
            :preview="trigger"
            :selected="selectedId === card.id"
            :pending="pendingIds.has(card.id) ? 'save' : removingGroupId && belongsToBuiltCard(card, removingGroupId) ? 'remove' : undefined"
            @click="selectedId = card.id"
          />
        </div>
        </CardDetailsPreview>
      </div>
      <footer class="built-actions">
        <div class="built-action-messages">
          <p v-if="termClosed" class="builder-empty">This term is locked.</p>
          <p v-else-if="removeError" class="builder-empty draft-error" role="alert">{{ removeError }}</p>
          <p v-else-if="removeIssue" class="builder-empty">{{ removeIssue }}</p>
          <p v-else-if="selectedEditBlocked" class="builder-empty">{{ selectedLecture?.fixed ? 'Partner timetable · Read-only' : selectedSourceLocked ? 'Unlock external sources to edit this card.' : scheduleLocked ? 'Unlock the schedule to edit this card.' : 'Remove this card’s room-editor placements before editing it.' }}</p>
        </div>
        <div class="builder-actions">
          <PlacedCardLocate :key="selectedCard?.id" :card="selectedCard" :entries="termEntries" @locate="(entry, trigger) => emit('locate', entry, trigger)" />
          <button type="button" :disabled="!removing && (!selectedLecture || !!removeIssue || !!activeSave)"
            :aria-disabled="!!removing || undefined" :aria-busy="!!removing || undefined" @click="removeSelected">
            {{ (removing?.group ?? selectedHasLabs) ? 'Remove group' : 'Remove' }}<span v-if="removing" class="card-save-spinner" aria-hidden="true"></span>
          </button>
          <button type="button" class="builder-primary" :disabled="!selectedLecture || selectedEditBlocked || !!activeSave || !!removing" @click="selectedCard && editCard(selectedCard.id)">{{ selectedHasLabs ? 'Edit group' : 'Edit' }}</button>
        </div>
      </footer>
    </section>
    </Transition>

  </div>
</template>
