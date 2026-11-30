import { termOrder, type PreviewTerm } from "./academic-terms";
import { sampleAssessmentRequests, type AssessmentRequest } from "./assessment-requests";
import { catalog, subjectInSection } from "./card-builder-catalog";
import { classCardProblem } from "./class-schedule/external-resources";
import { describeConflict, resourceKey, scheduleConflicts } from "./class-schedule/external-schedule";
import { venueName } from "./class-schedule/fixtures";
import type { FacultyLoadTarget } from "./faculty-load";
import { assessmentTypes, dayOfWeek, type CardComponents, type PreviewCard, type ScheduledEntry } from "./preview-schedule";
import { placementShapeIssue } from "./schedule-placement";

type PrototypeTermData = {
  term: PreviewTerm;
  cards: PreviewCard[];
  entries: ScheduledEntry[];
  facultyTargets: FacultyLoadTarget[];
  assessmentRequests: AssessmentRequest[];
};

type ClassSeedCard = PreviewCard & { components: CardComponents };

function classCard(
  id: string, label: string, subject: string, instructor: string, section: string, parts: number[],
  venue?: { id: string; external: boolean; fixed?: true },
): ClassSeedCard {
  const faculty = catalog.faculty.find(({ name }) => name === instructor);
  const course = catalog.subject.find((item) => item.kind === "subject" && item.code === label);
  const group = catalog.section.find((item) => item.kind === "section" && item.name === section);
  const manualFields: (keyof CardComponents)[] = [];
  if (!faculty) manualFields.push("faculty");
  if (!course) manualFields.push("subject");
  if (!group) manualFields.push("section");
  return {
    id, mode: "schedule", label, subject, instructor, section, parts, manualFields,
    students: group?.kind === "section" ? group.students : null,
    components: { faculty: faculty?.id ?? "", subject: course?.id ?? `custom:${resourceKey(subject)}`, section: group?.id ?? "" },
    ...(venue?.external ? { externalVenue: { id: venue.id, name: venueName(venue.id) }, fixed: venue.fixed } : { roomId: venue?.id }),
  };
}

function labCard(lecture: ClassSeedCard, group: 0 | 1, instructor: string): ClassSeedCard {
  const suffix = group ? "x" : "";
  const name = `Lab${suffix}`;
  const faculty = catalog.faculty.find((person) => person.name === instructor)!;
  const course = catalog.subject.find((item) => item.id === lecture.components.subject);
  if (course?.kind !== "subject" || !course.labMinutes) throw new Error(`Missing laboratory duration for ${lecture.label}.`);
  return {
    ...lecture, id: `${lecture.id}-lab-${group + 1}`, instructor, parts: [course.labMinutes], students: null,
    subject: `${lecture.subject}, ${name}`, label: `${lecture.label} ${name}`, section: `${lecture.section}${suffix}`,
    components: { ...lecture.components, faculty: faculty.id }, lab: { lectureId: lecture.id, baseSection: lecture.section },
  };
}

function assessmentCard(id: string, offering: ClassSeedCard, title: string, type: NonNullable<PreviewCard["assessmentType"]>, minutes: number): PreviewCard {
  const { subject, label, section, instructor, students, components, externalVenue, fixed } = offering;
  const assessmentCatalogFields: PreviewCard["assessmentCatalogFields"] = [];
  if (components.section) assessmentCatalogFields.push("section");
  if (components.subject && !components.subject.startsWith("custom:")) assessmentCatalogFields.push("subject");
  return {
    id, mode: "exam", label, subject: title, examSubject: subject, section, instructor, students,
    assessmentType: type, parts: [minutes], assessmentCatalogFields, examVenue: externalVenue, fixed,
  };
}

function classPlacement(card: ClassSeedCard, roomId: string, day: number, start: number, part = 0, id = card.id): ScheduledEntry {
  return placement(card, roomId, day, start, part, id);
}

function assessmentPlacement(card: PreviewCard, roomId: string, date: string, start: number): ScheduledEntry {
  return { ...placement(card, roomId, dayOfWeek(date), start, 0, card.id), date };
}

function placement(card: PreviewCard, roomId: string, day: number, start: number, part: number, id: string): ScheduledEntry {
  const { mode, subject, label, instructor, section, students, lab, assessmentType, proctor, externalVenue, examVenue } = card;
  const external = externalVenue ?? examVenue;
  return {
    id, cardId: card.id, part, roomId, day, start, end: start + card.parts[part] / 60,
    mode, subject, label, instructor, section, students, lab, assessmentType, proctor,
    ...(external ? { roomLabel: external.name, source: "partner", externalStatus: "confirmed" } : {}),
  };
}

const science = { id: "science-204", external: true, fixed: true } as const;
const intro = classCard("intro", "IT 111", "Introduction to Computing", "Alex Reyes", "BSIT 1A", [90, 90]);
const programming = classCard("programming", "IT 112", "Computer Programming", "Sam Flores", "BSIT 1B", [120]);
const programmingLab = labCard(programming, 0, "Sam Flores");
const programmingLabX = labCard(programming, 1, "Alex Reyes");
const programming1A = classCard("programming-1a", "IT 112", "Computer Programming", "Alex Reyes", "BSIT 1A", [120]);
const networks = classCard("networks", "IT 225", "Computer Networks", "Jamie Lim", "BSIT 2A", [120]);
const systems = classCard("systems", "IS 221", "Information Systems", "Morgan Cruz", "BSIS 2A", [120]);
const databases = classCard("databases", "IT 223", "Database Management", "Jamie Lim", "BSIT 2B", [120]);
const web = classCard("web", "IT 311", "Web Development", "Sam Flores", "BSIT 3A", [120]);
const webLab = labCard(web, 0, "Sam Flores");
const design = classCard("design", "IT 315", "Interface Design", "Alex Reyes", "BSIT 3B", [60, 60]);
const capstone = classCard("capstone", "IT 410", "Capstone Project", "Morgan Cruz", "BSIT 4B", [120]);
const structures = classCard("data-structures", "IT 220", "Data Structures", "Jamie Lim", "BSIT 2A", [60, 60, 60]);
const appliedMath = classCard("applied-math", "MATH 210", "Applied Mathematics", "Avery Santos", "BSIT 2A", [60], science);
const appliedMath2B = classCard("applied-math-2b", "MATH 210", "Applied Mathematics", "Avery Santos", "BSIT 2B", [60], science);
const scienceComputing = classCard("computing-for-scientists", "SCI 115", "Computing for Scientists", "Jamie Lim", "BS Biology 1A", [90], science);
const spreadsheets = classCard("spreadsheet-automation", "IT 108", "Spreadsheet Automation", "Alex Reyes", "BSBA 1A", [90]);
const communication = classCard("technical-communication", "ENG 201", "Technical Communication", "Jordan Villanueva", "BSIT 1B", [90]);
const workshopClass = classCard("science-data-workshop", "SCI 130", "Science Data Workshop", "Avery Santos", "BS Biology 1A", [90], { id: "s2", external: false });
const pe = classCard("bsit-1a-pe", "PE 101", "Physical Education", "Riley Dizon", "BSIT 1A", [60], { id: "tennis-yard", external: true });

const practical = assessmentCard("practical", programming, "Lab Practical", "Practical", 120);
const review = assessmentCard("review", capstone, "Project Review", "Practical", 120);
const databasePractical = assessmentCard("database-exam", databases, "Database Practical", "Practical", 150);
const workshop = assessmentCard("workshop", programming1A, "Programming Workshop", "Practical", 180);
const mathExam = assessmentCard("applied-math-exam", appliedMath2B, "Applied Mathematics Exam", "Exam", 120);

export const prototypeTermData: PrototypeTermData = {
  term: { year: 2026, semester: 1 },
  cards: [
    structures, intro, programming, programmingLab, programmingLabX, programming1A, labCard(programming1A, 0, "Alex Reyes"),
    networks, systems, databases, web, webLab, design, capstone, appliedMath, appliedMath2B, scienceComputing,
    spreadsheets, communication, workshopClass, pe, practical, review, databasePractical, workshop, mathExam,
  ],
  entries: [
    classPlacement(intro, "g1", 0, 9), classPlacement(intro, "g4", 4, 10, 1, "intro-lab"),
    classPlacement(programming, "g4", 1, 8), classPlacement(programmingLab, "g4", 2, 15),
    classPlacement(programmingLabX, "g3", 2, 15), classPlacement(networks, "g2", 2, 10.5),
    classPlacement(systems, "g1", 3, 13), classPlacement(databases, "s1", 0, 8),
    classPlacement(web, "s2", 2, 10.5), classPlacement(webLab, "s2", 1, 13), classPlacement(design, "s1", 4, 13),
    classPlacement(appliedMath, "science-204", 1, 10), classPlacement(appliedMath2B, "science-204", 1, 11),
    classPlacement(scienceComputing, "science-204", 1, 13), classPlacement(spreadsheets, "g4", 2, 13.5),
    classPlacement(communication, "g3", 3, 9), classPlacement(workshopClass, "s2", 4, 14),
    classPlacement(pe, "tennis-yard", 2, 15),
    assessmentPlacement(practical, "g4", "2026-11-23", 9), assessmentPlacement(review, "g5", "2026-11-26", 10.5),
    assessmentPlacement(databasePractical, "s1", "2026-11-24", 8), assessmentPlacement(workshop, "s7", "2026-11-28", 9),
    assessmentPlacement(mathExam, "science-204", "2026-11-25", 9),
  ],
  facultyTargets: [
    { facultyId: "reyes", subjects: [3, 6], units: [9, 18], preferredSubjects: "IT 111, IT 220", preferredSections: "BSIT 1A, BSIT 2A" },
    { facultyId: "flores", subjects: [2, 4], units: [6, 12], preferredSubjects: "IT 112, IT 220", preferredSections: "BSIT 1B, BSIT 2A" },
    { facultyId: "lim", subjects: [2, 5], units: [5, 15], preferredSubjects: "IT 220, IT 225", preferredSections: "BSIT 2A, BSIS 2A" },
    { facultyId: "cruz", subjects: [1, 2], units: [2, 4], preferredSubjects: "IS 221, IT 111", preferredSections: "BSIS 2A, BSIT 1A" },
  ],
  assessmentRequests: sampleAssessmentRequests,
};

export function prototypeDataIssues({ term, cards, entries }: PrototypeTermData) {
  const issues: string[] = [];
  const byId = new Map<string, PreviewCard>();
  for (const card of cards) {
    if (byId.has(card.id)) issues.push(`${card.id}: Duplicate card ID.`);
    byId.set(card.id, card);
    if (!card.parts.length || card.parts.length > 3 || card.parts.some((part) => part < 30 || part % 30 !== 0)
      || ((card.lab || card.mode === "exam") && card.parts.length !== 1)) issues.push(`${card.id}: Invalid card parts.`);
    if (card.mode === "exam") {
      if (!card.assessmentType || !assessmentTypes.includes(card.assessmentType)) issues.push(`${card.id}: Missing assessment type.`);
      continue;
    }
    if (!card.components) issues.push(`${card.id}: Missing catalog metadata.`);
    const subject = catalog.subject.find(({ id }) => id === card.components?.subject);
    const section = catalog.section.find(({ id }) => id === card.components?.section);
    if (!subjectInSection(subject, section)) issues.push(`${card.id}: Subject is outside the section's curriculum.`);
    const problem = classCardProblem(card);
    if (problem) issues.push(`${card.id}: ${problem}`);
  }
  for (const card of cards) {
    if (card.lab && !byId.has(card.lab.lectureId)) issues.push(`${card.id}: Unknown lecture ${card.lab.lectureId}.`);
  }

  const bookingIds = new Set<string>();
  const cardParts = new Set<string>();
  const checked: ScheduledEntry[] = [];
  for (const entry of entries) {
    if (bookingIds.has(entry.id)) issues.push(`${entry.id}: Duplicate booking ID.`);
    bookingIds.add(entry.id);
    const partKey = `${entry.cardId}/${entry.part}`;
    if (cardParts.has(partKey)) issues.push(`${entry.id}: Card part already placed.`);
    cardParts.add(partKey);
    const problem = placementShapeIssue(entry, byId.get(entry.cardId), termOrder(term));
    if (problem) issues.push(`${entry.id}: ${problem}`);
    if (entry.mode === "exam" && (!entry.date || !Number.isFinite(Date.parse(entry.date)))) continue;
    const conflicts = scheduleConflicts(entry, checked, { term: termOrder(term), suspensions: [] });
    if (conflicts.length) issues.push(`${entry.id}: Conflict with ${describeConflict(conflicts[0])}.`);
    checked.push(entry);
  }
  return issues;
}
