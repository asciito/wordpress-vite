/**
 * Pure helpers of the plugin: no Vite server needed, so they are easy to test.
 */

import fs from "node:fs";
import path from "node:path";
import { loadEnv } from "vite";

/** Settings read from the environment and from .env files. */
export interface Environment {
  /** The WordPress site (APP_URL). */
  siteUrl: URL | null;
  /** Fixed port of the dev server (VITE_PORT). */
  port: number | null;
  /** Certificate key (VITE_DEV_SERVER_KEY). */
  tlsKeyPath: string | undefined;
  /** Certificate file (VITE_DEV_SERVER_CERT). */
  tlsCertPath: string | undefined;
}

/** Values shown on the dev server's info page. */
export interface PageValues {
  siteUrl: string | undefined;
  devServerUrl: string | undefined;
  buildDir: string;
}

// Characters that make a path a glob pattern.
const GLOB_CHARACTERS = /[*?[{]/;

/**
 * Expands glob patterns into the files they match, relative to the project root.
 *
 * - Plain paths are kept as they are, so a missing file still fails loudly.
 * - Matches outside the root are dropped: a pattern never pulls in foreign files.
 * - The result has no duplicates and is sorted, so every build is the same.
 */
export function resolveInput(input: string | string[], root: string): string[] {
  const files = [input].flat().flatMap((entry) => {
    if (!GLOB_CHARACTERS.test(entry)) return [entry];

    return fs
      .globSync(entry, { cwd: root })
      .filter((file) => isInside(root, path.resolve(root, file)))
      .map((file) => file.split(path.sep).join("/"));
  });

  return [...new Set(files)].sort((a, b) => a.localeCompare(b));
}

/**
 * Whether a file is inside a folder (and is not the folder itself).
 */
export function isInside(folder: string, file: string): boolean {
  const relative = path.relative(folder, file);

  return relative !== "" && !relative.startsWith("..") && !path.isAbsolute(relative);
}

/**
 * Reads the plugin's settings from the environment and from .env files.
 */
export function readEnvironment(mode: string, envDir: string): Environment {
  const env = loadEnv(mode, envDir, "");
  const tlsKeyPath = env.VITE_DEV_SERVER_KEY || undefined;
  const tlsCertPath = env.VITE_DEV_SERVER_CERT || undefined;

  if (Boolean(tlsKeyPath) !== Boolean(tlsCertPath)) {
    throw new Error(
      "[wordpress-vite] To use HTTPS, set both VITE_DEV_SERVER_KEY and VITE_DEV_SERVER_CERT.",
    );
  }

  return {
    siteUrl: env.APP_URL ? parseSiteUrl(env.APP_URL) : null,
    port: env.VITE_PORT ? parsePort(env.VITE_PORT) : null,
    tlsKeyPath,
    tlsCertPath,
  };
}

function parseSiteUrl(value: string): URL {
  const url = URL.canParse(value) ? new URL(value) : null;

  if (!url || !["http:", "https:"].includes(url.protocol)) {
    throw new Error(`[wordpress-vite] APP_URL must be an http(s) URL, got "${value}".`);
  }

  return url;
}

function parsePort(value: string): number {
  const port = Number(value);

  if (!Number.isInteger(port) || port < 1 || port > 65535) {
    throw new Error(`[wordpress-vite] VITE_PORT must be a port number, got "${value}".`);
  }

  return port;
}

/**
 * Fills the info page template. Every value is escaped: they come from .env files.
 */
export function renderDevServerPage(template: string, values: PageValues): string {
  const siteLink = values.siteUrl
    ? `<a href="${escapeHtml(values.siteUrl)}">${escapeHtml(values.siteUrl)}</a>`
    : "Not set: define <code>APP_URL</code>";

  return template
    .replaceAll("{{ APP_URL }}", () => siteLink)
    .replaceAll("{{ DEV_URL }}", () => escapeHtml(values.devServerUrl ?? ""))
    .replaceAll("{{ BUILD_DIR }}", () => escapeHtml(values.buildDir));
}

export function escapeHtml(text: string): string {
  return text.replace(/[&<>"']/g, (character) => `&#${character.charCodeAt(0)};`);
}
