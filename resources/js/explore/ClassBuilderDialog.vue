<script setup lang="ts">
import { computed, nextTick, onMounted, reactive, shallowRef, useTemplateRef, watch } from "vue";
import ClassProgramPicker from "./ClassProgramPicker.vue";
import type { AssessmentRequest } from "./assessment-requests";
import type { CatalogSubject } from "./card-builder-catalog";
import {
  bsitYears, configuredSectionRows, customSubjectPrefix, sectionLetters, sectionSettingsIssue, subjectCodeKey,
  type ClassSetup, type ProgramSetup, type SectionSettings,
} from "./class-builder";
import type { PreviewCard, ScheduledEntry } from "./preview-schedule";

const props = defineProps<{
  term: number; termLabel: string; setup: ClassSetup;
  definitions: CatalogSubject[]; cards: PreviewCard[]; entries: ScheduledEntry[];
  requests: readonly AssessmentRequest[]; locked: boolean;
  saveSubject: (term: number, subject: CatalogSubject) => string | Promise<string>;
  deleteSubject: (term: number, id: string) => string | Promise<string>;
  saveSections: (term: number, settings: SectionSettings) => string | Promise<string>;
}>();
const emit = defineEmits<{ close: [] }>();
const dialog = useTemplateRef<HTMLDialogElement>("dialog");
const programDialog = useTemplateRef<HTMLDialogElement>("programDialog");
const addProgramButton = useTemplateRef<HTMLButtonElement>("addProgramButton");
const subjectName = useTemplateRef<HTMLInputElement>("subjectName");
const sectionError = useTemplateRef<HTMLParagraphElement>("sectionError");
const initialTerm = props.term;
const sections = reactive({
  counts: [...props.setup.counts], headcounts: { ...props.setup.headcounts },
  programs: (props.setup.programs ?? []).map((program) => ({
    ...program, years: [...program.years], enabledYears: [...(program.enabledYears ?? [])],
  })),
});
const programCode = shallowRef("");
const programDraft = reactive({ code: "", name: "", error: "" });
const selectedProgram = computed(() => sections.programs.find(({ code }) => code === programCode.value));
const rows = computed(() => configuredSectionRows(sections));
const sectionGroups = computed(() => {
  const other = selectedProgram.value;
  return [
    { id: "bsit-sections", title: "BSIT", years: sectionYears({ code: "BSIT", years: sections.counts }) },
    { id: "other-programs", title: "Other programs", years: other ? sectionYears(other, other.enabledYears) : [] },
  ];
});
const sectionProblem = computed(() => sectionSettingsIssue(sections, props.setup, props.cards, props.entries, props.requests));
const sectionSaveError = shallowRef("");
const sectionChanged = computed(() => JSON.stringify(sections) !== JSON.stringify({
  counts: props.setup.counts, headcounts: props.setup.headcounts, programs: props.setup.programs ?? [],
}));
watch(sectionProblem, () => { sectionSaveError.value = ""; });

function sectionYears(program: { code: string; years: number[] }, enabledYears?: number[]) {
  return bsitYears.filter(({ year }) => !enabledYears || enabledYears.includes(year)).map(({ year, label }) => ({
    year, label, program, count: program.years[year - 1],
    sections: rows.value.filter((row) => row.year === year && row.program === program.code),
  }));
}

function changeCount(program: { code: string; years: number[] }, year: number, step: number) {
  const next = program.years[year - 1] + step;
  if (!props.locked && next >= 0 && next <= sectionLetters.length) program.years[year - 1] = next;
}

function enableYear(program: ProgramSetup, year: number, checked: boolean) {
  program.enabledYears = checked ? [...(program.enabledYears ?? []), year] : (program.enabledYears ?? []).filter((item) => item !== year);
  if (!checked) program.years[year - 1] = 0;
}

function openProgramDialog() {
  if (props.locked) return;
  Object.assign(programDraft, { code: "", name: "", error: "" });
  programDialog.value?.showModal();
}

function addProgram() {
  if (props.locked) return;
  const code = programDraft.code.trim().toUpperCase();
  const name = programDraft.name.trim();
  const duplicate = code === "BSIT" || sections.programs.some((program) => program.code.toUpperCase() === code);
  if (!/^[A-Z][A-Z0-9-]*$/.test(code) || !name || duplicate) {
    programDraft.error = duplicate ? "That program code already exists." : "Enter a program code and name.";
    return;
  }
  sections.programs.push({ code, name, years: [0, 0, 0, 0], enabledYears: [] });
  programCode.value = code;
  programDialog.value?.close();
}

function removeProgram() {
  sections.programs = sections.programs.filter(({ code }) => code !== programCode.value);
  programCode.value = "";
}

function setHeadcount(id: string, event: Event) {
  const input = event.target as HTMLInputElement;
  sections.headcounts[id] = !input.value && !input.validity.badInput ? null : input.valueAsNumber;
}

function saveSectionDraft() {
  return props.saveSections(initialTerm, {
    counts: [...sections.counts], headcounts: { ...sections.headcounts },
    programs: sections.programs.map((program) => ({ ...program, years: [...program.years], enabledYears: [...program.enabledYears] })),
  });
}

const selectedId = shallowRef("");
const query = shallowRef("");
const subjectError = shallowRef("");
const subject = reactive({ name: "", code: "", units: "" as number | "", hasLab: false });
const editing = computed(() => props.definitions.find(({ id }) => id === selectedId.value));
const imported = computed(() => !!editing.value && !editing.value.custom);
const labAllowed = computed(() => Number(subject.units) === 3);
watch(labAllowed, (allowed) => { if (!allowed && !imported.value) subject.hasLab = false; });

const matchingSubjects = computed(() => {
  const value = query.value.trim().toLowerCase();
  return props.definitions.filter((item) => !item.parentSubjectId
    && (!value || [item.name.toLowerCase(), item.code.toLowerCase(), subjectCodeKey(item.code)].some((label) => label.includes(value))))
    .sort((a, b) => a.code.localeCompare(b.code, undefined, { numeric: true }));
});
const linkedLab = computed(() => props.definitions.find(({ id }) => id === editing.value?.labComponentId));

onMounted(() => dialog.value?.showModal());

async function selectSubject(item?: CatalogSubject) {
  selectedId.value = item?.id ?? "";
  subjectError.value = "";
  Object.assign(subject, {
    name: item?.name ?? "", code: item?.code ?? "", units: item?.units ?? "", hasLab: !!item?.labMinutes,
  });
  await nextTick();
  subjectName.value?.focus();
}

async function submitSubject() {
  if (props.locked) return;
  const current = editing.value;
  const id = current?.id ?? customSubjectPrefix + crypto.randomUUID();
  const units = Number(subject.units);
  const hasLab = subject.hasLab && labAllowed.value;
  const item: CatalogSubject = {
    ...current,
    id, kind: "subject", name: subject.name.trim(), code: subject.code.trim().replace(/\s+/g, " ").toUpperCase(),
    programs: current?.programs ?? [],
    units,
    custom: current ? current.custom : true,
    minutes: (units - Number(imported.value ? !!current?.labMinutes : hasLab)) * 60,
    labMinutes: imported.value ? current?.labMinutes : hasLab ? 180 : undefined,
    labComponentId: imported.value ? current?.labComponentId : hasLab ? id + ":lab" : undefined,
  };
  subjectError.value = await props.saveSubject(initialTerm, item);
  if (!subjectError.value) selectedId.value = id;
}

async function removeEditedSubject() {
  if (props.locked || !editing.value?.custom) return;
  subjectError.value = await props.deleteSubject(initialTerm, editing.value.id);
  if (!subjectError.value) void selectSubject();
}

function dismiss() {
  dialog.value?.close();
  emit("close");
}

async function close() {
  sectionSaveError.value = sectionChanged.value ? await saveSectionDraft() : "";
  if (!sectionSaveError.value) {
    dismiss();
    return;
  }
  await nextTick();
  sectionError.value?.focus();
}
</script>

<template>
  <dialog ref="dialog" class="class-builder-dialog" aria-label="Class Builder" :aria-description="termLabel"
    @cancel.prevent="close" @keydown.esc.stop.prevent="close">
    <button type="button" class="editor-close" aria-label="Close Class Builder" autofocus @click="close">×</button>
    <p v-if="locked" class="class-builder-lock">This term is locked.</p>
    <div class="class-builder-layout">
      <section class="class-setup-pane" aria-labelledby="section-setup-heading">
        <header class="class-setup-header">
          <h3 id="section-setup-heading">Sections</h3>
        </header>
        <div class="class-section-groups">
          <section v-for="group in sectionGroups" :key="group.id" class="class-section-group" :aria-labelledby="group.id">
            <h4 :id="group.id">{{ group.title }}</h4>
            <div class="class-setup-scroll class-section-scroll">
              <template v-if="group.id === 'other-programs'">
                <div class="class-other-program-controls">
                  <ClassProgramPicker v-model="programCode" :programs="sections.programs" :disabled="locked" />
                  <button ref="addProgramButton" type="button" aria-haspopup="dialog" :disabled="locked" @click="openProgramDialog">Add program</button>
                  <button type="button" :disabled="locked || !selectedProgram" @click="removeProgram">Delete program</button>
                </div>
                <div v-if="selectedProgram" class="class-scope-options">
                  <label v-for="{ year, label } in bsitYears" :key="year">
                    <input type="checkbox" :checked="selectedProgram.enabledYears.includes(year)" :disabled="locked"
                      :aria-label="`${selectedProgram.code} ${label}`"
                      @change="enableYear(selectedProgram, year, ($event.target as HTMLInputElement).checked)" />{{ label }}
                  </label>
                </div>
              </template>
              <div class="class-year-list">
                <fieldset v-for="{ year, label, program, count, sections: yearSections } in group.years" :key="`${program.code}-${year}`"
                  class="class-year" :aria-label="label" :disabled="locked">
                  <div class="class-year-row">
                    <span class="class-year-label">{{ label }}</span>
                    <div class="class-headcounts">
                      <label v-for="row in yearSections" :key="row.id">
                        <span :title="row.name">{{ row.name }}</span>
                        <input type="number" min="0" step="1" inputmode="numeric" placeholder="—" :aria-label="`Students in ${row.name}`"
                          :value="sections.headcounts[row.id] ?? ''" @input="setHeadcount(row.id, $event)" />
                      </label>
                    </div>
                    <div class="class-year-actions">
                      <button type="button" :aria-label="`Remove ${program.code} ${label} section`" :disabled="!count"
                        @click="changeCount(program, year, -1)">−</button>
                      <button type="button" :aria-label="`Add ${program.code} ${label} section`" :disabled="count === sectionLetters.length"
                        @click="changeCount(program, year, 1)">+</button>
                    </div>
                  </div>
                </fieldset>
              </div>
            </div>
          </section>
        </div>
        <footer v-if="sectionProblem || sectionSaveError" class="class-setup-footer">
          <p ref="sectionError" tabindex="-1" role="alert" class="class-setup-error">{{ sectionProblem || sectionSaveError }}</p>
          <button v-if="sectionSaveError" type="button" @click="dismiss">Discard section changes</button>
        </footer>
      </section>

      <section class="class-setup-pane class-subject-pane" aria-labelledby="custom-subjects-heading">
        <header class="class-setup-header">
          <h3 id="custom-subjects-heading">Custom subjects</h3>
        </header>
        <div class="class-setup-scroll class-subject-editor">
          <form class="class-subject-form" @submit.prevent="submitSubject">
            <fieldset :disabled="locked">
              <h4>{{ editing ? (locked ? 'View subject' : 'Edit subject') : 'Create subject' }}</h4>
              <div class="class-subject-fields">
                <label class="class-setup-field">Subject name<input ref="subjectName" v-model="subject.name" maxlength="100" required /></label>
                <label class="class-setup-field">Subject code<input v-model="subject.code" maxlength="24" required /></label>
                <label class="class-setup-field">Units<input v-model.number="subject.units" type="number" min="0.5" step="0.5" required /></label>
                <label class="class-lab-check"><input v-model="subject.hasLab" type="checkbox" :disabled="imported || !labAllowed" />Has lab</label>
              </div>
              <p v-if="linkedLab" class="class-subject-duration">Required lab · {{ linkedLab.code }}</p>
              <p v-if="subjectError" role="alert" class="class-setup-error">{{ subjectError }}</p>
              <div class="class-subject-actions">
                <button v-if="editing" type="button" @click="selectSubject()">Cancel</button>
                <button v-if="editing?.custom" type="button" class="class-subject-delete" @click="removeEditedSubject">Delete</button>
                <button type="submit" class="class-setup-primary">{{ editing ? 'Edit subject' : 'Save subject' }}</button>
              </div>
            </fieldset>
          </form>
        </div>
        <div class="class-subject-library">
          <label class="class-setup-field class-subject-search">Search subjects<input v-model="query" type="search" /></label>
          <div class="class-subject-results">
            <p v-if="!matchingSubjects.length" class="class-setup-hint">No subjects match your search.</p>
            <article v-for="item in matchingSubjects" :key="item.id" :aria-label="item.name">
              <button type="button" class="class-subject-row" :aria-label="`${locked ? 'View' : 'Edit'} ${item.name}`"
                :aria-description="item.code" :aria-current="selectedId === item.id ? 'true' : undefined"
                :data-owner="item.custom ? undefined : item.teachingOwner ?? (item.external ? 'external' : 'cisc')"
                @click="selectSubject(item)">
                <span class="class-subject-meta">{{ item.code }}</span>
                <strong>{{ item.name }}</strong>
                <span class="class-subject-meta">{{ item.units }} {{ item.units === 1 ? 'unit' : 'units' }}<span v-if="item.labMinutes"> · Required lab</span></span>
              </button>
            </article>
          </div>
        </div>
      </section>
    </div>
    <dialog
      ref="programDialog" class="class-program-dialog" aria-labelledby="class-program-heading"
      @cancel.stop @keydown.esc.stop @close="addProgramButton?.focus({ preventScroll: true })"
    >
      <form class="class-program-form" @submit.prevent="addProgram">
        <h2 id="class-program-heading">Add program</h2>
        <label class="class-setup-field">Program code<input v-model="programDraft.code" maxlength="20" required autofocus /></label>
        <label class="class-setup-field">Program name<input v-model="programDraft.name" maxlength="100" required /></label>
        <p v-if="programDraft.error" class="class-setup-error" role="alert">{{ programDraft.error }}</p>
        <div class="class-subject-actions">
          <button type="button" @click="programDialog?.close()">Cancel</button>
          <button type="submit" class="class-setup-primary" :disabled="locked">Save program</button>
        </div>
      </form>
    </dialog>
  </dialog>
</template>

<style scoped src="../../css/class-builder.css"></style>
