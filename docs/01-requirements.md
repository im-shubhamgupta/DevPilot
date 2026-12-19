# 1. Requirements

## 1.1 Purpose

Give our development team one internal web tool to **create, run, save and repeat API requests** against our own non-production APIs, so that nobody has to rebuild the same request setup again and again.

## 1.2 Users

| User | Description |
|---|---|
| Team member | A developer on our team. Logs in, uses the API Workbench. |
| Admin | A team member who also creates user accounts and manages project settings (for example, allowed hosts). |

This is a **private internal tool**, not a public SaaS. There is no public sign-up page. Accounts are created by an admin.

## 1.3 Scope of Version 1 (API Workbench MVP)

In scope:

1. Login / logout and a basic dashboard.
2. Projects (workspaces) to group work.
3. Request builder: GET, POST, PUT, PATCH, DELETE with query params, headers, auth and body.
4. Requests are executed by the **backend**, never directly from the browser.
5. Response viewer: status, headers, body, duration, size.
6. Collections of saved requests.
7. Request history with secrets redacted.
8. Environments (Local / Development / Staging) with variables.
9. Basic assertions (status code, JSON field value, response time).

Out of scope for Version 1 (see [Features → Future Backlog](02-features.md#future-backlog)):
AI, RAG, codebase chat, Python services, scheduled monitoring, complex scripting, production API execution, full Postman compatibility, advanced team permissions, repository integrations.

## 1.4 Functional requirements

| ID | Requirement |
|---|---|
| FR-01 | A user can log in with email and password and log out. |
| FR-02 | A user can create, rename and select a project. |
| FR-03 | A user can build a request with method, URL, query params, headers, auth and body. |
| FR-04 | A user can enable/disable each param and header individually. |
| FR-05 | The backend executes the request and returns status, headers, body, duration and size. |
| FR-06 | Network errors and timeouts are shown with a clear message. |
| FR-07 | A user can save, edit, delete and reopen requests inside collections. |
| FR-08 | Every executed request is recorded in history (with secrets redacted). |
| FR-09 | A user can define environments with variables and use `{{variable}}` in URL, headers and body. |
| FR-10 | A user can switch the active environment; the active target is always clearly visible. |
| FR-11 | A user can attach assertions to a saved request and see pass/fail results. |

## 1.5 Non-functional requirements

| Area | Requirement |
|---|---|
| Simplicity | Use standard framework conventions. No custom frameworks, no unnecessary abstraction. |
| Maintainability | Each piece of code has one clear place. Features are loosely coupled and can be added without rewriting existing ones. |
| Configurability | Everything that differs per environment (URLs, DB, keys, limits) comes from environment variables. No code change is needed to deploy to a new server. |
| Portability | The whole stack runs with Docker Compose on any developer machine or server. |
| Testability | Business logic is testable without a browser. Every feature ships with automated tests. |
| Performance | UI actions respond quickly; outbound requests have strict timeouts (default 30 s total). |
| Readability | Code and docs are written so a new team member can follow them without help. |

## 1.6 Security requirements

Because DevPilot sends HTTP requests on behalf of users, outbound execution must be controlled.

| ID | Rule |
|---|---|
| SEC-01 | Requests are executed server-side through one controlled HTTP runner. |
| SEC-02 | Connection timeout and total timeout are always applied. |
| SEC-03 | Response size is limited (default 5 MB); larger responses are cut off with a notice. |
| SEC-04 | Only `http` and `https` schemes are allowed. |
| SEC-05 | Cloud metadata, loopback and private network addresses are **blocked by default**. Internal development APIs are allowed only through an explicit **per-project host allowlist**. |
| SEC-06 | DNS is resolved and checked before sending; every redirect is re-checked the same way. |
| SEC-07 | DevPilot's own cookies and credentials are never forwarded to target APIs. |
| SEC-08 | Secret environment variables are encrypted at rest and masked in the UI. |
| SEC-09 | Authorization headers, cookies, tokens and passwords are redacted from history and logs. |
| SEC-10 | Production targets are not supported in Version 1. |
| SEC-11 | Every execution records user, project, environment, method, target host, time and result (audit). |
| SEC-12 | A saved request can never run scripts or shell commands. |
| SEC-13 | No secret is ever hardcoded or committed. All secrets come from environment variables. |
| SEC-14 | Login is rate-limited; sessions use secure, HTTP-only cookies with CSRF protection. |

## 1.7 Constraints

- Technology stack is fixed (see [Architecture](03-architecture.md#32-technology-stack)). Changes require a [Decision Log](06-decision-log.md) entry.
- New third-party libraries need explicit team approval before they are added.
- Build in phases; a phase is finished only when its "Done when" check passes (see [Implementation Plan](04-implementation-plan.md)).

## 1.8 Definition of Done — Version 1

- [ ] User can log in.
- [ ] User can create or select a project.
- [ ] User can send GET, POST, PUT, PATCH and DELETE requests to approved test targets.
- [ ] User can configure query params, headers and supported body types.
- [ ] User can use supported authentication methods.
- [ ] User can view status, response headers, response body and duration.
- [ ] User can save a request in a collection, reopen it and run it again.
- [ ] User can see request history without exposed secrets.
- [ ] User can switch between configured environments.
- [ ] Basic assertions can pass or fail.
- [ ] URL restrictions, timeouts, response limits and secret redaction are covered by tests.
- [ ] A teammate can complete a basic API-testing workflow without step-by-step help.
