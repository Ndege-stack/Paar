# Scheduled reminders

The current free host has no supported scheduler. Do not use an external HTTP trigger. Until migration, warn staff and patients that reminders and background dose tracking are unavailable.

Choose a clinic-approved host with CLI PHP, private persistent LOG_PATH, MySQL advisory locks, HTTPS, SMTP egress and scheduled execution. Test on synthetic staging data with a mail sink. From the application account install one schedule per database on a single worker host.

    */5 * * * * /usr/bin/php /srv/paar/cron.php
    */5 * * * * /usr/bin/php /srv/paar/bin/worker-health.php

Configure the scheduler to alert on nonzero exits. Independently monitor heartbeat age. Check first run, subsequent dose cursor, duplicate suppression, retry exhaustion and retention approval before enabling real delivery. Disable the old schedule before cutover. A fresh heartbeat does not guarantee SMTP delivery.
