# Import the Laravel database online

The Laravel application uses `fathersheart2` locally. The older PHP system uses `fathersheart`. Export and import the Laravel database only.

## Create and verify an export

After the last local data change, run `php scripts/export-database.php` from the project root. The script refuses to export the old database, requires the configured super administrator to have its role, checks that all tables use InnoDB, and creates SQL and compressed `.sql.gz` files plus a SHA-256 manifest under `storage/app/private/database-exports/`. The dump includes table structure and rows. It does not contain `CREATE DATABASE` or `DROP TABLE` statements, so import it into an **empty** online MySQL database.

Keep the SQL file and manifest private. They contain recipient, assessment, staff, and other sensitive records. The SQL file is ignored by Git; do not add it to the repository or a public web directory.

On Windows, compare the file hash with `sha256` in the manifest:

```powershell
Get-FileHash -Algorithm SHA256 -LiteralPath 'storage/app/private/database-exports/your-export.sql'
```

## Import

Create an empty MySQL database on the host. Save a separate backup first if the online database already contains data. Upload the verified SQL file through the host's private transfer method, then use the host's database import tool or the MySQL client. A web importer may accept the smaller `.sql.gz` file; check the host's import instructions. A MySQL command line example for Bash or Windows Command Prompt using the plain SQL file is:

```text
mysql --host=ONLINE_DB_HOST --user=ONLINE_DB_USER -p --database=ONLINE_DB_NAME < your-export.sql
```

The `-p` option prompts for the online database password. Do not place a password in the command or SQL file. If the host's web importer rejects the file because of an upload limit, use its SSH/MySQL import option instead.

Configure the deployed Laravel `.env` with the online `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD`. Use the **same `APP_KEY`** as the local Laravel application so encrypted identification fields remain readable. Set the production `APP_URL`, `APP_ENV=production`, and `APP_DEBUG=false`. Keep `.env` outside Git and the public web directory.

The export already includes the super administrator account and its password **hash**. Do not run `migrate:fresh` or reseed credentials after importing it. For a genuinely empty installation without an imported database, run `php artisan db:seed --class=SuperAdminSeeder`; the seeder prompts for a name, email, and hidden, confirmed password. You can alternatively provide `SUPER_ADMIN_NAME`, `SUPER_ADMIN_EMAIL`, and `SUPER_ADMIN_PASSWORD` in `.env`. In either case, set `SUPER_ADMIN_DATABASE` to the exact new Laravel database name before running any seeders. The seeder never stores a password in source code and preserves an existing admin password on reruns. Changing the `.env` password later does not change an existing account password; use the account profile's password change form if a new password is needed.

## Media and final checks

SQL does not include files. To retain the historical recipient photos, copy `storage/app/private/legacy-media-archive/images-20261116-7cd2/` to the **same relative path** on the online server. That archive is about 5.96 GB locally. Also copy `storage/app/private/assessment-photos/`, `storage/app/private/consents/`, and `storage/app/private/testimony-videos/` if they contain files when you deploy. Keep these directories private. The current `config/legacy.php` expects the historical archive at that relative path.

On the online installation, run `php artisan migrate:status` to confirm migrations are present, then check the table counts against the manifest, sign in, and open several recipient records and photos. Run `php artisan optimize:clear` after setting the production environment. If local records change after the export, make and verify a new export before the final import.
