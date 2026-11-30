import { indexPlacedParts } from "./card-placement";
import { catalog, type CatalogSection, type CatalogSubject } from "./card-builder-catalog";
import type { ClassCatalog } from "./class-builder";
import { instructorNames } from "./class-schedule/external-resources";
import { resourceKey, sameResource } from "./class-schedule/external-schedule";
import { totalMinutes, type AssessmentType, type ExamVenue, type PreviewCard, type ScheduledEntry } from "./preview-schedule";
import { placementShapeIssue } from "./schedule-placement";

type AssessmentPair = { section: CatalogSection; subject: CatalogSubject; instructor: string };

export type AssessmentCatalog = {
  sections: CatalogSection[];
  subjects: CatalogSubject[];
  pairs: ReadonlyMap<string, AssessmentPair>;
};

const activeInstructorNames = new Set(instructorNames.map(resourceKey));
const pairKey = (sectionId: string, subjectId: string) => JSON.stringify([sectionId, subjectId]);

export function assessmentCatalogFor(classCatalog: ClassCatalog, cards: readonly PreviewCard[], entries: readonly ScheduledEntry[], term: number): AssessmentCatalog {
  const classes = new Map(cards.filter(({ mode, components }) => mode === "schedule" && components).map((card) => [card.id, card]));
  const placed = indexPlacedParts(entries.filter((entry) => {
    const card = classes.get(entry.cardId);
    return card && sameResource(card.instructor, entry.instructor) && sameResource(card.section, entry.section)
      && !placementShapeIssue(entry, card, term);
  }));
  const sections = new Map<string, CatalogSection>();
  const subjects = new Map<string, CatalogSubject>();
  const pairs = new Map<string, AssessmentPair>();
  const active = classCatalog.instructors ? new Set(classCatalog.instructors.map(resourceKey)) : activeInstructorNames;
  const faculty = classCatalog.faculty ?? catalog.faculty;

  for (const card of classes.values()) {
    const { instructor, components, lab } = card;
    const baseSection = lab?.baseSection ?? card.section;
    const subjectId = card.componentId || card.subjectId || components?.subject;
    const facultyId = components?.faculty;
    if (!resourceKey(baseSection) || !subjectId || !active.has(resourceKey(instructor))
      || (facultyId && !faculty.some(({ id, name }) => id === facultyId && sameResource(name, instructor)))
      || (lab && !classes.has(lab.lectureId)) || !card.parts.length || placed.get(card.id)?.size !== card.parts.length) continue;

    const knownSection = classCatalog.sections.find(({ id, name }) => id === card.sectionId || sameResource(name, baseSection));
    const section: CatalogSection = knownSection ?? {
      id: card.sectionId || `manual-section:${resourceKey(baseSection)}`, kind: "section", name: baseSection,
      programs: [], students: card.students, yearLevel: "", subjectIds: [],
    };
    const subject: CatalogSubject = classCatalog.references.find(({ id }) => id === subjectId) ?? {
      id: subjectId, kind: "subject", code: card.label, name: card.subject, programs: section.programs,
      minutes: totalMinutes(card), units: lab ? 0 : totalMinutes(card) / 60,
      external: card.externalSubject, parentSubjectId: lab ? card.subjectId : undefined,
    };
    const key = pairKey(section.id, subject.id);
    if (pairs.has(key)) continue;
    sections.set(section.id, section);
    subjects.set(subject.id, subject);
    pairs.set(key, { section, subject, instructor });
  }

  return { sections: [...sections.values()], subjects: [...subjects.values()], pairs };
}

export function assessmentPairFor(catalog: AssessmentCatalog, sectionId?: string, subjectId?: string) {
  return sectionId && subjectId ? catalog.pairs.get(pairKey(sectionId, subjectId)) : undefined;
}

export function assessmentPairIssue(catalog: AssessmentCatalog, card: PreviewCard) {
  const pair = assessmentPairFor(catalog, card.sectionId, card.componentId ?? card.subjectId);
  if (!pair || (pair.subject.parentSubjectId ?? pair.subject.id) !== card.subjectId) {
    return "Choose a subject and section with a placed class and an active instructor in this term.";
  }
  return pair.subject.parentSubjectId && card.assessmentType !== "Practical" ? "Choose Practical for a linked lab." : "";
}

export function assessmentSourceLossIssue(
  previousCards: readonly PreviewCard[], previousEntries: readonly ScheduledEntry[],
  cards: readonly PreviewCard[], entries: readonly ScheduledEntry[],
) {
  const before = indexPlacedParts(previousEntries);
  const after = indexPlacedParts(entries);
  const beforeClasses = previousCards.filter((card) => card.mode === "schedule" && card.components);
  const afterClasses = cards.filter((card) => card.mode === "schedule" && card.components);
  for (const assessment of cards) {
    const sectionId = assessment.sectionId;
    const subjectId = assessment.componentId || assessment.subjectId;
    if (assessment.mode !== "exam" || !sectionId || !subjectId) continue;
    const matches = (source: PreviewCard) =>
      (source.sectionId || `manual-section:${resourceKey(source.lab?.baseSection ?? source.section)}`) === sectionId
      && (source.componentId || source.subjectId || source.components?.subject) === subjectId
      && sameResource(source.instructor, assessment.instructor)
      && (!source.lab || assessment.assessmentType === "Practical");
    const remaining = afterClasses.filter(matches);
    if (remaining.some((source) => after.get(source.id)?.size === source.parts.length)) continue;
    const previous = beforeClasses.filter(matches);
    const removed = !remaining.length && previous.length > 0;
    if (removed || previous.some((source) => before.get(source.id)?.size === source.parts.length)) {
      return `Remove ${assessment.subject} · ${assessment.section} from Built Assessment Card before ${removed ? "removing" : "unplacing"} its class.`;
    }
  }
  return "";
}

export function assessmentCardForPair(pair: AssessmentPair, settings: {
  id: string; type: AssessmentType; minutes: number; proctor: string; venue?: ExamVenue; catalogProctor?: boolean;
}): PreviewCard {
  const { section, subject, instructor } = pair;
  const { id, type, minutes, proctor, venue, catalogProctor } = settings;
  return {
    id, mode: "exam", subject: `${subject.name} ${type.toLowerCase()}`, label: subject.code,
    subjectId: subject.parentSubjectId ?? subject.id, componentId: subject.parentSubjectId ? subject.id : undefined,
    sectionId: section.id, section: section.name, externalSubject: subject.external,
    instructor, students: section.students, proctor, assessmentType: type, parts: [minutes],
    examSubject: subject.name, examVenue: venue,
    assessmentCatalogFields: catalogProctor ? ["section", "subject", "proctor"] : ["section", "subject"],
    manualFields: proctor && !catalogProctor ? ["proctor"] : [],
  };
}
