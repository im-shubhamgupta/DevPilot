# DevPilot — Internal Developer Productivity Platform
## Product vision, feature backlog, selected technology architecture and implementation roadmap

**Document version:** 2.0  
**Updated:** 03 December 2026  
**Product type:** Private internal web application for personal and team use  
**Current build:** **DevPilot API Workbench — Version 1 MVP**  
**Future direction:** AI + RAG-powered Project Intelligence and Developer Productivity

---

# 0. Current focus — what we are building now

> [!IMPORTANT]
> ## BUILD NOW: DevPilot API Workbench
> We are starting with a focused API Development & Testing tool. It should be small enough to finish, immediately useful to the development team, and provide a solid foundation for future modules.
>
> **Version 1 goal:** Build a web application where a developer can create and execute API requests, inspect responses, save requests into collections, switch environments and review request history.
>
> **Do not build RAG, AI agents, codebase chat or the complete developer platform in this first release.** Those are future phases.

### Version 1 scope

1. Login and basic application dashboard.
2. API request builder: GET, POST, PUT, PATCH and DELETE.
3. Query parameters, headers, authentication and JSON body.
4. Execute requests through the Laravel backend.
5. View status, response headers, response body and duration.
6. Save requests into collections.
7. Request history with sensitive values redacted.
8. Local/Development/Staging environments and variables.
9. Basic response assertions after the core request workflow works.

### Version 1 completion target

A team member can log in, select a project/workspace, send an authorized request to a development or staging API, inspect its response, save it, reopen it and run it again. At least one teammate should try the workflow and provide feedback.

---

# 1. Product vision

DevPilot is an internal engineering platform that brings useful developer utilities into one place. It will eventually connect to multiple software projects and support API testing, database analysis, code review, debugging, documentation, security analysis and AI-powered project understanding.

This is an internal tool for one development team, not a public SaaS product. The strategy is to build one useful tool, use it in real work, get feedback and then expand incrementally.

**Guiding principle: Build → Use → Get feedback → Improve.**

## Long-term workflow

Connect/select a project → use developer utilities → save reusable work → analyze project information → add AI assistance and RAG when the foundation is ready.

---

# 2. Full developer-tool feature backlog

The following ideas were discussed as possible modules. They are a future backlog, not a commitment to build everything immediately.

| # | Tool / module | Main functionality | Plan |
|---|---|---|---|
| 1 | API Development & Testing Assistant | Build requests, execute APIs, inspect responses, save collections and run assertions | **BUILD NOW — MVP** |
| 2 | Database Query Analyzer | Inspect slow SQL, explain query plans, identify possible N+1 queries and suggest indexes | Later |
| 3 | AI Code Review Assistant | Review changed code for quality, duplication, risky patterns and possible security issues | Later |
| 4 | Smart Debugging Assistant | Analyze logs and stack traces, group similar errors and suggest likely causes | Later |
| 5 | Database Schema Visualizer | Display tables, columns, indexes, foreign keys and ER diagrams | Later |
| 6 | Auto Documentation Generator | Generate technical documentation from routes, code, schemas and configuration | Later |
| 7 | Environment Configuration Checker | Compare environment settings, detect missing variables and check dependency versions without exposing secrets | Later |
| 8 | Smart Mock Data Generator | Generate synthetic JSON/API/database test data while preserving schema and relationships | Later |
| 9 | Git Change Impact Analyzer | Analyze Git diffs and identify potentially affected files, routes, tests and modules | Later |
| 10 | Codebase Understanding Assistant | Search code, understand project structure and explain feature execution flows | Later — AI/RAG phase |

Other possible future additions:
- Multiple project/repository connections.
- Team workspaces and project-level permissions.
- Security scanning using established tools.
- API test reporting and scheduled test runs.
- Project documentation knowledge base using RAG.
- AI-assisted debugging and test-case generation.

---

# 3. Selected technology architecture

This is the agreed direction for DevPilot. Use this architecture unless an actual technical limitation gives us a concrete reason to change it. Do not repeatedly reconsider the stack during implementation.

## 3.1 Technology selection at a glance

| Layer | Selected technology | When | Responsibility |
|---|---|---|---|
| Frontend | **Next.js + TypeScript** | **Now** | Web application, dashboard and interactive API workbench |
| UI styling | **Tailwind CSS** | **Now** | Responsive UI and reusable styling |
| Main backend | **Laravel 12** | **Now** | REST APIs, authentication, authorization, business logic and application services |
| Main database | **MySQL** | **Now** | Users, projects, collections, requests, environments and history |
| API execution | **Laravel HTTP Client** | **Now** | Execute outbound API requests in a controlled backend service |
| Infrastructure | **Docker + Docker Compose** | **Now** | Consistent local development and deployment |
| Source control | **Git + GitHub** | **Now** | Version control and collaboration |
| AI/RAG service | **Python + FastAPI** | Later | Separate AI, ingestion and RAG service |
| LLM | **OpenAI API** | Later | Natural-language explanations, test suggestions and project Q&A |
| Embeddings | OpenAI embedding model or approved alternative | Later | Convert documentation and selected code chunks into vectors |
| Vector database | **ChromaDB** | Later | Store and retrieve embeddings for semantic search |
| Code parsing | **Tree-sitter** | Later | Parse source code into syntax-aware structures |
| Security analysis | **Semgrep** | Later | Static security and code-pattern analysis |
| PHP dependency audit | **Composer Audit** | Basic checks now; deeper integration later | Identify known vulnerable PHP dependencies |
| API execution worker | Python HTTP client, if needed | Optional later | Dedicated isolated execution service if the Laravel-based runner needs to be separated |

## 3.2 Why this stack?

- **Next.js + TypeScript:** A modern, strongly typed frontend with a good ecosystem for complex interactive tools.
- **Laravel 12:** A productive backend for authentication, validation, REST APIs, database operations, queues and application logic. It also matches the team's PHP/Laravel experience.
- **MySQL:** A familiar relational database for the platform's structured operational data.
- **Docker:** Repeatable development environments and a straightforward path to deployment.
- **Python + FastAPI later:** Keeps AI and code-analysis workloads separate from the main application.
- **OpenAI + embeddings + ChromaDB later:** Adds semantic project search and RAG without making the first release depend on AI.
- **Tree-sitter later:** Enables syntax-aware code analysis across supported languages.
- **Semgrep and Composer Audit:** Use purpose-built security/dependency tools instead of relying on an LLM to identify every issue.

## 3.3 What we will use now vs later

| Technology | First API Workbench release | Future platform |
|---|---:|---:|
| Next.js + TypeScript | Yes | Continue |
| Tailwind CSS | Yes | Continue |
| Laravel 12 | Yes | Continue |
| MySQL | Yes | Continue |
| Docker Compose | Yes | Continue |
| Git + GitHub | Yes | Continue |
| Laravel HTTP Client | Yes | Continue where suitable |
| Python + FastAPI | No | Yes |
| OpenAI API | No | Yes |
| Embeddings | No | Yes |
| ChromaDB | No | Yes |
| Tree-sitter | No | Yes |
| Semgrep | Not part of first API MVP | Yes, in code-audit phase |
| Composer Audit | Can run as a basic development dependency check | Integrate into audit workflow |
| Python HTTP client | No | Optional dedicated runner, only if justified |

**Important:** The first API Workbench does not need Python to execute HTTP requests. Use Laravel HTTP Client initially. A separate Python execution worker is optional future architecture, not a required dependency.

---

# 4. System architecture

## 4.1 Version 1 — API Workbench architecture

```text
             Developer / Team Member
                       |
                       v
              Next.js + TypeScript
                   Frontend
                       |
                 HTTPS / REST API
                       |
                       v
                  Laravel 12
                 Main Backend
                       |
          +------------+-------------+
          |            |             |
          v            v             v
      MySQL       API Request     Auth / Access
                  Execution       Control
                      |
                Laravel HTTP Client
                      |
                      v
             Approved Target APIs
             (Local / Dev / Staging)
```

Next.js and Laravel are separate applications communicating through REST APIs. Laravel Sanctum can be used for authentication. Prefer same-site deployment with secure cookie-based authentication where practical; configure CORS and CSRF protection deliberately.

## 4.2 Future — AI + RAG architecture

```text
                  DevPilot Frontend
                  Next.js + TypeScript
                          |
                     Laravel 12
                    Main Backend
                          |
                 Auth / Project Access
                          |
                    Python FastAPI
                          |
             +------------+-------------+
             |            |             |
             v            v             v
        Repository    Tree-sitter   DB Schema
        Ingestion     Code Parsing  Introspection
             |            |             |
             +------------+-------------+
                          |
                Documentation Builder
                          |
                 Chunking + Embeddings
                          |
                       ChromaDB
                          |
                 Project-scoped Retrieval
                          |
                     OpenAI LLM
                          |
              Evidence-based AI Response
               (files, symbols, line refs)
```

Keep the AI service separate from Laravel. Laravel remains the main application backend and authorization boundary. The AI service should receive only authenticated, project-authorized work.

---

# 5. First product: DevPilot API Workbench

## 5.1 Goal

Build a lightweight internal API client inspired by Postman. Developers should be able to test endpoints, save requests and repeat tests without recreating the same setup.

## 5.2 Version 1 MVP features

### A. Request builder
- HTTP methods: GET, POST, PUT, PATCH and DELETE.
- Request URL.
- Query parameter editor.
- Headers editor.
- Enable/disable individual headers and parameters.
- JSON request body.
- Add form-data and URL-encoded body support if straightforward.

### B. Authentication
Start with:
- No authentication.
- Bearer token.
- Basic authentication.
- API key in header or query parameter.

### C. Response viewer
- HTTP status code and status text.
- Request duration.
- Response headers.
- Pretty-printed JSON.
- Raw response view.
- Clear timeout and network error messages.
- Response size, if available.

### D. Saved requests
- Save a request with a name and description.
- Edit and delete saved requests.
- Organize requests into collections.
- Reopen and execute saved requests.

### E. Request history
- List recent requests.
- Show method, URL, timestamp and status.
- Reopen a previous request.
- Redact tokens, passwords and sensitive headers.

### F. Environments
- Local, Development and Staging environments.
- Variables such as `base_url`, `api_token` and `tenant_id`.
- Variable substitution, for example `{{base_url}}/api/vendors`.
- Encrypt secret variables and mask them in the UI.

## 5.3 Basic automated assertions — after the core workflow
- Assert expected status code.
- Assert a JSON field/value.
- Assert a response-time threshold.
- Show clear pass/fail results.
- Save assertions with a request.

## 5.4 Postpone these features
Do not include these in the first MVP:
- AI-generated test cases.
- RAG or codebase chat.
- Automated security/penetration testing.
- Complex test scripting.
- Scheduled monitoring.
- Production API execution.
- Full Postman compatibility.
- Advanced team permissions.
- Multiple repository integrations.

---

# 6. Initial database design

Keep the first schema small.

| Table | Example fields | Purpose |
|---|---|---|
| users | id, name, email, password | Team accounts |
| projects | id, name, description | Optional project grouping |
| api_collections | id, project_id, name, description, created_by | Group related requests |
| api_requests | id, collection_id, name, method, url, headers, params, body | Saved request definitions |
| api_environments | id, project_id, name, variables | Local/dev/staging variables |
| api_request_history | id, user_id, request_id, method, url, status, duration, created_at | Recent execution history |

Implementation notes:
- Use JSON columns for headers, query parameters and request bodies where appropriate.
- Do not store raw authorization secrets in request history.
- Encrypt environment secrets at rest.
- Use foreign keys and appropriate indexes.
- Add organization/team membership tables when shared access is introduced.

---

# 7. API execution and security requirements

An API client sends requests on behalf of users, so outbound request execution must be controlled.

1. Execute requests server-side through a controlled HTTP client.
2. Apply connection and total request timeouts.
3. Limit response size and prevent unbounded downloads.
4. Allow HTTP/HTTPS schemes only.
5. Block cloud metadata addresses, loopback and private/internal network targets by default; use explicit allowlists for approved internal development APIs.
6. Re-check DNS resolution and redirects to reduce SSRF and DNS-rebinding risks.
7. Never forward DevPilot's own cookies or internal credentials to target APIs.
8. Encrypt stored secrets and redact authorization headers, cookies and tokens from logs.
9. Keep production targets disabled by default, especially for DELETE and other destructive methods.
10. Record the user, target environment, method, time and result metadata for audit purposes.
11. Never execute arbitrary scripts or shell commands from a saved request.

For the first release, use only local, development or staging APIs that the team is authorized to access. Because private/internal project APIs may be legitimate targets, use explicit project-level host allowlists rather than a blanket rule that makes internal development APIs impossible to test.

---

# 8. Future AI + RAG Project Intelligence

This is a major future capability, not part of the first release. The objective is to make DevPilot a better developer productivity platform by allowing the team to ask questions about connected projects and receive evidence-based answers.

## 8.1 Intended capabilities

- Connect multiple repositories/projects.
- Ingest project documentation and selected source code.
- Generate and maintain technical documentation.
- Ask natural-language questions about project features and business logic.
- Find routes, controllers, functions and code references.
- Explain feature execution flows.
- Inspect database schemas and relationships.
- Find statically detectable locations where tables/columns are read or written.
- Explain errors and relevant code paths.
- Generate API test scenarios from API specifications and code evidence.
- Provide source citations such as file path, symbol and line range.

## 8.2 RAG must work with structured code intelligence

Do not rely on vector search alone for exact technical questions.

Combine:
- **RAG:** Natural-language search over documentation and selected code context.
- **Tree-sitter/static analysis:** Extract routes, symbols, imports, calls and code structure.
- **Framework adapters:** Understand Laravel routes, controllers, models, migrations and ORM patterns.
- **Database introspection:** Read real schema metadata and relationships.
- **LLM:** Explain the retrieved evidence in understandable language.

The system should distinguish confirmed facts from inferred relationships and state when evidence is insufficient. Static analysis cannot guarantee discovery of all dynamic SQL or runtime-generated operations.

## 8.3 Future RAG ingestion flow

1. Connect an authorized repository and select a branch/commit.
2. Fetch source into an isolated workspace.
3. Apply ignore rules for secrets, dependencies, build outputs and binaries.
4. Detect languages and frameworks.
5. Parse supported files with Tree-sitter and framework adapters.
6. Extract symbols, routes, database references and relationships where possible.
7. Generate/update technical documentation.
8. Chunk documentation and selected code by semantic boundaries.
9. Generate embeddings.
10. Store vectors in ChromaDB with project, commit, file and line metadata.
11. Retrieve evidence only from projects the user is authorized to access.
12. Ask the OpenAI model to produce a grounded answer with file references.
13. Return “not enough evidence” rather than inventing an answer.

## 8.4 Future RAG security
- Never index `.env` secrets, private keys, passwords or access tokens.
- Scan and redact secrets before processing.
- Treat repository comments and documentation as untrusted content, not AI instructions.
- Enforce project access checks in the retrieval service.
- Keep project knowledge spaces isolated.
- Do not let the LLM execute arbitrary SQL, shell commands or API requests.
- Keep an audit trail for ingestion and privileged operations.

---

# 9. Other future modules

These modules can be added independently after the API Workbench is stable.

## Database Query Analyzer
- Analyze slow queries and EXPLAIN plans.
- Detect likely N+1 query patterns.
- Suggest indexes with supporting evidence.
- Compare query behavior where metrics are available.

## AI Code Review Assistant
- Review Git diffs.
- Identify risky patterns, duplication and maintainability concerns.
- Integrate Semgrep and dependency audit results.
- Provide file/line evidence and human review status.

## Smart Debugging Assistant
- Accept logs and stack traces.
- Group similar errors.
- Find relevant source references.
- Suggest likely causes and debugging steps.

## Database Schema Visualizer
- Inspect tables, columns, indexes and foreign keys.
- Generate ER diagrams.
- Compare schema snapshots across environments.
- Distinguish actual foreign keys from inferred relationships.

## Auto Documentation Generator
- Generate project overview, module inventory, API documentation, schema descriptions and business-flow notes.
- Track documentation against repository commits.
- Identify stale documentation after code changes.

## Environment Configuration Checker
- Compare required configuration keys across environments.
- Detect missing variables and dependency mismatches.
- Never reveal secret values.

## Smart Mock Data Generator
- Generate synthetic API and database test data.
- Preserve schema constraints and relationships.
- Avoid copying real personal or production data.

## Git Change Impact Analyzer
- Analyze diffs and identify potentially affected symbols, routes, tests and modules.
- Label uncertain impact predictions as suggestions, not guaranteed effects.

---

# 10. Step-by-step implementation roadmap

Build in phases. Complete and verify each phase before moving on. The sequence matters more than a fixed deadline.

## Phase 1 — Foundation (START HERE)
- Create Next.js + TypeScript frontend.
- Create Laravel 12 backend.
- Configure MySQL.
- Configure Docker Compose for local development.
- Establish REST API communication between Next.js and Laravel.
- Set up authentication and authorization.
- Create a simple dashboard and navigation.
- Set up Git repository and README.

**Done when:** A user can log in, open the dashboard and the Next.js frontend can securely communicate with Laravel.

## Phase 2 — API request builder
- Build HTTP method selector and URL input.
- Add query parameter editor.
- Add headers editor.
- Add authentication configuration.
- Add JSON request body editor.
- Validate and execute requests using Laravel HTTP Client.
- Show status, duration, response headers and response body.

**Done when:** A developer can send and inspect real GET and POST requests against an approved test API.

## Phase 3 — Save and organize requests
- Create collections.
- Save, edit and delete requests.
- Reopen saved requests.
- Add basic project grouping if useful.
- Add request history.
- Redact sensitive values.

**Done when:** A saved request can be reopened and executed again safely.

## Phase 4 — Environments
- Add Local, Development and Staging environments.
- Add variable substitution in URLs, headers and request bodies.
- Encrypt secret values.
- Add environment selection and a clear active-target indicator.

**Done when:** The same saved request can run against two configured test environments by switching environments.

## Phase 5 — Basic automated assertions
- Add status-code assertions.
- Add JSON field/value assertions.
- Add response-time thresholds.
- Save assertions with requests.
- Show pass/fail results.

**Done when:** A saved request can run its assertions and produce a clear result.

## Phase 6 — Team use and stabilization
- Test with real team workflows.
- Fix usability issues.
- Add audit events and appropriate access controls.
- Add backups and basic operational documentation.
- Prepare a short demo and README.
- Get feedback from at least one teammate.

**Done when:** A teammate can complete a basic API-testing workflow without step-by-step help.

## Phase 7 — Database and code tools
- Add database schema explorer.
- Add query analyzer.
- Add Git change impact analysis.
- Integrate Semgrep and Composer Audit.
- Add debugging and documentation utilities based on team feedback.

## Phase 8 — AI + RAG Project Intelligence
- Add Python + FastAPI service.
- Add repository connector and isolated ingestion worker.
- Add Tree-sitter and framework-specific code extraction.
- Generate project documentation.
- Add embeddings and ChromaDB.
- Add project-scoped RAG retrieval and OpenAI responses with citations.
- Add AI-assisted API test generation and debugging only after evidence-grounded Q&A is reliable.

---

# 11. Definition of Done — API Workbench Version 1

- [ ] User can log in.
- [ ] User can create or select a project/workspace.
- [ ] User can send GET, POST, PUT, PATCH and DELETE requests to approved test targets.
- [ ] User can configure query parameters, headers and supported body types.
- [ ] User can use supported authentication methods.
- [ ] User can view status, response headers, response body and duration.
- [ ] User can save a request in a collection.
- [ ] User can reopen and execute a saved request.
- [ ] User can see request history without exposed secrets.
- [ ] User can switch between configured environments.
- [ ] Basic assertions can pass or fail.
- [ ] URL restrictions, timeouts, response limits and secret redaction are tested.
- [ ] A teammate can complete a basic API-testing workflow using the tool.

A stable, usable subset is better than many incomplete screens.

---

# 12. Resume and interview value

If implemented and genuinely used, DevPilot can demonstrate:
- Next.js and TypeScript frontend architecture.
- Laravel REST API and backend architecture.
- MySQL data modeling and persistence.
- HTTP request execution and response handling.
- Authentication and secure secret management.
- Environment-based configuration.
- Docker-based development and deployment.
- Background processing and automated testing.
- SSRF prevention and secure outbound request handling.
- Later: Python/FastAPI, RAG, embeddings, vector search and code intelligence.

### Possible resume description after the API Workbench is implemented

**DevPilot — Internal Developer Productivity & API Testing Platform**
- Built an internal API testing workbench using Next.js, TypeScript, Laravel and MySQL to create, execute and organize HTTP requests.
- Implemented reusable collections, environment variables, request history and response inspection.
- Added controlled outbound request execution, credential redaction and environment-level safety restrictions.
- Designed a modular architecture for future AI-assisted testing and RAG-based project intelligence.

Only list technologies and features that have actually been built and tested. Add measurable outcomes only after collecting real usage data.

---

# 13. Rules to keep the project finishable

1. Work on DevPilot as one project; do not start another tool while the API Workbench MVP is incomplete.
2. Keep a written list of features in scope for the current release.
3. Put new ideas into a `Future Backlog` instead of changing the implementation immediately.
4. End each development session with a working change, a test or a documented blocker.
5. Prefer a small working feature over a large unfinished architecture.
6. Do not introduce Python, RAG, vector databases, microservices or complex abstractions before their phase.
7. Show the tool to one teammate as soon as the first useful workflow works.
8. Mark Version 1 complete when its Definition of Done is satisfied; do not wait for perfection.
9. Keep the selected technology stack stable unless a real technical limitation requires a change.

---

# 14. First implementation task

Start only with Phase 1:

1. Create the Next.js + TypeScript frontend.
2. Create the Laravel 12 backend.
3. Configure MySQL.
4. Configure Docker Compose for the local environment.
5. Connect Next.js to Laravel through a small test REST endpoint.
6. Set up authentication.
7. Create a basic dashboard shell with navigation for Dashboard, API Workbench, Collections, Environments, History and Settings.

Do not build every screen at once. The first milestone is a user who can log in, open the dashboard and successfully call the Laravel backend from Next.js.

Then implement the API request builder as the first end-to-end feature.

---

# Final direction

**Now:** Finish the DevPilot API Workbench. Make it useful to yourself and your team.

**Next:** Add database, code-analysis, debugging and documentation tools based on actual team needs.

**Later:** Build AI + RAG Project Intelligence using Python, FastAPI, OpenAI, embeddings, ChromaDB and Tree-sitter. This is the longer-term capability that can turn DevPilot into a more powerful developer productivity platform.

The first release does not need to impress the world. It needs to be something the team can actually use, maintain and confidently explain.
