export type Room = {
  id: string;
  name: string;
  mapLabel?: string[];
  floor: number;
  x: number;
  y: number;
  width: number;
  height: number;
};
export const rooms: Room[] = [
  {
    id: "g1",
    name: "CISC Room 3",
    floor: 0,
    x: 314,
    y: 68,
    width: 303,
    height: 275,
  },
  {
    id: "g2",
    name: "CISC Room 2",
    floor: 0,
    x: 620,
    y: 68,
    width: 287,
    height: 275,
  },
  {
    id: "g3",
    name: "CISC Room 1",
    floor: 0,
    x: 910,
    y: 68,
    width: 297,
    height: 275,
  },
  {
    id: "g4",
    name: "CISC Laboratory 11",
    floor: 0,
    x: 316,
    y: 716,
    width: 300,
    height: 250,
  },
  {
    id: "g5",
    name: "Conference Room",
    mapLabel: ["Conference", "Room"],
    floor: 0,
    x: 52,
    y: 318,
    width: 175,
    height: 403,
  },
  ...[0, 1, 2].map((i) => ({
    id: `s${i + 1}`,
    name: `CISC Laboratory ${26 - i}`,
    floor: 1,
    x: [314, 620, 910][i],
    y: 68,
    width: [303, 287, 297][i],
    height: 275,
  })),
  ...[0, 1, 2].map((i) => ({
    id: `s${i + 4}`,
    name: `CISC Laboratory ${23 - i}`,
    floor: 1,
    x: [314, 620, 910][i],
    y: 716,
    width: [303, 287, 293][i],
    height: 250,
  })),
  {
    id: "s7",
    name: "CISC Training Room",
    mapLabel: ["CISC", "Training", "Room"],
    floor: 1,
    x: 52,
    y: 318,
    width: 175,
    height: 403,
  },
];
