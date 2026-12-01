# MemorialLife Information System

MemorialLife is a web application for managing member profiles, membership records, payments, service requests, and administrative information. The project includes a PHP/MySQL application, Laravel routes and controllers, and a security-controls presentation.

## Requirements

- PHP 8.3 or laters
- Composer
- MySQL/MariaDB
- Apache (for the included XAMPP-style setup)
- Node.js and npm only when building the Vite assets

## Local setup

1. Install PHP and Composer dependencies:

   ```sh
   composer install
   ```

2. Configure the database connection in `config.php`. The supplied configuration uses the `finalsiaproject` database on port `3307`; update the host, port, database name, username, and password to match your local MySQL setup.

3. Create the database tables using either `setup_database.php` or `create_tables.sql`. The SQL file uses the same `finalsiaproject` database name as the application. For an existing installation, `migrate_schema.php` adds the profile-image column and other schema updates.

   Only run setup or migration scripts in a trusted local environment. Do not leave setup scripts publicly accessible.

4. Ensure the web server can write to `uploads/profiles/` so profile pictures can be stored.

5. Serve the project through Apache and open the project URL (for example, `http://localhost/Final-Life/`).

## Profile pictures

Profile images are stored as files in `uploads/profiles/`. The corresponding relative file path is saved in `users.profile_image`, so the member profile can load the same image on later visits. The `profile_image` column is included in `create_tables.sql` and in the setup/migration scripts.

## Docker and Render

The Docker image runs the existing Apache/PHP entry point, installs Composer dependencies, and builds the Vite assets. Build it locally from the repository root with:

```sh
docker build -t memorial-system .
```

To deploy on Render:

1. Push this repository to GitHub and create a Render **Web Service** connected to it. Select the **Docker** runtime and use the repository-root `Dockerfile`.
2. Set `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY`, `APP_URL`, and `DB_CONNECTION=mysql` in the service environment. Generate an application key with `php artisan key:generate --show`.
3. Set `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` for a reachable MySQL/MariaDB server. Render's managed database is PostgreSQL, which this application does not use; do not expose a local XAMPP database publicly.
4. Create/import the production database schema before serving traffic. The container does not automatically run the local setup or migration scripts.
5. Attach a persistent disk mounted at `/var/data` to retain uploaded files across deploys. Render disks require a paid service; without one, uploaded files are ephemeral. Existing local uploads are excluded from the image and must be copied to the disk separately if they need to be retained.

The image excludes local environment files, private uploads, and development dependencies. Keep production credentials in Render's environment settings, not in the repository.

## Presentation

The landing page's Presentation link opens `presentation.html`, which contains the MemorialLife security architecture review. Its cover identifies the presentation topic and purpose; no separate placeholder labeled "PRESENTATION" is required.

## Checks

Run the application tests with:

```sh
php artisan test
```

Check Composer dependencies for known security advisories with:

```sh
composer audit
```

Build the Vite assets, if needed, with:

```sh
npm install
npm run build
```
