import { catalog } from "./card-builder-catalog";
import { reusableCurriculum } from "./class-builder";
import { resourceKey, sameResource } from "./class-schedule/external-schedule";
import { totalMinutes, type PreviewCard } from "./preview-schedule";

export const facultyLoadLabels = { lacking: "Underloaded", exceeding: "Overloaded", satisfied: "Loaded" } as const;

export type FacultyLoadTarget = {
  facultyId: string;
  subjects: readonly [minimum: number, maximum: number];
  units: readonly [minimum: number, maximum: number];
  preferredSubjects: string;
  preferredSections: string;
};

export function facultyAssignedLoad(cards: readonly PreviewCard[], facultyId: string) {
  const faculty = catalog.faculty.find(({ id }) => id === facultyId);
  const subjects = new Set<string>();
  const lectures = new Map<string, number>();
  const labs = new Map<string, number>();
  if (!faculty) return { subjects: 0, units: 0 };

  for (const card of cards) {
    if (card.mode !== "schedule") continue;
    const components = card.components;
    if (components?.faculty ? components.faculty !== facultyId : !sameResource(card.instructor, faculty.name)) continue;
    const subjectId = card.subjectId || components?.subject || "";
    const course = !subjectId || subjectId.startsWith("custom:") ? reusableCurriculum.find((item) =>
      sameResource(item.name, card.subject) || resourceKey(item.code).replaceAll(" ", "") === resourceKey(card.label).replaceAll(" ", "")) : undefined;
    const courseId = course?.id ?? (!subjectId.startsWith("custom:") ? subjectId : "");
    if (!courseId || !card.section.trim()) continue;

    subjects.add(courseId);
    const assignments = card.lab ? labs : lectures;
    const key = `${courseId}/${card.lab?.groupId ?? (card.lab ? resourceKey(card.section) : card.sectionId || components?.section || resourceKey(card.section))}`;
    assignments.set(key, Math.max(assignments.get(key) ?? 0, totalMinutes(card)));
  }

  const lectureMinutes = [...lectures.values()].reduce((total, minutes) => total + minutes, 0);
  const labMinutes = [...labs.values()].reduce((total, minutes) => total + minutes, 0);
  return { subjects: subjects.size, units: (lectureMinutes * 3 + labMinutes) / 180 };
}
