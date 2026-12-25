# Using PAAR

## Patients

Read the privacy notice, register and wait for clinic approval. Contact the clinic for a child's account. Sign in and check the date and time on your dashboard. Use Confirm taken only after taking the scheduled dose. An earlier missed entry can be corrected on the same day. If a record looks wrong, contact the clinic. Never change a dose based on a notification. Check Appointments directly even if you have received no email. Use Give feedback to send a category to the admin inbox. Contact your clinic separately for care, privacy or account requests. Sign out on shared devices.

## Clinic administrators

Verify identity and eligibility before approval. Assign a medication only after checking patient, dose, dates and frequency. Stop preserves prior records. Review appointment details before scheduling. Cancel preserves the visit. Suspension blocks access while retaining records. Check the inbox for product feedback. Verify the selected recipient before sending a notification. A broadcast reaches all active patients. Keep exports encrypted and delete temporary copies under clinic policy.

For administrator email verification enter credentials with a blank code, then re-enter credentials with the code within five minutes. Use the approved recovery procedure if delivery fails. Email verification depends on the mailbox used for password resets. Require an independent factor through the identity provider for higher assurance.

## Interfaces and operations

- GET health.php returns JSON status and db fields with 200 for reachable required schema or 503 on database failure. It does not confirm delivery. Where authorized, schedule node bin/check-site.cjs https://your-host/paar/health.php from an independent system. Alert the duty team on consecutive failures and test the alert path.
- POST renew_session.php accepts the session cookie and csrf_token form field. Success returns expires and now as Unix seconds. Missing authentication returns 401, wrong method 405, invalid token 419. Expired sessions can redirect to login.
- Other routes use server-rendered forms with CSRF protection. No supported public clinical API. CSV exports require administrator access. Review access and export logs regularly.
- Daily, check worker freshness, failed deliveries and backups. Weekly, check dependency advisories, disk usage and slow queries. Review retention, restore evidence and downtime drills monthly. Confirm mobile behavior on real devices. List sorting applies to the current page. Search spans pages.
