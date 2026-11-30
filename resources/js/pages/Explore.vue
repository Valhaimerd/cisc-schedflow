<script setup lang="ts">
import { Head, usePage } from "@inertiajs/vue3";
import { computed, nextTick, onMounted, onUnmounted, provide, shallowRef, useId, useTemplateRef, watch } from "vue";
import { rooms } from "../../../lib/rooms";
import CardBuilderPanels from "../explore/CardBuilderPanels.vue";
import ClassBuilderDialog from "../explore/ClassBuilderDialog.vue";
import ExamPlannerPanels from "../explore/ExamPlannerPanels.vue";
import FacultyRequirementsPanel from "../explore/FacultyRequirementsPanel.vue";
import RoomScheduleEditor from "../explore/RoomScheduleEditor.vue";
import ScheduleEditorDialog from "../explore/ScheduleEditorDialog.vue";
import ScheduleOverlays from "../explore/ScheduleOverlays.vue";
import TermLockControl from "../explore/TermLockControl.vue";
import WorkspaceInfo from "../explore/WorkspaceInfo.vue";
import WorkspaceNavIcon from "../explore/WorkspaceNavIcon.vue";
import { academicTermAt, academicYearLabel, campusMonth, isDateInTerm, nearbyTerms, semesterLabels, termCutoffLabel, termEndMonth, termOrder } from "../explore/academic-terms";
import { assessmentCatalogFor, assessmentPairIssue } from "../explore/assessment-catalog";
import type { AssessmentRequest } from "../explore/assessment-requests";
import { findDuplicateCardIds, hasMatchingCard, requiredLabPlacementIssues } from "../explore/card-placement";
import type { CatalogSubject } from "../explore/card-builder-catalog";
import {
  classCatalogFor, classSubjectDefinitions, customSubjectPrefix, defaultClassSetup, inactiveSectionIssue, resolveClassOffering, revisedSubjects,
  sectionSettingsIssue, subjectInputIssue, updateSectionHeadcounts,
  type ClassSetup, type SectionSettings, type SubjectRevision,
} from "../explore/class-builder";
import ExternalScheduleEditor from "../explore/class-schedule/ExternalScheduleEditor.vue";
import { buildPrototypeClassSchedule } from "../explore/class-schedule/prototype-classes";
import { assessmentExternalVenue } from "../explore/exam-card-rules";
import { classCardProblem, isMappedRoom } from "../explore/class-schedule/external-resources";
import { describePlacementConflicts, sameResource, scheduleConflicts, updateExternalPlacements, type ClassSuspension } from "../explore/class-schedule/external-schedule";
import { prototypeTermData } from "../explore/prototype-term-data";
import { buildPrototypeAssessments } from "../explore/prototype-assessments";
import { isExternalSourceBooking, isExternalSourceCard } from "../explore/schedule-sources";
import { placementShapeIssue } from "../explore/schedule-placement";
import { scheduleRequest, WorkspaceError, type EditorTerm, type LiveTerm, type LiveTerms } from "../explore/schedule-workspace-api";
import { facultyDirectory } from "../explore/schedule-directory";
import {
  assessmentDate, belongsToBuiltCard, dayOfWeek, mondayOf,
  type CardSaveResult, type PreviewCard, type PreviewEntry, type ScheduledEntry, type TimetableMode,
} from "../explore/preview-schedule";

defineOptions({ name: "BuildingExplorer" });
const props = defineProps<{ liveScheduling?: boolean }>();

const floors = [
  { label: "Ground floor", mark: "G", image: "/floor-plans/ground-floor.png" },
  { label: "Second floor", mark: "2", image: "/floor-plans/second-floor.png" },
];
const floorLabels = floors.map(({ label }) => label);
const fitView = { x: -70, y: -30, width: 1676, height: 1117 };
const sampleTermOrder = termOrder(prototypeTermData.term);
type TermSchedule = { cards: PreviewCard[]; entries: ScheduledEntry[] };
const emptySchedule: TermSchedule = { cards: [], entries: [] };
const sampleClasses = buildPrototypeClassSchedule(prototypeTermData.term);
const sampleClassCatalog = classCatalogFor(prototypeTermData.term, defaultClassSetup(true), classSubjectDefinitions, "schedule");
const sampleAssessments = buildPrototypeAssessments(
  assessmentCatalogFor(sampleClassCatalog, sampleClasses.cards, sampleClasses.entries, sampleTermOrder), sampleClasses.entries, sampleTermOrder,
);
const sampleSchedule: TermSchedule = {
  cards: [...sampleClasses.cards, ...sampleAssessments.cards],
  entries: [...sampleClasses.entries, ...sampleAssessments.entries],
};
const assessmentRequests: AssessmentRequest[] = [];
type Point = { x: number; y: number };
type EditorPanel = "left" | "center" | "right";
const closedEditorPanels = { center: false, right: false };

const floor = shallowRef(0);
const selected = shallowRef<string | null>(null);
const timetableMode = shallowRef<TimetableMode>("schedule");
const editorAvailable = shallowRef(false);
const editorMode = shallowRef(false);
const floorControl = useTemplateRef<HTMLSelectElement>("floorControl");
const viewingSchedule = useTemplateRef<InstanceType<typeof ScheduleOverlays>>("viewingSchedule");
const leftPanel = shallowRef<"weekly" | "builder" | null>(null);
const weeklyToggle = useTemplateRef<HTMLButtonElement>("weeklyToggle");
const openEditorPanels = shallowRef(closedEditorPanels);
const editorPanelToggles = {
  left: useTemplateRef<HTMLButtonElement>("leftPanelToggle"),
  center: useTemplateRef<HTMLButtonElement>("requirementsToggle"),
  right: useTemplateRef<HTMLButtonElement>("rightPanelToggle"),
};
const calendarMonth = shallowRef(campusMonth());
const liveCalendar = shallowRef<LiveTerms>();
const liveDraft = shallowRef<EditorTerm>();
const registrar = shallowRef(false);
const workspaceInfo = useTemplateRef<InstanceType<typeof WorkspaceInfo>>("workspaceInfo");
const csrf = shallowRef(String(usePage().props.csrfToken ?? ""));
const saving = shallowRef(false);
const editorIssue = shallowRef("");
const publishedEntries = shallowRef<PreviewEntry[]>([]);
const publishedIssue = shallowRef("");
const currentTerm = computed(() => liveCalendar.value?.current ?? academicTermAt(calendarMonth.value));
const selectedTerm = shallowRef(currentTerm.value);
const editorSession = shallowRef<{ roomId: string; scope: "room" | "external"; trigger: HTMLElement } | null>(null);
const classBuilderOpen = shallowRef(false);
const classBuilderAvailable = computed(() => editorMode.value && timetableMode.value === "schedule");
const classBuilderToggle = useTemplateRef<HTMLButtonElement>("classBuilderToggle");
const classSetups = shallowRef<Record<number, ClassSetup>>({});
const subjectRevisions = shallowRef<SubjectRevision[]>([]);
const suspensionsByTerm = shallowRef<Record<number, ClassSuspension[]>>({});
const roomEditor = useTemplateRef<InstanceType<typeof RoomScheduleEditor>>("roomEditor");
const externalEditor = useTemplateRef<InstanceType<typeof ExternalScheduleEditor>>("externalEditor");
const examWeeksByTerm = shallowRef<Record<number, string>>({});
const facultyLoading = useTemplateRef<InstanceType<typeof CardBuilderPanels>>("facultyLoading");
const schedulesByTerm = shallowRef<Record<number, TermSchedule>>({});
const locksByTerm = shallowRef<Record<number, boolean>>({});
const externalSourceLocksByTerm = shallowRef<Record<number, boolean>>({});
const earlyClosures = shallowRef(new Set<number>());
const view = shallowRef(fitView);
const dragging = shallowRef(false);
const pointers = new Map<number, Point>();
const svgId = useId();
let suppressMapClick = false;
let compactScreen: MediaQueryList | undefined;
let calendarTimer: number | undefined;

const currentFloor = computed(() => floors[floor.value]);
const floorRooms = computed(() => rooms.filter((room) => room.floor === floor.value));
const editorRoomId = computed(() => floorRooms.value.find(({ id }) => id === selected.value)?.id ?? floorRooms.value[0]?.id);
const selectedTermOrder = computed(() => termOrder(selectedTerm.value));
const isSampleTerm = computed(() => selectedTermOrder.value === sampleTermOrder);
const availableTerms = computed(() => (props.liveScheduling ? liveCalendar.value?.terms ?? [] : nearbyTerms(currentTerm.value)).filter((term) =>
  editorMode.value || termOrder(term) <= termOrder(currentTerm.value),
));
const availableYears = computed(() => [...new Set(availableTerms.value.map(({ year }) => year))]);
const termsForYear = computed(() => availableTerms.value.filter(({ year }) => year === selectedTerm.value.year));
const liveTerm = computed<LiveTerm | undefined>(() => liveCalendar.value?.terms.find((term) => termOrder(term) === selectedTermOrder.value));
const currentDraft = computed(() => liveDraft.value?.term.id === liveTerm.value?.id ? liveDraft.value : undefined);
const termLabel = computed(() => {
  const { year, semester } = selectedTerm.value;
  return `${semesterLabels[semester]} · ${academicYearLabel(year)}`;
});
const termSchedule = computed(() => props.liveScheduling ? currentDraft.value ?? emptySchedule
  : schedulesByTerm.value[selectedTermOrder.value] ?? (isSampleTerm.value ? sampleSchedule : emptySchedule));
const editorCards = computed(() => termSchedule.value.cards);
const editorEntries = computed(() => termSchedule.value.entries);
const labIssues = computed(() => requiredLabPlacementIssues(editorCards.value, editorEntries.value));
const classSetup = computed(() => currentDraft.value?.setup ?? classSetups.value[selectedTermOrder.value] ?? defaultClassSetup(!props.liveScheduling && isSampleTerm.value));
const subjectDefinitions = computed(() => revisedSubjects(
  classSubjectDefinitions, subjectRevisions.value, selectedTerm.value,
));
const classCatalog = computed(() => currentDraft.value?.catalog ?? classCatalogFor(selectedTerm.value, classSetup.value, subjectDefinitions.value, "schedule"));
const classBuilderSubjects = computed(() => classCatalog.value.references.filter(({ custom, external }) => custom || external));
provide(facultyDirectory, computed(() => props.liveScheduling ? currentDraft.value?.catalog.faculty ?? [] : undefined));
const facultyNames = computed(() => classCatalog.value.faculty?.map(({ name }) => name));
const conflictContext = computed(() => ({ term: selectedTermOrder.value, suspensions: currentDraft.value?.suspensions ?? suspensionsByTerm.value[selectedTermOrder.value] ?? [],
  calendar: currentDraft.value?.term, nonTeachingDates: currentDraft.value?.nonTeachingDates }));
const duplicateCardIds = computed(() => findDuplicateCardIds(editorCards.value, editorEntries.value));
const eligibleCards = computed(() => editorCards.value.filter(({ id }) => !duplicateCardIds.value.has(id)));
const assessmentCatalog = computed(() => assessmentCatalogFor(classCatalog.value, eligibleCards.value, editorEntries.value, selectedTermOrder.value));
const classSectionNames = computed(() => (timetableMode.value === "schedule" ? classCatalog.value : assessmentCatalog.value).sections.map(({ name }) => name));
const closingMonth = computed(() => termEndMonth(selectedTerm.value));
const termClosed = computed(() => props.liveScheduling ? currentDraft.value?.term.closed ?? true
  : calendarMonth.value > closingMonth.value || earlyClosures.value.has(selectedTermOrder.value));
const canLockEarly = computed(() => editorMode.value && !termClosed.value && (props.liveScheduling
  ? Boolean(currentDraft.value?.term.canFinalize) : calendarMonth.value === closingMonth.value));
const scheduleLocked = computed(() => termClosed.value || (currentDraft.value?.locked ?? locksByTerm.value[selectedTermOrder.value] ?? false));
const externalSourcesLocked = computed(() => currentDraft.value?.externalLocked ?? externalSourceLocksByTerm.value[selectedTermOrder.value] ?? false);
const externalSourceCardIds = computed(() => {
  const ids = new Set<string>();
  for (const card of editorCards.value) if (isExternalSourceCard(card, facultyNames.value)) ids.add(card.id);
  for (const entry of editorEntries.value) if (isExternalSourceBooking(entry, facultyNames.value)) ids.add(entry.cardId);
  return ids;
});
const lockedCardIds = computed(() => new Set([
  ...editorCards.value.filter(({ fixed }) => fixed).map(({ id }) => id),
  ...(externalSourcesLocked.value ? externalSourceCardIds.value : []),
]));
const examWeek = computed({
  get() {
    const chosenWeek = examWeeksByTerm.value[selectedTermOrder.value];
    if (chosenWeek) return chosenWeek;
    const latestExam = editorEntries.value.filter(({ mode }) => mode === "exam").map(assessmentDate).sort().at(-1);
    return latestExam ? mondayOf(latestExam) : "";
  },
  set(week: string) {
    examWeeksByTerm.value = { ...examWeeksByTerm.value, [selectedTermOrder.value]: week };
  },
});
const externalCards = computed(() => editorCards.value.filter((card) => card.mode === timetableMode.value
  && (card.mode === "exam" ? assessmentExternalVenue(card) : card.externalVenue)));
const scheduledCardIds = computed(() => new Set(editorEntries.value.map(({ cardId }) => cardId)));
const viewBox = computed(() => {
  const { x, y, width, height } = view.value;
  return `${x} ${y} ${width} ${height}`;
});

onMounted(() => {
  if (props.liveScheduling) void refreshLiveCalendar();
  compactScreen = window.matchMedia("(max-width: 860px), (pointer: coarse) and (max-height: 500px)");
  updateEditorAvailability();
  compactScreen.addEventListener("change", updateEditorAvailability);
  calendarTimer = window.setInterval(refreshCalendar, 30_000);
  window.addEventListener("focus", refreshCalendar);
  if (import.meta.env.PROD && "serviceWorker" in navigator) {
    navigator.serviceWorker.register("/sw.js").catch(() => {});
  }
});

onUnmounted(() => {
  compactScreen?.removeEventListener("change", updateEditorAvailability);
  window.clearInterval(calendarTimer);
  window.removeEventListener("focus", refreshCalendar);
});

watch(availableTerms, (terms) => {
  if (!terms.some((term) => termOrder(term) === selectedTermOrder.value)) selectedTerm.value = currentTerm.value;
});

function refreshCalendar() {
  const updated = campusMonth();
  if (props.liveScheduling && updated !== calendarMonth.value) void refreshLiveCalendar();
  calendarMonth.value = updated;
}

async function refreshLiveCalendar() {
  try {
    liveCalendar.value = await scheduleRequest<LiveTerms>("terms");
    registrar.value = liveCalendar.value.registrar;
  } catch {
    publishedIssue.value = "The schedule is unavailable. Try again later.";
  }
}

watch([liveTerm, timetableMode, editorMode], async ([term, mode, editing], _, onCleanup) => {
  if (!props.liveScheduling || !term || editing) return;
  const abort = new AbortController();
  onCleanup(() => abort.abort());
  publishedEntries.value = [];
  publishedIssue.value = "Loading schedule…";
  try {
    const release = await scheduleRequest<{ entries: PreviewEntry[] }>(`terms/${term.id}/weekly?mode=${mode}`, { signal: abort.signal });
    if (!abort.signal.aborted) {
      publishedEntries.value = release.entries;
      publishedIssue.value = "";
    }
  } catch {
    if (!abort.signal.aborted) publishedIssue.value = "The schedule is unavailable. Try again later.";
  }
});

async function loadEditor(id: string, signal?: AbortSignal) {
  try {
    const draft = await scheduleRequest<EditorTerm>(`terms/${id}/editor`, { signal });
    if (!signal?.aborted && liveTerm.value?.id === id && registrar.value) liveDraft.value = draft;
  } catch (error) {
    if (!signal?.aborted && liveTerm.value?.id === id) editorIssue.value = failureMessage(error);
  }
}

watch([() => liveTerm.value?.id, editorMode, registrar], ([id, editing, authorized], _, onCleanup) => {
  if (!props.liveScheduling || !id || !editing || !authorized) return;
  const abort = new AbortController();
  onCleanup(() => abort.abort());
  editorIssue.value = "";
  void loadEditor(id, abort.signal);
});

function failureMessage(error: unknown) {
  if (error instanceof WorkspaceError && error.status === 401) {
    registrar.value = false;
    return "Your registrar session expired. Log in to continue.";
  }
  return error instanceof Error ? error.message : "Unable to save the schedule.";
}

async function commitLive(action: string, input: unknown): Promise<string> {
  const draft = currentDraft.value;
  if (!draft || !registrar.value) return "Open the term with your registrar account.";
  if (saving.value) return "Wait for the current change to save.";
  saving.value = true;
  editorIssue.value = "";
  try {
    const updated = await scheduleRequest<EditorTerm>(`terms/${draft.term.id}/commands`, {
      method: "POST", csrf: csrf.value, body: { action, input, expectedRevision: draft.revision },
    });
    if (liveTerm.value?.id === draft.term.id && registrar.value) liveDraft.value = updated;
    return "";
  } catch (error) {
    const message = failureMessage(error);
    if (liveTerm.value?.id === draft.term.id) {
      editorIssue.value = message;
      if (error instanceof WorkspaceError && error.status === 409) await loadEditor(draft.term.id);
    }
    return message;
  } finally {
    saving.value = false;
  }
}

async function sessionChanged(authorized: boolean, token: string) {
  csrf.value = token;
  registrar.value = authorized;
  if (!authorized) {
    liveDraft.value = undefined;
    setEditorMode(false);
  }
  await refreshLiveCalendar();
  if (authorized && editorAvailable.value) setEditorMode(true);
}

function canWriteTerm() {
  refreshCalendar();
  return editorMode.value && !termClosed.value && (!props.liveScheduling || registrar.value);
}

async function closeClassBuilder() {
  classBuilderOpen.value = false;
  await nextTick();
  classBuilderToggle.value?.focus({ preventScroll: true });
}

function saveClassSections(term: number, settings: SectionSettings) {
  if (!canWriteTerm() || term !== selectedTermOrder.value) return "Return to the editable term to save section changes.";
  const issue = sectionSettingsIssue(settings, classSetup.value, editorCards.value, editorEntries.value, assessmentRequests);
  if (issue) return issue;
  if (props.liveScheduling) return commitLive("sections", settings);
  classSetups.value = { ...classSetups.value, [term]: { ...classSetup.value, ...settings } };
  const { sections } = classCatalog.value;
  saveTermSchedule(updateSectionHeadcounts(editorCards.value, sections), updateSectionHeadcounts(editorEntries.value, sections));
  return "";
}

function saveClassSubject(term: number, subject: CatalogSubject) {
  if (!canWriteTerm() || term !== selectedTermOrder.value) return "Return to the editable term to save this subject.";
  const issue = subjectInputIssue(subject, subjectDefinitions.value, subject.id);
  if (issue) return issue;
  if (subject.custom && subject.labMinutes && subject.units !== 3) return "A lab requires exactly 3 units.";
  if (props.liveScheduling) return commitLive("subject", subject);
  subjectRevisions.value = [
    ...subjectRevisions.value.filter((revision) => revision.effectiveTerm !== term || revision.subjectId !== subject.id),
    { effectiveTerm: term, subjectId: subject.id, subject },
  ];
  return "";
}

function deleteClassSubject(term: number, id: string) {
  if (!canWriteTerm() || term !== selectedTermOrder.value) return "Return to the editable term to delete this subject.";
  const subject = classBuilderSubjects.value.find((item) => item.id === id);
  if (!subject?.custom || subject.parentSubjectId) return "Only custom subjects can be deleted.";
  if (props.liveScheduling) return commitLive("delete-subject", { id });

  const labId = subject.labComponentId ?? id + ":lab";
  const usesSubject = ({ subjectId, componentId }: Pick<PreviewCard, "subjectId" | "componentId">) =>
    subjectId === id || componentId === labId;
  const inUse = Object.entries(schedulesByTerm.value).some(([order, { cards, entries }]) => Number(order) >= term
    && (cards.some((card) => usesSubject(card) || card.components?.subject === id) || entries.some(usesSubject)));
  if (inUse) return "This subject is used by a card or booking in this term or a later term.";

  subjectRevisions.value = [
    ...subjectRevisions.value.filter((revision) => revision.subjectId !== id || revision.effectiveTerm < term),
    { effectiveTerm: term, subjectId: id },
  ];
  return "";
}

function lockTerm() {
  refreshCalendar();
  if (!canLockEarly.value || labIssues.value.length) return false;
  if (props.liveScheduling) return commitLive("finalize", {}).then((issue) => !issue);
  earlyClosures.value = new Set([...earlyClosures.value, selectedTermOrder.value]);
  return true;
}

function updateEditorAvailability() {
  editorAvailable.value = !compactScreen?.matches;
  if (!editorAvailable.value && editorMode.value) {
    setEditorMode(false);
    void nextTick(() => {
      if (document.activeElement === document.body) floorControl.value?.focus({ preventScroll: true });
    });
  }
}

function setEditorPanel(side: EditorPanel, open: boolean) {
  if (side === "left") {
    if (open || leftPanel.value === "builder") leftPanel.value = open ? "builder" : null;
    return;
  }
  openEditorPanels.value = { ...openEditorPanels.value, [side]: open };
}

function closeEditorPanel(side: EditorPanel) {
  setEditorPanel(side, false);
  editorPanelToggles[side].value?.focus();
}

function closeWeeklyPanel() {
  leftPanel.value = null;
  weeklyToggle.value?.focus();
}

function zoom(ratio: number) {
  const current = view.value;
  const width = Math.min(3500, Math.max(500, current.width * ratio));
  const height = current.height * width / current.width;

  view.value = {
    x: current.x + (current.width - width) / 2,
    y: current.y + (current.height - height) / 2,
    width,
    height,
  };
}

function selectFloor(event: Event) {
  const index = (event.currentTarget as HTMLSelectElement).selectedIndex;
  if (index < 0 || index >= floors.length || index === floor.value) return;
  floor.value = index;
  selected.value = null;
}

function setEditorMode(enabled: boolean) {
  if (enabled && !editorAvailable.value) return;
  if (enabled && props.liveScheduling && !registrar.value) {
    workspaceInfo.value?.openLogin();
    return;
  }
  editorMode.value = enabled;
  if (!enabled) {
    classBuilderOpen.value = false;
    setEditorPanel("left", false);
    openEditorPanels.value = closedEditorPanels;
    if (editorSession.value) void closeEditor();
  }
}

function setTimetableMode(mode: TimetableMode) {
  timetableMode.value = mode;
  if (mode === "exam") classBuilderOpen.value = false;
}

function selectAcademicYear(event: Event) {
  const year = Number((event.currentTarget as HTMLSelectElement).value);
  const options = availableTerms.value.filter((term) => term.year === year);
  const term = options.find(({ semester }) => semester === selectedTerm.value.semester) ?? options[0];
  if (term) selectedTerm.value = term;
}

function selectSemester(event: Event) {
  const semester = Number((event.currentTarget as HTMLSelectElement).value);
  const term = termsForYear.value.find((term) => term.semester === semester);
  if (term) selectedTerm.value = term;
}

function selectRoom(id: string) {
  selected.value = id;
  viewingSchedule.value?.showRoomSchedule();
  leftPanel.value = "weekly";
}

function openScheduleEditor(event: Event) {
  const roomId = editorRoomId.value;
  if (!roomId || !editorMode.value) return;
  selected.value ??= roomId;
  editorSession.value = { roomId, scope: "room", trigger: event.currentTarget as HTMLButtonElement };
}

function selectViewingVenue(id: string | null) {
  const room = rooms.find((item) => item.id === id);
  if (room) floor.value = room.floor;
  selected.value = id;
}

async function locateBuiltPlacement(entry: ScheduledEntry, trigger: HTMLElement) {
  const internal = isMappedRoom(entry.roomId);
  const roomId = internal ? entry.roomId : editorRoomId.value;
  if (!roomId || !editorMode.value) return;
  if (entry.mode === "exam") examWeek.value = mondayOf(assessmentDate(entry));
  editorSession.value = { roomId, scope: internal ? "room" : "external", trigger };
  await nextTick();
  const editor = internal ? roomEditor.value : externalEditor.value;
  await editor?.locatePlacement(entry);
}

async function openFacultyCardBuilder(cardId: string) {
  await closeEditor();
  await facultyLoading.value?.editCard(cardId);
}

async function closeEditor() {
  const trigger = editorSession.value?.trigger;
  editorSession.value = null;
  await nextTick();
  trigger?.focus({ preventScroll: true });
}

async function saveEditorCard(card: PreviewCard) {
  if (!canWriteTerm() || lockedCardIds.value.has(card.id) || ((card.mode === "exam" || card.roomId) && scheduleLocked.value)) return "Unlock the schedule and card before saving.";
  if (card.mode === "exam" && (assessmentEligibilityIssue(card) || hasMatchingCard(eligibleCards.value, card, card.id))) return "Choose an eligible assessment pair.";
  const cards = editorCards.value;
  const updated = cards.some(({ id }) => id === card.id)
    ? cards.map((item) => item.id === card.id ? card : item)
    : [card, ...cards];
  return saveTermSchedule(updated, editorEntries.value);
}

async function saveAssessmentDraft(term: number, card: PreviewCard): Promise<CardSaveResult> {
  if (!canWriteTerm() || term !== selectedTermOrder.value) return { ok: false, reason: "Return to the editable term to save this assessment." };
  if (scheduleLocked.value || lockedCardIds.value.has(card.id)) return { ok: false, reason: "Unlock the schedule and card before saving." };
  if (editorEntries.value.some(({ cardId }) => cardId === card.id)) return { ok: false, reason: "Unplace this assessment before editing it." };
  const issue = assessmentEligibilityIssue(card);
  if (issue) return { ok: false, reason: issue };
  if (hasMatchingCard(eligibleCards.value, card, card.id)) return { ok: false, reason: "This card already exists." };
  const failure = await saveEditorCard(card);
  return failure ? { ok: false, reason: failure } : { ok: true };
}

function saveProctor(term: number, entry: ScheduledEntry, card: PreviewCard) {
  if (term !== selectedTermOrder.value || !canWriteTerm() || scheduleLocked.value || lockedCardIds.value.has(card.id)) {
    return "Unlock the assessment before changing its proctor.";
  }
  if (!editorEntries.value.some(({ id, cardId }) => id === entry.id && cardId === card.id)) return "Choose a saved assessment booking.";
  const cards = editorCards.value.map((item) => item.id === card.id ? card : item);
  const entries = editorEntries.value.map((item) => item.id === entry.id ? entry : item);
  if (!canUpdatePlacements(entries, cards)) {
    return describePlacementConflicts(scheduleConflicts(entry, entries, conflictContext.value)) || "The affected booking is locked or invalid.";
  }
  return saveTermSchedule(cards, entries);
}

function assessmentEligibilityIssue(card: PreviewCard) {
  return assessmentPairIssue(assessmentCatalog.value, card);
}

function cardBindingIssue(card: PreviewCard, previous?: PreviewCard) {
  const catalog = classCatalog.value;
  const sectionIssue = inactiveSectionIssue(catalog, card.section);
  if (sectionIssue && !sameResource(previous?.section ?? "", card.section)) return sectionIssue;
  const subjectId = card.componentId || card.subjectId || card.components?.subject;
  if (!subjectId) return "";
  if (previous && (previous.componentId || previous.subjectId || previous.components?.subject) === subjectId
    && sameResource(previous.section, card.section)) return "";
  if (!catalog.references.some(({ id }) => id === subjectId)) {
    return subjectId.startsWith(customSubjectPrefix) ? "This custom subject is unavailable in the selected term." : "";
  }
  const section = catalog.sections.find((item) => item.id === card.sectionId || sameResource(item.name, card.section));
  const result = resolveClassOffering(catalog, subjectId, section?.id ?? "", card.mode);
  return result.status === "eligible" ? "" : result.reason;
}

async function saveBuiltCards(term: number, cards: readonly PreviewCard[]): Promise<CardSaveResult> {
  if (!canWriteTerm() || selectedTermOrder.value !== term) return { ok: false, reason: "Return to the editable term to save this card." };
  const [lecture] = cards;
  if (!lecture) return { ok: false, reason: "Complete the class card first." };
  if (hasMatchingCard(eligibleCards.value, lecture, lecture.id)) return { ok: false, reason: "This card already exists." };
  const previous = editorCards.value.filter((card) => belongsToBuiltCard(card, lecture.id));
  const problem = cardBindingIssue(lecture, previous.find(({ id }) => id === lecture.id))
    || cards.map((card) => classCardProblem(card, classCatalog.value)).find(Boolean);
  if (problem) return { ok: false, reason: problem };
  if (lecture.requiredLabComponentIds?.some((id) => !cards.some((card) => card.componentId === id && card.lab?.lectureId === lecture.id))) {
    return { ok: false, reason: "Add a group for each required lab before saving the class." };
  }
  if (previous.some(({ id }) => lockedCardIds.value.has(id))) return { ok: false, reason: "Unlock the affected cards before editing them." };
  const updated = editorCards.value.some(({ id }) => id === lecture.id)
    ? editorCards.value.flatMap((card) => card.id === lecture.id ? cards : card.lab?.lectureId === lecture.id ? [] : [card])
    : [...cards, ...editorCards.value];
  let entries = editorEntries.value;
  if (previous.some(({ id }) => scheduledCardIds.value.has(id))) {
    const ids = new Set(previous.map(({ id }) => id));
    if (scheduleLocked.value || entries.some((entry) => ids.has(entry.cardId) && entry.source !== "partner")) {
      return { ok: false, reason: "Unlock or unplace the affected bookings before editing the class." };
    }
    const result = updateExternalPlacements(cards, ids, entries, conflictContext.value);
    if (result.issue) return { ok: false, reason: result.issue };
    if (!canUpdatePlacements(result.entries, updated)) {
      for (const entry of result.entries.filter(({ cardId }) => ids.has(cardId))) {
        const conflicts = scheduleConflicts(entry, result.entries, conflictContext.value);
        if (conflicts.length) return { ok: false, reason: `${entry.subject} · ${entry.section}. ${describePlacementConflicts(conflicts)}` };
      }
      return { ok: false, reason: "An affected placement is locked or invalid." };
    }
    entries = result.entries;
  }
  const failure = await saveTermSchedule(updated, entries);
  return failure ? { ok: false, reason: failure } : { ok: true };
}

function removeEditorCard(id: string) {
  if (!canWriteTerm()) return;
  const removed = new Set(editorCards.value.filter((card) => belongsToBuiltCard(card, id)).map((card) => card.id));
  if ([...removed].some((cardId) => lockedCardIds.value.has(cardId))) return;
  const hasPlacements = editorEntries.value.some(({ cardId }) => removed.has(cardId));
  const entries = hasPlacements ? editorEntries.value.filter(({ cardId }) => !removed.has(cardId)) : editorEntries.value;
  if (hasPlacements && !canUpdatePlacements(entries)) return;
  const cards = editorCards.value.filter((card) => !removed.has(card.id));
  void saveTermSchedule(cards, entries);
}

function canUpdatePlacements(entries: ScheduledEntry[], cards = editorCards.value) {
  if (!canWriteTerm() || scheduleLocked.value) return false;
  const current = new Map(editorEntries.value.map((entry) => [entry.id, entry]));
  const next = new Map(entries.map((entry) => [entry.id, entry]));
  if (next.size !== entries.length || new Set(entries.map(({ cardId, part }) => `${cardId}/${part}`)).size !== entries.length) return false;
  const protects = (entry: ScheduledEntry) => lockedCardIds.value.has(entry.cardId) || (externalSourcesLocked.value && isExternalSourceBooking(entry, facultyNames.value));
  if (editorEntries.value.some((entry) => protects(entry) && next.get(entry.id) !== entry)
    || entries.some((entry) => protects(entry) && current.get(entry.id) !== entry)) return false;
  const byId = new Map(cards.map((card) => [card.id, card]));
  const duplicates = cards === editorCards.value ? duplicateCardIds.value : findDuplicateCardIds(cards, editorEntries.value);
  return entries.every((entry) => {
    const previous = current.get(entry.id);
    if (previous === entry) return true;
    if (duplicates.has(entry.cardId) && (previous?.cardId !== entry.cardId || previous.part !== entry.part)) return false;
    const card = byId.get(entry.cardId);
    const moved = !previous || previous.date !== entry.date || previous.start !== entry.start || previous.roomId !== entry.roomId;
    if (moved && card?.mode === "exam" && assessmentEligibilityIssue(card)) return false;
    return !placementShapeIssue(entry, card, selectedTermOrder.value, currentDraft.value?.term) && !scheduleConflicts(entry, entries, conflictContext.value).length;
  });
}

function saveTermSchedule(cards: PreviewCard[], entries: ScheduledEntry[]) {
  if (props.liveScheduling) return commitLive("schedule", { cards, entries });
  schedulesByTerm.value = { ...schedulesByTerm.value, [selectedTermOrder.value]: { cards, entries } };
  return "";
}

function changeSuspension(term: number, date: string, placementId: string, suspend: boolean) {
  if (!canWriteTerm() || scheduleLocked.value || term !== selectedTermOrder.value) return "Unlock the selected term’s schedule.";
  const meeting = editorEntries.value.find(({ id, mode }) => id === placementId && mode === "schedule");
  if (!meeting || !isDateInTerm(date, term, currentDraft.value?.term) || meeting.day !== dayOfWeek(date)) return "Choose a class meeting on a date in this term.";
  if (lockedCardIds.value.has(meeting.cardId) || externalSourcesLocked.value && isExternalSourceBooking(meeting, facultyNames.value)) return "Unlock the affected class first.";
  if (props.liveScheduling) return commitLive("suspension", { date, placementId, suspend });
  const currentIds = conflictContext.value.suspensions.find((item) => item.date === date)?.placementIds ?? [];
  const placementIds = suspend ? [...new Set([...currentIds, placementId])] : currentIds.filter((id) => id !== placementId);
  const suspensions = conflictContext.value.suspensions.filter((item) => item.date !== date);
  if (placementIds.length) suspensions.push({ date, placementIds });
  if (!suspend) {
    const affected = editorEntries.value.filter((entry) => entry.mode === "exam" && entry.date === date);
    const conflicts = scheduleConflicts(meeting, affected, { term, suspensions });
    if (conflicts.length) return describePlacementConflicts(conflicts);
  }
  suspensionsByTerm.value = { ...suspensionsByTerm.value, [term]: suspensions };
  return "";
}

function setEditorEntries(entries: ScheduledEntry[]) {
  if (!canUpdatePlacements(entries)) return false;
  void saveTermSchedule(editorCards.value, entries);
  return true;
}

function toggleScheduleLock() {
  if (!canWriteTerm()) return;
  if (props.liveScheduling) { void commitLive("lock", { locked: !scheduleLocked.value }); return; }
  locksByTerm.value = { ...locksByTerm.value, [selectedTermOrder.value]: !scheduleLocked.value };
}

function toggleExternalSourcesLock() {
  if (!canWriteTerm()) return;
  if (props.liveScheduling) { void commitLive("external-lock", { locked: !externalSourcesLocked.value }); return; }
  externalSourceLocksByTerm.value = { ...externalSourceLocksByTerm.value, [selectedTermOrder.value]: !externalSourcesLocked.value };
}

function startPointer(event: PointerEvent) {
  if (event.button !== 0) return;
  if (pointers.size === 0) suppressMapClick = false;
  const room = event.target instanceof Element && event.target.closest("[data-room]");
  if (room && event.pointerType !== "touch") return;

  pointers.set(event.pointerId, { x: event.clientX, y: event.clientY });
  if (pointers.size > 1) suppressMapClick = true;
  if (!room || pointers.size > 1) {
    const canvas = event.currentTarget as SVGSVGElement;
    for (const id of pointers.keys()) canvas.setPointerCapture(id);
  }
}

function movePointer(event: PointerEvent) {
  const previous = pointers.get(event.pointerId);
  if (!previous) return;

  const next = { x: event.clientX, y: event.clientY };
  if (pointers.size === 2) {
    const other = [...pointers].find(([id]) => id !== event.pointerId)?.[1];
    if (other) {
      const previousDistance = Math.hypot(previous.x - other.x, previous.y - other.y);
      const distance = Math.hypot(next.x - other.x, next.y - other.y);
      if (previousDistance && distance) zoom(previousDistance / distance);
    }
  } else if (pointers.size === 1) {
    if (!dragging.value && Math.hypot(next.x - previous.x, next.y - previous.y) < 8) return;
    const canvas = event.currentTarget as SVGSVGElement;
    if (!canvas.hasPointerCapture(event.pointerId)) {
      canvas.setPointerCapture(event.pointerId);
    }

    const bounds = canvas.getBoundingClientRect();
    const current = view.value;
    const scale = Math.max(current.width / bounds.width, current.height / bounds.height);
    view.value = {
      ...current,
      x: current.x - (next.x - previous.x) * scale,
      y: current.y - (next.y - previous.y) * scale,
    };
  }

  pointers.set(event.pointerId, next);
  suppressMapClick = true;
  dragging.value = true;
}

function endPointer(event: PointerEvent) {
  pointers.delete(event.pointerId);
  if (pointers.size === 0) dragging.value = false;
}

function clearRoomFromMap() {
  if (!suppressMapClick) selected.value = null;
}
</script>

<template>
  <Head title="Building explorer - CISC SchedFlow" />

  <main class="canvas-area" :class="{ 'editor-available': editorAvailable }" aria-label="CISC building map" @keydown.esc="selected = null">
    <header class="canvas-heading">
      <div class="left-panel-slot">
        <button
          v-if="editorMode"
          ref="leftPanelToggle"
          type="button"
          class="overlay-toggle"
          aria-controls="editor-left-panel"
          :aria-expanded="leftPanel === 'builder'"
          @click="setEditorPanel('left', leftPanel !== 'builder')"
          @keydown.esc.stop="closeEditorPanel('left')"
        >
          {{ timetableMode === 'exam' ? 'Assessment Card Builder' : 'Faculty Loading Cards' }} <span class="overlay-indicator" aria-hidden="true">{{ leftPanel === 'builder' ? "−" : "+" }}</span>
        </button>
        <button
          id="weekly-schedule-toggle"
          ref="weeklyToggle"
          type="button"
          class="overlay-toggle"
          aria-controls="weekly-schedule-panel"
          :aria-expanded="leftPanel === 'weekly'"
          @click="leftPanel = leftPanel === 'weekly' ? null : 'weekly'"
        >
          Weekly schedule <span class="overlay-indicator" aria-hidden="true">{{ leftPanel === 'weekly' ? "−" : "+" }}</span>
        </button>
      </div>
      <div class="timetable-controls">
        <div class="mode-buttons" role="group" aria-label="Timetable view">
          <button type="button" :aria-pressed="timetableMode === 'schedule'" @click="setTimetableMode('schedule')">
            <WorkspaceNavIcon name="calendar" />
            Class Schedule
          </button>
          <button type="button" :aria-pressed="timetableMode === 'exam'" @click="setTimetableMode('exam')">
            <WorkspaceNavIcon name="assessment" />
            Reserved Schedule
          </button>
        </div>
        <div class="editor-floor-controls">
          <div v-if="editorAvailable" class="editor-mode-control">
            <button
              class="editor-switch"
              type="button"
              role="switch"
              aria-label="View Mode / Editor Mode"
              :aria-checked="editorMode"
              @click="setEditorMode(!editorMode)"
            >
              <WorkspaceNavIcon :name="editorMode ? 'edit' : 'view'" />
              {{ editorMode ? "Editor Mode" : "View Mode" }}
            </button>
          </div>
          <div class="floor-view-controls">
            <div class="floor-controls">
              <span class="floor-mark" aria-hidden="true">{{ currentFloor.mark }}</span>
              <select ref="floorControl" aria-label="Building floor" :value="floor" @change="selectFloor">
                <option v-for="({ label }, index) in floors" :key="label" :value="index">{{ label }}</option>
              </select>
            </div>
            <button type="button" class="fit-button" @click="view = fitView">
              <WorkspaceNavIcon name="fit" />
              Fit Center
            </button>
          </div>
        </div>
      </div>
      <div class="right-panel-slot">
        <button
          v-if="editorMode"
          ref="rightPanelToggle"
          type="button"
          class="overlay-toggle"
          aria-controls="editor-right-panel"
          :aria-expanded="openEditorPanels.right"
          @click="setEditorPanel('right', !openEditorPanels.right)"
          @keydown.esc.stop="closeEditorPanel('right')"
        >
          {{ timetableMode === 'exam' ? 'Built Assessment Card' : 'Loaded Faculty Cards' }} <span class="overlay-indicator" aria-hidden="true">{{ openEditorPanels.right ? "−" : "+" }}</span>
        </button>
      </div>
    </header>

    <svg
      class="floor-canvas"
      :class="{ dragging }"
      :viewBox="viewBox"
      role="group"
      :aria-label="`${currentFloor.label} floor plan and rooms`"
      @click.self="clearRoomFromMap"
      @wheel="($event.deltaY !== 0) && zoom($event.deltaY > 0 ? 1.1 : 0.9)"
      @pointerdown="startPointer"
      @pointermove="movePointer"
      @pointerup="endPointer"
      @pointercancel="endPointer"
      @lostpointercapture="$event.target === $event.currentTarget && endPointer($event)"
    >
      <defs>
        <linearGradient :id="`${svgId}-room`" x2="1" y2="1">
          <stop stop-color="#f0f7ed" /><stop offset="1" stop-color="#cce4d2" />
        </linearGradient>
        <linearGradient :id="`${svgId}-selected`" x2="1" y2="1">
          <stop stop-color="#dbeedc" /><stop offset="1" stop-color="#afd3b7" />
        </linearGradient>
      </defs>
      <image :href="currentFloor.image" width="1536" height="1024" pointer-events="none" />
      <g
        v-for="room in floorRooms"
        :key="room.id"
        :data-room="room.id"
        class="map-room"
        :class="{ selected: selected === room.id }"
        role="button"
        tabindex="0"
        :aria-label="room.name"
        :aria-pressed="selected === room.id"
        @click="selectRoom(room.id)"
        @keydown.enter.space.prevent="!$event.repeat && selectRoom(room.id)"
      >
        <rect
          :fill="`url(#${svgId}-${selected === room.id ? 'selected' : 'room'})`"
          :x="room.x + 5"
          :y="room.y + 5"
          :width="room.width - 10"
          :height="room.height - 10"
          rx="3"
        />
        <text
          :x="room.x + room.width / 2"
          :y="room.y + room.height / 2 - ((room.mapLabel?.length ?? 1) - 1) * 14"
          dominant-baseline="central"
          text-anchor="middle"
        >
          <tspan
            v-for="(line, index) in room.mapLabel ?? [room.name]"
            :key="line"
            :x="room.x + room.width / 2"
            :dy="index === 0 ? 0 : 28"
          >{{ line }}</tspan>
        </text>
      </g>
    </svg>

    <ScheduleOverlays
      ref="viewingSchedule"
      :open="leftPanel === 'weekly'"
      :mode="timetableMode"
      :floor-label="currentFloor.label"
      :floor-rooms="floorRooms"
      :room-id="selected"
      :term-entries="liveScheduling && !editorMode ? publishedEntries : editorEntries"
      :term-label="termLabel"
      :live="liveScheduling && !editorMode"
      :schedule-status="publishedIssue"
      @select-venue="selectViewingVenue"
      @close="closeWeeklyPanel"
    />

    <CardBuilderPanels
      v-if="editorMode && timetableMode === 'schedule'"
      ref="facultyLoading"
      :left-open="leftPanel === 'builder'"
      :right-open="openEditorPanels.right"
      :mode="timetableMode"
      :term="selectedTermOrder"
      :class-catalog="classCatalog"
      :cards="editorCards"
      :term-entries="editorEntries"
      :term-closed="termClosed"
      :schedule-locked="scheduleLocked"
      :locked-card-ids="lockedCardIds"
      :duplicate-card-ids="duplicateCardIds"
      :save-cards="saveBuiltCards"
      @remove-card="removeEditorCard"
      @locate="locateBuiltPlacement"
      @show-left="setEditorPanel('left', true)"
      @show-right="setEditorPanel('right', true)"
      @close="closeEditorPanel"
    >
      <template #center>
        <FacultyRequirementsPanel
          v-show="openEditorPanels.center"
          :cards="eligibleCards"
          :targets="isSampleTerm ? prototypeTermData.facultyTargets : []"
          :term-label="termLabel"
          @keydown.esc.stop="closeEditorPanel('center')"
        />
      </template>
    </CardBuilderPanels>
    <ExamPlannerPanels
      v-else-if="editorMode"
      :left-open="leftPanel === 'builder'"
      :center-open="openEditorPanels.center"
      :right-open="openEditorPanels.right"
      :term="selectedTermOrder"
      :term-label="termLabel"
      :class-catalog="classCatalog"
      :assessment-catalog="assessmentCatalog"
      :cards="editorCards"
      :entries="editorEntries"
      :locked="scheduleLocked"
      :term-closed="termClosed"
      :locked-card-ids="lockedCardIds"
      :duplicate-card-ids="duplicateCardIds"
      :requests="assessmentRequests"
      @show="setEditorPanel($event, true)"
      @close="closeEditorPanel"
      :save-card="saveAssessmentDraft"
      @remove="removeEditorCard"
      @locate="locateBuiltPlacement"
    />

    <div class="canvas-footer">
      <WorkspaceInfo ref="workspaceInfo" :live="liveScheduling" :registrar="registrar" :csrf="csrf" @session="sessionChanged" />
      <p v-if="editorIssue && editorMode" class="workspace-save-status" role="alert">{{ editorIssue }}</p>
      <div v-if="editorMode" class="editor-footer-actions">
        <button
          ref="requirementsToggle"
          type="button"
          class="overlay-toggle"
          aria-controls="editor-requirements-panel"
          :aria-expanded="openEditorPanels.center"
          @click="setEditorPanel('center', !openEditorPanels.center)"
          @keydown.esc.stop="closeEditorPanel('center')"
        >
          Faculty requirements <span class="overlay-indicator" aria-hidden="true">{{ openEditorPanels.center ? "−" : "+" }}</span>
        </button>
        <button type="button" class="overlay-toggle" aria-haspopup="dialog" @click="openScheduleEditor">
          <WorkspaceNavIcon name="builder" />
          Schedule Builder
        </button>
        <button v-if="classBuilderAvailable" ref="classBuilderToggle" type="button" class="overlay-toggle" aria-haspopup="dialog" @click="classBuilderOpen = true">
          <WorkspaceNavIcon name="classBuilder" />
          Class Builder
        </button>
      </div>
      <div class="term-controls" role="group" aria-label="Schedule term">
        <div class="term-picker">
          <select aria-label="Academic year" :value="selectedTerm.year" @change="selectAcademicYear">
            <option v-for="year in availableYears" :key="year" :value="year">{{ academicYearLabel(year) }}</option>
          </select>
        </div>
        <div class="term-picker">
          <select aria-label="Semester" :value="selectedTerm.semester" @change="selectSemester">
            <option v-for="{ semester } in termsForYear" :key="semester" :value="semester">{{ semesterLabels[semester] }}</option>
          </select>
        </div>
        <TermLockControl
          v-if="editorMode"
          :term-label="termLabel"
          :cutoff-label="termCutoffLabel(closingMonth)"
          :closed="termClosed"
          :can-lock-early="canLockEarly"
          :lab-issues="labIssues" :lock="lockTerm"
        />
      </div>
    </div>

    <ClassBuilderDialog v-if="classBuilderAvailable && classBuilderOpen" :key="selectedTermOrder"
      :term="selectedTermOrder" :term-label="termLabel" :setup="classSetup"
      :definitions="classBuilderSubjects" :cards="editorCards" :entries="editorEntries"
      :requests="assessmentRequests" :locked="termClosed" @close="closeClassBuilder"
      :save-subject="saveClassSubject" :delete-subject="deleteClassSubject" :save-sections="saveClassSections" />

    <ScheduleEditorDialog
      v-if="editorSession"
      :initial-room-id="editorSession.roomId"
      :initial-scope="editorSession.scope"
      @close="closeEditor"
    >
      <template #internal="{ roomId, selectRoom: changeRoom, view, target, selectTimetable, changeScope }">
        <RoomScheduleEditor
          ref="roomEditor"
          :room-id="roomId"
          :view="view"
          :class-sections="classSectionNames"
          :target="target"
          :mode="timetableMode"
          :floor-labels="floorLabels"
          :cards="editorCards"
          :term-entries="editorEntries"
          :term="selectedTermOrder"
          :term-label="termLabel"
          :locked="scheduleLocked"
          :external-sources-locked="externalSourcesLocked"
          :external-source-card-ids="externalSourceCardIds"
          :locked-card-ids="lockedCardIds"
          :duplicate-card-ids="duplicateCardIds"
          :term-closed="termClosed"
          :exam-week="examWeek"
          :conflict-context="conflictContext" :change-suspension="changeSuspension"
          :assessment-eligibility-issue="assessmentEligibilityIssue"
          :save-proctor="saveProctor"
          @update:room-id="changeRoom"
          @view-timetable="selectTimetable"
          @change-scope="changeScope"
          @update-exam-week="examWeek = $event"
          @toggle-lock="toggleScheduleLock"
          @toggle-external-lock="toggleExternalSourcesLock"
          @save-card="saveEditorCard"
          @update:term-entries="setEditorEntries"
        />
      </template>
      <template #external="{ resource, selectResource, changeScope }">
        <ExternalScheduleEditor
          ref="externalEditor"
          :resource="resource"
          :mode="timetableMode"
          :exam-week="examWeek"
          :conflict-context="conflictContext" :change-suspension="changeSuspension"
          :assessment-eligibility-issue="assessmentEligibilityIssue"
          :term="selectedTermOrder"
          :term-label="termLabel"
          :entries="editorEntries"
          :class-sections="classSectionNames"
          :cards="externalCards"
          :locked="scheduleLocked"
          :external-sources-locked="externalSourcesLocked"
          :external-source-card-ids="externalSourceCardIds"
          :locked-card-ids="lockedCardIds"
          :duplicate-card-ids="duplicateCardIds"
          :term-closed="termClosed"
          @update:resource="selectResource"
          @change-scope="changeScope"
          @update-exam-week="examWeek = $event"
          @toggle-lock="toggleScheduleLock"
          @toggle-external-lock="toggleExternalSourcesLock"
          @update:entries="setEditorEntries"
          @save-card="saveEditorCard"
          @open-builder="openFacultyCardBuilder"
        />
      </template>
    </ScheduleEditorDialog>
  </main>
</template>

<style src="../../css/workspace.css"></style>
<style src="../../css/card-builder.css"></style>
<style scoped>
.workspace-save-status {
  position: fixed;
  z-index: 50;
  inset: auto 50% 76px auto;
  transform: translateX(50%);
  width: max-content;
  max-width: min(440px, 90vw);
  margin: 0;
  padding: 8px 12px;
  background: white;
  color: var(--ink);
  border: 1px solid var(--line);
  border-radius: 8px;
}
</style>
