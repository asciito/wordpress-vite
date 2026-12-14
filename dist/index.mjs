import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { loadEnv } from "vite";
// vite/support.ts
/**
* Pure helpers of the plugin: no Vite server needed, so they are easy to test.
*/
const GLOB_CHARACTERS = /[*?[{]/;
/**
* Expands glob patterns into the files they match, relative to the project root.
*
* - Plain paths are kept as they are, so a missing file still fails loudly.
* - Matches outside the root are dropped: a pattern never pulls in foreign files.
* - The result has no duplicates and is sorted, so every build is the same.
*/
function resolveInput(input, root) {
	const files = [input].flat().flatMap((entry) => {
		if (!GLOB_CHARACTERS.test(entry)) return [entry];
		return fs.globSync(entry, { cwd: root }).filter((file) => isInside(root, path.resolve(root, file))).map((file) => file.split(path.sep).join("/"));
	});
	return [...new Set(files)].sort((a, b) => a.localeCompare(b));
}
/**
* Whether a file is inside a folder (and is not the folder itself).
*/
function isInside(folder, file) {
	const relative = path.relative(folder, file);
	return relative !== "" && !relative.startsWith("..") && !path.isAbsolute(relative);
}
/**
* Reads the plugin's settings from the environment and from .env files.
*/
function readEnvironment(mode, envDir) {
	const env = loadEnv(mode, envDir, "");
	const tlsKeyPath = env.VITE_DEV_SERVER_KEY || void 0;
	const tlsCertPath = env.VITE_DEV_SERVER_CERT || void 0;
	if (Boolean(tlsKeyPath) !== Boolean(tlsCertPath)) throw new Error("[wordpress-vite] To use HTTPS, set both VITE_DEV_SERVER_KEY and VITE_DEV_SERVER_CERT.");
	return {
		siteUrl: env.APP_URL ? parseSiteUrl(env.APP_URL) : null,
		port: env.VITE_PORT ? parsePort(env.VITE_PORT) : null,
		tlsKeyPath,
		tlsCertPath
	};
}
function parseSiteUrl(value) {
	const url = URL.canParse(value) ? new URL(value) : null;
	if (!url || !["http:", "https:"].includes(url.protocol)) throw new Error(`[wordpress-vite] APP_URL must be an http(s) URL, got "${value}".`);
	return url;
}
function parsePort(value) {
	const port = Number(value);
	if (!Number.isInteger(port) || port < 1 || port > 65535) throw new Error(`[wordpress-vite] VITE_PORT must be a port number, got "${value}".`);
	return port;
}
/**
* Fills the info page template. Every value is escaped: they come from .env files.
*/
function renderDevServerPage(template, values) {
	const siteLink = values.siteUrl ? `<a href="${escapeHtml(values.siteUrl)}">${escapeHtml(values.siteUrl)}</a>` : "Not set: define <code>APP_URL</code>";
	return template.replaceAll("{{ APP_URL }}", () => siteLink).replaceAll("{{ DEV_URL }}", () => escapeHtml(values.devServerUrl ?? "")).replaceAll("{{ BUILD_DIR }}", () => escapeHtml(values.buildDir));
}
function escapeHtml(text) {
	return text.replace(/[&<>"']/g, (character) => `&#${character.charCodeAt(0)};`);
}
// vite/index.ts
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
const DEFAULT_HOST = "localhost";
const LOCAL_SITES = /^https?:\/\/(127\.0\.0\.1|([\w.-]+\.)?(localhost|test|local))(:\d+)?$/;
const RUNNING_IN_DOCKER = fs.existsSync("/.dockerenv");
const FILE_CHECK_INTERVAL_MS = 300;
const DEV_SERVER_PAGE = fileURLToPath(new URL("../resources/dev-server-index.html", import.meta.url));
const EXIT_HANDLERS_FLAG = Symbol.for("wordpress-vite.exit-handlers");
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
function wordpress({ input, host, hotFile = "hot", buildDir = "dist" }) {
	if (!input || input.length === 0) throw new Error("[wordpress-vite] The \"input\" option is required.");
	let hotFilePath;
	let devServerHost;
	let devServerUrl;
	let siteUrl;
	return {
		name: "wordpress-vite",
		config(userConfig, { command, mode }) {
			const root = path.resolve(userConfig.root ?? process.cwd());
			const env = readEnvironment(mode, userConfig.envDir || root);
			devServerHost = host ?? env.siteUrl?.hostname ?? DEFAULT_HOST;
			siteUrl = env.siteUrl?.href;
			return {
				base: command === "build" ? "./" : "/",
				publicDir: false,
				build: {
					manifest: true,
					outDir: buildDir,
					rollupOptions: { input: resolveInput(input, root) }
				},
				server: buildServerOptions({
					env,
					devServerHost,
					isDevServer: command === "serve"
				})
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
				server.config.server.origin = url;
				fs.mkdirSync(path.dirname(hotFilePath), { recursive: true });
				fs.writeFileSync(hotFilePath, url);
				server.config.logger.info(`  ➜  WordPress hot file: ${url}`);
			});
			server.httpServer?.once("close", removeHotFile);
			removeHotFileOnExit(removeHotFile);
			reloadOnPhpChange(server);
			return () => serveDevServerPage(server, () => ({
				siteUrl,
				devServerUrl,
				buildDir
			}));
		}
	};
}
/**
* Dev server settings: who may load the assets, port, Docker and HTTPS.
*/
function buildServerOptions({ env, devServerHost, isDevServer }) {
	const server = {
		cors: { origin: env.siteUrl ? [LOCAL_SITES, env.siteUrl.origin] : LOCAL_SITES },
		allowedHosts: [devServerHost]
	};
	if (env.port) {
		server.port = env.port;
		server.strictPort = true;
	}
	if (RUNNING_IN_DOCKER) {
		server.host = "0.0.0.0";
		server.watch = {
			usePolling: true,
			interval: FILE_CHECK_INTERVAL_MS
		};
	}
	if (isDevServer && env.tlsKeyPath && env.tlsCertPath) server.https = {
		key: readCertificateFile(env.tlsKeyPath, "VITE_DEV_SERVER_KEY"),
		cert: readCertificateFile(env.tlsCertPath, "VITE_DEV_SERVER_CERT")
	};
	return server;
}
function readCertificateFile(filePath, variableName) {
	if (!fs.existsSync(filePath)) throw new Error(`[wordpress-vite] ${variableName} points to a missing file: ${filePath}`);
	return fs.readFileSync(filePath);
}
/**
* The URL the browser uses to reach the dev server, e.g. https://blog.localhost:5173.
*/
function resolveDevServerUrl(server, host) {
	const protocol = server.config.server.https ? "https" : "http";
	const address = server.httpServer?.address();
	if (!address || typeof address === "string") throw new Error("[wordpress-vite] The dev server is not listening on a port.");
	return `${protocol}://${host}:${address.port}`;
}
/**
* Deletes the hot file when the process ends, so WordPress goes back to the build.
*
* Vite runs the plugin again every time the config changes, so a global flag
* makes sure the handlers are only registered once.
*/
function removeHotFileOnExit(removeHotFile) {
	const flags = globalThis;
	if (flags[EXIT_HANDLERS_FLAG]) return;
	flags[EXIT_HANDLERS_FLAG] = true;
	process.once("exit", removeHotFile);
	process.once("SIGINT", () => process.exit());
	process.once("SIGTERM", () => process.exit());
}
/**
* PHP templates are not part of Vite's module graph: reload the whole page.
*/
function reloadOnPhpChange(server) {
	server.watcher.on("change", (file) => {
		if (file.endsWith(".php")) server.ws.send({ type: "full-reload" });
	});
}
/**
* Shows an info page at the dev server's root, instead of an empty response.
*
* Vite rewrites "/" to "/index.html" before this handler runs.
*/
function serveDevServerPage(server, getValues) {
	server.middlewares.use((request, response, next) => {
		if (request.url !== "/index.html") return next();
		response.statusCode = 404;
		response.setHeader("Content-Type", "text/html; charset=utf-8");
		response.end(renderDevServerPage(fs.readFileSync(DEV_SERVER_PAGE, "utf8"), getValues()));
	});
}
export { wordpress as default };
