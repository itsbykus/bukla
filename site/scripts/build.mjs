// Builds the static pages into dist/ (Task 4 fills this in).
import { mkdirSync } from "node:fs";

mkdirSync(new URL("../dist/", import.meta.url), { recursive: true });
