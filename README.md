# SHAGGY DOWNLOAD HUB

Independent movie download website — a completely separate project from SHAGGY x MADUWA Movie HUB.

## Features

- Premium dark theme with black/dark charcoal backgrounds and red accents
- Glassmorphism UI, smooth animations, rounded movie cards, responsive layout
- Homepage: latest, recently added and popular movies with download buttons
- Secure admin panel: username/password login, password hashing, secure sessions, CSRF protection, logout
- Add/Edit/Delete movies, search movies, view and copy generated download links
- Domain settings: configure your domain once; every movie download URL uses it automatically
- Download page at `/download/<slug>` showing available authorized download servers only
- Manual authorized server URL management (no CAPTCHA/Cloudflare bypass, no fake links, no Telegram)
- MySQL 8 / MariaDB, prepared statements, input validation
- SEO: dynamic titles, meta descriptions, canonical URLs, Open Graph, sitemap.xml, robots.txt
- Ready for EthioDeploy: Dockerfile, health-check endpoint (`/health`), listens on `0.0.0.0:$PORT`

## Technology

- PHP 8.2+
- MySQL 8 / MariaDB
- HTML5, CSS3, JavaScript
- PDO prepared statements

## Project structure

```
SHAGGY-DOWNLOAD-HUB/
├── public/               # Web root (served by the platform)
│   ├── index.php         # Front controller, routes, API and page rendering
│   ├── install.php       # One-time admin installer (delete after use)
│   ├── assets/css/style.css
│   ├── assets/js/app.js
│   ├── assets/images/logo.svg
│   └── views/            # PHP view templates
├── schema.sql            # Database schema (import into MySQL/MariaDB)
├── Dockerfile            # EthioDeploy / Docker build
├── README.md             # This file
├── .env.example          # Environment configuration example
├── .gitignore
└── composer.json
```

## Database setup

1. Create a MySQL 8 / MariaDB database.
2. Import `schema.sql`:
   ```bash
   mysql -u db_user -p db_name < schema.sql
   ```
   Or use your hosting control panel / phpMyAdmin to run `schema.sql`.
3. The schema creates four independent tables: `admins`, `movies`, `download_servers`, `settings`.

## Configuration

Copy `.env.example` to `.env` and set your database credentials:

```bash
cp .env.example .env
# Edit .env with your DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS
```

On EthioDeploy, attach the MySQL addon and the platform injects `DATABASE_URL` automatically; you do not need to set individual DB variables.

Never commit `.env`, `config.php`, or `install.php` to GitHub.

## Admin installation

1. Deploy the app and import `schema.sql`.
2. Open `<your-domain>/install.php`.
3. Create an admin username (3–100 chars) and a strong password (minimum 12 characters).
4. **Immediately delete `public/install.php`** after the account is created. Do not leave the installer online.
5. Sign in at `<your-domain>/admin`.
6. In **Settings**, enter your website domain (e.g. `https://mydomain.com`) and save. This domain is used to generate every movie download URL.
7. Add movies under **Movies > Add Movie**: enter the movie name and an authorized provider page URL. The slug and download URL are generated automatically.

## GitHub upload instructions

1. Create a **private** GitHub repository named `SHAGGY-DOWNLOAD-HUB`.
2. Initialize git locally and add all files:
   ```bash
   git init
   git add .
   git commit -m "Initial commit: SHAGGY DOWNLOAD HUB"
   git branch -M main
   git remote add origin https://github.com/YOUR-USERNAME/SHAGGY-DOWNLOAD-HUB.git
   git push -u origin main
   ```
3. Do **not** upload `.env`, `config.php`, `public/install.php`, or the `vendor/` directory (they are in `.gitignore`).
4. Connect EthioDeploy to this repository.

## EthioDeploy deployment instructions

1. Push the repository to GitHub (see GitHub upload instructions above).
2. Sign in to EthioDeploy with GitHub and create a new PHP project from the `SHAGGY-DOWNLOAD-HUB` repository.
3. Add the MySQL addon. EthioDeploy provides `DATABASE_URL` automatically.
4. In the EthioDeploy database tools, import `schema.sql`.
5. Set environment variables from `.env.example` (or rely on the injected `DATABASE_URL`).
6. Open `<your-deployed-url>/health` — it should return HTTP 200 with JSON `{"ok":true}`.
7. Open `<your-deployed-url>/install.php`, create the admin account, then **delete `public/install.php`** and redeploy.
8. Visit `<your-deployed-url>/admin` and sign in.
9. Configure your domain in **Admin > Settings**, then add movies.

## Security notes

- Admin passwords are hashed with `password_hash()` / `PASSWORD_DEFAULT`.
- Sessions use `httponly`, `secure` (over HTTPS), and `SameSite=Lax` cookies, with ID regeneration on login.
- CSRF tokens protect all state-changing requests.
- All database queries use PDO prepared statements.
- Only provider URLs you explicitly authorize are stored and displayed. No links are scraped, bypassed or fabricated.

## License

Proprietary — built for the SHAGGY DOWNLOAD HUB.
