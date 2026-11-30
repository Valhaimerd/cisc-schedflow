import type { PreviewTerm, TermDateBounds } from "./academic-terms";
import { mondayOf, shiftDate, weekDays } from "./preview-schedule";

// Approximate midterm and finals dates from CMU calendars, used only for navigation.
const examDates = { 1: ["09-30", "12-08"], 2: ["03-10", "05-10"], 3: ["06-28", "07-19"] } as const;

export function dateWithinTerm(date: string, { startsOn, endsOn }: TermDateBounds) {
  return date < startsOn ? startsOn : date > endsOn ? endsOn : date;
}

export function suggestedExamDate({ year, semester }: PreviewTerm, bounds: TermDateBounds) {
  const calendarYear = semester === 1 ? year : year + 1;
  const [midterm, finals] = examDates[semester].map((date) => dateWithinTerm(`${calendarYear}-${date}`, bounds));
  const now = Date.now();
  return Math.abs(Date.parse(midterm) - now) <= Math.abs(Date.parse(finals) - now) ? midterm : finals;
}

export function weekOverlapsTerm(week: string, { startsOn, endsOn }: TermDateBounds) {
  return !!week && week >= mondayOf(startsOn) && week <= endsOn;
}

export function adjacentExamWeek(week: string | null, direction: -1 | 1, bounds: TermDateBounds) {
  const next = week && shiftDate(week, direction * weekDays.length);
  return next && weekOverlapsTerm(next, bounds) ? next : "";
}
