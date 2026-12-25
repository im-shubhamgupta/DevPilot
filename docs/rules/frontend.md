# Frontend rules (Next.js)

- Next.js 16 + `cacheComponents`: check `frontend/node_modules/next/dist/docs/` before using an unfamiliar API.
- Backend calls only through the API client (`src/lib/api-client.ts`, or a module's `lib/api.ts`). No `fetch` in components.
- Data-loading effects: `.then(...)` + `AbortController`, abort on cleanup.
- Tailwind theme colours only (`line`, `surface`, `muted`, `hover`, `accent`); no new CSS files.
- Code in `src/features/<name>/` or `src/modules/<name>/`; route files only render a component.
- Verify: `cd frontend && npx tsc --noEmit` and `npx eslint .`

## Modules (`src/modules/<name>/`, D-017)
- Import only from inside the module; never `@/components`, `@/features`, `@/lib`, `@/types`. Only its `src/app/` route imports it. ESLint enforces this; never weaken it.
- Own API client (`lib/api.ts`) and UI pieces. A new theme colour goes in `docs/11` §11.6.
