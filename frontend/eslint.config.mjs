import { defineConfig, globalIgnores } from "eslint/config";
import nextVitals from "eslint-config-next/core-web-vitals";
import nextTs from "eslint-config-next/typescript";

const eslintConfig = defineConfig([
  ...nextVitals,
  ...nextTs,
  // Git Review module boundary (D-017), part 1: the module imports nothing from DevPilot.
  {
    files: ["src/modules/git-review/**/*.{ts,tsx}"],
    rules: {
      "no-restricted-imports": [
        "error",
        {
          patterns: [
            {
              group: ["@/*", "!@/modules", "!@/modules/git-review", "!@/modules/git-review/**"],
              message: "Git Review must not import DevPilot code (D-017). Use only files inside src/modules/git-review.",
            },
            {
              regex: "^\\.\\./\\.\\./",
              message: "Do not climb out of the module with ../../ — use @/modules/git-review/... instead.",
            },
          ],
        },
      ],
    },
  },
  // Part 2: DevPilot imports the module only from its thin route files.
  {
    files: ["src/**/*.{ts,tsx}"],
    ignores: ["src/modules/git-review/**", "src/app/(app)/git-review/**"],
    rules: {
      "no-restricted-imports": [
        "error",
        {
          patterns: [
            {
              group: ["@/modules/git-review", "@/modules/git-review/**"],
              message: "Only src/app/(app)/git-review may import the Git Review module (D-017).",
            },
          ],
        },
      ],
    },
  },
  // Override default ignores of eslint-config-next.
  globalIgnores([
    // Default ignores of eslint-config-next:
    ".next/**",
    "out/**",
    "build/**",
    "next-env.d.ts",
  ]),
]);

export default eslintConfig;
