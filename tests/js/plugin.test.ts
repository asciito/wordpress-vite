import fs from "node:fs";
import path from "node:path";
import { build, createServer } from "vite";
import type { ViteDevServer } from "vite";
import { afterAll, afterEach, describe, expect, test } from "vite-plus/test";
import wordpress from "../../vite/index.ts";
import { createProject, removeProjects } from "./helpers.ts";

afterAll(removeProjects);

const FILES = {
  "assets/css/theme.css": "body { color: black; }",
  "assets/css/prose.css": "p { margin: 0; }",
  "assets/js/app.js": 'import "./app.css";\nconsole.log("app");',
  "assets/js/app.css": ".app { display: block; }",
  "index.php": "<?php // WordPress loads this, not Vite.",
};

type ManifestChunk = { file: string; css?: string[]; isEntry?: boolean };

function readManifest(root: string, buildDir = "dist"): Record<string, ManifestChunk> {
  const file = path.join(root, buildDir, ".vite/manifest.json");

  return JSON.parse(fs.readFileSync(file, "utf8")) as Record<string, ManifestChunk>;
}

describe("options", () => {
  test("needs an input", () => {
    // @ts-expect-error The option is required.
    expect(() => wordpress({})).toThrow('"input" option is required');
    expect(() => wordpress({ input: [] })).toThrow('"input" option is required');
  });
});

describe("vite build", () => {
  test("writes the assets and a manifest to dist/", async () => {
    const root = createProject(FILES);

    await build({
      root,
      configFile: false,
      logLevel: "silent",
      plugins: [wordpress({ input: ["assets/css/*.css", "assets/js/app.js"] })],
    });

    const manifest = readManifest(root);

    expect(Object.keys(manifest).sort()).toEqual([
      "assets/css/prose.css",
      "assets/css/theme.css",
      "assets/js/app.js",
    ]);

    // Every file the manifest names exists, with a hash in its name.
    for (const chunk of Object.values(manifest)) {
      expect(chunk.isEntry).toBe(true);
      expect(chunk.file).toMatch(/^assets\/[\w-]+-[\w-]{8}\.(css|js)$/);
      expect(fs.existsSync(path.join(root, "dist", chunk.file))).toBe(true);
    }

    // CSS imported from JavaScript is listed next to its entry.
    expect(manifest["assets/js/app.js"]?.css).toHaveLength(1);
  });

  test("never copies PHP files into the build", async () => {
    const root = createProject(FILES);

    await build({
      root,
      configFile: false,
      logLevel: "silent",
      plugins: [wordpress({ input: "assets/js/app.js" })],
    });

    const files = fs.readdirSync(path.join(root, "dist"), { recursive: true }) as string[];

    expect(files.filter((file) => file.endsWith(".php"))).toEqual([]);
  });

  test("writes to another build folder", async () => {
    const root = createProject(FILES);

    await build({
      root,
      configFile: false,
      logLevel: "silent",
      plugins: [wordpress({ input: "assets/css/theme.css", buildDir: "build" })],
    });

    expect(Object.keys(readManifest(root, "build"))).toEqual(["assets/css/theme.css"]);
    expect(fs.existsSync(path.join(root, "dist"))).toBe(false);
  });
});

describe("vite dev", () => {
  let server: ViteDevServer | undefined;

  afterEach(async () => {
    await server?.close();
    server = undefined;
  });

  async function start(root: string, options: { hotFile?: string } = {}): Promise<string> {
    server = await createServer({
      root,
      configFile: false,
      logLevel: "silent",
      // Port 0: the system picks a free one, so tests never clash.
      server: { port: 0, host: "127.0.0.1" },
      plugins: [wordpress({ input: "assets/js/app.js", host: "127.0.0.1", ...options })],
    });

    await server.listen();

    const address = server.httpServer?.address();

    if (!address || typeof address === "string") throw new Error("No port.");

    return `http://127.0.0.1:${address.port}`;
  }

  test("writes the dev server URL to the hot file, and removes it on close", async () => {
    const root = createProject(FILES);
    const url = await start(root);
    const hotFile = path.join(root, "hot");

    expect(fs.readFileSync(hotFile, "utf8")).toBe(url);

    await server?.close();
    server = undefined;

    expect(fs.existsSync(hotFile)).toBe(false);
  });

  test("writes the hot file somewhere else", async () => {
    const root = createProject(FILES);
    const url = await start(root, { hotFile: "storage/vite.hot" });

    expect(fs.readFileSync(path.join(root, "storage/vite.hot"), "utf8")).toBe(url);
    expect(fs.existsSync(path.join(root, "hot"))).toBe(false);
  });

  test("serves the entries and the Vite client", async () => {
    const url = await start(createProject(FILES));

    const entry = await fetch(`${url}/assets/js/app.js`);
    const client = await fetch(`${url}/@vite/client`);

    expect(entry.status).toBe(200);
    expect(await entry.text()).toContain('console.log("app")');
    expect(client.status).toBe(200);
  });

  test("shows an info page at the root, as a 404", async () => {
    const root = createProject({ ...FILES, ".env": "APP_URL=https://blog.localhost" });
    const url = await start(root);

    const response = await fetch(`${url}/`);
    const html = await response.text();

    expect(response.status).toBe(404);
    expect(response.headers.get("content-type")).toContain("text/html");
    expect(html).toContain("Vite dev server is running");
    expect(html).toContain('<a href="https://blog.localhost/">');
    expect(html).toContain(url);
    expect(html).not.toContain("{{");
  });

  test("only lets local sites and APP_URL read the assets from another origin", async () => {
    const root = createProject({ ...FILES, ".env": "APP_URL=https://shop.example.com" });
    const url = await start(root);

    const allowedOrigin = async (origin: string) => {
      const response = await fetch(`${url}/assets/js/app.js`, { headers: { Origin: origin } });

      return response.headers.get("access-control-allow-origin");
    };

    expect(await allowedOrigin("https://blog.localhost")).toBe("https://blog.localhost");
    expect(await allowedOrigin("http://site.test:8080")).toBe("http://site.test:8080");
    expect(await allowedOrigin("https://shop.example.com")).toBe("https://shop.example.com");
    expect(await allowedOrigin("https://evil.example")).toBeNull();
    expect(await allowedOrigin("https://localhost.evil.example")).toBeNull();
  });
});
