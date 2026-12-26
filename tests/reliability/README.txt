Disposable reliability / shared-edit acceptance (2026-12-03)

These fixtures refuse any database except gml_regression_reliability_20261203.
Use only the authorized NAS with an internal Docker network, no published ports,
external HTTP blocked except the fixture host, synthetic data and blocked mail.
Never copy the theme or control scripts to a production installation.

configure.php installs plain WordPress + verified LiteSpeed Cache, chooses a
static home, warms lazy theme settings and leaves AI disabled and paused.
control.php seed uses authoritative source HTML to create synthetic manual
translations. No model is used. The initial seeded cache phase may use the due
operation for deterministic timing; natural-save/template/browser-save phases
must never use due/retry/seed/recalculate to make their assertions pass.

functions.php allows only existing GML inventory/backfill/readiness/cache Cron
hooks during direct native wp-cron requests. This is not a test of unrelated
WordPress jobs, production traffic scheduling, Oxygen or every CDN edge.

browser.py tests actual shared edit impact, explicit confirmation, manual save,
reload persistence and cancelled deletion. browser-final.py captures normal
anonymous routes and the drained admin queue after natural cache recovery.
All browser sessions must be revoked after the bounded test.

The preview is the complete bounded set of current stored resource references,
not every DOM occurrence or unknown future page. More than 1000 references
blocks mutation. Existing global TM uniqueness and missing-only inventory saves
remain unchanged. No per-page translation override is introduced.
