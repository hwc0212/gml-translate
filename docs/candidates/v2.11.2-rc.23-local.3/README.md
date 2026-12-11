# GML Translate 2.11.2-rc.23-local.3 — review candidate

The native **Manual Publishing** entry prepares an exact human translation before its source is saved and protects the selected new work while global AI remains enabled. It does not publish the source, overwrite existing translations or force indexability.

- [Install the tested ZIP](gml-translate-2.11.2-rc.23-local.3.zip) · [SHA-256](gml-translate-2.11.2-rc.23-local.3.zip.sha256)
- [Current Git/lock delivery record](DELIVERY_REPORT.txt) · [Source mapping](COMMITTED_SOURCE_MAPPING.json)
- [Frozen isolated acceptance and screenshots](REPORT.html) · [Plain report](REPORT.txt) · [Test guide](TEST-GUIDE.txt)
- [Minimal refinement diffs against the saved local.2 working baseline](MINIMAL-DIFFS.zip)
- [Full database results](DATABASE_RESULTS.txt) · [Native installation results](INSTALLER_TEST_RESULTS.json) · [Live-gap browser result](LIVE_GAP_BROWSER_RESULT.json)

The ZIP is **unchanged** from the accepted local.3 artifact, SHA-256 `d3f17342bdb2ce18bd16248af8e0c5a463ee7f2844fadd59b2fd89ecbe0f0dd2`. Its 51 Core runtime files are now committed and locked as Core 0.9.32. `LOCAL-BUILD.json` inside the ZIP records the original pre-commit build; the separate source mapping identifies the current commit. Frozen reports saying “not pushed” describe that earlier acceptance checkpoint, not the later GitHub delivery.

Acceptance: 32 feature scenarios / 398 assertions, 20 real admin-browser checks, 163 full WordPress/MariaDB scenarios including WooCommerce 10.5.3, 41 offline scripts, 311 PHP syntax checks and three native install/upgrade paths. Feature scenarios overlap the full suite; counts are not additive. External providers were blocked; normal unrelated work was positively verified with a mock. See the frozen reports for exact environments and limitations.

New preparation defaults to **declared text and newly observed assets**; old baseline text follows normal AI rules. Optional full-page protection retains the wider old/shared scope. Existing local.2 guards without a scope stay full-page on upgrade. Missing live ES/DE/RU translations still prevent Finish when only FR is prepared. A real declared-text shared-write limit is distinct from a database read error. Invalid/overflow protection fails closed; no force release or automatic-expiry recovery is offered.

The candidate includes previously tested gallery-caption and durable-readiness prerequisites, separated in the Core history. They are not presented as causes of the shared-impact production report. Existing readiness, version gates and internal/external cache invalidation remain. This is not a zero-cache operation, all-cache freshness proof, production verification or universal rollback.

**Development branches and PRs only. No merge, main/base rewrite, tag, GitHub Release, production installation, website edits, AI retry or deployment.**
