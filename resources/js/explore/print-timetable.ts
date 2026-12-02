import { entryVenue } from "./class-schedule/external-schedule";
import { assessmentWeekDates, dayOfWeek, scheduleStarts, weekDays, type PreviewEntry } from "./preview-schedule";

const columnDate = new Intl.DateTimeFormat("en-PH", { month: "short", day: "numeric", timeZone: "UTC" });

export function printGrid(entries: PreviewEntry[], week: string) {
  const dates = week && assessmentWeekDates(week);
  const details: PreviewEntry[] = [];
  const days = weekDays.map((name, index) => {
    const meetings = entries.filter(entry => (entry.mode === "exam" && entry.date ? dayOfWeek(entry.date) : entry.day) === index)
      .sort((a, b) => a.start - b.start || a.end - b.end || a.id.localeCompare(b.id));
    // A base section can include simultaneous lab groups. Give each its own column within the day.
    const lanes: PreviewEntry[][] = [[]];
    for (const entry of meetings) {
      const free = lanes.find(lane => !lane.length || lane[lane.length - 1].end <= entry.start);
      if (free) free.push(entry);
      else lanes.push([entry]);
    }
    return { name, date: dates ? columnDate.format(dates[index]) : "", weekend: index >= 5, lanes };
  });

  const rows = scheduleStarts.map(hour => ({
    hour,
    cells: days.flatMap((day, index) => day.lanes.flatMap((lane, laneIndex) => {
      const entry = lane.find(item => item.start <= hour && hour < item.end);
      if (entry && entry.start !== hour) return [];
      const span = entry ? Math.round((entry.end - entry.start) * 2) : 1;
      // Keep short or crowded blocks on the time scale; their numbered details follow the grid.
      const compact = entry && (span <= 2 || day.lanes.length > 1 ||
        [entry.subject, entry.section, entryVenue(entry), entry.instructor, entry.proctor]
          .reduce((lines, value) => lines + (value ? Math.ceil(value.length / 19) : 0), 1) > span * 1.7);
      return [{ key: index + "-" + laneIndex, weekend: day.weekend, entry, span, note: compact ? details.push(entry) : 0 }];
    })),
  }));
  return { days, rows, details, columns: 1 + days.reduce((sum, day) => sum + day.lanes.length, 0) };
}
