export const semesterLabels = { 1: "First semester", 2: "Second semester", 3: "Midyear" } as const;
export type PreviewTerm = { year: number; semester: keyof typeof semesterLabels };
export type TermDateBounds = { startsOn: string; endsOn: string };

const campusCalendar = new Intl.DateTimeFormat("en-US", { timeZone: "Asia/Manila", year: "numeric", month: "numeric" });
const cutoffDate = new Intl.DateTimeFormat("en-US", { timeZone: "UTC", dateStyle: "long" });

export function campusMonth() {
  const parts = campusCalendar.formatToParts(new Date());
  const year = Number(parts.find(({ type }) => type === "year")?.value);
  const month = Number(parts.find(({ type }) => type === "month")?.value);
  return year * 12 + month - 1;
}

export function academicTermAt(month: number): PreviewTerm {
  const year = Math.floor(month / 12);
  const monthInYear = month % 12;
  if (monthInYear >= 7) return { year, semester: 1 };
  return { year: year - 1, semester: monthInYear >= 5 ? 3 : 2 };
}

export function nearbyTerms({ year }: PreviewTerm): PreviewTerm[] {
  return [-1, 0, 1].flatMap((offset) => ([1, 2, 3] as const).map((semester) => ({ year: year + offset, semester })));
}

export function academicYearLabel(year: number) {
  return `${year}–${year + 1}`;
}

export function termOrder({ year, semester }: PreviewTerm) {
  return year * 3 + semester;
}

export function termDateBounds({ year, semester }: PreviewTerm): TermDateBounds {
  if (semester === 1) return { startsOn: `${year}-08-01`, endsOn: `${year}-12-31` };
  if (semester === 2) return { startsOn: `${year + 1}-01-01`, endsOn: `${year + 1}-05-31` };
  return { startsOn: `${year + 1}-06-01`, endsOn: `${year + 1}-07-31` };
}

export function isDateInTerm(date: string, term: number, bounds?: TermDateBounds) {
  const timestamp = Date.parse(date);
  if (!/^\d{4}-\d{2}-\d{2}$/.test(date) || !Number.isFinite(timestamp)
    || new Date(timestamp).toISOString().slice(0, 10) !== date) return false;
  if (bounds) return date >= bounds.startsOn && date <= bounds.endsOn;
  const [year, month] = date.split("-").map(Number);
  return termOrder(academicTermAt(year * 12 + month - 1)) === term;
}

export function termEndMonth({ year, semester }: PreviewTerm) {
  if (semester === 1) return year * 12 + 11;
  return (year + 1) * 12 + (semester === 2 ? 4 : 6);
}

export function termCutoffLabel(month: number) {
  return cutoffDate.format(Date.UTC(Math.floor(month / 12), month % 12 + 1, 0));
}
