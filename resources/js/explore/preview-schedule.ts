import { rooms } from "../../../lib/rooms";

export type TimetableMode = "schedule" | "exam";
export type EditorTimetableView = "room" | "section" | "faculty";
export type EditorScheduleScope = EditorTimetableView | "external";
export const assessmentTypes = ["Exam", "Practical", "Quiz", "Removal exam"] as const;
export type AssessmentType = typeof assessmentTypes[number];
export const assessmentDurations = [
  { minutes: 60, label: "1:00" }, { minutes: 90, label: "1:30" }, { minutes: 120, label: "2:00" },
  { minutes: 150, label: "2:30" }, { minutes: 180, label: "3:00" },
];
export type ExamVenue = { id: string; name: string };

export type PreviewEntry = {
  id: string;
  cardId?: string;
  source?: "partner";
  externalStatus?: "confirmed";
  mode: TimetableMode;
  roomId: string;
  roomLabel?: string;
  subject: string;
  subjectId?: string;
  sectionId?: string;
  componentId?: string;
  externalSubject?: true;
  label: string;
  instructor: string;
  instructorId?: string;
  section: string;
  lab?: LabGroup;
  assessmentType?: AssessmentType;
  date?: string;
  proctor?: string;
  proctorId?: string;
  students: number | null;
  day: number;
  start: number;
  end: number;
};

export type LabGroup = { lectureId: string; baseSection: string; groupId?: string };

export type PreviewCard = Pick<PreviewEntry, "id" | "mode" | "subject" | "subjectId" | "sectionId" | "componentId" | "externalSubject" | "label" | "instructor" | "section" | "lab" | "assessmentType" | "proctor"> & {
  parts: number[];
  students: number | null;
  fixed?: true;
  components?: CardComponents;
  examVenue?: ExamVenue;
  examSubject?: string;
  assessmentCatalogFields?: ("section" | "subject" | "proctor")[];
  manualFields?: ("faculty" | "subject" | "section" | "proctor")[];
  roomId?: string;
  externalVenue?: { id: string; name: string };
  typedSubject?: boolean;
  standardTemplate?: true;
  requiredLabComponentIds?: readonly string[];
};

export type CardSaveResult = { ok: true } | { ok: false; reason: string };

export function belongsToBuiltCard(card: PreviewCard, id: string) {
  return card.id === id || card.lab?.lectureId === id;
}

export type CardComponents = Record<"faculty" | "subject" | "section", string>;
export type CardSelection = { cardId: string; part: number | null };
export type ScheduleSlot = Pick<PreviewEntry, "day" | "start" | "date">;
export type ScheduleDrop = ScheduleSlot & { swapId?: string; venue?: { id: string; name: string } };
export type ScheduledEntry = PreviewEntry & { cardId: string; part: number };

export function totalMinutes(card: PreviewCard) {
  return card.parts.reduce((total, part) => total + part, 0);
}

export function duration(minutes: number) {
  const hours = Math.floor(minutes / 60);
  const remainder = minutes % 60;
  return [hours && `${hours}h`, remainder && `${remainder}m`].filter(Boolean).join(" ");
}

export const weekDays = ["Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday", "Sunday"];
export const scheduleStart = 7;
export const scheduleEnd = 19;
export const scheduleStarts = Array.from({ length: (scheduleEnd - scheduleStart) * 2 }, (_, index) => scheduleStart + index / 2);

export const previewWeekStart = "2026-11-23";
const dayMilliseconds = 86_400_000;
const examDateFormat = new Intl.DateTimeFormat("en-US", { dateStyle: "long", timeZone: "UTC" });

export function shiftDate(date: string, days: number) {
  return new Date(Date.parse(date) + days * dayMilliseconds).toISOString().slice(0, 10);
}

export function dayOfWeek(date: string) {
  return (new Date(date).getUTCDay() + 6) % 7;
}

export function mondayOf(date: string) {
  return shiftDate(date, -dayOfWeek(date));
}

export function assessmentWeekDates(week: string) {
  return weekDays.map((_, day) => new Date(shiftDate(week, day)));
}

export function assessmentDate(entry: Pick<PreviewEntry, "date" | "day">) {
  return entry.date ?? shiftDate(previewWeekStart, entry.day);
}

export function assessmentDateLabel(entry: Pick<PreviewEntry, "date" | "day">) {
  return assessmentDateRangeLabel(assessmentDate(entry));
}

export function assessmentDateRangeLabel(start: string, end?: string | null) {
  return end ? examDateFormat.formatRange(new Date(start), new Date(end)) : examDateFormat.format(new Date(start));
}

export const partnerRooms = [{ id: "science-204", name: "Science Building · Room 204" }];

export function scheduleRoomName(roomId: string) {
  return rooms.find(({ id }) => id === roomId)?.name
    ?? partnerRooms.find(({ id }) => id === roomId)?.name
    ?? roomId;
}

export function timeLabel(hour: number) {
  return `${Math.floor(hour) % 12 || 12}:${Number.isInteger(hour) ? "00" : "30"} ${hour < 12 ? "AM" : "PM"}`;
}

export function timeRange(entry: PreviewEntry) {
  return `${timeLabel(entry.start)}–${timeLabel(entry.end)}`;
}
