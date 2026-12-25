# Backend rules (Laravel)

- Logic in `Services/` or Actions; thin controllers; validation in Form Requests; output via Resources.
- External programs: `Process` with an argument array, timeout and output limit. Never a shell string.
- Paths from input: `realpath` + prefix check against the allowed root.
- Migrations: write them, the user runs them; never edit one that may have run.
- Verify: `cd backend && DB_HOST=127.0.0.1 php artisan test --exclude-group=git` and `./vendor/bin/pint --test`

## Modules (`backend/modules/<Name>/`, D-017)
- A module uses nothing from DevPilot (`App\...`); DevPilot loads it only via `bootstrap/providers.php`. `ModuleBoundaryTest` enforces this; never weaken it.
- Own table prefix, no foreign keys to DevPilot tables; own `config/`, migrations and routes.
- **Git Review** (`gr_*`, `/api/git-review/v1`): every Git call through `Services\Git\GitRunner` (read-only allow-list, audit log); check names with `RefName::isValid()`, paths with `RepoPath::resolve()`. Tests never touch real repos: Git tests use `GitFixture` + `#[Group('git')]` (the user runs them).
