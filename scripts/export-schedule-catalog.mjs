import { readFile, writeFile } from "node:fs/promises";
import { rolldown } from "rolldown";

async function load(input) {
  const bundle = await rolldown({ input });
  try {
    const { output } = await bundle.generate({ format: "esm" });
    return import(`data:text/javascript;base64,${Buffer.from(output[0].code).toString("base64")}`);
  } finally {
    await bundle.close();
  }
}

const [builder, catalog, map] = await Promise.all([
  load("resources/js/explore/class-builder.ts"),
  load("resources/js/explore/subject-catalog-data.ts"),
  load("lib/rooms.ts"),
]);
const content = JSON.stringify({
  definitions: builder.classSubjectDefinitions,
  rules: catalog.subjectCatalogData.offerings,
  defaults: builder.defaultClassSetup(false),
  rooms: map.rooms.map(({ id, name }) => ({ id, name })),
}, null, 2) + "\n";
const destination = new URL("../resources/scheduling/catalog.json", import.meta.url);
if (process.argv.includes("--check")) {
  if (await readFile(destination, "utf8") !== content) throw new Error("Scheduling catalog is out of date.");
} else {
  await writeFile(destination, content);
}
