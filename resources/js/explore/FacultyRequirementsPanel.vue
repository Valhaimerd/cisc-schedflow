<script setup lang="ts">
import { computed, shallowRef, watch } from "vue";
import { catalog } from "./card-builder-catalog";
import { facultyAssignedLoad, type FacultyLoadTarget } from "./faculty-load";
import type { PreviewCard } from "./preview-schedule";

const props = defineProps<{ cards: PreviewCard[]; termLabel: string; targets: FacultyLoadTarget[] }>();

const statusLabels = { lacking: "Lacking", satisfied: "Satisfied", exceeding: "Exceeding" } as const;
const formatCount = new Intl.NumberFormat(undefined, { maximumFractionDigits: 2 });
type Status = keyof typeof statusLabels;
type Range = readonly [minimum: number, maximum: number];
const query = shallowRef("");
const statusFilter = shallowRef<Status | "">("");
watch(() => props.termLabel, () => {
  query.value = "";
  statusFilter.value = "";
});
const facultyCards = computed(() => props.targets.flatMap((requirement) => {
  const faculty = catalog.faculty.find(({ id }) => id === requirement.facultyId);
  if (!faculty) return [];

  const { subjects, units } = facultyAssignedLoad(props.cards, faculty.id);
  const checks = [
    checkRange("subject", subjects, requirement.subjects),
    checkRange("unit", units, requirement.units),
  ];
  const status: Status = checks.some((check) => check.status === "exceeding")
    ? "exceeding"
    : checks.some((check) => check.status === "lacking") ? "lacking" : "satisfied";

  return [{ ...requirement, faculty, status, checks }];
}));
const shownFaculty = computed(() => {
  const name = query.value.trim().toLowerCase();
  return facultyCards.value.filter(({ faculty, status }) =>
    faculty.name.toLowerCase().includes(name) && (!statusFilter.value || status === statusFilter.value),
  );
});

function checkRange(unit: "subject" | "unit", count: number, range: Range) {
  const [minimum, maximum] = range;
  const status: Status = count < minimum ? "lacking" : count > maximum ? "exceeding" : "satisfied";
  const difference = status === "lacking" ? minimum - count : count - maximum;
  const message = status === "satisfied"
    ? "Within range"
    : `${formatCount.format(difference)} ${unit}${difference === 1 ? "" : "s"} ${status === "lacking" ? "short" : "over"}`;
  return { unit, count, range, status, message };
}
</script>

<template>
  <section
    id="editor-requirements-panel"
    class="editor-map-panel center builder-panel"
    aria-label="Faculty requirements"
  >
    <header class="builder-header requirements-heading">
      <h2>Faculty requirements</h2>
      <p>Sample class load · {{ termLabel }}</p>
      <div class="builder-filters">
        <input v-model="query" type="search" aria-label="Search faculty" placeholder="Search faculty" />
        <select v-model="statusFilter" aria-label="Filter by status">
          <option value="">All statuses</option>
          <option v-for="(label, status) in statusLabels" :key="status" :value="status">{{ label }}</option>
        </select>
      </div>
    </header>

    <div class="builder-scroll">
      <p v-if="!shownFaculty.length" class="builder-empty">{{ targets.length ? 'No faculty match your filters.' : 'No faculty requirements for this term.' }}</p>
      <article
        v-for="card in shownFaculty"
        :key="card.faculty.id"
        class="faculty-requirement-card"
        :aria-label="card.faculty.name"
      >
        <header>
          <div>
            <h3>{{ card.faculty.name }}</h3>
            <p>{{ card.faculty.programs.join(" · ") }}</p>
          </div>
          <span class="load-status" :class="card.status">{{ statusLabels[card.status] }}</span>
        </header>
        <ul class="requirements-checklist" aria-label="Load checklist" aria-live="polite">
          <li v-for="check in card.checks" :key="check.unit">
            <span class="check-mark" :class="check.status" aria-hidden="true">{{ check.status === "satisfied" ? "✓" : "!" }}</span>
            <div class="check-metric">
              <span>{{ check.unit === "subject" ? "Subjects" : "Units" }}</span>
              <small>Target {{ check.range[0] }}–{{ check.range[1] }}</small>
            </div>
            <div class="check-result">
              <strong>{{ formatCount.format(check.count) }}</strong>
              <small>{{ check.message }}</small>
            </div>
          </li>
        </ul>
        <dl class="faculty-preferences">
          <div><dt>Preferred subjects</dt><dd>{{ card.preferredSubjects }}</dd></div>
          <div><dt>Preferred sections</dt><dd>{{ card.preferredSections }}</dd></div>
        </dl>
      </article>
    </div>
  </section>
</template>

<style scoped src="../../css/faculty-requirements.css"></style>
