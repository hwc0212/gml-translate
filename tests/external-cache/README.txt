Isolated LiteSpeed acceptance fixtures (2026-11-27)

These helpers are not runtime components and are excluded from the install ZIP.
They require GML_DATABASE_TESTS=1 and the exact synthetic database name and prefix; never run them against a customer database. The external lab controller additionally requires a newly created NAS Docker internal network with no published ports and records production_data=false.

Required stack: WordPress 7.1.4, MariaDB 10.6, OpenLiteSpeed 1.9.4 / PHP 8.3, LiteSpeed Cache 7.9.4. Use an independent WordPress directory and synthetic pages, users, stored translations and a minimal test theme. Block mail and external provider traffic; do not use production credentials.

configure.php installs the synthetic theme and local EN/DE/FR settings. control.php supports controlled manual edits, review decisions, genuine missing-translation transitions, source index policy, slug/language/publication changes, and private short-lived browser sessions. The due operation is explicit test-only time acceleration of the existing cache hook/cursor and must not be used to claim natural wall-clock behavior.

Natural scheduling acceptance must call the unchanged wp-cron.php without due/time acceleration, allow initial provider-free backfill to settle, and observe the actual lease/cron lifecycle. No fixed completion time is promised. The synthetic unpaused API probe uses a fake key on an internal-only network and must restore its settings afterward. Create the untranslated fixture while AI is still off and wait for the CLI request to finish before enabling the fake API; LSCache CLI shutdown can kick its pending purge queue through a separate ordinary admin-ajax request. Mixing that setup request with the probe can falsely attribute normal scheduler repair to the public check.

browser.py requires the isolated browser harness and a short-lived private cookie file. Revoke sessions and delete that file after use. Never include it in reports or Git.

Final evidence, source hashes, exact install ZIP and explicit untested private-cache/CDN/third-party-sitemap boundaries belong in the release report. Mock adapters and test-theme screenshots are not customer-site or CDN acceptance.
