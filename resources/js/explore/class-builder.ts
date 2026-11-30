import { termOrder, type PreviewTerm } from "./academic-terms";
import type { AssessmentRequest } from "./assessment-requests";
import { catalog, type CatalogItem, type CatalogSection, type CatalogSubject } from "./card-builder-catalog";
import { matchesSection, resourceKey, sameResource } from "./class-schedule/external-schedule";
import { scheduleEnd, scheduleStart, type PreviewEntry, type PreviewCard, type ScheduledEntry, type TimetableMode } from "./preview-schedule";
import { provisionalSubjects } from "./provisional-curriculum";
import { catalogPrograms, subjectCatalogData } from "./subject-catalog-data";

export const bsitYears = [
  { year: 1, label: "First year" }, { year: 2, label: "Second year" },
  { year: 3, label: "Third year" }, { year: 4, label: "Fourth year" },
] as const;
export const sectionLetters = [..."ABCDEFGH"];
export const customSubjectPrefix = "custom-subject:";
export type ProgramSetup = { code: string; name: string; years: number[]; enabledYears?: number[] };
export type SectionSettings = { counts: number[]; headcounts: Record<string, number | null>; programs?: ProgramSetup[] };
export type SubjectOffering = {
  id?: string; subjectId: string; program?: string; years: number[]; sectionIds: string[];
  department: string; minutes?: number; retired?: boolean; excluded?: boolean; track?: string; cohort?: number;
};
export type ClassSetup = SectionSettings & { offerings: SubjectOffering[]; reviewed?: boolean };
export type ClassCatalog = {
  sections: CatalogSection[]; subjects: CatalogSubject[]; references: CatalogSubject[];
  offerings: SubjectOffering[]; defaults: SubjectOffering[]; programCodes: readonly string[];
  authoritative?: boolean; faculty?: CatalogItem[]; instructors?: string[];
};
export type SubjectRevision = { effectiveTerm: number; subjectId: string; subject?: CatalogSubject };
type SubjectInput = Pick<CatalogSubject, "name" | "code" | "units" | "minutes">;

const legacySections = catalog.section.filter((item): item is CatalogSection => item.kind === "section");
const legacySubjects = catalog.subject.filter((item): item is CatalogSubject => item.kind === "subject");
// The preview retains the existing IT 111 code for Introduction to Computing.
const curriculumCourses = provisionalSubjects.filter(({ subject }) => subject.code !== "ITCC43");
export const reusableCurriculum: CatalogSubject[] = [...legacySubjects, ...curriculumCourses.map(({ subject }) => subject)];
const documentedClassSubjects = new Map(subjectCatalogData.subjects
  .filter(({ id, evidence }) => evidence !== "historical"
    && id !== "curriculum:add101" && !id.startsWith("curriculum:itelective")
    && !["curriculum:nstp2", "curriculum:nstpc2", "curriculum:nstpl2", "curriculum:nstpr2"].includes(id))
  .map((subject) => [subject.id, subject]));
export const classSubjectDefinitions = [...documentedClassSubjects.values()];

export function isCiscServiceSubject(subject?: CatalogSubject) {
  return !!subject && documentedClassSubjects.get(subject.parentSubjectId ?? subject.id)?.source === "service";
}

function documentedSectionEligible(parent: string, section: CatalogSection) {
  const source = documentedClassSubjects.get(parent);
  const program = section.programs.find((code) => source?.programs.includes(code));
  if (!source || !program) return false;

  const programRules = source.source === "service"
    ? subjectCatalogData.offerings.filter((rule) => rule.subjectId === parent && rule.program === program) : [];
  if (programRules.length) return programRules.some((rule) => !rule.excluded && rule.year === section.year);
  if (parent === "curriculum:nstpr1") return section.year === 1;
  const years = [...source.sourceYear.matchAll(/([1-4])(?:st|nd|rd|th) year/g)].map((match) => Number(match[1]));
  if (source.sourceYear.includes("by program")) return section.year === 1 || section.year === 2;
  return !years.length || years.includes(section.year ?? 0);
}

const samplePartnerSections: Readonly<Record<string, Record<number, number>>> = {
  ABHIST: { 1: 1 }, ABPOLSCI: { 2: 1 }, BAELS: { 1: 1 }, BSA: { 2: 1 },
  BSACCY: { 1: 1 }, BSAIS: { 1: 1 }, BSAM: { 2: 1, 4: 1 }, BSCE: { 2: 1 },
  BSCHEM: { 1: 1 }, BSDC: { 2: 1 }, BSEE: { 2: 2 }, BSFT: { 1: 1 }, BSHM: { 1: 1 },
  BSIA: { 1: 1 }, BSMA: { 1: 1 }, BSME: { 2: 1 }, BSOA: { 1: 1, 3: 1 }, BSPSYCH: { 1: 1 }, TM: { 1: 1 },
};

const sampleOfferings = [
  ...legacySections.flatMap(({ yearLevel, programs: [program], subjectIds }) => {
    const year = bsitYears.find(({ label }) => label === yearLevel)?.year;
    return year ? subjectIds.map((subjectId) => ({ subjectId, program, year })) : [];
  }),
  { subjectId: "sample-subject:pe101", program: "BSIT", year: 1 },
  { subjectId: "sample-subject:math210", program: "BSIT", year: 2 },
];

export function defaultClassSetup(sampleTerm: boolean): ClassSetup {
  return {
    counts: bsitYears.map(() => 3), reviewed: true,
    offerings: sampleTerm ? [
      ...subjectCatalogData.offerings.map((rule) => ({
        subjectId: rule.subjectId, program: rule.program, years: [rule.year], sectionIds: [...(rule.sectionIds ?? [])],
        department: "", excluded: rule.excluded, track: rule.track, cohort: rule.cohort,
      })),
      ...[...new Map(sampleOfferings.map((rule) => [JSON.stringify([rule.subjectId, rule.program, rule.year]), rule])).values()].map(({ subjectId, program, year }) => ({
        subjectId, program, years: [year], sectionIds: [], department: "",
      })),
    ] : [],
    headcounts: sampleTerm ? Object.fromEntries(legacySections.map(({ id, students }) => [id, students])) : {},
    programs: catalogPrograms.filter(([code]) => code !== "BSIT").map(([code, name]) => {
      const counts = sampleTerm ? samplePartnerSections[code] : undefined;
      return { code, name, years: bsitYears.map(({ year }) => counts?.[year] ?? 0),
        enabledYears: bsitYears.filter(({ year }) => counts?.[year]).map(({ year }) => year) };
    }),
  };
}

export function sectionId(year: number, letter: string, program = "BSIT") {
  return `${program.toLowerCase()}${year}${letter.toLowerCase()}`;
}

export function isManagedSection(name: string) {
  return /^bsit [1-4][a-h]$/.test(resourceKey(name));
}

export function bsitSectionRows(counts: readonly number[], program = "BSIT") {
  return bsitYears.flatMap(({ year, label }) => sectionLetters.slice(0, counts[year - 1] ?? 0).map((letter) => ({
    id: sectionId(year, letter, program), name: `${program} ${year}${letter}`, year, label, program,
  })));
}

export function configuredSectionRows(settings: SectionSettings) {
  return [...bsitSectionRows(settings.counts), ...(settings.programs ?? []).flatMap(({ code, years }) => bsitSectionRows(years, code))];
}

export function inactiveSectionIssue(catalog: ClassCatalog, name: string) {
  const key = resourceKey(name);
  const program = /^(.+?) [1-4][a-h]$/.exec(key)?.[1];
  return program && catalog.programCodes.some((code) => resourceKey(code) === program)
    && !catalog.sections.some((section) => sameResource(section.name, name))
    ? "Enable this section in Class Builder for the selected term." : "";
}

export function revisedSubjects(definitions: readonly CatalogSubject[], revisions: readonly SubjectRevision[], term: PreviewTerm) {
  const current = new Map(definitions.map((subject) => [subject.id, subject]));
  const selectedOrder = termOrder(term);
  for (const { effectiveTerm, subjectId, subject } of [...revisions].sort((a, b) => a.effectiveTerm - b.effectiveTerm)) {
    if (effectiveTerm > selectedOrder) break;
    if (subject) current.set(subjectId, subject);
    else current.delete(subjectId);
  }
  for (const subject of current.values()) {
    if (!subject.labComponentId || current.has(subject.labComponentId) || !subject.labMinutes) continue;
    current.set(subject.labComponentId, {
      ...subject, id: subject.labComponentId, code: subject.code + " Lab", name: subject.name + ", Lab",
      units: 0, minutes: subject.labMinutes, parentSubjectId: subject.id, labComponentId: undefined, labMinutes: undefined,
    });
  }
  return [...current.values()].filter((subject) => !subject.parentSubjectId
    || current.get(subject.parentSubjectId)?.labComponentId === subject.id);
}

type OfferingEligibility =
  | { status: "eligible"; subject: CatalogSubject; offering: SubjectOffering | undefined }
  | { status: "unavailable" | "conflict"; reason: string };

export function resolveClassOffering(catalog: ClassCatalog, subjectOrComponentId: string, sectionId: string, mode: TimetableMode = "exam"): OfferingEligibility {
  const section = catalog.sections.find(({ id }) => id === sectionId);
  const subject = catalog.references.find(({ id }) => id === subjectOrComponentId);
  if (!section || !subject) return { status: "unavailable", reason: "Choose an active section and an available subject." };
  if (subject.custom) return { status: "eligible", subject, offering: undefined };
  const parent = subject.parentSubjectId ?? subject.id;
  if (catalog.authoritative) {
    return section.subjectIds.includes(parent) ? { status: "eligible", subject, offering: undefined }
      : { status: "unavailable", reason: `${subject.code} is unavailable for ${section.name} in this term.` };
  }
  if (mode === "schedule") {
    return documentedSectionEligible(parent, section) ? { status: "eligible", subject, offering: undefined }
      : { status: "unavailable", reason: `${subject.code} is unavailable for ${section.name}. Choose a section in its catalog program and year.` };
  }
  const inScope = (rule: SubjectOffering) => rule.subjectId === parent
    && section.programs.includes(rule.program ?? "BSIT")
    && (!rule.years.length || rule.years.includes(section.year ?? 0))
    && (!rule.track || rule.track === section.track)
    && (rule.cohort === undefined || rule.cohort === section.cohort);
  const explicit = catalog.offerings.filter(inScope);
  const exact = explicit.filter(({ sectionIds }) => sectionIds.includes(section.id));
  const general = explicit.filter(({ sectionIds }) => !sectionIds.length);
  const selectedElsewhere = explicit.some((rule) => rule.sectionIds.length && !rule.excluded);
  const defaults = catalog.defaults.filter((rule) => inScope(rule) && (!rule.sectionIds.length || rule.sectionIds.includes(section.id)));
  const matching = exact.length ? exact : general.length ? general : selectedElsewhere ? [] : defaults;
  if (matching.length > 1) {
    return { status: "conflict", reason: `Conflicting offerings for ${subject.code} and ${section.name}.` };
  }
  const offering = matching[0];
  if (!offering || offering.retired || offering.excluded) {
    return { status: "unavailable", reason: offering?.retired
      ? `${subject.code} is retired for ${section.name} in this term.`
      : `${subject.name} is unavailable for ${section.name} in this term.` };
  }
  return { status: "eligible", subject, offering };
}

export function classCatalogFor(term: PreviewTerm, setup: ClassSetup, definitions: readonly CatalogSubject[], mode: TimetableMode = "exam"): ClassCatalog {
  const courses = curriculumCourses.filter(({ semester }) => semester === term.semester);
  const references = mode === "schedule" ? [...definitions] : [...new Map<string, CatalogSubject>([
    ...legacySubjects, ...curriculumCourses.map(({ subject }) => subject), ...subjectCatalogData.subjects, ...definitions,
  ].map((item) => [item.id, item])).values()];
  const sections: CatalogSection[] = configuredSectionRows(setup).map(({ id, name, year, label, program }) => ({
    id, name, kind: "section", programs: [program], year, yearLevel: label, students: setup.headcounts[id] ?? null, subjectIds: [],
  }));
  const defaults = mode === "schedule" ? [] : sections.flatMap(({ id, year, yearLevel, programs: [program] }) => {
    const original = legacySections.find((section) => section.id === id);
    const legacyIds = original?.subjectIds ?? legacySections.filter((section) => section.yearLevel === yearLevel && section.programs.includes(program))
      .flatMap((section) => section.subjectIds);
    const curriculumIds = program === "BSIT" && !setup.reviewed
      ? courses.filter((course) => course.year === year).map(({ subject }) => subject.id) : [];
    const carryOver = program === "BSIS" || !setup.reviewed ? legacyIds : [];
    return [...new Set([...carryOver, ...curriculumIds])].map((subjectId) => ({ subjectId, program, years: [year!], sectionIds: [id], department: "" }));
  });
  const effective: ClassCatalog = {
    sections, subjects: [], references, defaults, offerings: setup.offerings,
    programCodes: [...new Set([...catalogPrograms.map(([code]) => code), ...(setup.programs ?? []).map(({ code }) => code)])],
  };
  if (mode === "schedule") {
    effective.subjects = references.filter((subject) => !subject.parentSubjectId);
    for (const section of sections) {
      section.subjectIds = effective.subjects.filter((subject) => subject.custom || documentedSectionEligible(subject.id, section)).map(({ id }) => id);
    }
    return effective;
  }
  const active = new Map<string, CatalogSubject>();
  for (const section of sections) {
    for (const subject of references) {
      if (subject.parentSubjectId) continue;
      const result = resolveClassOffering(effective, subject.id, section.id);
      if (result.status !== "eligible") continue;
      section.subjectIds.push(subject.id);
      if (!active.has(subject.id)) {
        const rule = result.offering;
        active.set(subject.id, { ...subject, department: rule?.department || subject.department, minutes: rule?.minutes ?? subject.minutes });
      }
    }
  }
  effective.subjects = [...active.values()];
  return effective;
}

export function subjectCodeKey(code: string) {
  return resourceKey(code).replaceAll(" ", "");
}

function weeklyMinutesIssue(minutes: number) {
  const maxHours = scheduleEnd - scheduleStart;
  if (!Number.isInteger(minutes) || minutes < 30 || minutes > maxHours * 60 || minutes % 30) {
    return `Weekly hours must be between 0.5 and ${maxHours} in half-hour increments.`;
  }
  return "";
}

export function subjectInputIssue(input: SubjectInput, subjects: readonly CatalogSubject[], editingId?: string) {
  if (!input.name.trim() || !input.code.trim()) return "Enter a subject name and code.";
  if (!Number.isFinite(input.units) || input.units <= 0) return "Enter a positive number of units.";
  const issue = weeklyMinutesIssue(input.minutes);
  if (issue) return issue;
  if (subjects.some(({ code, id }) => id !== editingId && subjectCodeKey(code) === subjectCodeKey(input.code))) {
    return "That subject code already exists. Select it from the subject library.";
  }
  return "";
}

export function sectionSettingsIssue(settings: SectionSettings, previous: ClassSetup, cards: readonly PreviewCard[], entries: readonly ScheduledEntry[], requests: readonly AssessmentRequest[]) {
  if (settings.counts.length !== bsitYears.length
    || settings.counts.some((count) => !Number.isInteger(count) || count < 0 || count > sectionLetters.length)) return "Enter a valid section count for each year.";
  if (Object.values(settings.headcounts).some((count) => count !== null && (!Number.isSafeInteger(count) || count < 0))) {
    return "Student counts must be blank or whole numbers of zero or more.";
  }
  const programs = settings.programs ?? [];
  if (new Set(programs.map(({ code }) => code)).size !== programs.length || programs.some(({ code, name, years }) =>
    !code || code === "BSIT" || !name.trim() || years.length !== 4 || years.some((count) => !Number.isInteger(count) || count < 0 || count > sectionLetters.length))) {
    return "Enter a unique program code and valid section counts.";
  }
  const remainingSections = configuredSectionRows(settings);
  const active = new Set(remainingSections.map(({ id }) => id));
  for (const { id, name, program, year } of configuredSectionRows(previous)) {
    if (active.has(id)) continue;
    const reasons = [
      cards.some((card) => card.sectionId === id || card.components?.section === id || matchesSection(card, name)) && "a built card",
      entries.some((entry) => entry.sectionId === id || matchesSection(entry, name)) && "a booking",
      requests.some(({ section }) => sameResource(section, name)) && "an assessment request",
      previous.offerings.some((offering) => !offering.retired && (offering.sectionIds.includes(id)
        || (offering.program ?? "BSIT") === program && offering.years.includes(year)
          && !remainingSections.some((section) => section.program === program && section.year === year))) && "a subject offering",
    ].filter(Boolean);
    if (reasons.length) return `${name} is used by ${new Intl.ListFormat("en").format(reasons as string[])}.`;
  }
  const activePrograms = new Set(programs.map(({ code }) => resourceKey(code)));
  for (const { code } of previous.programs ?? []) {
    if (activePrograms.has(resourceKey(code))) continue;
    const usesProgram = ({ section, lab }: Pick<PreviewEntry, "section" | "lab">) =>
      /^(.+) [1-4][a-h]$/.exec(resourceKey(lab?.baseSection ?? section))?.[1] === resourceKey(code);
    if (cards.some(usesProgram) || entries.some(usesProgram)) return `${code} is used by a built card or booking.`;
  }
  return "";
}

export function updateSectionHeadcounts<T extends Pick<PreviewEntry, "section" | "lab" | "students">>(items: T[], sections: readonly CatalogSection[]) {
  return items.map((item) => {
    const section = !item.lab && sections.find(({ name }) => sameResource(name, item.section));
    return section && section.students !== item.students ? { ...item, students: section.students } : item;
  });
}
