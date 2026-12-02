import { readFileSync } from "node:fs";
import { expect, test } from "@playwright/test";
import { termOrder } from "../../resources/js/explore/academic-terms";
import { assessmentCatalogFor, assessmentPairFor, assessmentPairIssue } from "../../resources/js/explore/assessment-catalog";
import { prototypeTermData, prototypeDataIssues } from "../../resources/js/explore/prototype-term-data";
import { classCatalogFor, classSubjectDefinitions, defaultClassSetup, resolveClassOffering, type SubjectOffering } from "../../resources/js/explore/class-builder";
import { resolveCatalogInput } from "../../resources/js/explore/card-builder-catalog";
import { scheduleConflicts } from "../../resources/js/explore/class-schedule/external-schedule";
import { buildPrototypeClassSchedule } from "../../resources/js/explore/class-schedule/prototype-classes";
import { findDuplicateCardIds, requiredLabPlacementIssues } from "../../resources/js/explore/card-placement";
import { buildPrototypeAssessments } from "../../resources/js/explore/prototype-assessments";
import { placementShapeIssue, roomEntryForCard } from "../../resources/js/explore/schedule-placement";

test("Class Builder programs match the documented service program codes", ({ isMobile }) => {
  test.skip(isMobile);
  const catalog = readFileSync("docs/subject-catalog/CISC-SERVICE-SUBJECTS.md", "utf8");
  const programs = catalog.split("## Program codes")[1].split("## Sources for approved unit values")[0];
  const codes = [...programs.matchAll(/^\|\s*([A-Z][A-Za-z0-9-]+)\s*\|[^|]+\|\s*$/gm)]
    .map((match) => match[1]).filter((code) => code !== "Code");
  expect(defaultClassSetup(true).programs?.map(({ code }) => code)).toEqual(codes);
});

test("assessment eligibility requires a built, fully placed class with a rostered instructor", ({ isMobile }) => {
  test.skip(isMobile);
  const { term } = prototypeTermData;
  const order = termOrder(term);
  const classCatalog = classCatalogFor(term, defaultClassSetup(true), classSubjectDefinitions, "schedule");
  const { cards, entries } = buildPrototypeClassSchedule(term);
  const eligible = assessmentCatalogFor(classCatalog, cards, entries, order);
  expect(eligible.subjects.filter(({ id }) => id === "curriculum:itcc41")).toHaveLength(1);
  expect(assessmentPairFor(eligible, "bsit1b", "curriculum:itcc41")?.instructor).toBe("Sam Flores");
  expect(assessmentPairFor(eligible, "bsit1c", "curriculum:itcc41")?.instructor).toBe("Sam Flores");
  expect(assessmentPairFor(eligible, "bsit1a", "curriculum:itcc41")).toBeUndefined();
  expect(assessmentPairFor(eligible, "bsit1a", "curriculum:pe31")?.instructor).toBe("Riley Dizon");

  const source = cards.find(({ sectionId, subjectId, lab }) => sectionId === "bsit1a" && subjectId === "curriculum:itcc43" && !lab)!;
  const partial = { ...source, parts: [60, 60] };
  const firstPart = roomEntryForCard(partial, 0, { day: 0, start: 9 }, "g1")!;
  const withoutPlacement = entries.filter(({ cardId }) => cardId !== source.id);
  const pair = (inputCards: typeof cards, inputEntries: typeof entries) => assessmentPairFor(
    assessmentCatalogFor(classCatalog, inputCards, inputEntries, order), "bsit1a", "curriculum:itcc43",
  );
  expect(pair(cards, withoutPlacement)).toBeUndefined();
  expect(pair(cards.filter(({ id }) => id !== source.id), entries)).toBeUndefined();
  expect(pair([partial], [firstPart])).toBeUndefined();
  const unlisted = { ...source, instructor: "Unlisted Instructor", components: { ...source.components!, faculty: "" } };
  expect(pair([unlisted], [roomEntryForCard(unlisted, 0, { day: 0, start: 9 }, "g1")!])).toBeUndefined();
});

test("replacement assessment fixtures use real class pairs and valid conflict-free placements", ({ isMobile }) => {
  test.skip(isMobile);
  const { term } = prototypeTermData;
  const order = termOrder(term);
  const source = buildPrototypeClassSchedule(term);
  const classCatalog = classCatalogFor(term, defaultClassSetup(true), classSubjectDefinitions, "schedule");
  const eligible = assessmentCatalogFor(classCatalog, source.cards, source.entries, order);
  const { cards, entries } = buildPrototypeAssessments(eligible, order);
  expect(cards).toHaveLength(8);
  expect(entries).toHaveLength(cards.length);
  expect(findDuplicateCardIds(cards, entries).size).toBe(0);
  expect(entries.filter(({ source }) => source === "partner")).toHaveLength(2);
  for (const entry of entries) {
    const card = cards.find(({ id }) => id === entry.cardId)!;
    const pair = assessmentPairFor(eligible, card.sectionId, card.componentId ?? card.subjectId);
    expect(assessmentPairIssue(eligible, card)).toBe("");
    expect(card.instructor).toBe(pair?.instructor);
    expect(placementShapeIssue(entry, card, order)).toBe("");
    expect(scheduleConflicts(entry, entries)).toEqual([]);
  }
});

test("catalog-backed class fixtures have unique and valid class placements", ({ isMobile }) => {
  test.skip(isMobile);
  const { term } = prototypeTermData;
  const { cards, entries } = buildPrototypeClassSchedule(term);
  expect(cards).toHaveLength(12);
  expect(entries).toHaveLength(cards.length);
  expect(new Set(cards.map(({ id }) => id)).size).toBe(cards.length);
  expect(new Set(entries.map(({ id }) => id)).size).toBe(entries.length);
  expect(findDuplicateCardIds(cards, entries).size).toBe(0);
  expect(requiredLabPlacementIssues(cards, entries)).toEqual([]);
  expect(cards.filter(({ subjectId, lab }) => subjectId === "curriculum:itcc41" && !lab).map(({ sectionId }) => sectionId)).toEqual(["bsit1b", "bsit1c"]);
  for (const card of cards) {
    expect(card.components).toMatchObject({ subject: card.subjectId, section: card.sectionId });
    expect(card.instructor).not.toBe("");
    const placements = entries.filter(({ cardId }) => cardId === card.id);
    expect(placements).toHaveLength(1);
    const [entry] = placements;
    expect(entry).toMatchObject({ subjectId: card.subjectId, sectionId: card.sectionId, instructor: card.instructor });
    if (card.externalVenue) expect(entry).toMatchObject({ source: "partner", roomId: card.externalVenue.id, externalStatus: "confirmed" });
    else expect(entry.source).toBeUndefined();
    expect(placementShapeIssue(entry, card, termOrder(term))).toBe("");
    expect(scheduleConflicts(entry, entries)).toEqual([]);
  }
});

test("source catalog separates reviewed offerings and reference rows", async ({ isMobile }) => {
  test.skip(isMobile);
  const { subjectCatalogData, subjectCatalogIssues } = await import("../../resources/js/explore/subject-catalog-data");
  const { subjects, offerings } = subjectCatalogData;
  expect(subjects.filter(({ source }) => source === "bsit")).toHaveLength(114);
  expect(subjects.filter(({ source, parentSubjectId }) => source === "bsit" && parentSubjectId)).toHaveLength(38);
  expect(subjects.filter(({ source }) => source === "service")).toHaveLength(17);
  expect(subjects.filter(({ source, parentSubjectId }) => source === "service" && parentSubjectId)).toHaveLength(4);
  expect(subjects.find(({ code }) => code === "GEE22A")).toMatchObject({ parentSubjectId: "service:gee22", units: 0 });
  expect(subjects.find(({ code }) => code === "ESC31")).toMatchObject({ teachingOwner: "cisc", origin: "other" });
  expect(subjects.find(({ code }) => code === "PE 31")).toMatchObject({ teachingOwner: "external", origin: "bsit", department: "PE" });
  expect(offerings.filter(({ subjectId }) => subjectId === "service:gee22").map(({ program }) => program)).toEqual(["BSACCY", "BSIA", "BSMA"]);
  expect(offerings.some(({ subjectId }) => subjectId === "curriculum:nstpr1")).toBe(false);
  expect(subjectCatalogIssues(subjectCatalogData)).toEqual([]);
  const lab = subjects.find(({ code }) => code === "GEE22A")!;
  const rule = offerings.find(({ subjectId }) => subjectId === "service:gee22")!;
  const issues = subjectCatalogIssues({
    ...subjectCatalogData,
    subjects: [...subjects, { ...lab, id: "bad-lab", code: "BAD 1", parentSubjectId: "missing" }],
    offerings: [...offerings, { ...rule, excluded: true }],
  });
  expect(issues).toEqual(expect.arrayContaining([expect.stringMatching(/missing parent/i), expect.stringMatching(/conflicting offering/i)]));
});

test("scoped offerings and exact matches resolve within the selected term", async ({ isMobile }) => {
  test.skip(isMobile);
  const { subjectCatalogData } = await import("../../resources/js/explore/subject-catalog-data");
  const setup = {
    ...defaultClassSetup(false),
    programs: ["BSACCY", "BSIA", "BSMA"].map((code) => ({ code, name: code, years: [1, 1, 0, 0] })),
  };
  const offerings: SubjectOffering[] = ["BSACCY", "BSIA", "BSMA"].map((program) => ({
    id: program, subjectId: "service:gee22", program, years: [1], sectionIds: [], department: "CISC",
  }));
  const term = { year: 2026, semester: 1 } as const;
  const makeCatalog = (rules: SubjectOffering[], semester: 1 | 2 = 1) =>
    classCatalogFor({ ...term, semester }, { ...setup, offerings: rules }, subjectCatalogData.subjects);
  const current = makeCatalog(offerings);
  for (const section of ["bsaccy1a", "bsia1a", "bsma1a"]) {
    expect(resolveClassOffering(current, "service:gee22", section).status).toBe("eligible");
    expect(resolveClassOffering(current, "service:gee22a", section).status).toBe("eligible");
  }
  expect(resolveClassOffering(current, "service:gee22", "bsma2a").status).toBe("unavailable");
  expect(resolveClassOffering(makeCatalog([], 2), "service:gee22", "bsma1a").status).toBe("unavailable");
  const bsma = offerings[2];
  const retired = makeCatalog([...offerings.slice(0, 2), { ...bsma, retired: true }]);
  expect(resolveClassOffering(retired, "service:gee22a", "bsma1a").status).toBe("unavailable");
  expect(resolveClassOffering(retired, "service:gee22a", "bsia1a").status).toBe("eligible");
  const excluded = { ...bsma, id: "exclude", sectionIds: ["bsma1a"], excluded: true };
  expect(resolveClassOffering(makeCatalog([...offerings, excluded]), "service:gee22a", "bsma1a").status).toBe("unavailable");
  expect(resolveClassOffering(makeCatalog([...offerings, { ...bsma, excluded: true }]), "service:gee22a", "bsma1a").status).toBe("conflict");
  const labIds = new Set(["service:gee22a"]);
  expect(resolveCatalogInput(" GEE 22 A ", subjectCatalogData.subjects, labIds).status).toBe("eligible");
  expect(resolveCatalogInput("GEE22A", subjectCatalogData.subjects, new Set()).status).toBe("unavailable");
  expect(resolveCatalogInput("Computer Programming", subjectCatalogData.subjects, new Set(["service:es16", "service:esc33"])).status).toBe("ambiguous");
  expect(resolveCatalogInput("Other Topic", subjectCatalogData.subjects, labIds).status).toBe("unknown");
});

test("first semester has one valid set of cards and bookings for every schedule view", ({ isMobile }) => {
  test.skip(isMobile, "Validates the same term data used by all devices.");
  const { term, cards, entries, assessmentRequests, facultyTargets } = prototypeTermData;
  expect(term).toEqual({ year: 2026, semester: 1 });
  expect(facultyTargets).toHaveLength(4);
  expect(assessmentRequests.length).toBeGreaterThan(0);
  expect(prototypeDataIssues(prototypeTermData)).toEqual([]);
  expect(cards.filter(({ mode }) => mode === "schedule").every(({ components }) => components)).toBe(true);
  expect(cards.filter(({ mode }) => mode === "exam").every(({ assessmentType }) => assessmentType)).toBe(true);
  expect(entries.find(({ id }) => id === "bsit-1a-pe")).toMatchObject({ roomId: "tennis-yard", section: "BSIT 1A" });
  expect(cards.filter(({ lab }) => lab?.lectureId === "programming").map(({ section, parts }) => [section, parts]))
    .toEqual([["BSIT 1B", [180]], ["BSIT 1Bx", [180]]]);
  expect(cards.some(({ id, parts }) => parts.length > 1 && entries.filter(({ cardId }) => cardId === id).length === 1)).toBe(true);
});

test("the seed check reports invalid references and duplicate or conflicting placements", ({ isMobile }) => {
  test.skip(isMobile, "Validates the same term data used by all devices.");
  const booking = prototypeTermData.entries.find(({ id }) => id === "intro")!;
  const issues = prototypeDataIssues({
    ...prototypeTermData,
    entries: [
      ...prototypeTermData.entries,
      { ...booking, cardId: "missing" },
      { ...booking, id: "duplicate-part", end: booking.end + 0.5 },
    ],
  });
  expect(issues.join("\n")).toMatch(/intro.*duplicate booking/i);
  expect(issues.join("\n")).toMatch(/intro.*unknown card missing/i);
  expect(issues.join("\n")).toMatch(/duplicate-part.*already placed/i);
  expect(issues.join("\n")).toMatch(/duplicate-part.*duration/i);
  expect(issues.join("\n")).toMatch(/duplicate-part.*conflict/i);
});

test("each timetable checks its own resource conflicts", ({ isMobile }) => {
  test.skip(isMobile);
  const base = prototypeTermData.entries.find(({ id }) => id === "intro")!;
  const lecture = { ...base, id: "class", day: 2 };
  const practical = { ...base, id: "test-exam", mode: "exam" as const, day: 2, date: "2026-11-25", proctor: lecture.instructor };
  expect(scheduleConflicts(practical, [lecture])).toEqual([]);
  expect(scheduleConflicts(lecture, [practical])).toEqual([]);
  expect(scheduleConflicts(lecture, [{ ...lecture, id: "another-class" }]).map(({ resource }) => resource))
    .toEqual(expect.arrayContaining(["room", "section", "instructor"]));
  expect(scheduleConflicts(practical, [{ ...practical, id: "another-exam" }]).map(({ resource }) => resource))
    .toEqual(expect.arrayContaining(["room", "section", "proctor"]));
  expect(scheduleConflicts(practical, [{ ...practical, id: "next-week", date: "2026-12-02" }])).toEqual([]);
});

test("only started lecture and lab groups require all their parts to be placed", ({ isMobile }) => {
  test.skip(isMobile);
  const lecture = prototypeTermData.cards.find(({ id }) => id === "programming-1a")!;
  const savedLab = prototypeTermData.cards.find(({ lab }) => lab?.lectureId === lecture.id)!;
  const lab = { ...savedLab, componentId: "lab-component", parts: [90, 90] };
  const cards = [{ ...lecture, requiredLabComponentIds: ["lab-component"] }, lab];
  const base = prototypeTermData.entries[0];
  const lecturePlacement = { ...base, id: "lecture-part-1", cardId: lecture.id, part: 0 };
  const first = { ...base, id: "lab-part-1", cardId: lab.id, part: 0 };
  const second = { ...first, id: "lab-part-2", part: 1 };
  expect(requiredLabPlacementIssues(cards, [])).toEqual([]);
  expect(requiredLabPlacementIssues(cards, [lecturePlacement])).toEqual([expect.objectContaining({ group: lab.label, parts: [1, 2] })]);
  expect(requiredLabPlacementIssues(cards, [first, second])).toEqual([expect.objectContaining({ group: "Lecture", parts: [1] })]);
  expect(requiredLabPlacementIssues(cards, [lecturePlacement, first])).toEqual([expect.objectContaining({ group: lab.label, parts: [2] })]);
  expect(requiredLabPlacementIssues(cards, [lecturePlacement, first, second])).toEqual([]);
});
