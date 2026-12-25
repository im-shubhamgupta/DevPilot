# 7. Local Virtual Host Setup (`devpilot.in`)

This guide sets up DevPilot so you can open it at **http://devpilot.in** instead of `http://localhost:3000`. It works on any Ubuntu/Debian PC. Run each step one at a time and check its output before moving on.

## 7.1 How it works

```text
Browser ── http://devpilot.in ──> Apache (port 80)
                                    |
                 /api/*, /sanctum/* |  everything else
                         v          v
              Laravel :8000      Next.js :3000
```

Apache is only a **reverse proxy**: it forwards each request to the app that answers it. It does not run Laravel or Next.js itself, so **both apps must be running** (section 7.5). If they are not running, the browser shows **503 Service Unavailable**.

The config file is [`docker/apache/devpilot.in.conf`](../docker/apache/devpilot.in.conf). It has no folder paths in it, so it works wherever the project is cloned.

## 7.2 Prerequisites

| Need | Check with | Install (if missing) |
|---|---|---|
| Apache 2.4.47 or newer | `apache2 -v` | `sudo apt install apache2` |
| PHP 8.4 and Composer | `php -v`, `composer -V` | See [Development Guide §5.1](05-development-guide.md) |
| Node 20+ | `node -v` | See [Development Guide §5.1](05-development-guide.md) |
| DevPilot already set up | `http://localhost:3000` works | [README](../README.md) quick start |
| `sudo` access | `sudo -v` | Ask your system admin |

Ports **80** (Apache), **3000** (Next.js) and **8000** (Laravel) must be free for these apps. Check with `ss -ltn | grep -E ':(80|3000|8000) '`.

## 7.3 Install the virtual host

**Step 1 — Go to the project folder** (change the path if you cloned it somewhere else)

```bash
cd /var/www/html/DevPilot
```

**Step 2 — Copy the config into Apache's sites folder**

```bash
sudo cp docker/apache/devpilot.in.conf /etc/apache2/sites-available/
```

**Step 3 — Turn on the proxy modules.** "Already enabled" is fine.

```bash
sudo a2enmod proxy proxy_http
```

**Step 4 — Enable the site**

```bash
sudo a2ensite devpilot.in.conf
```

**Step 5 — Point `devpilot.in` to this PC.** Run this **only once**, otherwise the line is added twice. Check first with `grep devpilot /etc/hosts`. If nothing is printed, run:

```bash
echo "127.0.0.1 devpilot.in www.devpilot.in" | sudo tee -a /etc/hosts
```

**Step 6 — Test the config.** The output must end with **`Syntax OK`**. If it shows an error, stop and fix it first.

```bash
sudo apache2ctl configtest
```

The warning `AH00558: Could not reliably determine the server's fully qualified domain name` is harmless. To hide it (optional):

```bash
echo "ServerName localhost" | sudo tee /etc/apache2/conf-available/servername.conf
```

```bash
sudo a2enconf servername
```

**Step 7 — Reload Apache**

```bash
sudo systemctl reload apache2
```

## 7.4 Tell the apps about the new domain

**Laravel** — in `backend/.env`, set these two lines:

```dotenv
APP_URL=http://devpilot.in
SANCTUM_STATEFUL_DOMAINS=devpilot.in,localhost:3000,127.0.0.1:3000
```

`SANCTUM_STATEFUL_DOMAINS` decides which domains get login cookies. Without `devpilot.in` in it, login fails with **419** or **401**.

If you ever ran `php artisan config:cache`, clear it so the new values are used:

```bash
cd backend && php artisan config:clear && cd ..
```

**Next.js** — [`frontend/next.config.ts`](../frontend/next.config.ts) already contains `allowedDevOrigins: ["devpilot.in"]`. Nothing to do. Without that line, the Next.js dev server blocks pages and hot reload when they are opened through `devpilot.in`.

## 7.5 Start the apps

Pick **one** of the two options. Both make Laravel listen on `:8000` and Next.js on `:3000`, which is where Apache forwards requests.

**Option A — Docker (runs in the background, no terminals to keep open)**

```bash
docker compose up -d
```

The containers use `restart: unless-stopped`, so they start again by themselves after a crash or a PC reboot (Docker and Apache must be enabled at boot: `systemctl is-enabled docker apache2`). To stop them for good, run `docker compose stop`; they then stay stopped until the next `docker compose up -d`.

**Option B — Without Docker (two terminals that stay open)**

Terminal 1, Laravel:

```bash
cd backend && php artisan serve
```

Terminal 2, Next.js:

```bash
cd frontend && npm run dev
```

If they were already running before you changed `.env` or `next.config.ts`, stop them with `Ctrl+C` and start them again.

## 7.6 Check that it works

1. Open http://devpilot.in. You should see the DevPilot login page.
2. Log in. You should land in the app without a 419 or 401 error.
3. Check the API from a terminal. A `401` or JSON reply means Apache reached Laravel:

```bash
curl -i http://devpilot.in/api/user
```

`http://localhost:3000` keeps working as before.

## 7.7 Troubleshooting

| Problem | Cause and fix |
|---|---|
| Browser opens a real website or "site can't be reached" | Step 5 was skipped. Check `grep devpilot /etc/hosts`. Turn off VPN or "secure DNS" in the browser if it still fails. |
| **503 Service Unavailable** | Laravel or Next.js is not running. Start them (section 7.5). |
| Apache default "It works!" page | The site is not enabled. Run Step 4 and Step 7 again. |
| **419 CSRF token mismatch** or **401** after login | `devpilot.in` is missing from `SANCTUM_STATEFUL_DOMAINS`, or Laravel was not restarted after the change. |
| Page loads but hot reload does not work | Apache is older than 2.4.47 (`apache2 -v`), or `allowedDevOrigins` is missing from `next.config.ts`. |
| `configtest` says `Invalid command 'ProxyPass'` | Step 3 was skipped. |
| Anything else | Read the log: `sudo tail -n 50 /var/log/apache2/devpilot-error.log` |

## 7.8 Remove the virtual host

```bash
sudo a2dissite devpilot.in.conf
```

```bash
sudo rm /etc/apache2/sites-available/devpilot.in.conf
```

```bash
sudo systemctl reload apache2
```

Then delete the `devpilot.in` line from `/etc/hosts` (`sudo nano /etc/hosts`), and set `APP_URL` back to `http://localhost:3000` in `backend/.env`.
