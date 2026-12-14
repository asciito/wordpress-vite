import { Plugin } from "vite";
export interface PluginOptions {
  /** Files to bundle, or glob patterns, e.g. ["assets/css/*.css", "assets/js/app.js"]. */
  input: string | string[];
  /** Host written to the hot file. Default: the host of APP_URL, or "localhost". */
  host?: string;
  /** Where to write the hot file: relative to the project root, or absolute. Default: "hot". */
  hotFile?: string;
  /** Where to write the build, relative to the project root. Default: "dist". */
  buildDir?: string;
}
/**
 * Vite plugin for WordPress themes and plugins.
 *
 * It reads these variables from the environment or from a .env file
 * (the same names laravel-vite-plugin uses):
 *
 * | Variable               | What it does                                           |
 * | ---------------------- | ------------------------------------------------------ |
 * | APP_URL                | URL of the WordPress site. Its host goes to the hot    |
 * |                        | file, and the site is allowed to load the assets.      |
 * | VITE_PORT              | Fixed port for the dev server.                         |
 * | VITE_DEV_SERVER_KEY    | Certificate key. Together with the certificate below,  |
 * | VITE_DEV_SERVER_CERT   | the dev server runs on HTTPS.                          |
 */
export default function wordpress({ input, host, hotFile, buildDir }: PluginOptions): Plugin;