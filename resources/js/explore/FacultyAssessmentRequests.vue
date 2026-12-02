<script setup lang="ts">
import { computed, shallowRef, watch } from "vue";
import { fulfilledAssessmentRequests, requestSubject, type AssessmentRequest } from "./assessment-requests";
import { catalog } from "./card-builder-catalog";
import { placementStatus, type PlacedParts } from "./card-placement";
import { resolveClassOffering, type ClassCatalog } from "./class-builder";
import { resourceKey } from "./class-schedule/external-schedule";
import { duration, type PreviewCard } from "./preview-schedule";

const props = defineProps<{
  term: number; termLabel: string; requests: AssessmentRequest[]; cards: PreviewCard[];
  classCatalog: ClassCatalog; placedParts: PlacedParts;
}>();

const faculty = catalog.faculty.filter((item) => item.kind === "faculty");
const query = shallowRef("");
const selectedRequestId = shallowRef("");
const filter = shallowRef<"checked" | "missing" | "">("");

const shownFaculty = computed(() => {
  const name = resourceKey(query.value);
  const placed = fulfilledAssessmentRequests(props.requests, props.cards.filter((card) => placementStatus(card, props.placedParts) === "placed"));
  return faculty.filter((person) => resourceKey(person.name).includes(name)).flatMap((person) => {
    const checks = props.requests.filter((request) => request.facultyId === person.id).map((request) => {
      const checked = placed.has(request.id);
      const subject = requestSubject(request, props.classCatalog.references);
      const section = props.classCatalog.sections.find((item) => request.sectionId
        ? item.id === request.sectionId : resourceKey(item.name) === resourceKey(request.section));
      const eligibility = subject && section && resolveClassOffering(props.classCatalog, subject.id, section.id);
      const blocked = !checked && eligibility && eligibility.status === "unavailable" && eligibility.reason.includes("retired")
        ? eligibility.reason : "";
      return { request, checked, blocked };
    });
    const requests = checks.filter(({ checked }) => !filter.value || checked === (filter.value === "checked"));
    return requests.length ? [{ person, requests }] : [];
  });
});

watch(() => props.term, () => {
  query.value = "";
  filter.value = "";
  selectedRequestId.value = "";
});
</script>

<template>
  <section id="editor-requirements-panel" class="editor-map-panel center builder-panel" aria-label="Faculty requirements">
    <header class="builder-header requirements-heading">
      <h2>Faculty requirements</h2>
      <p>Assessment requests · {{ termLabel }}</p>
      <div class="builder-filters">
        <input v-model="query" type="search" aria-label="Search faculty" placeholder="Search faculty" />
        <select v-model="filter" aria-label="Filter by assessment placement">
          <option value="">All requests</option>
          <option value="checked">Checked</option>
          <option value="missing">Missing</option>
        </select>
      </div>
    </header>

    <div class="builder-scroll">
      <p v-if="!shownFaculty.length" class="builder-empty">{{ requests.length ? 'No requests match your filters.' : 'No assessment requests yet.' }}</p>
      <article v-for="{ person, requests: facultyRequests } in shownFaculty" :key="person.id" class="faculty-requirement-card" :aria-label="person.name">
        <header>
          <div>
            <h3>{{ person.name }}</h3>
            <p>{{ person.programs.join(" · ") }}</p>
          </div>
        </header>
        <ul class="requirements-checklist assessment-checklist" aria-label="Assessment requests">
          <li v-for="{ request, checked, blocked } in facultyRequests" :key="request.id"
            class="faculty-requirement-selectable" :data-selected="selectedRequestId === request.id">
            <button type="button" class="faculty-requirement-select" :aria-label="`Highlight ${request.subject}, ${request.section}, ${person.name}`"
              :aria-pressed="selectedRequestId === request.id" @click="selectedRequestId = request.id"></button>
            <span class="check-mark assessment-placement-check" role="checkbox" aria-label="Assessment placed" aria-disabled="true"
              :aria-checked="checked">{{ checked ? '✓' : '' }}</span>
            <div class="check-metric">
              <span>{{ request.subject }}</span>
              <small>{{ request.type }} · {{ request.section }} · {{ duration(request.minutes) }}</small>
              <small v-if="blocked">{{ blocked }}</small>
            </div>
          </li>
        </ul>
      </article>
    </div>
  </section>
</template>

<style scoped src="../../css/card-builder.css"></style>
<style scoped src="../../css/faculty-requirements.css"></style>
<style scoped>
.assessment-checklist .check-metric {
  overflow-wrap: anywhere;
}

.assessment-checklist > li {
  grid-template-columns: auto minmax(0, 1fr);
  padding-inline: 4px;
  border-radius: 5px;
}
</style>
