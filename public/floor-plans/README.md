# Floor plan references

The interactive workspace overlays stable room IDs on the [ground-floor](ground-floor.png) and [second-floor](second-floor.png) reference images. These are illustrative references. Verify room boundaries, capacities and door locations against the department's approved building records. See [workspace architecture](../../docs/ARCHITECTURE.md#map-motion-and-offline-behavior).

The [ground-floor](ground-floor-walls.png) and [second-floor](second-floor-walls.png) wall masks use the same 1,536 × 1,024 coordinates as the reference images. Each mask has white pixels with alpha equal to the source alpha multiplied by an inverse Rec. 709 luminance ramp. The ramp is opaque at luma 0.12 or below and clear at 0.55 or above. The SVG tints the walls through the mask. The original image provides a faint interior wash.

## Historical annotations

- Green check: schedulable classroom or laboratory.
- Red X: room not dedicated to classes; not schedulable in the classroom workflow.
- Purple X: staircase; never a schedulable room.
- Unmarked corridors, central ramp or courtyard, and service areas must not become schedulable rooms by inference.

On the ground floor, the top rooms from left to right are CISC Room 3, CISC Room 2, and CISC Room 1. The bottom-left room is CISC Laboratory 11. The projecting room on the left is Conference Room (`g5`). The large bottom-middle area is the faculty office. The three small rooms in the bottom band open downward into the gray area.

Second floor: top rooms are CISC Laboratories 26, 25 and 24 from left to right; bottom labs are CISC Laboratories 23, 22 and 21 from left to right. The left projecting room is the CISC Training Room. It does not have the first floor's three small bottom-band rooms.

The map uses `g1` for CISC Room 3, `g2` for CISC Room 2, `g3` for CISC Room 1, `g4` for CISC Laboratory 11, and `g5` for Conference Room. The IDs `s1` through `s6` represent CISC Laboratories 26 through 21. The CISC Training Room is `s7`. [Room definitions](../../lib/rooms.ts)

The Conference Room's earlier planning figure was 25 people. Confirm the official capacity against approved building records before reusing it. [Historical Conference Room migration](../../supabase/migrations/20261118093000_conference_room.sql)

Both floors have four marked stair zones, at the upper and lower ends of the left and right circulation paths. The interactive implementation should share a common coordinate system across floors, with doors and room selection regions represented separately from the raster reference.
