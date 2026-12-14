import path from "node:path";
import { afterAll, describe, expect, test } from "vite-plus/test";
import {
  escapeHtml,
  isInside,
  readEnvironment,
  renderDevServerPage,
  resolveInput,
} from "../../vite/support.ts";
import { createProject, removeProjects } from "./helpers.ts";

afterAll(removeProjects);

describe("resolveInput", () => {
  const root = createProject({
    "assets/css/theme.css": "",
    "assets/css/prose.css": "",
    "assets/js/app.js": "",
    "blocks/hero/style.css": "",
    "blocks/hero/view.js": "",
    "blocks/card/style.css": "",
  });

  test("expands glob patterns into sorted files", () => {
    expect(resolveInput(["blocks/*/style.css", "assets/css/*.css"], root)).toEqual([
      "assets/css/prose.css",
      "assets/css/theme.css",
      "blocks/card/style.css",
      "blocks/hero/style.css",
    ]);
  });

  test("accepts a single string", () => {
    expect(resolveInput("blocks/*/view.js", root)).toEqual(["blocks/hero/view.js"]);
  });

  test("keeps plain paths, even when the file is missing", () => {
    expect(resolveInput(["assets/js/app.js", "assets/js/missing.js"], root)).toEqual([
      "assets/js/app.js",
      "assets/js/missing.js",
    ]);
  });

  test("removes duplicates", () => {
    expect(resolveInput(["assets/css/theme.css", "assets/css/*.css"], root)).toEqual([
      "assets/css/prose.css",
      "assets/css/theme.css",
    ]);
  });

  test("gives nothing for a pattern without matches", () => {
    expect(resolveInput("nope/*.css", root)).toEqual([]);
  });

  test("drops matches outside the project root", () => {
    const inner = path.join(root, "blocks");

    // From blocks/, "../assets" is outside the root.
    expect(resolveInput(["../assets/css/*.css", "*/view.js"], inner)).toEqual(["hero/view.js"]);
  });
});

describe("isInside", () => {
  test("knows files inside and outside a folder", () => {
    expect(isInside("/app", "/app/assets/app.js")).toBe(true);
    expect(isInside("/app", "/app")).toBe(false);
    expect(isInside("/app", "/app/../etc/passwd")).toBe(false);
    expect(isInside("/app", "/application/app.js")).toBe(false);
  });
});

describe("readEnvironment", () => {
  test("reads the settings from a .env file", () => {
    const root = createProject({
      ".env": [
        "APP_URL=https://blog.localhost",
        "VITE_PORT=15176",
        "VITE_DEV_SERVER_KEY=/certs/key.pem",
        "VITE_DEV_SERVER_CERT=/certs/cert.pem",
      ].join("\n"),
    });

    const env = readEnvironment("development", root);

    expect(env.siteUrl?.href).toBe("https://blog.localhost/");
    expect(env.port).toBe(15176);
    expect(env.tlsKeyPath).toBe("/certs/key.pem");
    expect(env.tlsCertPath).toBe("/certs/cert.pem");
  });

  test("has no settings without a .env file", () => {
    expect(readEnvironment("development", createProject({}))).toEqual({
      siteUrl: null,
      port: null,
      tlsKeyPath: undefined,
      tlsCertPath: undefined,
    });
  });

  test("needs both certificate variables for HTTPS", () => {
    const root = createProject({ ".env": "VITE_DEV_SERVER_KEY=/certs/key.pem" });

    expect(() => readEnvironment("development", root)).toThrow("set both");
  });

  test.each(["not a url", "javascript:alert(1)", "ftp://blog.localhost"])(
    "rejects APP_URL=%s",
    (value) => {
      const root = createProject({ ".env": `APP_URL=${value}` });

      expect(() => readEnvironment("development", root)).toThrow("APP_URL");
    },
  );

  test.each(["abc", "0", "70000", "51.5"])("rejects VITE_PORT=%s", (value) => {
    const root = createProject({ ".env": `VITE_PORT=${value}` });

    expect(() => readEnvironment("development", root)).toThrow("VITE_PORT");
  });
});

describe("renderDevServerPage", () => {
  const template = "<a>{{ APP_URL }}</a> <code>{{ DEV_URL }}</code> <i>{{ BUILD_DIR }}</i>";

  test("fills the placeholders", () => {
    const html = renderDevServerPage(template, {
      siteUrl: "https://blog.localhost/",
      devServerUrl: "https://blog.localhost:5173",
      buildDir: "dist",
    });

    expect(html).toContain("https://blog.localhost:5173");
    expect(html).toContain("<i>dist</i>");
    expect(html).toContain('<a href="');
    expect(html).not.toContain("{{");
  });

  test("says so when APP_URL is not set", () => {
    const html = renderDevServerPage(template, {
      siteUrl: undefined,
      devServerUrl: undefined,
      buildDir: "dist",
    });

    expect(html).toContain("Not set");
  });

  test("escapes every value", () => {
    const html = renderDevServerPage(template, {
      siteUrl: 'https://x.test/"><script>alert(1)</script>',
      devServerUrl: "<img src=x onerror=alert(1)>",
      buildDir: "<b>dist</b>",
    });

    expect(html).not.toContain("<script>");
    expect(html).not.toContain("<img");
    expect(html).not.toContain("<b>");
  });

  test("does not treat $ sequences in a value as replacement patterns", () => {
    const html = renderDevServerPage(template, {
      siteUrl: undefined,
      devServerUrl: "$&-$1",
      buildDir: "$`",
    });

    expect(html).toContain("<code>$&#38;-$1</code>");
    expect(html).toContain("<i>$`</i>");
  });
});

describe("escapeHtml", () => {
  test("escapes the five HTML characters", () => {
    expect(escapeHtml(`<a href="x" title='y'>&</a>`)).toBe(
      "&#60;a href=&#34;x&#34; title=&#39;y&#39;&#62;&#38;&#60;/a&#62;",
    );
  });
});
