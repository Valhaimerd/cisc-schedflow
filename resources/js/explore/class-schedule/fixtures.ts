import { rooms } from "../../../../lib/rooms";
import { partnerRooms, scheduleRoomName } from "../preview-schedule";

const tennisYard = { id: "tennis-yard", name: "Tennis Yard", location: "Campus sports grounds · outside the CISC building" };
export const offMapVenues = [tennisYard, ...partnerRooms.map((room) => ({ ...room, location: "Science Building · outside the CISC building" }))];
export const venueGroups = [
  { label: "Ground floor", venues: rooms.filter(({ floor }) => floor === 0) },
  { label: "Second floor", venues: rooms.filter(({ floor }) => floor === 1) },
];
export const venueName = (id: string) => offMapVenues.find((venue) => venue.id === id)?.name ?? scheduleRoomName(id);
