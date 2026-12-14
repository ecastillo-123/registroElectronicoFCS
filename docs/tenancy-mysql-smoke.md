# MySQL Production-Path Smoke Test

Automated tests for tenancy use SQLite and fake database/backup drivers. This
document describes the opt-in MySQL harness and the manual smoke procedure for
the production code paths:

- `MysqlTenantDatabaseDriver` (`CREATE DATABASE`, `DROP DATABASE`, existence check)
- `MysqldumpBackupDriver` (`mysqldump` / `mysql` argument-array execution)
- `TenantProvisioner` + `TenantMigrator` against MySQL
- `tenancy:migrate-legacy --dry-run` against a copy of the legacy database

> **Safety**: Never point these checks at the real `checador` database or any
> shared/production server. Use an isolated MySQL instance or a disposable test
> user and databases prefixed `checador_smoke_`. The opt-in test refuses to run
> unless `TENANCY_MYSQL_SMOKE=1` is explicitly set.

## 1. Opt-in automated smoke test

Create a disposable MySQL user with `CREATE`/`DROP` database privileges, then run:

```bash
TENANCY_MYSQL_SMOKE=1 \
TENANCY_MYSQL_TEST_HOST=127.0.0.1 \
TENANCY_MYSQL_TEST_PORT=3306 \
TENANCY_MYSQL_TEST_USERNAME=smoke_user \
TENANCY_MYSQL_TEST_PASSWORD=smoke_password \
php artisan test --filter=MysqlIntegrationSmokeTest
```

Optional binary overrides when `mysqldump` / `mysql` are not on `PATH`:

```bash
TENANCY_MYSQL_TEST_MYSQLDUMP=C:/laragon/bin/mysql/mysql-8.4/bin/mysqldump.exe
TENANCY_MYSQL_TEST_MYSQL=C:/laragon/bin/mysql/mysql-8.4/bin/mysql.exe
```

The test creates only unique databases named `checador_smoke_<hex>`, verifies
create/exists/drop, and exercises a backup/restore roundtrip, then drops the
smoke database. Without the environment flag this test is skipped in the normal
suite.

## 2. Manual provisioning smoke test

Run only in an isolated test environment (for example a disposable MySQL
instance or schema) with a dedicated central database:

```bash
# Example environment overrides; adjust for your isolated test instance only.
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=checador_smoke_central
DB_USERNAME=smoke_user
DB_PASSWORD=smoke_password
TENANCY_ENABLED=true
TENANCY_DB_PREFIX=checador_smoke_

php artisan migrate --database=central --path=database/migrations/central --realpath --force
php artisan tenancy:create-super-admin \
  --name="Smoke Root" \
  --email="smoke.root@example.test" \
  --username="smoke_root" \
  --password="SmokePass123!"
```

Then create a cooperativa from `/central/cooperativas` (or call
`TenantProvisioner::provisionNew()` in a one-off script) using `slug=smoke-coop`
and `db_name=checador_smoke_coop`.

Verify from MySQL:

```sql
SHOW DATABASES LIKE 'checador_smoke_%';
USE `checador_smoke_coop`;
SHOW TABLES;
SELECT migration, batch FROM migrations ORDER BY id;
```

Confirm the bootstrap admin membership exists in `checador_smoke_central`
(`users`, `user_company`), log in with the one-time password, and verify forced
password change. Drop the smoke databases and delete the smoke user after the
check.

## 3. Manual legacy dry-run / mysqldump smoke test

Use a **copy** of the legacy database, never the live `checador` database:

```bash
# Example: copy into a disposable database first
mysql -h 127.0.0.1 -P 3306 -u smoke_user -p -e "CREATE DATABASE checador_smoke_legacy"
mysqldump -h 127.0.0.1 -P 3306 -u smoke_user -p checador | mysql -h 127.0.0.1 -P 3306 -u smoke_user -p checador_smoke_legacy

# Point the legacy migration at the disposable copy only
TENANCY_LEGACY_DATABASE=checador_smoke_legacy \
TENANCY_BACKUP_PATH=storage/app/tenancy-backups-smoke \
php artisan tenancy:migrate-legacy --dry-run
```

Expected: command exits `0`, prints a verified backup path/SHA-256 checksum and
the report counts, reports any orphans, and does not mutate data. If a restore
rehearsal is needed, pass the printed backup path and checksum:

```bash
php artisan tenancy:migrate-legacy \
  --restore=storage/app/tenancy-backups-smoke/<backup>.sql \
  --checksum=<sha256>
```

Drop the disposable `checador_smoke_*` databases after the smoke test.

## Follow-up

Automated smoke coverage for MySQL provisioning and legacy migration requires a
dedicated MySQL test instance in CI; until one is provisioned, these manual
steps remain an operational rollout gate.
