import assert from "node:assert/strict";
import test from "node:test";
import { rooms } from "../lib/rooms.ts";

test("both floors retain their room IDs and use valid hit areas", () => {
  assert.deepEqual(
    rooms.filter(({ floor }) => floor === 0).map(({ id }) => id),
    ["g1", "g2", "g3", "g4", "g5"],
  );
  assert.deepEqual(
    rooms.filter(({ floor }) => floor === 1).map(({ id }) => id),
    ["s1", "s2", "s3", "s4", "s5", "s6", "s7"],
  );

  for (const { id, name, x, y, width, height } of rooms) {
    assert.ok(name.trim(), `${id} needs an accessible room name`);
    assert.ok(x >= 0 && y >= 0 && width > 10 && height > 10, `${id} needs a usable hit area`);
    assert.ok(x + width <= 1536 && y + height <= 1024, `${id} must be inside its floor plan`);
  }
});
