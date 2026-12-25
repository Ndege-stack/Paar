# Operating PAAR on the free plan

Keep the existing InfinityFree plan. Do not configure a web cron endpoint, scheduled HTTP calls or an external polling service. The PAAR worker is CLI-only. The absence of a current heartbeat displays a warning on the landing page and dashboards. This warning is independent of email configuration.

- Staff should check the dashboard manually at the start of a shift, confirm login and review pending follow-up. If the service is unavailable, use the clinic downtime procedure and record the incident. Check health.php through an interactive browser and confirm the JSON db and status fields. A hosting challenge page is not a passing check.
- Patients can use Check unconfirmed doses on their own dashboard. This explicit action checks yesterday and today for ongoing, unstopped prescriptions after the configured grace period. It creates at most one inbox item for each newly recorded miss. It never sends mail, modifies other patients or advances the worker cursor. Check appointments directly and keep independent alarms. Older unreviewed gaps need clinic reconciliation. Reports can be incomplete.
- Administrators must arrange manual backups, review retention and verify delivery of account email separately. No managed uptime alerts or automated retention are active. Do not enable admin email codes until delivery and recovery access are verified.
- Before any production upgrade run ops/integrity.sql in the selected database. Investigate nonzero counts privately. Never use guessed account IDs. Do not import recovery-only changes into production.
