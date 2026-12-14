import { defineConfig } from "vite-plus";

// Generated files, PHP's side of the repo, and the JSON files Composer and Pint format themselves.
const IGNORED = [
  "dist/**",
  "vendor/**",
  "tests/php/**",
  "tests/js/.tmp/**",
  "composer.json",
  "composer.lock",
  "pint.json",
];

// Typed by hand: tsconfig.json turns on isolatedDeclarations, which wants explicit export types.
const config: ReturnType<typeof defineConfig> = defineConfig({
  // `vp pack`: compiles vite/index.ts into dist/, which is committed (Composer installs from git).
  pack: {
    entry: ["vite/index.ts"],
    format: ["esm"],
    dts: true,
    clean: true,
    // The plugin uses the Vite of the project that installs it.
    deps: { neverBundle: ["vite"] },
  },
  fmt: {
    ignorePatterns: IGNORED,
  },
  lint: {
    ignorePatterns: IGNORED,
    options: { typeAware: true, typeCheck: true },
  },
  test: {
    include: ["tests/js/**/*.test.ts"],
  },
});

export default config;
