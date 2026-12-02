<script setup lang="ts">
import { computed, onUnmounted, reactive, shallowRef, useTemplateRef, watch } from "vue";
import { academicYearLabel, semesterLabels } from "./academic-terms";
import BoundedNumberField from "./BoundedNumberField.vue";
import BuilderSavingOverlay from "./BuilderSavingOverlay.vue";
import { facultyLoadLabels } from "./faculty-load";
import PreferencePicker from "./PreferencePicker.vue";
import SearchablePicker from "./SearchablePicker.vue";
import { assessmentDateRangeLabel, assessmentTypes, type AssessmentType, type TimetableMode } from "./preview-schedule";
import { scheduleRequest, WorkspaceError, type LiveTerm } from "./schedule-workspace-api";
import WorkspacePanelStatus from "./WorkspacePanelStatus.vue";
import { revealWorkspaceContent } from "./workspace-motion";

type Choice = { id: string; name: string };
type Options = { years: number[]; sections: (Choice & { year: number })[]; subjects: (Choice & { code: string })[] };
type Preference = { minSubjects: number; maxSubjects: number; minUnits: number; maxUnits: number;
  years: number[]; subjects: string[]; sections: string[]; revision: number };
type RoomType = "lab" | "lecture";
type DatePreference = "any" | "day" | "range";
type AssessmentSource = { id: string; subject: string; section: string; label: string; lab: boolean };
type RequestStatus = "requested" | "built" | "placed" | "published" | "withdrawn" | "review";
type AssessmentRequest = { id: string; facultyName: string; type: AssessmentType; subject: string; section: string;
  roomType: RoomType; status: RequestStatus; sourceId: string; linked: boolean; revision: number; candidates?: Choice[]; placed?: boolean;
  preferredStartDate?: string | null; preferredEndDate?: string | null; alreadyBuilt?: boolean };
type WriteAction = { kind: "preferences" }
  | { kind: "request"; id: string; action: "save"; preview?: AssessmentRequest; candidateId?: string; build?: boolean }
  | { kind: "request"; id: string; action: "remove" };
type FacultyView = { preferencesOpen: boolean; requestsOpen: boolean; preference: Preference | null;
  options: Options; sources: AssessmentSource[]; requests: AssessmentRequest[] };
type FacultySnapshot = { data: FacultyView; releaseId?: string | null; closed: boolean };
type RegistrarView = { closed: boolean; options: Options; requests: AssessmentRequest[];
  faculty: (Choice & { active: boolean; preference: Preference | null; load: { subjects: number; units: number } | null })[] };

const props = defineProps<{
  open: boolean; modeScope: "faculty" | "registrar"; mode: TimetableMode; term?: LiveTerm;
  preload?: boolean;
  planningTerms?: LiveTerm[]; csrf: string; releaseId?: string | null; editorRevision?: number;
  buildAssessment?: (termId: string, requestId: string, revision: number) => Promise<string>;
  buildUnavailable?: boolean;
}>();
const emit = defineEmits<{ close: []; expired: [] }>();
const planningChoice = shallowRef("");
const search = shallowRef("");
const selectedRequirementId = shallowRef("");
const loadFilter = shallowRef<"" | keyof typeof facultyLoadLabels>("");
const placementFilter = shallowRef<"" | "checked" | "missing">("");
const body = useTemplateRef<HTMLElement>("body");
const closeButton = useTemplateRef<HTMLButtonElement>("closeButton");
const snapshot = shallowRef<FacultyView | RegistrarView>();
const facultySnapshots = new Map<string, FacultySnapshot>();
const loading = shallowRef(false);
const writing = shallowRef<{ termId: string; operation: WriteAction }>();
const issue = shallowRef("");
const notice = shallowRef("");
const readFailed = shallowRef(false);
const stalePreferences = shallowRef(false);
const targetRanges = [
  { heading: "Subjects", metric: "subjects", title: "Min-Max Subjects", label: "subjects", min: "minSubjects", max: "maxSubjects", lower: 3, upper: 12 },
  { heading: "Units", metric: "units", title: "Min-Max Teaching Units", label: "teaching units", min: "minUnits", max: "maxUnits", lower: 6, upper: 24 },
] as const;
type TargetRange = (typeof targetRanges)[number];
const sectionLimit = 8;
const formatUnits = new Intl.NumberFormat(undefined, { maximumFractionDigits: 2 });
const targetIndicators = {
  satisfied: { label: "Within target", icon: "✓" },
  lacking: { label: "Below target", icon: "!" },
  exceeding: { label: "Above target", icon: "×" },
};
const statuses: Record<RequestStatus, string> = {
  requested: "Requested", built: "Card built", placed: "Placed", published: "Published",
  withdrawn: "Withdrawn", review: "Needs review",
};
const roomTypes: Record<RoomType, string> = { lab: "Laboratory room", lecture: "Lecture room" };
const years = ["First year", "Second year", "Third year", "Fourth year"];
const emptyPreference = (): Preference => ({
  minSubjects: 3, maxSubjects: 12, minUnits: 6, maxUnits: 24, years: [], subjects: [], sections: [], revision: 0,
});
const preferences = reactive(emptyPreference());
const emptyAssessment = () => ({ sourceId: "", type: "" as AssessmentType | "", roomType: "" as RoomType | "",
  datePreference: "any" as DatePreference, startDate: "", endDate: "" });
const assessment = reactive(emptyAssessment());
const editing = shallowRef<AssessmentRequest>();
let preferenceTerm = "";
let read: AbortController | undefined;
let disposed = false;

const registrar = computed(() => props.modeScope === "registrar");
const isClass = computed(() => props.mode === "schedule");
const panelTitle = computed(() => {
  if (registrar.value) return "Faculty Requirements";
  return isClass.value ? "Faculty Preferences" : "Assessment Request";
});
const term = computed(() => !registrar.value && isClass.value
  ? props.planningTerms?.find(({ id }) => id === planningChoice.value) ?? props.term : props.term);
const termReleaseId = computed(() => term.value?.id === props.term?.id ? props.releaseId : undefined);
const panelId = computed(() => registrar.value ? "editor-requirements-panel" : "faculty-workspace-panel");
const facultyData = computed(() => snapshot.value && "preferencesOpen" in snapshot.value ? snapshot.value : undefined);
const registrarData = computed(() => snapshot.value && "faculty" in snapshot.value ? snapshot.value : undefined);
const options = computed(() => snapshot.value?.options);
const unavailableYears = computed(() => preferences.years.filter((year) => !options.value?.years.includes(year)));
const sectionChoices = computed(() => (options.value?.sections ?? []).map(({ id, name, year }) => ({ id, label: name, year })));
const eligibleSections = computed(() => sectionChoices.value.filter(({ year }) => !preferences.years.length || preferences.years.includes(year)));
const subjectChoices = computed(() => (options.value?.subjects ?? []).map(({ id, name, code }) => ({ id, label: `${code} · ${name}` })));
const assignmentChoices = computed(() => (facultyData.value?.sources ?? []).map(({ id, section, subject, label }) => ({
  id, label: `${section} · ${subject} (${label})`,
})));
const source = computed(() => facultyData.value?.sources.find(({ id }) => id === assessment.sourceId));
const types = computed(() => assessmentTypes.filter((type) => source.value && (!source.value.lab || type === "Practical")));
const activeWrite = computed(() => writing.value?.termId === term.value?.id ? writing.value?.operation : undefined);
const savingPreferences = computed(() => activeWrite.value?.kind === "preferences" && isClass.value);
const requestWrite = computed(() => activeWrite.value?.kind === "request" ? activeWrite.value : undefined);
const requestPreview = computed(() => requestWrite.value?.action === "save" ? requestWrite.value.preview : undefined);
const buildingRequestId = computed(() => requestWrite.value?.action === "save" && requestWrite.value.build ? requestWrite.value.id : undefined);
const requests = computed(() => {
  const query = search.value.trim().toLowerCase();
  const visible = (snapshot.value?.requests ?? []).filter((item) => item.status !== "withdrawn" && (
    !registrar.value || (`${item.facultyName} ${item.subject} ${item.section}`.toLowerCase().includes(query)
      && (!placementFilter.value || !!item.placed === (placementFilter.value === "checked")))
  ));
  const preview = requestPreview.value;
  if (!preview) return visible;
  if (!visible.some(({ id }) => id === preview.id)) return [preview, ...visible];
  return visible.map((item) => item.id === preview.id ? preview : item);
});
const faculty = computed(() => {
  const query = search.value.trim().toLowerCase();
  return (registrarData.value?.faculty ?? []).filter(({ name }) => name.toLowerCase().includes(query)).map((person) => ({
    ...person,
    targets: targetRanges.map(({ heading, metric, min, max }) => {
      const current = person.load?.[metric];
      const preference = person.preference;
      return {
        heading,
        current: current === undefined ? "—" : formatUnits.format(current),
        range: preference ? `${preference[min]}–${preference[max]}` : "—",
        status: current !== undefined && preference ? targetStatus(current, preference[min], preference[max]) : undefined,
      };
    }),
  })).filter(({ targets }) => {
    if (!loadFilter.value) return true;
    if (targets.some(({ status }) => status === "exceeding")) return loadFilter.value === "exceeding";
    if (targets.some(({ status }) => status === "lacking")) return loadFilter.value === "lacking";
    return loadFilter.value === "satisfied" && targets.every(({ status }) => status === "satisfied");
  });
});
const preparing = computed(() => !!term.value && !snapshot.value && !readFailed.value);
const loadingPanel = computed(() => loading.value || (!registrar.value && preparing.value));
const pending = computed(() => loadingPanel.value || !!writing.value);
const shouldRead = computed(() => registrar.value ? props.open : props.preload);
defineExpose({ preparing });

watch(() => term.value?.id, (id) => {
  const saved = id ? facultySnapshots.get(id) : undefined;
  snapshot.value = saved?.data;
  preferenceTerm = "";
  resetAssessment();
  notice.value = "";
  issue.value = "";
  readFailed.value = false;
  stalePreferences.value = false;
  loadFilter.value = "";
  placementFilter.value = "";
  selectedRequirementId.value = "";
  if (id && saved) applyPreference(id, saved.data.preference);
});
watch(() => props.term?.id, () => { planningChoice.value = ""; });
watch(() => props.mode, () => {
  search.value = "";
  notice.value = "";
  if (!readFailed.value) issue.value = "";
});
watch([shouldRead, () => term.value?.id, termReleaseId, () => term.value?.closed, () => props.editorRevision],
  ([enabled, id, releaseId, closed]) => {
    if (enabled && activeWrite.value) return;
    const saved = id ? facultySnapshots.get(id) : undefined;
    if (enabled && (!saved || saved.closed !== closed || (releaseId !== undefined && saved.releaseId !== releaseId))) void load();
    else read?.abort();
  }, { immediate: true });
watch([() => props.open, () => props.mode, () => !!snapshot.value], ([open]) => {
  if (open && registrar.value) revealWorkspaceContent(body.value, "faculty-requirements-content", 4);
}, { flush: "post" });
watch(types, (allowed) => {
  if (assessment.type && !allowed.includes(assessment.type)) assessment.type = "";
});
onUnmounted(() => {
  disposed = true;
  read?.abort();
});

function updateTarget(range: TargetRange, edge: "min" | "max", value: number) {
  preferences[range[edge]] = value;
  if (preferences[range.min] > preferences[range.max]) preferences[range[edge === "min" ? "max" : "min"]] = value;
}

function toggleYear(year: number, checked: boolean) {
  if (checked) {
    preferences.years = [...preferences.years, year];
    return;
  }
  preferences.years = preferences.years.filter((item) => item !== year);
  const removedSections = new Set(sectionChoices.value.filter((item) => item.year === year).map(({ id }) => id));
  preferences.sections = preferences.sections.filter((id) => !removedSections.has(id));
}

function termLabel(value?: LiveTerm) {
  return value ? `${academicYearLabel(value.year)} · ${semesterLabels[value.semester]}` : "No term selected";
}

function applyPreference(id: string, saved: Preference | null) {
  Object.assign(preferences, saved ?? emptyPreference());
  preferenceTerm = id;
  stalePreferences.value = false;
}

async function load(reloadPreference = false) {
  read?.abort();
  const target = term.value;
  if (!target || disposed) return;
  const { id, closed } = target;
  const releaseId = termReleaseId.value;
  const controller = new AbortController();
  read = controller;
  loading.value = !snapshot.value || reloadPreference;
  readFailed.value = false;
  issue.value = "";
  try {
    const result = await scheduleRequest<FacultyView | RegistrarView>(`terms/${id}/faculty-requirements`, { signal: controller.signal });
    if (controller.signal.aborted || term.value?.id !== id) return;
    snapshot.value = result;
    if ("preference" in result) {
      facultySnapshots.set(id, { data: result, releaseId, closed });
      if (preferenceTerm !== id || reloadPreference) applyPreference(id, result.preference);
    }
  } catch (error) {
    if (!controller.signal.aborted && term.value?.id === id) {
      readFailed.value = true;
      showIssue(error);
    }
  } finally {
    if (read === controller) loading.value = false;
  }
}

function showIssue(error: unknown) {
  if (error instanceof WorkspaceError && error.status === 401) emit("expired");
  issue.value = error instanceof WorkspaceError ? Object.values(error.fields).flat()[0] ?? error.message : "Unable to load or save faculty requirements. Try again.";
}

function write(path: string, method: string, body: unknown, success: string, operation: WriteAction) {
  return performWrite(operation, success, (id) => scheduleRequest(`terms/${id}/faculty-requirements/${path}`, { method, csrf: props.csrf, body }));
}

async function performWrite(operation: WriteAction, success: string, send: (termId: string) => Promise<unknown>) {
  const id = term.value?.id;
  if (!id || pending.value) return;
  read?.abort();
  writing.value = { termId: id, operation };
  issue.value = "";
  notice.value = "";
  try {
    await send(id);
    if (disposed) return;
    facultySnapshots.delete(id);
    if (term.value?.id !== id) return;
    if (operation.kind === "request" && snapshot.value) {
      if (operation.action === "remove") {
        snapshot.value = { ...snapshot.value, requests: snapshot.value.requests.filter((item) => item.id !== operation.id) };
      } else if (operation.build) {
        snapshot.value = { ...snapshot.value, requests: snapshot.value.requests.map((item) => item.id === operation.id
          ? { ...item, linked: true, alreadyBuilt: true, status: "built", revision: item.revision + 1 } : item) };
      }
    }
    await load(operation.kind === "preferences");
    if (term.value?.id !== id || disposed) return;
    if (operation.kind === "request" && (operation.action === "save" ? operation.preview : editing.value?.id === operation.id)) resetAssessment();
    notice.value = success;
  } catch (error) {
    if (operation.kind === "request" && operation.action === "save" && operation.build && term.value?.id === id && !disposed) await load();
    if (term.value?.id === id && !disposed) {
      if (operation.kind === "preferences" && error instanceof WorkspaceError && error.status === 409) stalePreferences.value = true;
      showIssue(error);
    }
  } finally {
    writing.value = undefined;
  }
}

function savePreferences() {
  if (preferences.sections.length > sectionLimit) return;
  const { revision, ...input } = preferences;
  void write("preferences", "PUT", { ...input, expectedRevision: revision }, "Teaching preferences saved.", { kind: "preferences" });
}

function resetAssessment() {
  editing.value = undefined;
  Object.assign(assessment, emptyAssessment());
}

function editAssessment(request: AssessmentRequest) {
  editing.value = request;
  Object.assign(assessment, { sourceId: request.sourceId, type: request.type, roomType: request.roomType,
    datePreference: request.preferredEndDate ? "range" : request.preferredStartDate ? "day" : "any",
    startDate: request.preferredStartDate ?? "", endDate: request.preferredEndDate ?? "" });
}

function saveRequest() {
  const assignment = source.value;
  const { sourceId, type, roomType } = assessment;
  if (!assignment || !type || !roomType) return;
  const preferredStartDate = assessment.datePreference === "any" ? null : assessment.startDate;
  const preferredEndDate = assessment.datePreference === "range" ? assessment.endDate : null;
  const active = editing.value;
  const path = active ? `requests/${active.id}` : "requests";
  const preview: AssessmentRequest = {
    id: active?.id ?? "new-assessment-request", facultyName: active?.facultyName ?? "", subject: assignment.subject,
    section: assignment.section, sourceId, type, roomType, preferredStartDate, preferredEndDate,
    status: "requested", linked: false, revision: active?.revision ?? 0,
  };
  void write(path, active ? "PUT" : "POST", {
    sourceId, type, roomType, preferredStartDate, preferredEndDate, ...(active ? { expectedRevision: active.revision } : {}),
  }, active ? "Request updated." : "Assessment requested.", { kind: "request", id: preview.id, action: "save", preview });
}

async function withdrawRequest(request: AssessmentRequest, event: MouseEvent) {
  const trigger = event.currentTarget;
  await write(`requests/${request.id}`, "DELETE", { expectedRevision: request.revision }, "Request withdrawn.",
    { kind: "request", id: request.id, action: "remove" });
  if (trigger instanceof HTMLElement && !trigger.isConnected && document.activeElement === document.body && props.open && !isClass.value) {
    closeButton.value?.focus({ preventScroll: true });
  }
}

function linkCard(request: AssessmentRequest, card: Choice) {
  void write(`requests/${request.id}/card`, "PUT", { cardId: card.id, expectedRevision: request.revision }, "Assessment card linked.",
    { kind: "request", id: request.id, action: "save", candidateId: card.id });
}

function alreadyBuilt(request: AssessmentRequest) {
  return request.alreadyBuilt || request.linked || !!request.candidates?.length;
}

function canBuild(request: AssessmentRequest) {
  return !!props.buildAssessment && !props.buildUnavailable && !registrarData.value?.closed && !pending.value
    && request.status === "requested" && !alreadyBuilt(request);
}

function buildRequest(request: AssessmentRequest) {
  const build = props.buildAssessment;
  if (!build || !canBuild(request)) return;
  void performWrite({ kind: "request", id: request.id, action: "save", build: true }, "Assessment card built.", async (termId) => {
    const reason = await build(termId, request.id, request.revision);
    if (reason) throw new WorkspaceError(reason, 422);
  });
}

function targetStatus(current: number, minimum: number, maximum: number): keyof typeof targetIndicators {
  if (current > maximum) return "exceeding";
  if (current < minimum) return "lacking";
  return "satisfied";
}

function selectedNames(ids: string[], choices: Choice[] = []) {
  return ids.map((id) => choices.find((choice) => choice.id === id)?.name ?? id).join(", ");
}
</script>

<template>
  <Transition name="workspace-panel">
    <section v-show="open" :id="panelId" :inert="!open" :aria-labelledby="`${panelId}-title`"
      :aria-description="term ? termLabel(term) : undefined" :aria-busy="pending"
      class="editor-map-panel builder-panel faculty-workspace-panel" :class="registrar ? 'center' : 'right'" @keydown.esc.stop="!savingPreferences && emit('close')">
      <header class="builder-header requirements-heading">
        <div class="faculty-heading">
          <h2 :id="`${panelId}-title`">{{ panelTitle }}</h2>
          <button v-if="!registrar" ref="closeButton" type="button" :disabled="savingPreferences" @click="emit('close')">Close</button>
        </div>
        <label v-if="!registrar && isClass && planningTerms?.some(({ id }) => id !== props.term?.id)">
          Planning term
          <select v-model="planningChoice" :disabled="!!writing">
            <option value="">Timetable term</option>
            <option v-for="item in planningTerms.filter(({ id }) => id !== props.term?.id)" :key="item.id" :value="item.id">{{ termLabel(item) }}</option>
          </select>
        </label>
        <div v-if="registrarData" class="builder-filters">
          <input v-model="search" type="search" :placeholder="isClass ? 'Search faculty' : 'Search requests'"
            :aria-label="isClass ? 'Search faculty' : 'Search assessment requests'" />
          <select v-if="isClass" v-model="loadFilter" aria-label="Filter by teaching load">
            <option value="">All loads</option>
            <option v-for="(label, status) in facultyLoadLabels" :key="status" :value="status">{{ label }}</option>
          </select>
          <select v-else v-model="placementFilter" aria-label="Filter by assessment placement">
            <option value="">All requests</option>
            <option value="checked">Checked</option>
            <option value="missing">Missing</option>
          </select>
        </div>
        <WorkspacePanelStatus v-if="issue" :message="issue" :retry="readFailed" @retry="load()" />
      </header>

      <div ref="body" class="builder-scroll faculty-body">
        <p v-if="!term" class="builder-empty">Choose a term to view {{ panelTitle.toLowerCase() }}.</p>
        <template v-else-if="registrarData && isClass">
          <p v-if="!faculty.length" class="builder-empty">{{ search || loadFilter ? "No faculty match your filters." : "No faculty for this term." }}</p>
          <article v-for="person in faculty" :key="person.id" class="faculty-requirement-card faculty-teaching-card faculty-requirement-selectable"
            :aria-label="person.name" :data-selected="selectedRequirementId === person.id">
            <button type="button" class="faculty-requirement-select" :aria-label="`Highlight ${person.name}`"
              :aria-pressed="selectedRequirementId === person.id" @click="selectedRequirementId = person.id"></button>
            <div class="faculty-teaching-details">
              <h3>{{ person.name }}</h3>
              <p v-if="!person.active" class="builder-empty">Inactive faculty</p>
              <p v-if="!person.preference" class="builder-empty">No requirements submitted.</p>
              <dl v-else-if="person.preference.years.length || person.preference.sections.length || person.preference.subjects.length" class="faculty-preferences">
                <div v-if="person.preference.years.length"><dt>Preferred years</dt><dd>{{ person.preference.years.join(", ") }}</dd></div>
                <div v-if="person.preference.sections.length"><dt>Preferred sections</dt><dd>{{ selectedNames(person.preference.sections, options?.sections) }}</dd></div>
                <div v-if="person.preference.subjects.length" class="faculty-preferred-subjects"><dt>Preferred subjects</dt><dd>{{ selectedNames(person.preference.subjects, options?.subjects) }}</dd></div>
              </dl>
            </div>
            <div class="faculty-teaching-targets">
              <section v-for="target in person.targets" :key="target.heading" :aria-label="target.heading">
                <h4>{{ target.heading }}</h4>
                <dl>
                  <div><dt>Current</dt><dd><span>{{ target.current }}</span></dd></div>
                  <div>
                    <dt>Target</dt>
                    <dd>
                      <span>{{ target.range }}</span>
                      <span v-if="target.status" class="check-mark" :class="target.status" role="img"
                        :aria-label="targetIndicators[target.status].label" :title="targetIndicators[target.status].label">
                        {{ targetIndicators[target.status].icon }}
                      </span>
                    </dd>
                  </div>
                </dl>
              </section>
            </div>
          </article>
        </template>

        <template v-else-if="facultyData && isClass">
          <p v-if="!facultyData.preferencesOpen" class="builder-empty">Teaching preferences are closed for this term.</p>
          <dl v-if="!facultyData.preferencesOpen && facultyData.preference" class="faculty-preferences">
            <div><dt>Subject target</dt><dd>{{ preferences.minSubjects }}–{{ preferences.maxSubjects }}</dd></div>
            <div><dt>Unit target</dt><dd>{{ preferences.minUnits }}–{{ preferences.maxUnits }}</dd></div>
            <div v-if="preferences.years.length"><dt>Preferred year levels</dt><dd>{{ preferences.years.map((year) => years[year - 1]).join(", ") }}</dd></div>
            <div v-if="preferences.sections.length"><dt>Preferred sections</dt><dd>{{ selectedNames(preferences.sections, options?.sections) }}</dd></div>
            <div v-if="preferences.subjects.length"><dt>Preferred subjects</dt><dd>{{ selectedNames(preferences.subjects, options?.subjects) }}</dd></div>
          </dl>
          <form v-if="facultyData.preferencesOpen" :id="`${panelId}-preferences`" @submit.prevent="savePreferences">
            <fieldset class="faculty-form" :disabled="!facultyData.preferencesOpen || pending">
              <legend>Teaching load targets</legend>
              <div class="faculty-targets">
                <div v-for="range in targetRanges" :key="range.label" class="faculty-target-range" role="group" :aria-label="range.title">
                  <span>{{ range.title }}</span>
                  <div>
                    <BoundedNumberField :model-value="preferences[range.min]" :label="`Minimum ${range.label}`"
                      :lower="range.lower" :upper="range.upper" @update:model-value="updateTarget(range, 'min', $event)" />
                    <BoundedNumberField :model-value="preferences[range.max]" :label="`Maximum ${range.label}`"
                      :lower="range.lower" :upper="range.upper" @update:model-value="updateTarget(range, 'max', $event)" />
                  </div>
                </div>
              </div>
              <div class="faculty-catalog-choices">
                <fieldset v-if="unavailableYears.length">
                  <legend>Unavailable selections</legend>
                  <p class="builder-empty">Clear these selections before saving.</p>
                  <div class="faculty-choice-list">
                    <label v-for="year in unavailableYears" :key="year"><input type="checkbox" checked @change="toggleYear(year, false)" />{{ years[year - 1] }}</label>
                  </div>
                </fieldset>
                <fieldset><legend>Preferred year levels</legend>
                  <div class="faculty-choice-list">
                    <label v-for="year in options?.years" :key="year">
                      <input type="checkbox" :checked="preferences.years.includes(year)"
                        @change="toggleYear(year, ($event.currentTarget as HTMLInputElement).checked)" />{{ years[year - 1] }}
                    </label>
                  </div>
                </fieldset>
                <PreferencePicker v-model="preferences.sections" label="Preferred sections" placeholder="Choose or search a section"
                  :choices="sectionChoices" :eligible="eligibleSections" :limit="sectionLimit" :disabled="pending" />
                <PreferencePicker v-model="preferences.subjects" label="Preferred subjects" placeholder="Choose or search a subject"
                  :choices="subjectChoices" :disabled="pending" />
              </div>
            </fieldset>
          </form>
        </template>

        <template v-else-if="!isClass && snapshot">
          <form v-if="facultyData?.requestsOpen && facultyData.sources.length" :id="`${panelId}-assessment`" @submit.prevent="saveRequest">
            <fieldset class="faculty-form faculty-request-form" :disabled="pending">
              <legend>{{ editing ? "Edit assessment request" : "Request an assessment" }}</legend>
              <div class="faculty-assignment-field">
                <span>Teaching assignment</span>
                <SearchablePicker v-model="assessment.sourceId" label="Teaching assignment" :choices="assignmentChoices"
                  placeholder="Choose or search a class" empty-message="No matching teaching assignments." :disabled="pending" floating />
              </div>
              <div class="faculty-ranges">
                <label>Assessment type<select v-model="assessment.type" required :disabled="!source">
                  <option value="" disabled>Choose a type</option>
                  <option v-for="type in types" :key="type">{{ type }}</option>
                </select></label>
                <label>Room preference<select v-model="assessment.roomType" required>
                  <option value="" disabled>Choose a room type</option>
                  <option v-for="(label, value) in roomTypes" :key="value" :value="value">{{ label }}</option>
                </select></label>
              </div>
              <div class="faculty-ranges" :class="{ 'faculty-date-range': assessment.datePreference === 'range' }">
                <label>Date preference<select v-model="assessment.datePreference">
                  <option value="any">Any date</option>
                  <option value="day">Specific day</option>
                  <option value="range">Date range</option>
                </select></label>
                <label v-if="assessment.datePreference !== 'any'">
                  {{ assessment.datePreference === 'range' ? 'Start date' : 'Preferred date' }}
                  <input v-model="assessment.startDate" type="date" :min="term?.startsOn" :max="term?.endsOn" required />
                </label>
                <label v-if="assessment.datePreference === 'range'">End date
                  <input v-model="assessment.endDate" type="date" :min="assessment.startDate || term?.startsOn" :max="term?.endsOn" required />
                </label>
              </div>
            </fieldset>
          </form>
          <p v-else-if="facultyData" class="builder-empty">{{ facultyData.requestsOpen
            ? "You have no published, fully placed classes available to request an assessment for."
            : "Assessment requests are closed for this term." }}</p>
          <p v-if="!requests.length" class="builder-empty">{{ search || placementFilter ? "No matching assessment requests." : "No assessment requests yet." }}</p>
          <article v-for="request in requests" :key="request.id" :aria-label="request.subject"
            class="faculty-requirement-card assessment-request-card" :class="{ 'faculty-requirement-selectable': registrar }"
            :data-selected="registrar ? selectedRequirementId === request.id : undefined"
            :data-pending="requestWrite?.id === request.id ? requestWrite.action : undefined"
            :aria-busy="requestWrite?.id === request.id || undefined">
            <button v-if="registrar" type="button" class="faculty-requirement-select"
              :aria-label="`Highlight ${request.subject}, ${request.section}, ${request.facultyName}`"
              :aria-pressed="selectedRequirementId === request.id" @click="selectedRequirementId = request.id"></button>
            <header>
              <h3>{{ request.subject }}</h3>
              <span v-if="registrar" class="check-mark assessment-placement-check" role="checkbox" aria-label="Assessment placed"
                aria-disabled="true" :aria-checked="!!request.placed">{{ request.placed ? '✓' : '' }}</span>
              <span v-else class="load-status">{{ requestWrite?.id !== request.id ? statuses[request.status] : requestWrite.action === 'save' ? 'Saving…' : 'Removing…' }}</span>
            </header>
            <p>{{ request.type }} · {{ request.section }} · {{ roomTypes[request.roomType] }}</p>
            <p v-if="request.preferredStartDate">
              {{ request.preferredEndDate ? 'Preferred dates' : 'Preferred date' }} · {{ assessmentDateRangeLabel(request.preferredStartDate, request.preferredEndDate) }}
            </p>
            <p v-if="registrar">{{ request.facultyName }}</p>
            <div v-if="facultyData?.requestsOpen && !request.linked && request.revision > 0" class="builder-actions">
              <button v-if="facultyData.sources.some(({ id }) => id === request.sourceId)" type="button" :disabled="pending" @click="editAssessment(request)">Edit</button>
              <button type="button" :disabled="pending && !(requestWrite?.action === 'remove' && requestWrite.id === request.id)"
                :aria-busy="requestWrite?.action === 'remove' && requestWrite.id === request.id || undefined"
                :aria-disabled="requestWrite?.action === 'remove' && requestWrite.id === request.id || undefined" @click="withdrawRequest(request, $event)">
                Withdraw<span v-if="requestWrite?.action === 'remove' && requestWrite.id === request.id" class="card-save-spinner" aria-hidden="true"></span>
              </button>
            </div>
            <div v-if="registrarData" class="builder-actions">
              <template v-if="!registrarData.closed && !request.linked && request.status === 'requested'">
                <button v-for="card in request.candidates" :key="card.id" type="button"
                :disabled="pending && !(requestWrite?.action === 'save' && requestWrite.candidateId === card.id)"
                :aria-busy="requestWrite?.action === 'save' && requestWrite.candidateId === card.id || undefined"
                :aria-disabled="requestWrite?.action === 'save' && requestWrite.candidateId === card.id || undefined" @click="linkCard(request, card)">
                  Link {{ card.name }}<span v-if="requestWrite?.action === 'save' && requestWrite.candidateId === card.id" class="card-save-spinner" aria-hidden="true"></span>
                </button>
              </template>
              <small v-if="request.status === 'review' && !alreadyBuilt(request)">The teaching assignment needs review.</small>
              <button type="button" class="builder-primary" :disabled="buildingRequestId !== request.id && !canBuild(request)"
                :aria-busy="buildingRequestId === request.id || undefined" :aria-disabled="buildingRequestId === request.id || undefined" @click="buildRequest(request)">
                {{ alreadyBuilt(request) ? 'Built' : 'Build' }}<span v-if="buildingRequestId === request.id" class="card-save-spinner" aria-hidden="true"></span>
              </button>
            </div>
            <span v-if="requestWrite?.id === request.id" class="card-save-spinner" aria-hidden="true"></span>
          </article>
        </template>
      </div>

      <footer v-if="!registrar || notice" class="built-actions">
        <p class="built-action-messages" aria-live="polite">{{ notice }}</p>
        <div class="builder-actions">
          <template v-if="facultyData?.preferencesOpen && isClass">
            <button v-if="stalePreferences" type="button" :disabled="pending" @click="load(true)">Reload saved preferences</button>
            <button type="submit" class="builder-primary" :form="`${panelId}-preferences`"
              :disabled="!savingPreferences && (pending || stalePreferences || preferences.sections.length > sectionLimit)"
              :aria-busy="savingPreferences || undefined" :aria-disabled="savingPreferences || undefined"
              :data-overlay-action="savingPreferences || undefined">
              Save preferences<span v-if="savingPreferences" class="card-save-spinner" aria-hidden="true"></span>
            </button>
          </template>
          <template v-else-if="facultyData?.requestsOpen && !isClass && facultyData.sources.length">
            <button v-if="editing" type="button" :disabled="pending" @click="resetAssessment">Cancel edit</button>
            <button type="submit" class="builder-primary" :form="`${panelId}-assessment`" :disabled="!requestPreview && (pending || !source || !assessment.type || !assessment.roomType)"
              :aria-busy="!!requestPreview || undefined" :aria-disabled="!!requestPreview || undefined">
              {{ editing ? "Save request" : "Request assessment" }}<span v-if="requestPreview" class="card-save-spinner" aria-hidden="true"></span>
            </button>
          </template>
        </div>
      </footer>
      <BuilderSavingOverlay v-if="savingPreferences || (loadingPanel && !snapshot)"
        :message="savingPreferences ? 'Saving preferences…' : `Loading ${panelTitle.toLowerCase()}…`" />
    </section>
  </Transition>
</template>

<style scoped src="../../css/card-builder.css"></style>
<style scoped src="../../css/faculty-requirements.css"></style>
<style scoped>
.faculty-workspace-panel { position: relative; }

.faculty-workspace-panel > .builder-saving-overlay { border-radius: inherit; }

.faculty-workspace-panel [data-overlay-action] {
  position: relative;
  z-index: 11;
  pointer-events: none;
}

.faculty-heading {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.faculty-workspace-panel .faculty-body {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.faculty-workspace-panel fieldset {
  min-inline-size: 0;
  margin: 0;
  border: 1px solid var(--app-line);
  border-radius: 8px;
  padding: 8px 10px 10px;
}

.faculty-workspace-panel legend {
  padding-inline: 4px;
  font-weight: 650;
}

.faculty-workspace-panel label,
.faculty-assignment-field {
  display: grid;
  gap: 4px;
  min-width: 0;
  font-size: 0.8rem;
}

.faculty-catalog-choices,
.faculty-request-form {
  display: grid;
  gap: 8px;
}

.faculty-catalog-choices { margin-top: 10px; }

.faculty-form { container-type: inline-size; }

.faculty-targets {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  column-gap: 12px;
}

.faculty-target-range { display: grid; align-content: end; gap: 5px; }
.faculty-target-range > span { font-weight: 700; font-size: 12px; }

.faculty-target-range > div {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 6px;
}

.faculty-target-range + .faculty-target-range {
  border-inline-start: 1px solid var(--app-line);
  padding-inline-start: 12px;
}

@container (max-width: 245px) {
  .faculty-targets { grid-template-columns: minmax(0, 1fr); gap: 8px; }
  .faculty-target-range + .faculty-target-range {
    border-inline-start: 0;
    padding-inline-start: 0;
    border-block-start: 1px solid var(--app-line);
    padding-block-start: 8px;
  }
}

.faculty-ranges {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 8px;
}

.faculty-date-range { grid-template-columns: repeat(3, minmax(0, 1fr)); }

@container (max-width: 380px) {
  .faculty-date-range { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .faculty-date-range > label:first-child { grid-column: 1 / -1; }
}

.faculty-request-form :deep(.searchable-picker input) { font-size: 12px; }

.assessment-request-card { font-size: 13px; }
.assessment-request-card h3 { font-size: 16px; }

.assessment-request-card.faculty-requirement-selectable > p {
  font-size: 15px;
  font-weight: 600;
  overflow-wrap: anywhere;
}

.faculty-choice-list {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 12px;
  margin-top: 4px;
}

.faculty-workspace-panel .faculty-choice-list label {
  display: flex;
  align-items: center;
  min-height: 30px;
}

.faculty-workspace-panel input[type="checkbox"] {
  width: 1rem;
  height: 1rem;
  min-height: auto;
  flex-shrink: 0;
}

.faculty-workspace-panel .faculty-requirement-card > p { margin: 4px 0; }
.faculty-workspace-panel .faculty-requirement-card .builder-actions { margin-top: 8px; }
.faculty-workspace-panel .built-actions > p { margin: 0; }

@media (max-width: 680px) {
  .faculty-workspace-panel.right {
    grid-column: 1 / -1;
    justify-self: stretch;
    z-index: 3;
  }
}

@media (max-width: 400px) {
  .faculty-ranges { grid-template-columns: minmax(0, 1fr); }
}

@media (max-height: 500px) and (max-width: 1024px) {
  .faculty-workspace-panel.right {
    position: fixed;
    inset: max(10px, env(safe-area-inset-top)) max(10px, env(safe-area-inset-right))
      max(10px, env(safe-area-inset-bottom)) max(10px, env(safe-area-inset-left));
    width: auto;
    min-height: 0;
  }
}
</style>
