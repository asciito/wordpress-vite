/**
 * wordpress-vite
 *
 * Connects a WordPress theme or plugin with Vite, the same way laravel-vite-plugin does:
 *
 * - `vite dev`   writes a "hot" file with the dev server URL. While that file
 *                exists, WordPress loads the assets from the dev server (HMR).
 * - `vite build` writes the assets and a manifest to the build folder. Without
 *                the hot file, WordPress loads the assets from that manifest.
 *
 * The PHP side lives in ../src.
 */

import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";
import type { Plugin, ServerOptions, ViteDevServer } from "vite";
import { readEnvironment, renderDevServerPage, resolveInput } from "./support.ts";
import type { Environment, PageValues } from "./support.ts";

const DEFAULT_HOST = "localhost";

// WordPress sites that may load assets from the dev server:
// localhost, 127.0.0.1, *.localhost, *.test and *.local, on any port.
const LOCAL_SITES = /^https?:\/\/(127\.0\.0\.1|([\w.-]+\.)?(localhost|test|local))(:\d+)?$/;

// Inside Docker, changes made on the host are not always noticed,
// so files are checked for changes every few milliseconds instead.
const RUNNING_IN_DOCKER = fs.existsSync("/.dockerenv");
const FILE_CHECK_INTERVAL_MS = 300;

// Page shown when someone opens the dev server URL in the browser.
// The same relative path works from vite/ (source) and from dist/ (build).
const DEV_SERVER_PAGE = fileURLToPath(
  new URL("../resources/dev-server-index.html", import.meta.url),
);

// Global flag, set once the exit handlers are registered (see removeHotFileOnExit).
// A registry symbol, so every copy of this module sees the same flag.
const EXIT_HANDLERS_FLAG = Symbol.for("wordpress-vite.exit-handlers");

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
export default function wordpress({
  input,
  host,
  hotFile = "hot",
  buildDir = "dist",
}: PluginOptions): Plugin {
  if (!input || input.length === 0) {
    throw new Error('[wordpress-vite] The "input" option is required.');
  }

  let hotFilePath: string;
  let devServerHost: string;
  let devServerUrl: string | undefined;
  let siteUrl: string | undefined;

  return {
    name: "wordpress-vite",

    config(userConfig, { command, mode }) {
      const root = path.resolve(userConfig.root ?? process.cwd());
      const env = readEnvironment(mode, userConfig.envDir || root);

      devServerHost = host ?? env.siteUrl?.hostname ?? DEFAULT_HOST;
      siteUrl = env.siteUrl?.href;

      return {
        // Relative paths, so the built files work under any theme or plugin URL.
        base: command === "build" ? "./" : "/",
        publicDir: false,
        build: {
          manifest: true,
          outDir: buildDir,
          rollupOptions: { input: resolveInput(input, root) },
        },
        server: buildServerOptions({ env, devServerHost, isDevServer: command === "serve" }),
      };
    },

    configResolved(config) {
      hotFilePath = path.resolve(config.root, hotFile);
    },

    configureServer(server) {
      const removeHotFile = () => fs.rmSync(hotFilePath, { force: true });

      server.httpServer?.once("listening", () => {
        const url = resolveDevServerUrl(server, devServerHost);
        devServerUrl = url;

        // Makes url() references in CSS point to the dev server, not to WordPress.
        server.config.server.origin = url;

        fs.mkdirSync(path.dirname(hotFilePath), { recursive: true });
        fs.writeFileSync(hotFilePath, url);
        server.config.logger.info(`  ➜  WordPress hot file: ${url}`);
      });

      server.httpServer?.once("close", removeHotFile);
      removeHotFileOnExit(removeHotFile);
      reloadOnPhpChange(server);

      // Returning a function makes Vite add this page after its own handlers.
      return () => serveDevServerPage(server, () => ({ siteUrl, devServerUrl, buildDir }));
    },
  };
}

/**
 * Dev server settings: who may load the assets, port, Docker and HTTPS.
 */
function buildServerOptions({
  env,
  devServerHost,
  isDevServer,
}: {
  env: Environment;
  devServerHost: string;
  isDevServer: boolean;
}): ServerOptions {
  const server: ServerOptions = {
    // Only local sites and APP_URL may read the assets from another origin.
    cors: { origin: env.siteUrl ? [LOCAL_SITES, env.siteUrl.origin] : LOCAL_SITES },
    allowedHosts: [devServerHost],
  };

  // A fixed port: if it is taken, fail instead of silently picking another one,
  // because the browser (and Docker) expect exactly this port.
  if (env.port) {
    server.port = env.port;
    server.strictPort = true;
  }

  // In Docker, listen on every network interface so the host can reach the server.
  if (RUNNING_IN_DOCKER) {
    server.host = "0.0.0.0";
    server.watch = { usePolling: true, interval: FILE_CHECK_INTERVAL_MS };
  }

  if (isDevServer && env.tlsKeyPath && env.tlsCertPath) {
    server.https = {
      key: readCertificateFile(env.tlsKeyPath, "VITE_DEV_SERVER_KEY"),
      cert: readCertificateFile(env.tlsCertPath, "VITE_DEV_SERVER_CERT"),
    };
  }

  return server;
}

function readCertificateFile(filePath: string, variableName: string): Buffer {
  if (!fs.existsSync(filePath)) {
    throw new Error(`[wordpress-vite] ${variableName} points to a missing file: ${filePath}`);
  }

  return fs.readFileSync(filePath);
}

/**
 * The URL the browser uses to reach the dev server, e.g. https://blog.localhost:5173.
 */
function resolveDevServerUrl(server: ViteDevServer, host: string): string {
  const protocol = server.config.server.https ? "https" : "http";
  const address = server.httpServer?.address();

  // Called once the server listens, so this only fails on a pipe or socket path.
  if (!address || typeof address === "string") {
    throw new Error("[wordpress-vite] The dev server is not listening on a port.");
  }

  return `${protocol}://${host}:${address.port}`;
}

/**
 * Deletes the hot file when the process ends, so WordPress goes back to the build.
 *
 * Vite runs the plugin again every time the config changes, so a global flag
 * makes sure the handlers are only registered once.
 */
function removeHotFileOnExit(removeHotFile: () => void): void {
  const flags = globalThis as Record<symbol, boolean | undefined>;

  if (flags[EXIT_HANDLERS_FLAG]) return;
  flags[EXIT_HANDLERS_FLAG] = true;

  process.once("exit", removeHotFile);
  process.once("SIGINT", () => process.exit());
  process.once("SIGTERM", () => process.exit());
}

/**
 * PHP templates are not part of Vite's module graph: reload the whole page.
 */
function reloadOnPhpChange(server: ViteDevServer): void {
  server.watcher.on("change", (file) => {
    if (file.endsWith(".php")) {
      server.ws.send({ type: "full-reload" });
    }
  });
}

/**
 * Shows an info page at the dev server's root, instead of an empty response.
 *
 * Vite rewrites "/" to "/index.html" before this handler runs.
 */
function serveDevServerPage(server: ViteDevServer, getValues: () => PageValues): void {
  server.middlewares.use((request, response, next) => {
    if (request.url !== "/index.html") return next();

    // 404: the dev server only serves assets, the real site is WordPress.
    response.statusCode = 404;
    response.setHeader("Content-Type", "text/html; charset=utf-8");
    response.end(renderDevServerPage(fs.readFileSync(DEV_SERVER_PAGE, "utf8"), getValues()));
  });
}
