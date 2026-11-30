import { catalog, resolveCatalogInput, type CatalogSubject } from "./card-builder-catalog";
import { resourceKey, sameResource } from "./class-schedule/external-schedule";
import { totalMinutes, type AssessmentType, type PreviewCard } from "./preview-schedule";

export type AssessmentRequest = {
  id: string;
  facultyId: string;
  type: AssessmentType;
  subject: string;
  section: string;
  minutes: number;
  sectionId?: string;
  subjectId?: string;
  componentId?: string;
};

export function requestSubject(request: AssessmentRequest, subjects: readonly CatalogSubject[]) {
  const id = request.componentId ?? request.subjectId;
  if (id) return subjects.find((item) => item.id === id);
  const match = resolveCatalogInput(request.subject, subjects, new Set(subjects.map((item) => item.id)));
  return match.status === "eligible" && match.item.kind === "subject" ? match.item : undefined;
}

export function fulfilledAssessmentRequests(requests: readonly AssessmentRequest[], cards: readonly PreviewCard[]) {
  const available = cards.filter(({ mode }) => mode === "exam");
  const claimedCards = new Set<string>();
  const fulfilled = new Set<string>();
  for (const request of requests) {
    const faculty = catalog.faculty.find(({ id }) => id === request.facultyId);
    if (!faculty) continue;
    const matches = available.filter((card) => !claimedCards.has(card.id)
      && card.assessmentType === request.type
      && totalMinutes(card) === request.minutes
      && (request.sectionId && card.sectionId ? card.sectionId === request.sectionId : sameResource(card.section, request.section))
      && sameResource(card.instructor, faculty.name)
      && (request.componentId ? card.componentId === request.componentId
        : request.subjectId && card.subjectId ? card.subjectId === request.subjectId && !card.componentId
          : sameResource(card.examSubject ?? card.subject, request.subject)
            || resourceKey(card.label).replaceAll(" ", "") === resourceKey(request.subject).replaceAll(" ", "")));
    const identities = new Set(matches.map((card) => card.componentId ?? card.subjectId ?? resourceKey(card.label).replaceAll(" ", "")));
    if (!request.subjectId && !request.componentId && identities.size > 1) continue;
    const matched = matches[0];
    if (!matched) continue;
    claimedCards.add(matched.id);
    fulfilled.add(request.id);
  }
  return fulfilled;
}

export const sampleAssessmentRequests: AssessmentRequest[] = [
  { id: "sample-computing-exam", facultyId: "reyes", type: "Exam", subject: "Introduction to Computing", section: "BSIT 1A", minutes: 90 },
  { id: "sample-programming-exam", facultyId: "reyes", type: "Exam", subject: "Computer Programming", section: "BSIT 1A", minutes: 90 },
  { id: "sample-computing-quiz", facultyId: "reyes", type: "Quiz", subject: "Introduction to Computing", section: "BSIT 1A", minutes: 60 },
  { id: "sample-programming-practical", facultyId: "flores", type: "Practical", subject: "Computer Programming", section: "BSIT 1B", minutes: 120 },
  { id: "sample-structures-exam", facultyId: "lim", type: "Exam", subject: "Data Structures", section: "BSIT 2A", minutes: 90 },
  { id: "sample-network-quiz", facultyId: "lim", type: "Quiz", subject: "Computer Networks", section: "BSIT 2A", minutes: 60 },
  { id: "sample-systems-removal", facultyId: "cruz", type: "Removal exam", subject: "Information Systems", section: "BSIS 2A", minutes: 60 },
];
