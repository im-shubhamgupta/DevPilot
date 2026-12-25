# 8. Local Architecture (Developer View)

How DevPilot runs on a developer PC: what runs where, how one request travels, and how the app reaches the database. Setup steps are in [Virtual Host Setup](07-virtual-host-setup.md).

## 8.1 The big picture

```text
 Browser
   |  http://devpilot.in   (/etc/hosts: devpilot.in -> 127.0.0.1)
   v
+--------------------------------------------------------------------------------+
| Your PC (Ubuntu host)                    127.0.0.1 here = the PC itself         |
|                                                                                |
|  +-------------------+                                                         |
|  | Apache  :80       |  reverse proxy only (devpilot.in.conf)                  |
|  +----+---------+----+                                                         |
|       |         |                                                              |
|   /   |         | /api, /sanctum                                               |
|       v         v                                                              |
|  +- Docker -------------------------------------------------------------------+ |
|  |  each container = its own small computer with its own 127.0.0.1           | |
|  |                                                                           | |
|  |  +---------------------------+         +-----------------------------+   | |
|  |  | devpilot-frontend-1       |         | Other projects              |   | |
|  |  | Next.js dev server        |         | marketplace-app, dar-app... |   | |
|  |  | :3000                     |         +--------------+--------------+   | |
|  |  +-------------+-------------+                        |                  | |
|  |                | server-side calls                    | same server      | |
|  |                | http://backend:8000                  v                  | |
|  |  +-------------v-------------+         +-----------------------------+   | |
|  |  | devpilot-backend-1        |  (OK)   | mariadb  (shared)           |   | |
|  |  | php -S -> server.php      +-------->| MariaDB 13, inside :3306    |   | |
|  |  | -> public/index.php       |         | on the PC: port 3307        |   | |
|  |  | -> Laravel  :8000         |         | DBs: devpilot, clario,      |   | |
|  |  +---------------------------+         | marketplace, dar, ...       |   | |
|  |     DB_HOST=host.docker.internal:3307   +-----------------------------+   | |
|  +---------------------------------------------------------------------------+ |
+--------------------------------------------------------------------------------+
```

- **Apache** runs directly on the PC, not in Docker. It only forwards requests.
- **There is no Nginx** in DevPilot, and **no MariaDB inside the DevPilot containers**.
- The backend container runs **PHP's built-in web server** (`php -S`), the same server `php artisan serve` starts.
- Both containers have `restart: unless-stopped`, so they come back after a crash or a PC reboot.

## 8.2 One login request, end to end

| Step | Where | What happens |
|---|---|---|
| 1 | Browser | Opens `http://devpilot.in/login`. `/etc/hosts` maps `devpilot.in` to `127.0.0.1`, so the request goes to this PC. |
| 2 | Apache (:80) | Matches `ServerName devpilot.in` and sends the page to `127.0.0.1:3000`, the frontend container. |
| 3 | Apache (:80) | On **Sign in**, the browser calls `/sanctum/csrf-cookie` and `/api/v1/auth/login`. Apache sends both to `127.0.0.1:8000`, the backend container. |
| 4 | Backend container | PHP's built-in server runs `server.php`, which loads `public/index.php`. Laravel boots and runs the route. |
| 5 | MariaDB container | Laravel reads the session, cache and user from the `devpilot` database at `host.docker.internal:3307`. If this step fails, login fails. |

## 8.3 Why `127.0.0.1` breaks inside Docker

```text
 Inside devpilot-backend-1:

   127.0.0.1:3307             --> this container itself --> nothing on 3307 --> "Connection refused"   (wrong)
   host.docker.internal:3307  --> the PC, port 3307      --> mariadb container                         (right)

 On the PC (terminal, phpMyAdmin, artisan run outside Docker):

   127.0.0.1:3307             --> the PC, port 3307      --> mariadb container                         (right)
```

That's why the two env files use different hosts:

| File | Used by | `DB_HOST` |
|---|---|---|
| Root `.env` (read by `compose.yaml`) | The backend **container** | `host.docker.internal` |
| `backend/.env` | `php artisan` run **on the PC** | `127.0.0.1` |

## 8.4 Where MariaDB can live

| Option | Verdict | Why |
|---|---|---|
| **Its own container** (current: `mariadb`, port 3307) | Use this | One database per project, shared by every project, survives app rebuilds, restarts on its own |
| Installed on the PC (`apt install mariadb-server`) | Also fine | Works the same way through `host.docker.internal`; not needed because the container already exists |
| Inside the backend container | Avoid | Lost whenever the container is recreated, can't be shared, breaks Docker's one-job-per-container rule |

## 8.5 What runs where

| Piece | Runs in | Port | Configured in |
|---|---|---|---|
| Apache | The PC | 80 | `/etc/apache2/sites-available/devpilot.in.conf` (copy of `docker/apache/devpilot.in.conf`) |
| Nginx | Not used | — | — |
| Next.js | `devpilot-frontend-1` | 3000 | `compose.yaml`, `frontend/next.config.ts` |
| Laravel (PHP built-in server) | `devpilot-backend-1` | 8000 | `compose.yaml`, root `.env`, `backend/.env` |
| MariaDB | `mariadb` (shared container, outside DevPilot) | 3307 | Its own Docker setup |
| Bundled MariaDB | Commented out in `compose.yaml` | (3316) | Only for a PC without its own MariaDB (D-016) |

## 8.6 Checking the database connection

Open `http://devpilot.in/api/v1/db-check` (works only when `APP_ENV=local`). It returns the host, port, database and user Laravel is using, and:

- `"status": "connected"` with the server version and table count, or
- `"status": "failed"` with the real error.

If it shows `"host": "127.0.0.1"`, the backend container is running with old settings. Recreate it:

```bash
sudo docker compose up -d --force-recreate backend
```
