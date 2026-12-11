# GML Translate 2.11.2-rc.22 / Core 0.9.31 review candidate

These are frozen local acceptance artifacts from 2026-12-07. The current user request authorizes pushing the development branches and updating the two existing PRs. Statements such as "not pushed" in the original reports/LOCAL_COMMITS.json describe the pre-push checkpoint; see the PR discussion for subsequent remote verification and CI results.

This directory is review evidence on a development branch, not a GitHub Release or a deployment. No release tag, production operation or merge is included.

- [Installation ZIP](gml-translate-2.11.2-rc.22.zip), [SHA-256](gml-translate-2.11.2-rc.22.zip.sha256)
- [Acceptance report](ACCEPTANCE_REPORT.txt), [effect preview HTML](RESULT.html), [follow-up boundaries](FOLLOWUP_STATUS.txt)
- [Desktop screenshot](evidence/gallery-after-de-1440.png), [mobile screenshot](evidence/gallery-after-de-390.png), [rc.21 baseline](evidence/gallery-before-de.png)
- [Recorded browser matrix](evidence/BROWSER_CANDIDATE_COLD.json), [database results](evidence/DATABASE_RESULTS.txt), [runtime/Core verification](evidence/VERIFICATION.json)

131 local WordPress/MariaDB scenarios / 2642 assertions; 401 native browser assertions; 303 PHP syntax checks. Local PHP 8.3.37, WooCommerce 10.5.3 and a minimal fixture theme. GeneratePress, production, real screen readers and GML internal-cache HIT remain outside this acceptance. The same installed ZIP was tested; the package does not contain tests or evidence.

SHA-256: `c3d3e16d8261a83f410bc73d9161ba20d7694c69b3425a8db53c5199666cc32c`.

## GitHub email-privacy correction

GitHub rejected unpublished commits with GH007. Only unpublished author/committer email metadata was changed to the authenticated account's noreply address; previously published ancestry is unchanged and no force push is required. Core source trees and all ZIP/runtime bytes are identical to the tested candidate. Translate locks now reference the corresponding reidentified Core commits. Frozen acceptance reports retain the original local SHA values; [NOREPLY_MAPPING.json](NOREPLY_MAPPING.json) and [SOURCE_IDENTITY.json](SOURCE_IDENTITY.json) establish their exact correspondence. Original local commits are preserved on local-only backup refs.
