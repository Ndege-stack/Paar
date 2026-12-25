# Local verification

Tested with synthetic records, PHP 8.3, MariaDB 11.4, Node 24, a mobile-sized Chrome viewport and a loopback SMTP sink. No production messages sent. A legacy fixture upgraded through migrations 001 to 003. The fresh-schema tests covered dose and appointment handling, broadcast safeguards, CSRF-protected actions, suspension, history retention, one-use reset and administrator codes, session revocation, login throttling, search, CSV export, feedback, health and retry behavior.

The separate local restore drill exported the synthetic database using mariadb-dump, encrypted the dump with a random test key, reopened it and imported it into a separate empty database. Row counts matched across all tables. A damaged archive was rejected. This synthetic test is separate from any clinic-specific recovery exercise. The test client warned about disabled certificate verification on the isolated loopback database. Use verified TLS for remote connections.

Before go-live verify the GitHub Actions run, deployment in a private staging environment, real device and browser coverage, load and alerting thresholds, approved clinic details, privacy sign-off, working mail delivery, an offsite backup and restore of the actual recovery set, and scheduler support. Do not install the full source archive in the document root.

Migration 004 is exercised on isolated fixtures with a missing assigner, missing recipient, absent appointment and a medication belonging to a different patient. The delivery queries exclude quarantined rows. For operational results use the restricted clinic register. No production records belong in CI.
