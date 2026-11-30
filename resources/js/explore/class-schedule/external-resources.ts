import { rooms } from "../../../../lib/rooms";
import { catalog, isCiscSection, type CatalogSubject } from "../card-builder-catalog";
import type { ClassCatalog } from "../class-builder";
import type { PreviewCard, PreviewEntry } from "../preview-schedule";
import { matchesSection, resourceKey, sameResource } from "./external-schedule";
import { offMapVenues } from "./fixtures";

export const resourceTypes = {
  section: "Section",
  faculty: "Faculty",
} as const;

export type ResourceType = keyof typeof resourceTypes;
export type ExternalResource = { kind: ResourceType; id: string; name: string };
export type ExternalResourceKey = Pick<ExternalResource, "kind" | "id">;

export const ciscSections = catalog.section.map(({ name }) => name).sort();
export const ciscFaculty = catalog.faculty.map(({ name }) => name).sort();
export const externalVenues = [...rooms, ...offMapVenues];
export const instructorNames = [...ciscFaculty, "Avery Santos", "Jordan Villanueva", "Riley Dizon"].sort();
export const sectionNames = [...ciscSections, "BS Biology 1A", "BSBA 1A"].sort();
const ciscSubjects = catalog.subject.filter((item) => item.kind === "subject");

export function isCiscSubject(subject: string, subjects: readonly CatalogSubject[] = ciscSubjects) {
  const key = resourceKey(subject);
  const codeKey = key.replaceAll(" ", "");
  return subjects.some(({ name, code, external, custom }) =>
    !external && !custom && (resourceKey(name) === key || resourceKey(code).replaceAll(" ", "") === codeKey),
  );
}

function isCiscFaculty(instructor: string, names = ciscFaculty) {
  return names.some((name) => sameResource(name, instructor));
}

export function classFacultySubjectProblem(instructor: string, subject: string, ciscSubject = isCiscSubject(subject), names?: string[]) {
  if (!instructor.trim() || !subject.trim()) return "";
  const ciscFaculty = isCiscFaculty(instructor, names);
  if (ciscFaculty && !ciscSubject) return "CISC faculty can only teach CISC subjects.";
  if (ciscSubject && !ciscFaculty) return "CISC subjects require CISC faculty.";
  return "";
}

export function hasCiscClassDetails(card: Pick<PreviewCard, "instructor" | "subject" | "section" | "lab" | "externalSubject">, termCatalog?: ClassCatalog) {
  const managed = termCatalog?.sections.filter(isCiscSection)
    .map(({ name }) => name) ?? ciscSections;
  return (!card.externalSubject && isCiscSubject(card.subject, termCatalog?.subjects)) || isCiscFaculty(card.instructor, termCatalog?.faculty?.map(({ name }) => name))
    || managed.some((name) => matchesSection(card, name));
}

export function resolveExternalVenue(value: string) {
  const name = value.trim().replace(/\s+/g, " ");
  const known = externalVenues.find((venue) => sameResource(venue.name, name));
  return known ? { id: known.id, name: known.name } : { id: name ? `external:${resourceKey(name)}` : "", name };
}

export function isMappedRoom(id: string) {
  return rooms.some((room) => room.id === id);
}

export function externalCardMatches(card: Pick<PreviewEntry, "section" | "lab" | "instructor">, { kind, id }: ExternalResource) {
  return kind === "section" ? matchesSection(card, id) : sameResource(card.instructor, id);
}

export function externalResourcesFor(cards: readonly Pick<PreviewEntry, "section" | "lab" | "instructor">[], sections = ciscSections, names = ciscFaculty) {
  const sectionResources: ExternalResource[] = sections.map((name) => ({ kind: "section", id: name, name }));
  const externalFaculty: ExternalResource[] = names.map((name) => ({ kind: "faculty", id: name, name }));
  return [...sectionResources, ...externalFaculty].filter((resource) => cards.some((card) => externalCardMatches(card, resource)));
}

function classCardSubject(card: PreviewCard, subjects = ciscSubjects) {
  if (card.components && !card.components.subject) return "";
  const labSubject = card.lab && subjects.find(({ id }) => id === card.components?.subject);
  return labSubject ? labSubject.name : card.subject;
}

export function classCardProblem(card: PreviewCard, termCatalog?: ClassCatalog) {
  const subject = classCardSubject(card, termCatalog?.subjects);
  const subjectId = card.components?.subject;
  const definition = termCatalog?.references.find(({ id }) => id === subjectId);
  if (definition?.custom) {
    return hasCiscClassDetails({ ...card, subject }, termCatalog) || isMappedRoom(card.roomId ?? "") ? "" : "Choose a CISC room for this card.";
  }
  const catalogSubject = definition ? !definition.external && definition.teachingOwner !== "external"
    : !!subjectId && !subjectId.startsWith("custom:") && !subjectId.startsWith("external-subject:");
  const ciscSubject = !card.externalSubject && (catalogSubject || isCiscSubject(subject, termCatalog?.subjects));
  const facultyProblem = classFacultySubjectProblem(card.instructor, subject, ciscSubject, termCatalog?.faculty?.map(({ name }) => name));
  if (facultyProblem) return facultyProblem;
  if (ciscSubject || hasCiscClassDetails({ ...card, subject }, termCatalog) || rooms.some(({ id }) => id === card.roomId)) return "";
  return "Choose a CISC room for this card.";
}
