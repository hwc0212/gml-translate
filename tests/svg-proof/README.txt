SVG cache-proof acceptance — disposable NAS only

Requires a new internal-only WordPress + real OpenLiteSpeed / LSCache fixture.
PHP entry points require GML_DATABASE_TESTS=1 and reject any database except
gml_regression_svg_20261202 with prefix test_. They create synthetic pages,
manual translations and controlled cache work. Never run against production.

Stabilize the theme's first public render before starting inventory discovery.
WordPress can lazily initialize theme_mods during that render; the baseline
must explicitly assert current manifests and ready target languages. Do not
force old manifests ready or disable the global generation check.

The old-package phase exercises a real missing-render-proof error and simulates
one terminal cache cursor after it; it does not claim six real failures.
The upgrade phase uses controlled due times for the existing cache worker.
The manual-save phase uses the normal TM API and actual scheduled times without
forcing next_due, issuing another retry, or manually recalculating readiness.

The test theme admits existing cache/readiness wp-cron hooks only. It never
runs AI jobs. Fixtures and dependencies are excluded from installation ZIPs.
Normal anonymous URLs carry no authentication, random query or internal crawl
header. The production 60-item backlog, Oxygen installation and PHP 8.4 are not
accepted by this synthetic test. See the release's dated acceptance report.
