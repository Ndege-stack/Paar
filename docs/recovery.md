# Backup and recovery

Use a restricted encrypted workstation outside the web root. Before each release and daily, pause writes and workers, export a consistent SQL dump (mariadb-dump --single-transaction for InnoDB) and matching site archive including private config. Check export completion. Resume writes. Record UTC time, schema and release ID, counts and operator in a restricted inventory.

Generate a random 256-bit key in an approved vault. Inject its 64 hex digits as PAAR_BACKUP_KEY only for the backup process. Keep independent recovery access to the key. For each file up to 256 MiB run node bin/archive.cjs seal dump.sql dump.sql.enc and node bin/archive.cjs open dump.sql.enc check.sql. Compare hashes privately. Store encrypted copies offsite with versioning and restricted restore rights. Remove temporary plaintext per clinic policy. Alert on missed exports or failed verification. Configure lifecycle expiry only after retention review.

Monthly and before migrations, restore into an empty isolated database with no production credentials or outbound access. Inspect SQL database selectors first. Restore matching files in isolation, substitute test config and disable SMTP. Verify table counts, foreign keys, unique dose slots and login using a synthetic account. Record recovery time, data gap, failures and sign-off. Destroy isolated copies after review. Never overwrite live records as a drill.

## Historical exports with missing references

On an isolated host with networking and mail disabled, inspect the SQL before importing. If a strict import fails due to an absent user, stop. Retain the untouched original. For a diagnostic restore only, use an empty isolated database. Split the export before the first ALTER TABLE block adding foreign keys. Restore the data, indexes and primary keys first. For a pre-001 export, apply 001 through 004 in order. For a 002 export, apply 003 and 004 only. Do not repeat migrations already present. Apply the original foreign keys with checks enabled. Stop on any error.

Run ops/verify-references.sql, compare table counts and foreign keys using ops/recovery-drill.sql and verify the preserved identifiers privately. Migration 004 isolates broken links without creating accounts or attributing data to anyone. Keep the restored database isolated until the clinic has reconciled affected records using authoritative evidence. A quarantined reminder must remain excluded even if its target ID is later reused. Require a new clean export and verified restore before relying on rollback.
