import { duration, type CardComponents } from "./preview-schedule";

export type CatalogKind = keyof CardComponents;
export type CatalogOrigin = "bsit" | "other";

type CatalogFields = {
  id: string;
  name: string;
  programs: string[];
};

export type CatalogSubject = CatalogFields & {
  kind: "subject"; code: string; minutes: number; units: number; labMinutes?: number; external?: true; department?: string;
  origin?: CatalogOrigin; teachingOwner?: "cisc" | "external"; parentSubjectId?: string; labComponentId?: string; assignedCode?: boolean; custom?: true;
};
export type CatalogSection = CatalogFields & {
  kind: "section"; students: number | null; yearLevel: string; subjectIds: string[];
  year?: number; track?: string; cohort?: number;
};
export type CatalogItem =
  | (CatalogFields & { kind: "faculty"; focus: string })
  | CatalogSubject
  | CatalogSection;

export const catalogSourceLabels = { all: "All", internal: "Internal", external: "External" } as const;
export type CatalogSourceFilter = keyof typeof catalogSourceLabels;
export type CatalogSource = Exclude<CatalogSourceFilter, "all">;

export function catalogItemOrigin(item: CatalogItem): CatalogOrigin | undefined {
  if (item.kind === "faculty") return;
  if (item.kind === "subject" && item.origin) return item.origin;
  return item.programs.includes("BSIT") ? "bsit" : "other";
}

export function isCiscSection({ programs }: Pick<CatalogSection, "programs">) {
  return programs.some((program) => program === "BSIT" || program === "BSIS");
}

export function catalogItemSource(item: CatalogItem): CatalogSource | undefined {
  switch (item.kind) {
    case "faculty": return "internal";
    case "section": return isCiscSection(item) ? "internal" : "external";
    case "subject":
      if (item.custom) return;
      return item.teachingOwner === "external" || item.external ? "external" : "internal";
  }
}

export type CatalogInputMatch =
  | { status: "eligible"; item: CatalogItem }
  | { status: "ambiguous" | "unavailable"; items: CatalogItem[] }
  | { status: "unknown" };

export function resolveCatalogInput(value: string, candidates: readonly CatalogItem[], eligibleIds: ReadonlySet<string>): CatalogInputMatch {
  const key = value.trim().replace(/\s+/g, " ").toLowerCase();
  if (!key) return { status: "unknown" };
  const byCode = candidates.filter((item) => item.kind === "subject"
    && item.code.replace(/\s/g, "").toLowerCase() === key.replace(/\s/g, ""));
  const matches = byCode.length ? byCode : candidates.filter(({ name }) => name.trim().replace(/\s+/g, " ").toLowerCase() === key);
  if (!matches.length) return { status: "unknown" };
  const eligible = [...new Map(matches.filter(({ id }) => eligibleIds.has(id)).map((item) => [item.id, item])).values()];
  if (eligible.length === 1) return { status: "eligible", item: eligible[0] };
  return eligible.length ? { status: "ambiguous", items: eligible } : { status: "unavailable", items: matches };
}

export function studentCount(students: number | null) {
  return students === null ? "—" : `${students} students`;
}

export function subjectInSection(subject: CatalogItem | undefined, section: CatalogItem | undefined) {
  return subject?.kind !== "subject" || section?.kind !== "section" || section.subjectIds.includes(subject.id);
}

export const catalogKinds = ["faculty", "subject", "section"] as const;
export const catalogLabels = { faculty: "Faculty", subject: "Subject", section: "Section" } as const;

export const catalog: Record<CatalogKind, CatalogItem[]> = {
  faculty: [
    { id: "reyes", kind: "faculty", name: "Alex Reyes", programs: ["BSIT"], focus: "Computing fundamentals and interface design" },
    { id: "flores", kind: "faculty", name: "Sam Flores", programs: ["BSIT"], focus: "Programming and web development" },
    { id: "lim", kind: "faculty", name: "Jamie Lim", programs: ["BSIT", "BSIS"], focus: "Data structures and networking" },
    { id: "cruz", kind: "faculty", name: "Morgan Cruz", programs: ["BSIS", "BSIT"], focus: "Information systems and project review" },
  ],
  subject: [
    { id: "it111", kind: "subject", name: "Introduction to Computing", programs: ["BSIT"], code: "IT 111", minutes: 180, units: 3 },
    { id: "it112", kind: "subject", name: "Computer Programming", programs: ["BSIT"], code: "IT 112", minutes: 120, units: 3, labMinutes: 180 },
    { id: "it220", kind: "subject", name: "Data Structures", programs: ["BSIT"], code: "IT 220", minutes: 180, units: 3 },
    { id: "it225", kind: "subject", name: "Computer Networks", programs: ["BSIT"], code: "IT 225", minutes: 120, units: 2 },
    { id: "it223", kind: "subject", name: "Database Management", programs: ["BSIT"], code: "IT 223", minutes: 120, units: 2 },
    { id: "it311", kind: "subject", name: "Web Development", programs: ["BSIT"], code: "IT 311", minutes: 120, units: 3, labMinutes: 180 },
    { id: "it315", kind: "subject", name: "Interface Design", programs: ["BSIT"], code: "IT 315", minutes: 120, units: 2 },
    { id: "it410", kind: "subject", name: "Capstone Project", programs: ["BSIT"], code: "IT 410", minutes: 120, units: 2 },
    { id: "is221", kind: "subject", name: "Information Systems", programs: ["BSIS"], code: "IS 221", minutes: 120, units: 2 },
    { id: "it108", kind: "subject", name: "Spreadsheet Automation", programs: ["BSIT"], code: "IT 108", minutes: 90, units: 1.5 },
    { id: "sci115", kind: "subject", name: "Computing for Scientists", programs: ["BSIT"], code: "SCI 115", minutes: 90, units: 1.5 },
  ],
  section: [
    { id: "bsit1a", kind: "section", name: "BSIT 1A", programs: ["BSIT"], students: 28, yearLevel: "First year", subjectIds: ["it111", "it112"] },
    { id: "bsit1b", kind: "section", name: "BSIT 1B", programs: ["BSIT"], students: 26, yearLevel: "First year", subjectIds: ["it111", "it112"] },
    { id: "bsit2a", kind: "section", name: "BSIT 2A", programs: ["BSIT"], students: 30, yearLevel: "Second year", subjectIds: ["it220", "it225"] },
    { id: "bsit2b", kind: "section", name: "BSIT 2B", programs: ["BSIT"], students: 27, yearLevel: "Second year", subjectIds: ["it223"] },
    { id: "bsit3a", kind: "section", name: "BSIT 3A", programs: ["BSIT"], students: 25, yearLevel: "Third year", subjectIds: ["it311"] },
    { id: "bsit3b", kind: "section", name: "BSIT 3B", programs: ["BSIT"], students: 26, yearLevel: "Third year", subjectIds: ["it315"] },
    { id: "bsit4b", kind: "section", name: "BSIT 4B", programs: ["BSIT"], students: 18, yearLevel: "Fourth year", subjectIds: ["it410"] },
    { id: "bsis2a", kind: "section", name: "BSIS 2A", programs: ["BSIS"], students: 24, yearLevel: "Second year", subjectIds: ["is221"] },
  ],
};

export function catalogSummary(item: CatalogItem) {
  switch (item.kind) {
    case "faculty": return item.focus;
    case "subject": return (item.labMinutes
      ? `${item.code} · ${duration(item.minutes)} lecture · ${duration(item.labMinutes)} per lab`
      : `${item.code} · ${duration(item.minutes)}`) + (item.external ? " · External subject" : "");
    case "section": return `${item.yearLevel} · ${studentCount(item.students)}`;
  }
}

export function catalogDetails(item: CatalogItem): [string, string][] {
  const program: [string, string] = ["Program", item.programs.join(", ")];
  switch (item.kind) {
    case "faculty": return [program, ["Teaching focus", item.focus]];
    case "subject": {
      const durations: [string, string][] = item.labMinutes
        ? [["Lecture", duration(item.minutes)], ["Per lab", duration(item.labMinutes)]]
        : [["Duration", duration(item.minutes)]];
      const rows: [string, string][] = [...(item.programs.length ? [program] : []), ["Subject code", item.code], ["Units", String(item.units)], ...durations];
      if (item.external) rows.push(["Source", "External subject"]);
      if (item.department) rows.push(["Offering department", item.department]);
      return rows;
    }
    case "section": return [program, ["Year level", item.yearLevel], ["Students", item.students === null ? "—" : String(item.students)]];
  }
}
