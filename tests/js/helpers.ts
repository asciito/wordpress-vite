import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

const TEMPORARY_ROOT = fileURLToPath(new URL("./.tmp", import.meta.url));

// Projects created by the current test file. Test files run at the same time,
// each with its own copy of this module, so each one only cleans up after itself.
const projects: string[] = [];

/**
 * Creates a throwaway project folder with the given files, and returns its path.
 *
 * @param files File contents by relative path, e.g. { "assets/js/app.js": "..." }.
 */
export function createProject(files: Record<string, string>): string {
  fs.mkdirSync(TEMPORARY_ROOT, { recursive: true });

  const root = fs.mkdtempSync(path.join(TEMPORARY_ROOT, "project-"));
  projects.push(root);

  for (const [file, contents] of Object.entries(files)) {
    fs.mkdirSync(path.dirname(path.join(root, file)), { recursive: true });
    fs.writeFileSync(path.join(root, file), contents);
  }

  return root;
}

/**
 * Deletes the projects the current test file created.
 */
export function removeProjects(): void {
  for (const root of projects.splice(0)) {
    fs.rmSync(root, { recursive: true, force: true });
  }
}
