<script setup lang="ts">
import { Head, usePage } from "@inertiajs/vue3";
import { computed, nextTick, onMounted, onUnmounted, provide, shallowReactive, shallowRef, useId, useTemplateRef, watch } from "vue";
import { rooms } from "../../../lib/rooms";
import CardBuilderPanels from "../explore/CardBuilderPanels.vue";
import ClassBuilderDialog from "../explore/ClassBuilderDialog.vue";
import ExamPlannerPanels from "../explore/ExamPlannerPanels.vue";
import FacultyRequirementsPanel from "../explore/FacultyRequirementsPanel.vue";
import RoomScheduleEditor from "../explore/RoomScheduleEditor.vue";
import ScheduleEditorDialog from "../explore/ScheduleEditorDialog.vue";
import ScheduleOverlays from "../explore/ScheduleOverlays.vue";
import TermLockControl from "../explore/TermLockControl.vue";
import TermPublishControl from "../explore/TermPublishControl.vue";
import WorkspaceInfo from "../explore/WorkspaceInfo.vue";
import WorkspaceNavIcon from "../explore/WorkspaceNavIcon.vue";
import { revealWorkspaceContent } from "../explore/workspace-motion";
import { smoothWorkspaceScroll } from "../explore/workspace-scroll";
import WorkspacePanelStatus from "../explore/WorkspacePanelStatus.vue";
import { academicTermAt, academicYearLabel, campusMonth, nearbyTerms, semesterLabels, termCutoffLabel, termDateBounds, termEndMonth, termOrder } from "../explore/academic-terms";
import { assessmentCatalogFor, assessmentPairIssue, assessmentSourceLossIssue } from "../explore/assessment-catalog";
import { suggestedExamDate, weekOverlapsTerm } from "../explore/assessment-weeks";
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
import { describePlacementConflicts, sameResource, scheduleConflicts, updateExternalPlacements } from "../explore/class-schedule/external-schedule";
import { prototypeTermData } from "../explore/prototype-term-data";
import { buildPrototypeAssessments } from "../explore/prototype-assessments";
import { isExternalSourceBooking, isExternalSourceCard } from "../explore/schedule-sources";
import { placementShapeIssue } from "../explore/schedule-placement";
import { scheduleRequest, WorkspaceError, type EditorTerm, type LiveTerm, type LiveTerms } from "../explore/schedule-workspace-api";
import { useWorkspaceSchedules } from "../explore/use-workspace-schedules";
import { facultyDirectory } from "../explore/schedule-directory";
import {
  assessmentDate, belongsToBuiltCard, mondayOf,
  type CardSaveResult, type PreviewCard, type ScheduledEntry, type TimetableMode,
} from "../explore/preview-schedule";

defineOptions({ name: "BuildingExplorer" });
const props = defineProps<{ liveScheduling?: boolean }>();
const workspace = useTemplateRef<HTMLElement>("workspace");
let releaseScroll: (() => void) | undefined;

const floors = [
  { label: "Ground floor", mark: "G", image: "/floor-plans/ground-floor.png" },
  { label: "Second floor", mark: "2", image: "/floor-plans/second-floor.png" },
];
const floorLabels = floors.map(({ label }) => label);
const fitView = { x: -70, y: -30, width: 1676, height: 1117 };
const sampleTermOrder = termOrder(prototypeTermData.term);
type TermSchedule = { cards: PreviewCard[]; entries: ScheduledEntry[] };
type BuilderChange =
  | { action: "schedule"; input: TermSchedule }
  | { action: "lock" | "external-lock"; input: { locked: boolean } };
type BuilderState = Pick<EditorTerm, "cards" | "entries" | "suspensions" | "locked" | "externalLocked">;
type BuilderDraft = BuilderState & {
  base: EditorTerm;
  changes: BuilderChange[];
  mergeNextMove: boolean;
};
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
const registrar = shallowRef(false);
const sessionChanging = shallowRef(false);
const calendarLoading = shallowRef(props.liveScheduling);
const calendarIssue = shallowRef("");
const sessionIssue = shallowRef("");
const canSwitchMode = computed(() => editorAvailable.value && (!props.liveScheduling || registrar.value));
const csrf = shallowRef(String(usePage().props.csrfToken ?? ""));
const saving = shallowRef(false);
const editorIssue = shallowRef("");
const publicationStatus = shallowRef("");
const schedules = useWorkspaceSchedules(expireSession, () => void refreshLiveCalendar());
let calendarRequest: AbortController | undefined;
const currentTerm = computed(() => liveCalendar.value?.current ?? academicTermAt(calendarMonth.value));
const selectedTerm = shallowRef(currentTerm.value);
const editorSession = shallowRef<{ roomId: string; scope: "room" | "external"; trigger: HTMLElement; termId?: string } | null>(null);
const builderDrafts = shallowReactive(new Map<string, BuilderDraft>());
const builderIssue = shallowRef("");
const builderStale = shallowRef(false);
const classBuilderOpen = shallowRef(false);
const classBuilderAvailable = computed(() => editorMode.value && timetableMode.value === "schedule");
const classBuilderToggle = useTemplateRef<HTMLButtonElement>("classBuilderToggle");
const classSetups = shallowRef<Record<number, ClassSetup>>({});
const subjectRevisions = shallowRef<SubjectRevision[]>([]);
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
const examDateBounds = computed(() => liveTerm.value ?? termDateBounds(selectedTerm.value));
const suggestedExamWeek = computed(() => mondayOf(suggestedExamDate(selectedTerm.value, examDateBounds.value)));
const editorRead = computed(() => schedules.editor.state(liveTerm.value?.id));
const publicRead = computed(() => schedules.published.state(liveTerm.value?.id));
const activeRead = computed(() => editorMode.value ? editorRead.value : publicRead.value);
const currentDraft = computed(() => registrar.value ? editorRead.value.data : undefined);
const termControlsBlocked = computed(() => props.liveScheduling && !liveCalendar.value);
const scheduleControlsBlocked = computed(() => props.liveScheduling && (!liveCalendar.value || (!!liveTerm.value && !activeRead.value.data)));
const activeReadPending = computed(() => scheduleControlsBlocked.value && !calendarIssue.value && activeRead.value.state !== "error");
const editorControlsBlocked = computed(() => props.liveScheduling && !currentDraft.value);
const editorPending = computed(() => editorControlsBlocked.value && !calendarIssue.value && editorRead.value.state !== "error");
const readIssue = computed(() => calendarIssue.value || (activeRead.value.state === "error" ? activeRead.value.message : ""));
const navigationLoading = computed(() => {
  if (sessionChanging.value) return "Checking account access…";
  if (termControlsBlocked.value && calendarLoading.value) return "Loading academic terms…";
  return activeReadPending.value ? (editorMode.value ? "Preparing editor…" : "Loading timetable…") : "";
});
const releaseId = computed(() => liveTerm.value ? schedules.releases.get(liveTerm.value.id) : undefined);
const activeBuilderDraft = computed(() => {
  const termId = editorSession.value?.termId;
  return termId ? builderDrafts.get(termId) : undefined;
});
const termLabel = computed(() => {
  const { year, semester } = selectedTerm.value;
  return `${semesterLabels[semester]} · ${academicYearLabel(year)}`;
});
const termSchedule = computed(() => props.liveScheduling ? activeBuilderDraft.value ?? currentDraft.value ?? emptySchedule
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
const conflictContext = computed(() => ({ term: selectedTermOrder.value, suspensions: activeBuilderDraft.value?.suspensions
  ?? currentDraft.value?.suspensions ?? [],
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
const scheduleLocked = computed(() => termClosed.value || (activeBuilderDraft.value?.locked ?? currentDraft.value?.locked ?? locksByTerm.value[selectedTermOrder.value] ?? false));
const externalSourcesLocked = computed(() => activeBuilderDraft.value?.externalLocked ?? currentDraft.value?.externalLocked ?? externalSourceLocksByTerm.value[selectedTermOrder.value] ?? false);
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
    if (chosenWeek && weekOverlapsTerm(chosenWeek, examDateBounds.value)) return chosenWeek;
    const latestExam = editorEntries.value.filter(({ mode }) => mode === "exam").map(assessmentDate).sort().at(-1);
    return latestExam ? mondayOf(latestExam) : suggestedExamWeek.value;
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
  if (workspace.value) releaseScroll = smoothWorkspaceScroll(workspace.value);
  if (props.liveScheduling) void refreshLiveCalendar();
  compactScreen = window.matchMedia("(max-width: 860px), (pointer: coarse) and (max-height: 500px)");
  updateEditorAvailability();
  compactScreen.addEventListener("change", updateEditorAvailability);
  calendarTimer = window.setInterval(() => void checkWorkspace(), 30_000);
  window.addEventListener("focus", checkWorkspaceOnReturn);
  document.addEventListener("visibilitychange", checkWorkspaceOnReturn);
  if (import.meta.env.PROD && "serviceWorker" in navigator) {
    navigator.serviceWorker.register("/sw.js").catch(() => {});
  }
});

onUnmounted(() => {
  releaseScroll?.();
  compactScreen?.removeEventListener("change", updateEditorAvailability);
  window.clearInterval(calendarTimer);
  window.removeEventListener("focus", checkWorkspaceOnReturn);
  document.removeEventListener("visibilitychange", checkWorkspaceOnReturn);
  calendarRequest?.abort();
});

watch(timetableMode, () => {
  workspace.value?.querySelectorAll<HTMLElement>(".editor-map-panel, .week-heading").forEach((panel) => {
    revealWorkspaceContent(panel, "workspace-panel-switch", 5);
  });
}, { flush: "post" });

watch(availableTerms, (terms) => {
  if (editorSession.value || terms.some((term) => termOrder(term) === selectedTermOrder.value)) return;
  selectedTerm.value = terms.find((term) => termOrder(term) === termOrder(currentTerm.value)) ?? terms.at(-1) ?? currentTerm.value;
});

watch(registrar, (authorized) => {
  if (authorized) return;
  schedules.resetPrivate();
  builderDrafts.clear();
  if (editorMode.value) setEditorMode(false);
}, { flush: "sync" });

watch(() => builderDrafts.size > 0, (pending, _, onCleanup) => {
  if (!pending) return;
  const warn = (event: BeforeUnloadEvent) => {
    event.preventDefault();
    event.returnValue = true;
  };
  window.addEventListener("beforeunload", warn);
  onCleanup(() => window.removeEventListener("beforeunload", warn));
});

function refreshCalendar() {
  const updated = campusMonth();
  if (props.liveScheduling && updated !== calendarMonth.value) void refreshLiveCalendar();
  calendarMonth.value = updated;
}

async function refreshLiveCalendar() {
  calendarRequest?.abort();
  const request = new AbortController();
  calendarRequest = request;
  calendarLoading.value = true;
  calendarIssue.value = "";
  try {
    const calendar = await scheduleRequest<LiveTerms>("terms", { signal: request.signal });
    if (request.signal.aborted) return;
    liveCalendar.value = calendar;
    if (registrar.value && !calendar.registrar) expireSession();
    else registrar.value = calendar.registrar;
  } catch {
    if (!request.signal.aborted) calendarIssue.value = "Couldn’t load the academic terms.";
  } finally {
    if (calendarRequest === request) {
      calendarRequest = undefined;
      calendarLoading.value = false;
    }
  }
}

watch([() => liveTerm.value?.id, editorMode, registrar], ([id, editing, authorized], [priorId]) => {
  if (!props.liveScheduling) return;
  if (id !== priorId) schedules.cancelVersionCheck();
  if (!id) return;
  editorIssue.value = "";
  if (editing && authorized) void schedules.ensureEditor(id);
  else if (!editing && termOrder(selectedTerm.value) <= termOrder(currentTerm.value)) void schedules.ensurePublished(id);
});

let workspaceCheck: { key: string; result: Promise<boolean> } | undefined;

function checkWorkspaceOnReturn() {
  void checkWorkspace();
}

function checkWorkspace(force = false): Promise<boolean> {
  if (document.hidden && !force) return Promise.resolve(false);
  refreshCalendar();
  const id = liveTerm.value?.id;
  if (!props.liveScheduling || !id || saving.value || sessionChanging.value) return Promise.resolve(false);
  const epoch = schedules.sessionGeneration.value;
  const key = `${id}:${epoch}`;
  if (workspaceCheck?.key === key) return workspaceCheck.result;
  const result = checkTermVersion(id, epoch, force).finally(() => {
    if (workspaceCheck?.result === result) workspaceCheck = undefined;
  });
  workspaceCheck = { key, result };
  return result;
}

async function checkTermVersion(id: string, epoch: number, force: boolean) {
  const editing = editorMode.value;
  try {
    const pending = schedules.revalidate(id, { force });
    if (!pending) return true;
    const versions = await pending;
    if (!versions || liveTerm.value?.id !== id || schedules.sessionGeneration.value !== epoch) return false;
    if (registrar.value && !versions.registrar) {
      expireSession();
      void refreshLiveCalendar();
      return false;
    }
    if (versions.editor && registrar.value) {
      const loaded = schedules.editor.state(id).data;
      if (loaded && versions.editor.revision > loaded.revision) {
        const staged = builderDrafts.get(id);
        if (staged && staged.base.revision < versions.editor.revision) markBuilderStale();
        schedules.editor.invalidate(id);
      } else if (loaded && loaded.revision === versions.editor.revision) {
        const term = versions.editor.term;
        if (editorRead.value.state === "error" || JSON.stringify(term) !== JSON.stringify(loaded.term)) {
          schedules.editor.accept(id, { ...loaded, term });
        }
      }
    }
    if (editorMode.value && registrar.value) {
      await schedules.ensureEditor(id, force && editorRead.value.state === "error");
      return editorRead.value.state !== "error";
    }
    if (versions.publicAvailable) {
      const loaded = publicRead.value.data;
      if (loaded && loaded.releaseId === versions.releaseId && publicRead.value.state === "error") schedules.published.accept(id, loaded);
      await schedules.ensurePublished(id, publicRead.value.state === "error");
      return publicRead.value.state !== "error";
    }
    await refreshLiveCalendar();
    return false;
  } catch (error) {
    if (liveTerm.value?.id !== id || schedules.sessionGeneration.value !== epoch || editorMode.value !== editing
      || (error instanceof Error && error.name === "AbortError")) return false;
    if (error instanceof WorkspaceError && error.status === 404 && !editing) {
      schedules.published.drop(id);
      void refreshLiveCalendar();
      return false;
    }
    if (error instanceof WorkspaceError && error.status === 404 && editing) {
      void refreshLiveCalendar();
    }
    if (error instanceof WorkspaceError && error.status === 401 && registrar.value) {
      expireSession();
      void refreshLiveCalendar();
      return false;
    }
    const resource = editing ? schedules.editor : schedules.published;
    resource.fail(id, resource.state(id).data ? "Couldn’t refresh. Showing the last loaded schedule." : "Couldn’t load the schedule.");
    return false;
  }
}

function retryWorkspace() {
  if (calendarIssue.value || !liveCalendar.value) {
    void refreshLiveCalendar();
    return;
  }
  const id = liveTerm.value?.id;
  if (!id) return;
  if (activeRead.value.data) void checkWorkspace(true);
  else if (editorMode.value && registrar.value) void schedules.ensureEditor(id, true);
  else if (!editorMode.value) void schedules.ensurePublished(id, true);
}

watch(() => liveTerm.value?.id, () => { publicationStatus.value = ""; });

function schedulePublished({ termId, revision, releaseId }: { termId: string; revision: number; releaseId: string }) {
  schedules.cancelVersionCheck();
  schedules.invalidatePublished(termId, releaseId);
  editorIssue.value = "";
  publicationStatus.value = `Published revision ${revision}.`;
}

function scheduleCleared(draft: EditorTerm) {
  if (liveTerm.value?.id !== draft.term.id || !registrar.value) return;
  schedules.acceptEditor(draft);
  editorIssue.value = "";
  publicationStatus.value = "Unpublished schedule edits cleared.";
}

function failureMessage(error: unknown) {
  if (error instanceof WorkspaceError && error.status === 401) {
    expireSession();
    return sessionIssue.value;
  }
  if (error instanceof WorkspaceError) return Object.values(error.fields).flat()[0] ?? error.message;
  return error instanceof Error ? error.message : "Unable to save the schedule.";
}

function expireSession() {
  registrar.value = false;
  sessionIssue.value = "Your registrar session expired. Log in to continue.";
}

async function commitLive(action: string, input: unknown): Promise<string> {
  const draft = currentDraft.value;
  if (!draft || !registrar.value) return "Open the term with your registrar account.";
  if (saving.value) return "Wait for the current change to save.";
  saving.value = true;
  editorIssue.value = "";
  const epoch = schedules.sessionGeneration.value;
  try {
    const updated = await scheduleRequest<EditorTerm>(`terms/${draft.term.id}/commands`, {
      method: "POST", csrf: csrf.value, body: { action, input, expectedRevision: draft.revision },
    });
    if (!registrar.value || schedules.sessionGeneration.value !== epoch) return "Log in to continue.";
    schedules.acceptEditor(updated);
    if (action === "subject" || action === "delete-subject") schedules.invalidateLaterEditors(draft.term);
    return "";
  } catch (error) {
    let message = failureMessage(error);
    if (liveTerm.value?.id === draft.term.id) {
      if (error instanceof WorkspaceError && error.status === 409) {
        await schedules.ensureEditor(draft.term.id, true);
        message = "The term changed. Review the latest schedule before saving again. Your draft is still here.";
      } else if (!(error instanceof WorkspaceError) || error.status >= 500) {
        const latest = await schedules.ensureEditor(draft.term.id, true);
        if (!(error instanceof WorkspaceError) || !latest || latest.revision !== draft.revision) {
          message = "The save could not be confirmed. Review the latest schedule before trying again.";
        }
      }
      editorIssue.value = message;
    }
    return message;
  } finally {
    saving.value = false;
  }
}

async function sessionChanged(authorized: boolean, token: string) {
  sessionChanging.value = true;
  sessionIssue.value = "";
  schedules.resetPrivate();
  csrf.value = token;
  registrar.value = authorized;
  try {
    await refreshLiveCalendar();
  } finally {
    sessionChanging.value = false;
  }
  if (authorized && registrar.value) setEditorMode(true);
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
  const previous = classBuilderSubjects.value.find(({ id }) => id === subject.id);
  if (!subject.labComponentId && previous?.labComponentId && draftReferencesSubjects(term, [previous.labComponentId])) {
    return "This lab is used by a card or booking in this term or a later term.";
  }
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

  if (draftReferencesSubjects(term, [id, subject.labComponentId ?? id + ":lab"])) {
    return "This subject is used by a card or booking in this term or a later term.";
  }

  subjectRevisions.value = [
    ...subjectRevisions.value.filter((revision) => revision.subjectId !== id || revision.effectiveTerm < term),
    { effectiveTerm: term, subjectId: id },
  ];
  return "";
}

function draftReferencesSubjects(term: number, subjectIds: string[]) {
  const matches = (id?: string) => !!id && subjectIds.includes(id);
  return Object.entries(schedulesByTerm.value).some(([order, { cards, entries }]) => Number(order) >= term
    && (cards.some((card) => matches(card.subjectId) || matches(card.componentId) || matches(card.components?.subject)
      || card.requiredLabComponentIds?.some(matches))
    || entries.some((entry) => matches(entry.subjectId) || matches(entry.componentId))));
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
  if (open && editorControlsBlocked.value) return;
  if (side === "left") {
    if (open || leftPanel.value === "builder") leftPanel.value = open ? "builder" : null;
    return;
  }
  openEditorPanels.value = { ...openEditorPanels.value, [side]: open };
}

function closeEditorPanel(side: EditorPanel) {
  setEditorPanel(side, false);
  const launcher = editorPanelToggles[side].value;
  if (launcher?.disabled) floorControl.value?.focus({ preventScroll: true });
  else launcher?.focus();
}

function closeWeeklyPanel() {
  leftPanel.value = null;
  if (weeklyToggle.value?.disabled) floorControl.value?.focus({ preventScroll: true });
  else weeklyToggle.value?.focus();
}

function toggleWeeklyPanel() {
  if (!scheduleControlsBlocked.value) leftPanel.value = leftPanel.value === "weekly" ? null : "weekly";
}

function openClassBuilder() {
  if (!editorControlsBlocked.value && !saving.value) classBuilderOpen.value = true;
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

function handlePickerEscape(event: KeyboardEvent) {
  if (event.target instanceof Element && CSS.supports("selector(:open)") && event.target.closest("select:open")) {
    event.stopPropagation();
  }
}

function selectFloor(event: Event) {
  const index = (event.currentTarget as HTMLSelectElement).selectedIndex;
  if (index < 0 || index >= floors.length || index === floor.value) return;
  floor.value = index;
  selected.value = null;
}

function setEditorMode(enabled: boolean) {
  if (enabled && (!canSwitchMode.value || sessionChanging.value || termControlsBlocked.value)) return;
  editorMode.value = enabled;
  if (!enabled) {
    classBuilderOpen.value = false;
    setEditorPanel("left", false);
    openEditorPanels.value = closedEditorPanels;
    if (editorSession.value) void dismissEditor();
  }
  if (enabled && schedules.editor.state(liveTerm.value?.id).data) void checkWorkspace();
}

function setTimetableMode(mode: TimetableMode) {
  if (scheduleControlsBlocked.value) return;
  timetableMode.value = mode;
  if (mode === "exam") classBuilderOpen.value = false;
}

function selectAcademicYear(event: Event) {
  if (termControlsBlocked.value) return;
  const year = Number((event.currentTarget as HTMLSelectElement).value);
  const options = availableTerms.value.filter((term) => term.year === year);
  const term = options.find(({ semester }) => semester === selectedTerm.value.semester) ?? options[0];
  if (term) selectedTerm.value = term;
}

function selectSemester(event: Event) {
  if (termControlsBlocked.value) return;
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
  if (!roomId || !editorMode.value || (props.liveScheduling && (!currentDraft.value || saving.value))) return;
  selected.value ??= roomId;
  editorSession.value = { roomId, scope: "room", trigger: event.currentTarget as HTMLButtonElement, termId: currentDraft.value?.term.id };
}

function selectViewingVenue(id: string | null) {
  const room = rooms.find((item) => item.id === id);
  if (room) floor.value = room.floor;
  selected.value = id;
}

async function locateBuiltPlacement(entry: ScheduledEntry, trigger: HTMLElement) {
  const internal = isMappedRoom(entry.roomId);
  const roomId = internal ? entry.roomId : editorRoomId.value;
  if (!roomId || !editorMode.value || (props.liveScheduling && (!currentDraft.value || saving.value))) return;
  if (entry.mode === "exam") examWeek.value = mondayOf(assessmentDate(entry));
  editorSession.value = { roomId, scope: internal ? "room" : "external", trigger, termId: currentDraft.value?.term.id };
  await nextTick();
  const editor = internal ? roomEditor.value : externalEditor.value;
  await editor?.locatePlacement(entry);
}

async function openFacultyCardBuilder(cardId: string) {
  if (await closeEditor()) await facultyLoading.value?.editCard(cardId);
}

function builderStateSignature({ cards, entries, suspensions, locked, externalLocked }: BuilderState) {
  const suspendedPlacements = suspensions.map(({ date, placementIds }) => [date, [...placementIds].sort()] as const)
    .sort(([first], [second]) => first.localeCompare(second));
  return JSON.stringify([cards, entries, suspendedPlacements, locked, externalLocked], (_key, value: unknown) => {
    if (!value || typeof value !== "object" || Array.isArray(value)) return value;
    return Object.fromEntries(Object.entries(value).sort(([first], [second]) => first.localeCompare(second)));
  });
}

async function closeEditor() {
  if (saving.value) return false;
  const draft = activeBuilderDraft.value;
  const changed = draft && builderStateSignature(draft) !== builderStateSignature(draft.base);
  if (draft && builderStale.value) {
    if (changed && !window.confirm("Discard the unsaved Schedule Builder changes and load the latest draft?")) return false;
    const saved = schedules.editor.state(draft.base.term.id);
    const refreshed = saved.state === "ready" && saved.data.revision > draft.base.revision
      ? saved.data : await schedules.ensureEditor(draft.base.term.id, true);
    if (!refreshed && registrar.value) {
      builderIssue.value = "Couldn’t load the latest schedule. Your edits are still here. Try closing again.";
      return false;
    }
  } else if (draft && changed) {
    saving.value = true;
    builderIssue.value = "";
    const epoch = schedules.sessionGeneration.value;
    try {
      const command = draft.changes.length === 1 ? draft.changes[0] : { action: "schedule-builder", input: { changes: draft.changes } };
      const updated = await scheduleRequest<EditorTerm>(`terms/${draft.base.term.id}/commands`, {
        method: "POST", csrf: csrf.value, body: { ...command, expectedRevision: draft.base.revision },
      });
      if (!registrar.value || schedules.sessionGeneration.value !== epoch) return false;
      schedules.acceptEditor(updated);
    } catch (error) {
      if (schedules.sessionGeneration.value !== epoch) return false;
      if (error instanceof WorkspaceError && error.status === 409) {
        markBuilderStale();
        await schedules.ensureEditor(draft.base.term.id, true);
      } else if (!(error instanceof WorkspaceError) || error.status >= 500) {
        const latest = await schedules.ensureEditor(draft.base.term.id, true);
        if (latest && builderStateSignature(latest) === builderStateSignature(draft)) {
          builderDrafts.delete(draft.base.term.id);
          await dismissEditor();
          return true;
        }
        if (latest && latest.revision !== draft.base.revision) markBuilderStale();
        else if (latest && error instanceof WorkspaceError) builderIssue.value = failureMessage(error);
        else builderIssue.value = "The save could not be confirmed. Your edits are still here. Review the latest schedule before trying again.";
      } else {
        builderIssue.value = failureMessage(error);
      }
      return false;
    } finally {
      saving.value = false;
    }
  }
  if (draft) builderDrafts.delete(draft.base.term.id);
  await dismissEditor();
  return true;
}

function markBuilderStale() {
  builderStale.value = true;
  builderIssue.value = "This term changed in another session. Your edits are still here. Close to review the latest draft or keep editing your unsaved copy.";
}

async function dismissEditor() {
  const trigger = editorSession.value?.trigger;
  editorSession.value = null;
  builderStale.value = false;
  builderIssue.value = "";
  if (!availableTerms.value.some((term) => termOrder(term) === selectedTermOrder.value)) selectedTerm.value = currentTerm.value;
  await nextTick();
  trigger?.focus({ preventScroll: true });
}

async function saveEditorCard(card: PreviewCard, inBuilder = false) {
  if (!canWriteTerm() || lockedCardIds.value.has(card.id) || ((card.mode === "exam" || card.roomId) && scheduleLocked.value)) return "Unlock the schedule and card before saving.";
  if (card.mode === "exam") {
    const issue = assessmentEligibilityIssue(card);
    if (issue) return issue;
    if (hasMatchingCard(eligibleCards.value, card, card.id)) return "An assessment card already exists for this subject and section.";
  }
  const cards = editorCards.value;
  const updated = cards.some(({ id }) => id === card.id)
    ? cards.map((item) => item.id === card.id ? card : item)
    : [card, ...cards];
  return inBuilder ? saveBuilderSchedule(updated, editorEntries.value) : saveTermSchedule(updated, editorEntries.value);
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
  return saveBuilderSchedule(cards, entries);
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
  const retainedIds = new Set(cards.map(({ id }) => id));
  const placedRemoval = previous.find(({ id }) => !retainedIds.has(id) && scheduledCardIds.value.has(id));
  if (placedRemoval) return { ok: false, reason: unplaceBeforeRemoving(placedRemoval) };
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
  const dependency = assessmentSourceLossIssue(editorCards.value, editorEntries.value, updated, entries);
  if (dependency) return { ok: false, reason: dependency };
  const failure = await saveTermSchedule(updated, entries);
  return failure ? { ok: false, reason: failure } : { ok: true };
}

function unplaceBeforeRemoving(card: PreviewCard) {
  return `Unplace every booking for ${card.subject} · ${card.section} before removing its card.`;
}

function cardRemovalIssue(id: string) {
  const group = editorCards.value.filter((card) => belongsToBuiltCard(card, id));
  if (!group.length) return "Choose a built card.";
  if (termClosed.value) return "This term is locked.";
  if (group.some((card) => card.fixed)) return "Partner timetable · Read-only";
  if (group.some((card) => lockedCardIds.value.has(card.id))) return "Unlock external sources before removing this card.";
  const placed = group.find((card) => scheduledCardIds.value.has(card.id));
  if (placed) return unplaceBeforeRemoving(placed);
  if (group[0].mode === "exam" && scheduleLocked.value) return "Unlock the schedule before removing this assessment.";
  const remaining = editorCards.value.filter((card) => !belongsToBuiltCard(card, id));
  return assessmentSourceLossIssue(editorCards.value, editorEntries.value, remaining, editorEntries.value);
}

function removeEditorCard(id: string) {
  if (!canWriteTerm()) return "Return to the editable term to remove this card.";
  const issue = cardRemovalIssue(id);
  if (issue) return issue;
  return saveTermSchedule(editorCards.value.filter((card) => !belongsToBuiltCard(card, id)), editorEntries.value);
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
  return savePreviewSchedule(cards, entries);
}

function savePreviewSchedule(cards: PreviewCard[], entries: ScheduledEntry[]) {
  schedulesByTerm.value = { ...schedulesByTerm.value, [selectedTermOrder.value]: { cards, entries } };
  return "";
}

function stageBuilderChange(change: BuilderChange, update: Partial<Omit<BuilderDraft, "base" | "changes" | "mergeNextMove">>, mergeNextMove = false) {
  const pending = activeBuilderDraft.value;
  const base = pending?.base ?? currentDraft.value;
  if (!base || editorSession.value?.termId !== base.term.id || saving.value) return "Wait for the Schedule Builder to become available.";
  const snapshot = pending ?? base;
  const changes = pending?.changes ?? [];
  const replaceLast = mergeNextMove && pending?.mergeNextMove;
  builderDrafts.set(base.term.id, {
    cards: snapshot.cards, entries: snapshot.entries, suspensions: snapshot.suspensions,
    locked: snapshot.locked, externalLocked: snapshot.externalLocked,
    base,
    ...update,
    changes: [...(replaceLast ? changes.slice(0, -1) : changes), change],
    mergeNextMove,
  });
  if (!builderStale.value) builderIssue.value = "";
  return "";
}

function saveBuilderSchedule(cards: PreviewCard[], entries: ScheduledEntry[], coalesceMoves = false): string {
  if (!props.liveScheduling) return savePreviewSchedule(cards, entries);
  const placementIds = new Set(entries.map(({ id }) => id));
  const existingSuspensions = conflictContext.value.suspensions;
  const suspensions = existingSuspensions.flatMap((item) => {
    const placementIdsForDate = item.placementIds.filter((id) => placementIds.has(id));
    return placementIdsForDate.length ? [{ ...item, placementIds: placementIdsForDate }] : [];
  });
  const removesSuspension = existingSuspensions.some((item) => item.placementIds.some((id) => !placementIds.has(id)));
  return stageBuilderChange({ action: "schedule", input: { cards, entries } }, { cards, entries, suspensions }, coalesceMoves && !removesSuspension);
}

function setEditorEntries(entries: ScheduledEntry[]) {
  const suspended = new Set(conflictContext.value.suspensions.flatMap(({ placementIds }) => placementIds));
  const oldDays = new Map(editorEntries.value.filter(({ id }) => suspended.has(id)).map(({ id, day }) => [id, day]));
  if (props.liveScheduling && entries.some(({ id, day }) => oldDays.has(id) && oldDays.get(id) !== day)) {
    return "This meeting has a recorded suspension and cannot move to another weekday.";
  }
  if (!canUpdatePlacements(entries)) return "The placement is locked or invalid.";
  const nextIds = new Set(entries.map(({ id }) => id));
  if (editorEntries.value.some((entry) => entry.mode === "schedule" && !nextIds.has(entry.id))) {
    const issue = assessmentSourceLossIssue(editorCards.value, editorEntries.value, editorCards.value, entries);
    if (issue) return issue;
  }
  return saveBuilderSchedule(editorCards.value, entries, true);
}

function toggleScheduleLock() {
  if (!canWriteTerm()) return;
  if (props.liveScheduling) {
    const locked = !scheduleLocked.value;
    stageBuilderChange({ action: "lock", input: { locked } }, { locked });
    return;
  }
  locksByTerm.value = { ...locksByTerm.value, [selectedTermOrder.value]: !scheduleLocked.value };
}

function toggleExternalSourcesLock() {
  if (!canWriteTerm()) return;
  if (props.liveScheduling) {
    const locked = !externalSourcesLocked.value;
    stageBuilderChange({ action: "external-lock", input: { locked } }, { externalLocked: locked });
    return;
  }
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

  <main ref="workspace" class="canvas-area" :class="{ 'editor-available': editorAvailable }" aria-label="CISC building map"
    @keydown.esc.capture="handlePickerEscape" @keydown.esc="selected = null">
    <header class="canvas-heading">
      <div class="left-panel-slot">
        <button
          v-if="editorMode"
          ref="leftPanelToggle"
          type="button"
          class="overlay-toggle"
          :aria-controls="editorControlsBlocked ? 'editor-left-panel-preparing' : 'editor-left-panel'"
          :disabled="editorControlsBlocked"
          :data-loading="editorPending || undefined"
          :aria-expanded="leftPanel === 'builder'"
          @click="setEditorPanel('left', leftPanel !== 'builder')"
          @keydown.esc.stop="closeEditorPanel('left')"
        >
          {{ timetableMode === 'exam' ? 'Assessment Card Builder' : 'Faculty Loading Cards' }} <span class="overlay-indicator" aria-hidden="true"></span>
        </button>
        <button
          id="weekly-schedule-toggle"
          ref="weeklyToggle"
          type="button"
          class="overlay-toggle"
          aria-controls="weekly-schedule-panel"
          :disabled="scheduleControlsBlocked"
          :data-loading="activeReadPending || undefined"
          :aria-expanded="leftPanel === 'weekly'"
          @click="toggleWeeklyPanel"
        >
          Weekly schedule <span class="overlay-indicator" aria-hidden="true"></span>
        </button>
      </div>
      <div class="timetable-controls">
        <div class="mode-buttons" role="group" aria-label="Timetable view">
          <button type="button" :disabled="scheduleControlsBlocked" :data-loading="activeReadPending || undefined"
            :aria-pressed="timetableMode === 'schedule'" @click="setTimetableMode('schedule')">
            <WorkspaceNavIcon name="calendar" />
            Class Schedule
          </button>
          <button type="button" :disabled="scheduleControlsBlocked" :data-loading="activeReadPending || undefined"
            :aria-pressed="timetableMode === 'exam'" @click="setTimetableMode('exam')">
            <WorkspaceNavIcon name="assessment" />
            Reserved Schedule
          </button>
        </div>
        <div class="editor-floor-controls">
          <div v-if="canSwitchMode" class="editor-mode-control">
            <button
              class="editor-switch"
              type="button"
              role="switch"
              aria-label="View Mode / Editor Mode"
              :aria-checked="editorMode"
              :disabled="!editorMode && (termControlsBlocked || sessionChanging)"
              :data-loading="!editorMode && (sessionChanging || (termControlsBlocked && calendarLoading)) || undefined"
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
          :aria-controls="editorControlsBlocked ? 'editor-right-panel-preparing' : 'editor-right-panel'"
          :disabled="editorControlsBlocked"
          :data-loading="editorPending || undefined"
          :aria-expanded="openEditorPanels.right"
          @click="setEditorPanel('right', !openEditorPanels.right)"
          @keydown.esc.stop="closeEditorPanel('right')"
        >
          {{ timetableMode === 'exam' ? 'Built Assessment Card' : 'Loaded Faculty Cards' }} <span class="overlay-indicator" aria-hidden="true"></span>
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
      :term-entries="liveScheduling && !editorMode ? publicRead.data?.entries ?? [] : editorEntries"
      :term-label="termLabel"
      :exam-date-bounds="examDateBounds"
      :suggested-exam-week="suggestedExamWeek"
      :live="liveScheduling && !editorMode"
      :loading="activeReadPending"
      :blocked="scheduleControlsBlocked"
      :issue="readIssue"
      :refreshing="activeRead.state === 'refreshing'"
      :unpublished="liveScheduling && !editorMode && (publicRead.data?.releaseId === null || (!!liveCalendar && !liveTerm))"
      @retry="retryWorkspace"
      @select-venue="selectViewingVenue"
      @close="closeWeeklyPanel"
    />

    <KeepAlive v-if="!liveScheduling || registrar">
    <CardBuilderPanels
      v-if="editorMode && timetableMode === 'schedule'"
      :key="'class:' + selectedTermOrder"
      ref="facultyLoading"
      :left-open="leftPanel === 'builder' && !editorControlsBlocked"
      :right-open="openEditorPanels.right && !editorControlsBlocked"
      mode="schedule"
      :term="selectedTermOrder"
      :class-catalog="classCatalog"
      :cards="editorCards"
      :term-entries="editorEntries"
      :term-closed="termClosed"
      :schedule-locked="scheduleLocked"
      :locked-card-ids="lockedCardIds"
      :duplicate-card-ids="duplicateCardIds"
      :save-cards="saveBuiltCards"
      :card-removal-issue="cardRemovalIssue"
      :remove-card="removeEditorCard"
      @locate="locateBuiltPlacement"
      @show-left="setEditorPanel('left', true)"
      @show-right="setEditorPanel('right', true)"
      @close="closeEditorPanel"
    >
      <template #center>
        <Transition name="workspace-panel">
        <FacultyRequirementsPanel
          v-show="openEditorPanels.center && !editorControlsBlocked"
          :inert="!openEditorPanels.center || editorControlsBlocked"
          :cards="eligibleCards"
          :targets="isSampleTerm ? prototypeTermData.facultyTargets : []"
          :term-label="termLabel"
          @keydown.esc.stop="closeEditorPanel('center')"
        />
        </Transition>
      </template>
    </CardBuilderPanels>
    <ExamPlannerPanels
      v-else-if="editorMode"
      :key="'exam:' + selectedTermOrder"
      :left-open="leftPanel === 'builder' && !editorControlsBlocked"
      :center-open="openEditorPanels.center && !editorControlsBlocked"
      :right-open="openEditorPanels.right && !editorControlsBlocked"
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
      :card-removal-issue="cardRemovalIssue"
      :remove-card="removeEditorCard"
      @locate="locateBuiltPlacement"
    />
    </KeepAlive>

    <div v-if="editorMode && editorControlsBlocked" class="map-overlays">
      <section v-for="{ side, id, label, open } in [
        { side: 'left' as const, id: 'editor-left-panel', label: timetableMode === 'exam' ? 'Assessment Card Builder' : 'Faculty Loading Cards', open: leftPanel === 'builder' },
        { side: 'center' as const, id: 'editor-requirements-panel', label: 'Faculty requirements', open: openEditorPanels.center },
        { side: 'right' as const, id: 'editor-right-panel', label: timetableMode === 'exam' ? 'Built Assessment Card' : 'Loaded Faculty Cards', open: openEditorPanels.right },
      ]" v-show="open" :key="side" :id="id + '-preparing'" :class="['editor-map-panel', side, 'builder-panel']"
        :aria-label="label" :aria-busy="editorPending" @keydown.esc.stop="closeEditorPanel(side)">
        <header class="builder-header week-title-row">
          <h2>{{ label }}</h2><button type="button" class="overlay-toggle" @click="closeEditorPanel(side)">Close</button>
        </header>
        <div class="workspace-panel-preparation">
          <WorkspacePanelStatus :message="readIssue || 'Preparing cards…'" :loading="editorPending"
            :retry="!!readIssue" :announce="false" @retry="retryWorkspace" />
          <div v-if="editorPending" class="card-placeholder" aria-hidden="true"></div>
        </div>
      </section>
    </div>

    <div class="canvas-footer">
      <WorkspaceInfo :live="liveScheduling" :registrar="registrar" :csrf="csrf"
        :loading="sessionChanging || (termControlsBlocked && calendarLoading)" @session="sessionChanged" />
      <p v-if="sessionIssue" class="workspace-save-status" role="alert">{{ sessionIssue }}</p>
      <WorkspacePanelStatus v-else-if="readIssue || navigationLoading || activeRead.state === 'refreshing'"
        class="workspace-save-status workspace-read-status" :class="{ 'workspace-read-announcement': leftPanel === 'weekly' }"
        :message="readIssue || navigationLoading || 'Refreshing schedule…'"
        :loading="!readIssue" :retry="!!readIssue && leftPanel !== 'weekly'" @retry="retryWorkspace" />
      <p v-else-if="editorIssue && editorMode" class="workspace-save-status" role="alert">{{ editorIssue }}</p>
      <p v-else-if="publicationStatus && editorMode" class="workspace-save-status" role="status">{{ publicationStatus }}</p>
      <div v-if="editorMode" class="editor-footer-actions">
        <button
          ref="requirementsToggle"
          type="button"
          class="overlay-toggle"
          :aria-controls="editorControlsBlocked ? 'editor-requirements-panel-preparing' : 'editor-requirements-panel'"
          :disabled="editorControlsBlocked"
          :data-loading="editorPending || undefined"
          :aria-expanded="openEditorPanels.center"
          @click="setEditorPanel('center', !openEditorPanels.center)"
          @keydown.esc.stop="closeEditorPanel('center')"
        >
          Faculty requirements <span class="overlay-indicator" aria-hidden="true"></span>
        </button>
        <button type="button" class="overlay-toggle" aria-haspopup="dialog" :disabled="editorControlsBlocked || saving"
          :data-loading="editorPending || undefined" @click="openScheduleEditor">
          <WorkspaceNavIcon name="builder" />
          Schedule Builder
        </button>
        <button v-if="classBuilderAvailable" ref="classBuilderToggle" type="button" class="overlay-toggle" aria-haspopup="dialog"
          :disabled="editorControlsBlocked || saving" :data-loading="editorPending || undefined" @click="openClassBuilder">
          <WorkspaceNavIcon name="classBuilder" />
          Class Builder
        </button>
      </div>
      <div class="term-controls" role="group" aria-label="Schedule term">
        <div class="term-picker">
          <select aria-label="Academic year" :value="selectedTerm.year" :disabled="termControlsBlocked"
            :data-loading="termControlsBlocked && calendarLoading || undefined" @change="selectAcademicYear">
            <option v-for="year in availableYears" :key="year" :value="year">{{ academicYearLabel(year) }}</option>
          </select>
        </div>
        <div class="term-picker">
          <select aria-label="Semester" :value="selectedTerm.semester" :disabled="termControlsBlocked"
            :data-loading="termControlsBlocked && calendarLoading || undefined" @change="selectSemester">
            <option v-for="{ semester } in termsForYear" :key="semester" :value="semester">{{ semesterLabels[semester] }}</option>
          </select>
        </div>
        <TermLockControl
          v-if="editorMode"
          :term-label="termLabel"
          :cutoff-label="termCutoffLabel(closingMonth)"
          :closed="termClosed"
          :disabled="editorControlsBlocked || saving"
          :loading="editorPending"
          :can-lock-early="canLockEarly"
          :lab-issues="labIssues" :lock="lockTerm"
        />
        <KeepAlive v-if="liveScheduling && registrar">
        <TermPublishControl
          v-if="editorMode && liveTerm"
          :key="liveTerm.id"
          :term-id="liveTerm.id" :term-label="termLabel" :csrf="csrf"
          :loading-snapshot="editorPending" :revision="currentDraft?.revision"
          :release-id="releaseId" :check-freshness="checkWorkspace"
          :disabled="!currentDraft || saving || !!editorSession || builderDrafts.has(liveTerm.id)"
          @published="schedulePublished" @cleared="scheduleCleared" @expired="expireSession"
        />
        </KeepAlive>
      </div>
    </div>

    <Transition name="workspace-dialog">
    <ClassBuilderDialog v-if="classBuilderAvailable && classBuilderOpen" :key="selectedTermOrder"
      :term="selectedTermOrder" :term-label="termLabel" :setup="classSetup"
      :definitions="classBuilderSubjects" :cards="editorCards" :entries="editorEntries"
      :requests="assessmentRequests" :locked="termClosed" :saving="saving" @close="closeClassBuilder"
      :save-subject="saveClassSubject" :delete-subject="deleteClassSubject" :save-sections="saveClassSections" />
    </Transition>

    <Transition name="workspace-dialog">
    <ScheduleEditorDialog
      v-if="editorSession"
      :initial-room-id="editorSession.roomId"
      :initial-scope="editorSession.scope"
      :mode="timetableMode"
      :saving="saving"
      :save-issue="builderIssue"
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
          :exam-date-bounds="examDateBounds"
          :conflict-context="conflictContext"
          :assessment-eligibility-issue="assessmentEligibilityIssue"
          :save-proctor="saveProctor"
          @update:room-id="changeRoom"
          @view-timetable="selectTimetable"
          @change-scope="changeScope"
          @update-exam-week="examWeek = $event"
          @toggle-lock="toggleScheduleLock"
          @toggle-external-lock="toggleExternalSourcesLock"
          @save-card="saveEditorCard($event, true)"
          :update-entries="setEditorEntries"
        />
      </template>
      <template #external="{ resource, selectResource, changeScope }">
        <ExternalScheduleEditor
          ref="externalEditor"
          :resource="resource"
          :mode="timetableMode"
          :exam-week="examWeek"
          :exam-date-bounds="examDateBounds"
          :conflict-context="conflictContext"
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
          :update-entries="setEditorEntries"
          @save-card="saveEditorCard($event, true)"
          @open-builder="openFacultyCardBuilder"
        />
      </template>
    </ScheduleEditorDialog>
    </Transition>
  </main>
</template>

<style src="../../css/workspace.css"></style>
<style src="../../css/workspace-motion.css"></style>
<style src="../../css/card-builder.css"></style>
<style scoped>
.canvas-footer { position: relative; }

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

.workspace-read-status {
  position: absolute;
  inset-block-end: calc(100% + 5px);
}

.workspace-read-announcement {
  inline-size: 1px;
  block-size: 1px;
  overflow: hidden;
  clip-path: inset(50%);
  border: 0;
  padding: 0;
}
</style>
