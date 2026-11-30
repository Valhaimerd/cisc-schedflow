<script setup lang="ts">
import { computed, shallowRef, watch } from "vue";
import { fulfilledAssessmentRequests, requestSubject, type AssessmentRequest } from "./assessment-requests";
import { catalog } from "./card-builder-catalog";
import { resolveClassOffering, type ClassCatalog } from "./class-builder";
import { resourceKey } from "./class-schedule/external-schedule";
import { duration, type PreviewCard } from "./preview-schedule";

const props = defineProps<{
  term: number; termLabel: string; requests: AssessmentRequest[]; cards: PreviewCard[];
  classCatalog: ClassCatalog;
}>();

const statuses = { requested: "Requested", built: "Card built" } as const;
type RequestStatus = keyof typeof statuses;
const faculty = catalog.faculty.filter((item) => item.kind === "faculty");
const query = shallowRef("");
const filter = shallowRef<RequestStatus | "">("");

const shownFaculty = computed(() => {
  const name = resourceKey(query.value);
  const fulfilled = fulfilledAssessmentRequests(props.requests, props.cards);
  return faculty.filter((person) => resourceKey(person.name).includes(name)).flatMap((person) => {
    const checks = props.requests.filter((request) => request.facultyId === person.id).map((request) => {
      const status: RequestStatus = fulfilled.has(request.id) ? "built" : "requested";
      const subject = requestSubject(request, props.classCatalog.references);
      const section = props.classCatalog.sections.find((item) => request.sectionId
        ? item.id === request.sectionId : resourceKey(item.name) === resourceKey(request.section));
      const eligibility = subject && section && resolveClassOffering(props.classCatalog, subject.id, section.id);
      const blocked = status === "requested" && eligibility && eligibility.status === "unavailable" && eligibility.reason.includes("retired")
        ? eligibility.reason : "";
      return { request, status, blocked };
    });
    const requests = checks.filter(({ status }) => !filter.value || filter.value === status);
    const built = checks.filter(({ status }) => status === "built").length;
    return requests.length ? [{ person, requests, built, total: checks.length }] : [];
  });
});

watch(() => props.term, () => {
  query.value = "";
  filter.value = "";
});
</script>

<template>
  <section id="editor-requirements-panel" class="editor-map-panel center builder-panel" aria-label="Faculty requirements">
    <header class="builder-header requirements-heading">
      <h2>Faculty requirements</h2>
      <p>Assessment requests · {{ termLabel }}</p>
      <div class="builder-filters">
        <input v-model="query" type="search" aria-label="Search faculty" placeholder="Search faculty" />
        <select v-model="filter" aria-label="Filter by request status">
          <option value="">All statuses</option>
          <option v-for="(label, status) in statuses" :key="status" :value="status">{{ label }}</option>
        </select>
      </div>
    </header>

    <div class="builder-scroll">
      <p v-if="!shownFaculty.length" class="builder-empty">{{ requests.length ? 'No requests match your filters.' : 'No assessment requests yet.' }}</p>
      <article v-for="{ person, requests: facultyRequests, built, total } in shownFaculty" :key="person.id" class="faculty-requirement-card" :aria-label="person.name">
        <header>
          <div>
            <h3>{{ person.name }}</h3>
            <p>{{ person.programs.join(" · ") }}</p>
          </div>
          <span class="load-status" :class="{ satisfied: built === total }" aria-live="polite">{{ built }} of {{ total }} built</span>
        </header>
        <ul class="requirements-checklist assessment-checklist" aria-label="Assessment requests">
          <li v-for="{ request, status, blocked } in facultyRequests" :key="request.id">
            <span class="check-mark" :class="{ satisfied: status === 'built' }" aria-hidden="true">{{ status === 'built' ? '✓' : '' }}</span>
            <div class="check-metric">
              <span>{{ request.subject }}</span>
              <small>{{ request.type }} · {{ request.section }} · {{ duration(request.minutes) }}</small>
              <small v-if="blocked">{{ blocked }}</small>
            </div>
            <span class="load-status" :class="status === 'built' ? 'satisfied' : 'lacking'">{{ statuses[status] }}</span>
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

.assessment-checklist .check-mark:not(.satisfied) {
  border: 1px solid #bac9b9;
}
</style>
