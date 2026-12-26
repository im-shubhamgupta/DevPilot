# DevPilot — Documentation

DevPilot is an internal developer productivity platform: one place for all our internal tools, each built as a module (D-008). Modules: **Logbook** (Markdown notes with links, backlinks, tags and search — built first) and the **API Workbench** (a lightweight, Postman-like tool for building, running and saving API requests against our Local / Development / Staging APIs).

These documents explain **what** we are building, **why**, and **how**. They are written so any technical person can read them in order and understand the project.

## Platform docs (read in this order)

| # | Document | Answers the question | Read it when |
|---|---|---|---|
| 1 | [Requirements](01-requirements.md) | What must the system do, and under which rules? | You want to know the goals, constraints and security rules |
| 2 | [Features](02-features.md) | What exactly does the user get in each feature? | You are building, testing or reviewing a feature |
| 3 | [Architecture](03-architecture.md) | How is the system built and deployed? | You need to know where code lives or how parts talk to each other |
| 4 | [Implementation Plan](04-implementation-plan.md) | In what order do we build it, and when is a phase done? | You are picking the next task |
| 5 | [Development Guide](05-development-guide.md) | How do I set up, write code, test and add a feature? | You are writing code |
| 7 | [Virtual Host Setup](07-virtual-host-setup.md) | How do I open the app at `http://devpilot.in`? | You set up DevPilot on a new PC |
| 8 | [Local Architecture](08-local-architecture.md) | How do Apache, the containers and MariaDB fit together? | You debug the local setup |
| 11 | [Production Checklist](11-production-checklist.md) | What must be done before going live? | You prepare a release |
| 12 | [Engineering Standards](12-engineering-standards.md) | What rules must every change follow (code, security, bug fixes, diffs)? | Before writing or reviewing any change |
| — | [Area rules](rules/) (`backend.md`, `frontend.md`, each with a Modules section) | Short rules per area, loaded for Claude via `.claude/CLAUDE.md` | You work in that area |
| — | [Decision Log](06-decision-log.md) | Why did we choose X instead of Y? | You want to change a technology or a major rule |

## Module docs

Each module keeps its own docs in `docs/modules/<module>/`, starting with a `README.md`.

| Module | Docs | What it is |
|---|---|---|
| Git Review | [modules/git-review/](modules/git-review/README.md) | Compare branches by date and review the code written for a feature |
| Logbook | [Features](02-features.md) | Markdown notes with links, backlinks, tags and search |
| API Workbench | [Features](02-features.md) | Postman-like tool for our APIs |

The original product vision and long-term roadmap is kept in [`../DevPilot_API_Workbench_MVP_Roadmap.md`](../DevPilot_API_Workbench_MVP_Roadmap.md). Where the two differ, **these docs are the current source of truth** (see the Decision Log).

## Keeping docs alive

- Change the docs in the **same change** as the code they describe.
- New ideas go to the *Future Backlog* section in [Features](02-features.md), not straight into code.
- Any change to the tech stack or a core rule needs a new entry in the [Decision Log](06-decision-log.md).
