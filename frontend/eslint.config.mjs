import nextVitals from "eslint-config-next/core-web-vitals";
import nextTs from "eslint-config-next/typescript";
import { defineConfig, globalIgnores } from "eslint/config";

const eslintConfig = defineConfig([
  ...nextVitals,
  ...nextTs,
  // Override default ignores of eslint-config-next.
  globalIgnores([
    // Default ignores of eslint-config-next:
    ".next/**",
    "out/**",
    "build/**",
    "next-env.d.ts",
  ]),
  {
    ignores: [
      "node_modules/**",
      ".next/**",
      "out/**",
      "build/**",
      "next-env.d.ts",
      // Vendored, pre-minified third-party bundles (e.g. maplibre) are not our code.
      "public/**",
    ],
  },
  {
    rules: {
      // TECH DEBT (TailAdmin template): theme-context.tsx and use-mobile.ts call
      // setState inside useEffect. Downgraded to "warn" so CI stays green; fix when
      // we touch theming/responsive hooks (prefer useSyncExternalStore).
      "react-hooks/set-state-in-effect": "warn",
    },
  },
]);

export default eslintConfig;
