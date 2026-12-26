Isolated inherited SEO policy and cache notice acceptance

This is a disposable NAS-only fixture, excluded from the installation ZIP.
Requires WordPress, WooCommerce, SEOPress, LiteSpeed Cache 7.9.4 and an actual
OpenLiteSpeed server on an internal Docker network with no published ports.

Never run against a production database. PHP entry points require
GML_DATABASE_TESTS=1, GML_TEST_WP_ROOT, DB_NAME=gml_regression_notice_20261201
and table prefix test_. Configure and policy-tests mutate synthetic settings
and objects; seed/positive-prepare create synthetic manual translations.
The deliberate cache edit affects only synthetic text. No live AI key is used.

Browser sessions are generated privately, tied to their nonce, then revoked.
The test theme's authenticated/nonce-protected AJAX action emits only synthetic
warnings, errors and an unrelated local purge for the preservation check.
It is a fixture dependency, never a product feature or production snippet.

Evidence and ordered NAS drivers: docs/releases/v2.11.2-rc.19/REPORT.txt and the
workspace's dated notice-policy report directory. Negative noindex/canonical
proof coverage is separate from the positive indexable-page verification.
