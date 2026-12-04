# Phase 12D - Final Integration, Security & Deployment Readiness

Latest report: 4 December 2026. Local remediation status: **COMPLETE**.
Branch: `phase12d-final-integration-readiness`.
Baseline: `f3addbc9146d650ec0b3464d6ca9cc461aa46e24`, 800 tests / 8,530 assertions.
No commit, push, merge, tag, production connection or deployment performed.
No application feature, schema or workflow changed. The approved framework update
continues the previous eight-package remediation.

## Final Laravel security remediation - 4 December 2026

Fresh Composer audits of Laravel 13.40.0 returned exit 1 with 16 production
advisories and zero development-only advisories. The two additions since the
previous report were the fluent database-rule and numeric validation advisories.
GitHub's reviewed advisory records establish the Laravel 13 ranges below.

| Affected Laravel 13 range | First patched version | GitHub advisory IDs |
|---|---|---|
| >=13.0.0, <13.41.0 | 13.41.0 | [GHSA-v5ch-g375-82r6](https://github.com/advisories/GHSA-v5ch-g375-82r6), [GHSA-6rv8-qj5v-p8ch](https://github.com/advisories/GHSA-6rv8-qj5v-p8ch) |
| >=13.0.0, <13.43.0 | 13.43.0 | [GHSA-ch34-gjmh-c4hp](https://github.com/advisories/GHSA-ch34-gjmh-c4hp), [GHSA-h84h-g58v-xg2h](https://github.com/advisories/GHSA-h84h-g58v-xg2h), [GHSA-wwq3-m3j5-wv66](https://github.com/advisories/GHSA-wwq3-m3j5-wv66), [GHSA-f3ph-5p6j-34xr](https://github.com/advisories/GHSA-f3ph-5p6j-34xr), [GHSA-cgwv-q695-mj8g](https://github.com/advisories/GHSA-cgwv-q695-mj8g), [GHSA-hv67-wfqj-w9xv](https://github.com/advisories/GHSA-hv67-wfqj-w9xv), [GHSA-hxc4-wvjf-r59p](https://github.com/advisories/GHSA-hxc4-wvjf-r59p), [GHSA-9966-43cq-4mpr](https://github.com/advisories/GHSA-9966-43cq-4mpr), [GHSA-cvfq-f547-rv2g](https://github.com/advisories/GHSA-cvfq-f547-rv2g), [GHSA-559m-v249-7qw2](https://github.com/advisories/GHSA-559m-v249-7qw2), [GHSA-5xc4-gpwg-p8wq](https://github.com/advisories/GHSA-5xc4-gpwg-p8wq), [GHSA-6pxv-c29g-cc5h](https://github.com/advisories/GHSA-6pxv-c29g-cc5h), [GHSA-cq3g-fj94-c8p3](https://github.com/advisories/GHSA-cq3g-fj94-c8p3) |
| >=13.0.0, <13.44.1 | 13.44.1 | [GHSA-c25c-x5r7-2v5m](https://github.com/advisories/GHSA-c25c-x5r7-2v5m) |

The first Laravel release that covers all 16 is 13.44.1. The single-package dry
run returned exit 0 with one update and no installs or removals. Its audit
reflected the installed 13.40.0 state. A temporary lockfile resolved to 13.44.1
and both locked audits returned zero advisories with exit 0. The user approved
13.44.1 after reviewing the revised proposal.

The actual update matched the candidate lockfile byte for byte. Only
`laravel/framework` changed in this continuation, from 13.40.0 to 13.44.1.
`composer.json` remained byte-identical and the previous remediation packages
were preserved. Composer ran with scripts and plugins disabled. Security
advisories were neither suppressed nor ignored.

| Composer check | Before | After install |
|---|---|---|
| `composer audit` | 16 production, 0 development-only, exit 1 | 0 advisories, exit 0 |
| `composer audit --no-dev` | 16 production, exit 1 | 0 advisories, exit 0 |
| `composer validate` | Valid, exit 0 | Valid, exit 0 |
| `composer check-platform-reqs` | PHP 8.3.25, exit 0 | PHP 8.3.25, exit 0 |

The application uses FormRequests for ordinary and SK uploads, with required
files, PDF content and extension validation, and a 10 MiB limit. The SK rule
requires a file on create and legacy edit, and prohibits a replacement while an
SK exists. The focused test in `MonitoringRequirementsTest` verifies that
submitting an ordinary replacement PDF leaves the existing document, contents
and curriculum metadata intact. Existing tests exercise private storage, MIME,
size, validation errors, server-owned inputs, authorization, escaped output,
session and logout, safe external URLs, routing and middleware. Source review
of the installed Laravel patch confirmed that the FormRequest validates the
merged inputs. For these flat required file fields, an upload selected by the
merge passes through the PDF rules, while a surviving non-file value fails
validation. The SK service also validates again before storing the file. Direct
reproduction of the advisory is outside the regression evidence.
The source review found scoped `exists` and `unique` rules and decimal
validation. It found no app uses of the numeric advisory's comparison
or `multiple_of` rules, temporary signed URLs, dynamic Blade components,
Markdown directives or the JSON Schema deserializer.

Targeted regression passed with 312 tests and 2,789 assertions. The sequential
full suite passed with 818 tests and 8,920 assertions. Both Pint runs passed.
No frontend assets or dependencies changed, so the previous frontend build
still applies. Isolated package discovery passed. Route inspection found 85
entries without duplicate route names or method and URI pairs. The scheduler
listed the Monev job for 08:00 Asia/Makassar. All four Composer checks in the
table passed again near the end of validation with exit 0.

MySQL 8.0.30 passed in disposable database `simkur_phase12d_1582e51685b6`.
Same-target publication had one successful writer. Different-target publication
serialized both writes and kept one current published curriculum. Manual and
automatic Monev reminders avoided duplicates under contention. The harness
passed 18 fresh migrations, the additive rollback and upgrade rehearsal, and
the injected audit-failure transaction rollback and retry. The isolated
server shut down cleanly. The hosting database engine remains unverified.

Browser QA passed in `laravel13441-18952b15996f` using the guarded loopback
launcher and a fresh disposable database. The run covered login, curriculum
creation, private SK and ordinary PDF uploads, submission, revision and
resubmission, Kaprodi approval, University Admin publication, Faculty
monitoring and manual reminders, Notification Center and logout. The ordinary
PDF returned anonymous HTTP 200 and SK access returned HTTP 404. Both uploaded
files existed exclusively in QA storage. Server-rendered errors for invalid SK
and ordinary PDF were inspected at 390 and 1024 px. The browser and test server
were stopped. The limited visual check covers the representative workflows
and these two error states.

The new before/after records are `laravel13441-baseline.json` and
`laravel13441-final.json` under the existing ignored incident-evidence
directory. The physical SQLite hash remained
`a62bc991976f8fd19733bde0ee092857d7a4a5084e0d294b79e5fbf6658136e0`.
All 19 table fingerprints, the schema fingerprint, the 41-file private
inventory and both quarantined PDFs matched. The SQLite copy passed
integrity and foreign-key checks. No unexpected files appeared in the
protected inventory. `git diff --check` passed.

This continuation modified `composer.lock`, `MonitoringRequirementsTest.php`,
`PHASE-12D-VALIDATION.md`, `DEPLOYMENT.md` and `RELEASE-CHECKLIST.md`.
New QA logs, snapshots and screenshots are under ignored storage paths.

| Gate | Status |
|---|---|
| Local implementation | PASS |
| Integration testing | PASS for the automated and browser scope above |
| Dependency security | PASS for the audited lockfile on 4 December 2026 |
| Engine compatibility | PASS on isolated MySQL 8.0.30 |
| Deployment preparation | CONDITIONAL pending hosting engine verification, restore rehearsal and operator approval |
| Live production | NOT VERIFIED |

`v1.3.0-workflow` remains the release candidate subject to final approval.

The earlier Phase 12D results and incident records follow below.


## Approved eight-package remediation - 4 December 2026

Status: **BLOCKED - newly reported Laravel advisories require an additional decision**.
This section records the release status before the final framework update.
The user authorized exact quarantine, the previously documented eight-package plan,
and repeated isolated validation. No production access or deployment was performed.

### Authorized quarantine and baseline

Both exact incident paths were canonicalized, verified as regular non-aliased files,
matched the recorded SHA-256 and 76-byte size, and had zero development document
references. Only those two files were moved, with no overwrite or permanent deletion:

- curricula/10/documents/1b097727-490d-449e-aef8-3fdecf75402a.pdf
- curricula/10/documents/5f1f45ce-f5c1-481a-8566-c8ab0149389f.pdf

Destination: storage/logs/phase12d-recovery-1e79e04904/quarantine-20261130/.
Manifest: quarantine-20261130-manifest.json in that incident directory, recording
original/destination paths, hashes, zero references and authorization. Both hashes
remain 7fef0d8820b2ec446627e8daa4521746eaf88040ef726e39b32684b995b7f005.
Git check-ignore confirms the evidence/quarantine is ignored and outside public.
Existing backups and reports were preserved. No database write/restore/reseed occurred.

Post-quarantine baseline: security-baseline.json plus security-baseline.sqlite in
that same incident directory. It explicitly records the authorized move separately:
41 legitimate private files and two quarantined PDFs; all 19 table fingerprints,
schema, copy integrity/FK checks, and development physical SQLite SHA-256:
`a62bc991976f8fd19733bde0ee092857d7a4a5084e0d294b79e5fbf6658136e0`.
No failed comparison has been hidden by replacing a baseline.

### Final QA isolation changes

- tests/qa-console.php allows only schedule:list, route:list and package:discover.
  It reuses the canonical browser guard, sets run-specific bootstrap caches before
  application creation and verifies effective DB/storage/cache before execution.
  schedule:run and arbitrary mutation commands are rejected. Normal cache and
  scheduler withoutOverlapping protections remain unchanged.
- Shared prepareBootstrapCaches removes duplicate router setup; effective cache
  lock_path is checked as well as its data path.
- Console regression checks package discovery, route and scheduler inspection,
  unchanged disposable SQLite bytes, isolated package manifest, and rejected
  execution commands/unsafe paths. Tests use disposable fixtures, never unsafe
  writes to actual development resources.
- MySQL harness now isolates each run's storage, logs, view and bootstrap caches;
  worker processes share only that disposable run. Reports use a new per-database
  path instead of overwriting prior result.json evidence.
- Composer ran with --no-scripts. No setup, migrate, vendor publish or ordinary
  Artisan command was invoked against development. Package discovery was executed
  through qa-console.php. PHPUnit was invoked directly, using its existing forced
  testing/:memory: configuration and pre-provider safety guard.
- Run PHPUnit commands sequentially: Storage::fake shares its default directory
  across independently launched suites. One overlapping attempt caused fixture
  races; it is not counted as a pass and no assertions were weakened. A subsequent
  attempt hit Windows VirtualAlloc paging-file exhaustion; results below must be
  from completed serial runs. Do not terminate unrelated user processes to free RAM.

### Approved dependency changes

composer.json is unchanged. composer.lock changes exactly eight package versions;
zero package additions/removals. PHP 8.3.25 and Laravel major 13 are preserved.

| Package | Previous | Installed | Classification |
|---|---|---|---|
| laravel/framework | v13.33.0 | v13.40.0 | Direct / production |
| laravel/prompts | v0.3.24 | v0.3.25 | Transitive / production |
| symfony/http-foundation | v7.4.19 | v7.4.24 | Transitive / production |
| symfony/http-kernel | v7.4.19 | v7.4.24 | Transitive / production |
| symfony/mailer | v7.4.19 | v7.4.24 | Transitive / production |
| symfony/mime | v7.4.19 | v7.4.22 | Transitive / production |
| symfony/routing | v7.4.18 | v7.4.24 | Transitive / production |
| symfony/yaml | v7.4.18 | v7.4.23 | Transitive / development |

The original 15 advisory IDs are absent from the latest audit. Immediately after
installation on 30 November both audits returned zero advisories. Rechecking on
4 December returned **14 different advisories**, all for production dependency
laravel/framework 13.40.0; development-only advisories: **0**. The security gate
therefore remains BLOCKED despite successful installation. No advisory was ignored.
Evidence: phase12d-security-audit.json and phase12d-security-production-audit.json.
Composer 2.4.1 command options were checked; validate and check-platform-reqs PASS.

### Newly reported advisory assessment and proposed next step

All entries below are the direct production dependency laravel/framework 13.40.0.
Ranges/severity/fixes come from linked GitHub reviewed advisories (checked 4 December).
Applicability is a scoped source-audit inference, not exploitation proof. Existing
Policies/services do not justify dismissing framework validation vulnerabilities.

| Advisory | Severity | Affected Laravel 13 | First fix | Application assessment |
|---|---|---|---|---|
| [CVE-2026-142644](https://github.com/advisories/GHSA-h84h-g58v-xg2h) / PKSA-16fm-tg19-kz9f | Moderate | >=13.0.0, <13.43.0 | 13.43.0 | Decimal rules used for SKS; evaluate resource-exhaustion exposure; no exploit claimed. |
| [CVE-2026-142643](https://github.com/advisories/GHSA-wwq3-m3j5-wv66) / PKSA-nrwf-drgv-dtyn | Moderate | >=13.0.0, <13.43.0 | 13.43.0 | Exists rules use integer IDs and scope predicates; recheck malformed scalar inputs on MySQL. |
| [CVE-2026-142624](https://github.com/advisories/GHSA-f3ph-5p6j-34xr) / PKSA-6gnv-zb3x-x4nv | Moderate | >=13.0.0, <13.43.0 | 13.43.0 | No nested sometimes rules found in scoped application scan. |
| [CVE-2026-142623](https://github.com/advisories/GHSA-cgwv-q695-mj8g) / PKSA-zqv1-wb2k-m778 | Moderate | >=13.0.0, <13.43.0 | 13.43.0 | No application JsonSchema deserializer use found. |
| [CVE-2026-142642](https://github.com/advisories/GHSA-hv67-wfqj-w9xv) / PKSA-c3qv-pyjx-rn63 | Moderate | >=13.0.0, <13.43.0 | 13.43.0 | Blade components used; no demonstrated untrusted Stringable attribute path. |
| [CVE-2026-142641](https://github.com/advisories/GHSA-hxc4-wvjf-r59p) / PKSA-4zx3-v5y3-4kd2 | Moderate | >=13.0.0, <13.43.0 | 13.43.0 | PDF/SK uploads are relevant; service validation and crafted multipart inputs need retesting. |
| [CVE-2026-142638](https://github.com/advisories/GHSA-9966-43cq-4mpr) / PKSA-3x2y-3rbt-8qtd | Moderate | >=13.0.0, <13.43.0 | 13.43.0 | No dynamic-component use found in application views. |
| [CVE-2026-142625](https://github.com/advisories/GHSA-cvfq-f547-rv2g) / PKSA-xggw-63vc-6cjz | Moderate | >=13.0.0, <13.43.0 | 13.43.0 | Login/user email validation is relevant; max length alone is not proof against regex work. |
| [CVE-2026-142635](https://github.com/advisories/GHSA-559m-v249-7qw2) / PKSA-2jm5-zg8t-gmsk | Moderate | >=13.0.0, <13.43.0 | 13.43.0 | Hosting proxy topology unknown; local authorization is not proof of proxy safety. |
| [CVE-2026-142626](https://github.com/advisories/GHSA-5xc4-gpwg-p8wq) / PKSA-zz6c-99qn-3hnd | Low | >=13.0.0, <13.43.0 | 13.43.0 | No Markdown directive/rendering use found in application views. |
| [CVE-2026-142634](https://github.com/advisories/GHSA-6pxv-c29g-cc5h) / PKSA-qvhs-ry2j-51w5 | Moderate | >=13.0.0, <13.43.0 | 13.43.0 | Services whitelist metadata; regression must preserve scope and server-owned fields. |
| [CVE-2026-142645](https://github.com/advisories/GHSA-v5ch-g375-82r6) / PKSA-ttj4-387d-f4dg | Moderate | >=13.0.0, <13.41.0 | 13.41.0 | No app temporarySignedRoute usage found; downloads use authorization. |
| [CVE-2026-142647](https://github.com/advisories/GHSA-6rv8-qj5v-p8ch) / PKSA-z7tc-rpn4-1cc2 | Moderate | >=13.0.0, <13.41.0 | 13.41.0 | No app temporarySignedRoute usage found; downloads use authorization. |
| [CVE-2026-142611](https://github.com/advisories/GHSA-cq3g-fj94-c8p3) / PKSA-nbbk-znnv-3y2b | Moderate | >=13.0.0, <13.43.0 | 13.43.0 | No matching wildcard array rules established; retain validation regression. |


Proposed additional step: laravel/framework **13.40.0 -> 13.43.0** only.
Dry-run resolves 0 installs / 1 update / 0 removals under current PHP constraints.
No major upgrade or composer.json change is required. It changes validation,
request/file merging, component escaping and URL behavior; repeat relevant security,
workflow, browser, MySQL and full-suite regression after approval. The dry-run audit
still describes installed 13.40.0; it is NOT proof of a clean patched installation.
This exceeds the explicitly approved old eight-package version plan, so it was
NOT applied. Required decision: approve this single additional framework update.

### Validation results for the installed eight-package plan

- Isolation regression: 11 tests / 43 assertions PASS.
- Completed targeted serial regression: 239 tests / 2,851 assertions PASS
  (phase12d-security-targeted-completed.txt). Coverage includes auth/scope/CSRF,
  required metadata, PDF/SK, snapshots, publication/workflow, reminders, notifications,
  timezone, release/seeder/database guard and browser/console isolation.
- Full suite: 817 tests / 8,913 assertions PASS (161.228 seconds; phase12d-security-full-completed.txt).
- MySQL 8.0.30: PASS, disposable database simkur_phase12d_350f5ff64a5f. Same-target
  publication accepts one writer; different-target publication retains one published
  invariant. Concurrent manual reminders reject duplicate dispatch; concurrent Monev
  produces no duplicate milestones. Eighteen fresh migrations, additive legacy upgrade,
  audit-failure rollback and retry PASS. Per-run result.json preserved under
  storage/logs/phase12d-mysql/simkur_phase12d_350f5ff64a5f/. Isolated server stopped.
  Optional component/ICU warnings remain; this is not verification of hosting or load.
- Browser: isolated security-eaa05c42179e run; creation/private SK/ordinary PDF,
  semester/course assignment, submit, revision/resubmit, Kaprodi approval, University
  publication, Faculty reminder/cooldown/history, notifications, public detail/search,
  logout homepage and keyboard/Escape/backdrop mobile drawer verified. Ordinary PDF
  anonymous 200; SK anonymous 404. Actual uploaded UUIDs exist only in QA storage.
  Five widths (1440/1024/768/390/360), automated overflow checks and representative
  screenshots inspected. Existing narrow table-cell wrapping remains; no redesign.
  Browser scripts needed continuation after navigation timing issues; the initial
  validation-alert screenshot assertion did not complete reliably. HTTP validation
  is covered by passing targeted tests; do not claim a complete visual error-state audit.
  Browser and local server stopped before completed serial suite runs.
- Composer validate and PHP 8.3.25 platform requirements PASS; full/prod audits FAIL
  with 14 new production advisories, zero dev-only. No dependency beyond eight applied.
- Pint dirty/full PASS; git diff --check PASS.
- Frontend: previous npm ci/build PASS remains applicable; no CSS/JS/package.json or
  package-lock change. No build rerun required for test tooling/PHP dependency updates.
- Isolated package discovery PASS. Route list: 85 entries, no duplicate nonempty names
  or method+URI keys. Scheduler remains 0 8 * * * with Asia/Makassar from app config.
  No reminder command was invoked against development. No default config cache exists.
- Final integrity: PASS. security-baseline.json and security-final.json match exactly:
  unchanged physical hash, 19 table fingerprints, schema, 41 legitimate private
  file hashes and two quarantine hashes; copy integrity ok and no FK violations.
  The evidence script initially compared SQLite tuples to JSON lists and falsely
  asserted a difference. Comparing both saved JSON records established zero differing
  keys; normalization was corrected. Neither baseline nor final evidence was replaced.
  security-comparison.json records this diagnostic, not an unexplained data mutation.

Files added this continuation: tests/qa-console.php. Modified: composer.lock,
tests/BrowserQaEnvironment.php, tests/browser-qa-router.php,
tests/Feature/BrowserQaIsolationTest.php, tests/mysql-concurrency.php,
docs/PHASE-12D-VALIDATION.md, docs/DEPLOYMENT.md, docs/RELEASE-CHECKLIST.md,
docs/DEVELOPMENT-PLAN.md. Existing Phase 12D WIP in README, other docs and three
integration/security tests is retained. Incident manifests, copies, screenshots and
runtime evidence remain ignored/private, not intended source artifacts.

### Readiness decision

| Gate | Status | Practical limit |
|---|---|---|
| Local implementation | PASS | Approved tooling and eight-package changes only |
| Integration testing | PASS | Completed targeted and browser evidence above |
| Security | BLOCKED | 14 new Laravel production advisories; 13.43.0 approval needed |
| Tested engine | PASS for MySQL 8.0.30 | Hosting engine/version not verified |
| Deployment preparation | CONDITIONAL | Runbook ready; security/hosting/restore gates remain |
| Live production | NOT VERIFIED | No cPanel access, deployment or live smoke test |

Recommended candidate tag remains v1.3.0-workflow after all release gates and operator
approval; verify availability then. No tag/commit/push/merge/deploy performed.
Testing-best-practices remains unavailable; existing PHPUnit conventions used under
user authorization. No new application feature, schema or workflow change.
This report does not authorize deployment. The required next decision is limited
to the additional framework 13.43.0 update and its regression, as section 6 of the
current user attachment requires reporting material version-plan differences before
applying them.

---

## Recovery continuation - 29 November 2026 (latest evidence)

This section supersedes the initial STOP report below without concealing that
incident. User explicitly authorized containment, a documented new baseline,
isolation fixes, resumed validation and an advisory investigation. No PDF removal,
restore/reseed, dependency update or hosting action was authorized or performed.

### Containment and SQLite investigation

No old Phase 12D browser/server processes remained at containment. Process inspection
was scoped to the QA profile/port; unrelated Chrome/MySQL services were not stopped.
Development DB: `C:/laragon/www/Dashboard-Kurikulum-UNG/database/database.sqlite`.
Development document disk: `storage/app/private-documents`; local disk: `storage/app/private`.

Incident evidence/backup: `C:\laragon\www\Dashboard-Kurikulum-UNG\storage\logs\phase12d-recovery-1e79e04904` (ignored, outside public).
Contains physical.sqlite, consistent.sqlite created using SQLite online backup from
read-only source, baseline.json, sqlite-diagnostics.json and introduced-pdfs copies.
No WAL/SHM/journal sidecars existed at capture. Original hash before/after backup
was identical. Integrity/FK/metadata diagnostics ran on the copy, not original.

- `PRAGMA integrity_check`: ok; `foreign_key_check`: empty.
- Copy journal mode: delete; no evidence supporting a WAL checkpoint explanation.
- Page size 4096, 68 pages, free pages 0, UTF-8, user_version/application_id 0.
- Schema fingerprint at containment: `a06122823c208ca0b2b66cfa7cc480cbcc722befc856d204d9fc1bf074f76e33`.
- All 19 table fingerprints still match pre-incident evidence. No logical data loss
  or corruption was found. This conclusion includes row hashes, not just counts.
- Initial DB mtime (06:23:56 on 29 November) matches the earlier default-context
  schedule:list command. The second incident below reproduces its physical-write
  mechanism. Attribution of the FIRST incident is high confidence, not byte-level
  proof: no pre-incident physical backup or connection trace was retained.
  Historical schema changes cannot be proved/disproved from row-only evidence.

The new baseline is explicitly post-incident: SQLite SHA-256
`267cef80068bf6d0a5512e984af9de72ca0e32a6c5a9d1ce4e758c040a7537d2`, 43 private files
(41 pre-existing + 2 incident PDFs), row/schema fingerprints and copy integrity result.
It does not replace the retained original before/after incident evidence.

### Exact introduced file inventory and cleanup recommendation

Both files are 76 bytes; SHA-256
`7fef0d8820b2ec446627e8daa4521746eaf88040ef726e39b32684b995b7f005`.
Paths relative to development documents root:

| Path | mtime (local WITA) | Associated old QA scenario | Development references |
|---|---|---|---|
| curricula/10/documents/1b097727-490d-449e-aef8-3fdecf75402a.pdf | 2026-11-29 06:23:55.209977 | Required SK, disposable curriculum 10 / document 18 | 0 |
| curricula/10/documents/5f1f45ce-f5c1-481a-8566-c8ab0149389f.pdf | 2026-11-29 06:24:09.835582 | Ordinary PDF, disposable curriculum 10 / document 19 | 0 |

Neither path existed in the pre-incident inventory; no file collision or overwrite
of an original PDF occurred. Do not delete all curricula/10 or orphan documents.
**Approval-only recommendation:** recheck exact hashes and zero development references,
then quarantine ONLY these two exact paths into the incident evidence directory,
preserving metadata and recording the move. Leave all other files/database untouched.
No quarantine/delete has been executed. A separate explicit approval is required.

### Confirmed storage root cause

A loopback diagnostic with no database bootstrap reproduced the old configuration:
PHP 8.3.25 built-in server, variables_order=GPCS, getenv(LARAVEL_STORAGE_PATH) has
the QA value, but both $_ENV and $_SERVER lack it. Laravel Application::storagePath
reads those superglobals, not getenv directly, so it returned project/storage.
DB_DATABASE uses Laravel's env resolver and did reach the disposable database.
Thus separate database records did not imply separate file storage. No hardcoded
private path was found in upload services: both ordinary PDF and SK reuse
DocumentService and Storage::disk('documents'). Config/filesystems derives the root
from storage_path. No production storage configuration was changed.

### QA-only isolation architecture and regression

New test tooling (not registered in application bootstrap):
- tests/BrowserQaEnvironment.php: canonical path and effective-config guard; explicit
  useStoragePath BEFORE config load; after-config hook runs before providers and
  sets a single disposable SQLite connection plus documents/local/public disks,
  file cache/session, compiled views and logs inside the run. Rechecks before request.
- tests/browser-qa-router.php: loopback-only; rejects external config/route cache,
  incorrect PHP upload/system temp paths and cached config. Restricts static serving
  to existing public assets. Uses the actual HTTP kernel, auth, policies and CSRF.
- tests/browser-qa-server.php: preflight before opening loopback port 8129; passes
  absolute run path and PHP -d upload_tmp_dir/sys_temp_dir to the child explicitly.
- tests/Feature/BrowserQaIsolationTest.php: 9 tests / 30 assertions PASS; accepted
  isolated resources, protected DB/doc/local/session/view overrides rejected before
  sentinel changes, cached PHP config not executed, missing/relative/traversal and
  Windows junction aliases rejected, document disk writes/deletes remain inside QA,
  traversal cleanup rejected. Fixtures are disposable, not actual development paths.

Guard requires an existing run immediately under canonical storage/logs/qa-runs,
with all expected database/storage/cache/temp directories. Aliases/junctions,
symlinks, observed hardlinks and absent/ambiguous paths are rejected. No recursive
cleanup API exists. Unsafe startup fails closed; normal development/production startup
and existing PHPUnit TestCase guard are untouched. These are local operator tools,
not a hostile same-user filesystem sandbox; run directories must remain operator-owned.

Safe run used: `C:\laragon\www\Dashboard-Kurikulum-UNG\storage\logs\qa-runs\phase12d-fc7264333af4`.
Start an already prepared run with `php tests/browser-qa-server.php <absolute-run>`.
Prepare its database using a consistent copy, never migrate:fresh development;
create directories listed in verifyPaths and copy required private fixtures into
run/storage/app/private-documents. Never mount/junction that directory to development.
The launcher also performed a successful HTTP startup check after browser verification.

Browser workflow repeated through this guard: create + required SK, ordinary PDF,
semester/course/attachment, submit, revision/resubmit, Kaprodi approve, University
publish, Faculty reminder/monitoring/cooldown/history, Notification Center, public
PDF 200 and SK 404, logout home, keyboard/Escape/backdrop drawer. Screens at
1440/1024/768/390/360; width checks pass, representative screenshots inspected.
New document UUIDs exist exclusively in QA storage, not development. Private SK
remains absent from public access. Evidence: phase12d-recovered-*.png and
phase12d-recovered-documents.json under ignored storage/logs. Browser scripts are
local evidence, not production endpoints. Physical devices/full accessibility audit
remain outside this verification.

### Security advisory investigation and approval-only remediation

Current lock and vendor versions remain unchanged. Production-only Composer audit
reports 14 advisories / 6 packages; full audit 15 / 7. symfony/yaml is dev-only via
laravel/roster (Boost), not part of --no-dev installation. The other Symfony packages
are transitive framework dependencies (http-foundation also via fruitcake/php-cors;
mime also via mailer). PHP 8.3.25 platform check PASS. No untrusted parser/proxy/mail
call paths were inferred solely from a package being installed.

The table lists the affected range/fix on the installed major branch, not all older
maintained branches. "Not stated" means the consulted maintainer notice did not
supply a severity; no severity was invented. Composer output omitted ranges/severity,
so maintainer advisories below were consulted directly. Applicability assessments
are code/config audit inferences, not exploitation proof or a penetration test.

| Package / installed | Advisory / source | Severity | Affected 7.x/13.x range | First fixed in branch | Dependency / deployment | Applicability assessment | Remediation / compatibility |
|---|---|---|---|---|---|---|---|
| `laravel/framework` v13.33.0 | [CVE-2026-128083](https://github.com/advisories/GHSA-63hm-g96r-2m2q); PKSA-yxbx-3c9s-cjt9 | Low | `>=13.0.0, <13.40.0` | 13.40.0 | Direct / production | No app Concurrency::run calls found; trigger not demonstrated. | Patch to proposed version below. Regression task-process handling; stay on Laravel 13. |
| `symfony/http-foundation` v7.4.19 | [CVE-2026-121619](https://github.com/symfony/symfony/security/advisories/GHSA-xg2q-4rrq-657q); PKSA-nxjs-s6hn-vb6m | Moderate | `>=7.2, <7.4.23` | 7.4.23 | Transitive / production | No private_ranges trusted-proxy setting found; actual hosting proxy policy unknown. | Patch to proposed version below. Recheck forwarded IP/HTTPS handling. |
| `symfony/http-foundation` v7.4.19 | [CVE-2026-133748](https://symfony.com/cve-2026-133748); PKSA-7b9s-mkdg-qfhs | Not stated | `>=7, <7.4.23` | 7.4.23 | Transitive / production | No NoPrivateNetworkHttpClient use found; external document links are not fetched. | Patch to proposed version below. Retest IP/subnet matching if later used. |
| `symfony/http-foundation` v7.4.19 | [CVE-2026-135802](https://symfony.com/cve-2026-135802); PKSA-qgp8-6q73-5w6n | Not stated | `>=7, <7.4.23` | 7.4.23 | Transitive / production | Base URL generation is relevant; hosting rewrite/docroot unknown. QA router is loopback only. | Patch to proposed version below. Retest login form actions, asset URLs, redirects, docroot. |
| `symfony/http-foundation` v7.4.19 | [CVE-2026-135801](https://symfony.com/cve-2026-135801); PKSA-mfk7-7n9q-vfyt | Not stated | `>=7.3.7, <7.4.23` | 7.4.23 | Transitive / production | App Policies still enforce access; upstream path/WAF rules require hosting inspection. | Patch to proposed version below. Retest front-controller path handling and WAF rules. |
| `symfony/http-foundation` v7.4.19 | [CVE-2026-118514](https://symfony.com/cve-2026-118514); PKSA-24ph-xkrh-y79j | Not stated | `>=7, <7.4.23` | 7.4.23 | Transitive / production | No Symfony SecurityBundle/MethodRequestMatcher usage found; Laravel middleware protects routes. | Patch to proposed version below. Retest HEAD/GET authorization. |
| `symfony/http-kernel` v7.4.19 | [CVE-2026-133743](https://symfony.com/cve-2026-133743); PKSA-k1tg-4k6j-w4xf | Not stated | `>=7, <7.4.24` | 7.4.24 | Transitive / production | No Twig inline fragment or SubRequestHandler use found. | Patch to proposed version below. Retest request/proxy handling; patch foundation alongside kernel. |
| `symfony/http-kernel` v7.4.19 | [CVE-2026-123339](https://github.com/symfony/symfony/security/advisories/GHSA-wg5q-m2ww-f3c9); PKSA-3gxv-7xhq-mgmz | Low | `>=7, <7.4.23` | 7.4.23 | Transitive / production | No Twig/ESI inline fragments found; affected call path not established. | Patch to proposed version below. Retest request context; superseded fix also requires 7.4.24. |
| `symfony/mailer` v7.4.19 | [CVE-2026-133751](https://symfony.com/cve-2026-133751); PKSA-vqxj-j8fm-1q3k | Not stated | `>=7.3, <7.4.24` | 7.4.24 | Transitive / production | Notifications are in-app DB writes; no SMTP feature invoked by current workflow. | Patch to proposed version below. Retest SMTP if enabled; require_tls fallback changes. |
| `symfony/mailer` v7.4.19 | [CVE-2026-133755](https://symfony.com/cve-2026-133755); PKSA-9r8k-3vgs-8f3v | Not stated | `>=7.3, <7.4.24` | 7.4.24 | Transitive / production | No SMTP dispatch in current workflow; future STARTTLS setup would matter. | Patch to proposed version below. Retest SMTP transport error handling if enabled. |
| `symfony/mime` v7.4.19 | [CVE-2026-45070](https://symfony.com/cve-2026-45070); PKSA-wtxr-p26d-nn42 | Not stated | `>=7, <7.4.22` | 7.4.22 | Transitive / production | MIME validation is used; untrusted MIME parameter names for email not found. | Patch to proposed version below. Header parameter names become stricter; retest uploads/downloads. |
| `symfony/routing` v7.4.18 | [CVE-2026-133746](https://symfony.com/cve-2026-133746); PKSA-pbtx-4qgh-mmkh | Not stated | `>=7, <7.4.24` | 7.4.24 | Transitive / production | Laravel named-route generation used; no Symfony URL generator call from app found. | Patch to proposed version below. Retest generated URLs and clear route cache. |
| `symfony/routing` v7.4.18 | [CVE-2026-133754](https://symfony.com/cve-2026-133754); PKSA-2vy6-qchn-f13r | Not stated | `>=7, <7.4.24` | 7.4.24 | Transitive / production | No dynamic host placeholders in app routes found. | Patch to proposed version below. Retest host/URL encoding; no Symfony major upgrade. |
| `symfony/routing` v7.4.18 | [CVE-2026-118516](https://symfony.com/cve-2026-118516); PKSA-y8c5-1b7f-r1gj | Not stated | `>=7, <7.4.23` | 7.4.23 | Transitive / production | No host placeholders; Laravel authorization not path-only upstream rules. | Patch to proposed version below. Rebuild route cache; retest route binding/authorization. |
| `symfony/yaml` v7.4.18 | [CVE-2026-123792](https://github.com/symfony/symfony/security/advisories/GHSA-hwfg-qwvh-2wfx); PKSA-nktx-f1n1-b4yd | High | `>=7.0.0, <7.4.23` | 7.4.23 | Transitive / development-only | Dev-only via laravel/roster (Boost); no user YAML parser in app found. | Patch to proposed version below. Retest developer tooling; YAML parsing edge cases corrected. |

Smallest solver-verified plan found (no major upgrade):

| Package | Installed | Proposed |
|---|---|---|
| laravel/framework | 13.33.0 | 13.40.0 |
| laravel/prompts | 0.3.24 | 0.3.25 (required by framework update) |
| symfony/http-foundation | 7.4.19 | 7.4.24 |
| symfony/http-kernel | 7.4.19 | 7.4.24 |
| symfony/mailer | 7.4.19 | 7.4.24 |
| symfony/mime | 7.4.19 | 7.4.22 |
| symfony/routing | 7.4.18 | 7.4.24 |
| symfony/yaml | 7.4.18 | 7.4.23 |

Dry-run without dependency expansion resolves exactly 8 updates / 0 additions /
0 removals. Seven-package attempt correctly failed on prompts requirement. A trial
with -W proposed 51 updates + 1 addition and was rejected as unnecessarily broad;
none of those changes was applied. No --ignore-platform-reqs or advisory ignore used.
The dry-run still reports the CURRENT installed advisories; it is not a clean audit
of a patched installation. composer.json/lock have no diff and vendor stays unchanged.

Approval-only command (DO NOT run without explicit approval):

```sh
composer update laravel/framework:13.40.0 laravel/prompts:0.3.25 symfony/http-foundation:7.4.24 symfony/http-kernel:7.4.24 symfony/mailer:7.4.24 symfony/mime:7.4.22 symfony/routing:7.4.24 symfony/yaml:7.4.23 --no-scripts --no-interaction
```

After approval: review exact lock diff, run necessary autoload/package discovery
safely, repeat platform/full/--no-dev audit, clear/rebuild route cache, regress auth,
proxy/URLs, uploads/downloads, workflow, QA guard and full suite; repeat browser and
integrity checks. Recheck hosting PHP/engine before deployment. No broad composer
update, Laravel major upgrade or new unrelated dependency is recommended.

### Final recovery validation

- Isolation regression: 9 tests / 30 assertions PASS.
- Targeted recovery/integration regression: 110 tests / 1,113 assertions PASS
  (before one extra cleanup assertion; final suite includes it).
- Full suite: **815 tests / 8,900 assertions PASS** (final run).
- Pint: PASS; git diff --check: PASS.
- Frontend npm ci/build prior PASS remains applicable: no CSS/JS/package/lock changed.
- Route registration and 08:00 Asia/Makassar scheduler verified again; no production
  reminder invocation. MySQL 8.0.30 results/harness preserved and reviewed: exact
  isolated server/datadir/port, random test DB only, no drop/cleanup API, explicit
  QA document root, no production credentials. Browser-only changes do not affect
  that harness, so no redundant concurrency rerun; hosting engine still unverified.
- Final development integrity: **FAILED physical hash comparison**; all 19 table
  fingerprints, schema and all 43 private file hashes remain unchanged.

### Final integrity STOP and confirmed CLI cache write (report finalized 30 November)

The final comparison failed after the operator ran `php artisan schedule:list`
using normal development configuration. This was an error in the QA procedure:
this command is NOT read-only with the database cache driver. Validation stopped;
no restore, reseed, cleanup or replacement baseline was performed.

- Before: `267cef80068bf6d0a5512e984af9de72ca0e32a6c5a9d1ce4e758c040a7537d2`.
- After: `a62bc991976f8fd19733bde0ee092857d7a4a5084e0d294b79e5fbf6658136e0`.
- Development mtime: 2026-11-29 20:54:17.697571 WITA, matching the command.
- File length remains 278,528 bytes; 24 bytes changed. Header change counters
  increased from 0x50 to 0x52. Other changes are on cache_locks and its expiration
  index pages (15 and 17), including scheduler lock owner/expiration remnants.
- All 19 logical table fingerprints and schema fingerprint are identical.
  Integrity check on the preserved copy returns ok. No domain data loss found.
- All 43 private files remain byte-identical: no new, removed or changed files
  during the recovered run. This includes the two retained initial incident PDFs.

Framework call chain: ScheduleListCommand checks Event mutex existence;
CacheEventMutex::exists uses LockProvider lock()->get(callback); DatabaseLock
inserts then releases/deletes the lock. An empty cache_locks table before and after
therefore does NOT imply an unchanged SQLite file.

Reproduction ran ONLY against schedule-diagnostic.sqlite copied from the preserved
physical.sqlite. Captured SQL was exactly INSERT into cache_locks followed by
DELETE from cache_locks, with zero remaining locks and a changed physical hash.
Evidence: schedule-diagnostic.json, second-incident.sqlite and
second-incident-comparison.json in the incident backup directory above. No
potentially mutating diagnostics ran against the development original.

The browser guard successfully isolates browser processes; it does not intercept
ordinary Artisan commands launched outside that harness. Future QA console checks
must explicitly isolate database AND cache before bootstrapping. Do not rerun
schedule:list in the normal development context during integrity-sensitive QA.
A non-persistent cache can inspect schedule registration but cannot verify actual
production lock state; production lock inspection needs an operator-approved plan.

Readiness: **BLOCKED**. Browser isolation tests and integration passed, but the
final physical-integrity gate failed. Dependency security also remains BLOCKED:
15 advisories require the approval-only patch plan above. Hosting engine/version
and production deployment remain unverified. The two initial PDFs remain untouched,
pending separate approval for the exact quarantine recommendation. No commit,
push, merge, tag or deployment was performed. The unavailable testing-best-practices
skill was not invented or installed; existing PHPUnit conventions were used as
explicitly authorized. No further validation was run after the integrity STOP;
only offline-copy diagnostics and documentation were completed.

---

## Initial Phase 12D evidence (retained history)

## Integrity incident - STOP condition

Final comparison FAILED. Testing was stopped as required; do not interpret the
successful partial results below as approval to release or continue mutation QA.

- Before development SQLite SHA-256: `8f58e679e804b345ec875ad99a6d8dcc27fb9210de6020baf0ba703aa7cf5644`.
- After development SQLite SHA-256: `267cef80068bf6d0a5512e984af9de72ca0e32a6c5a9d1ce4e758c040a7537d2`.
- Every development table count and row fingerprint is IDENTICAL (19 tables).
- All 41 original private files retain their original hashes, including backups.
- Two additional PDFs appeared in development private storage:
  - `storage/app/private-documents/curricula/10/documents/1b097727-490d-449e-aef8-3fdecf75402a.pdf`
  - `storage/app/private-documents/curricula/10/documents/5f1f45ce-f5c1-481a-8566-c8ab0149389f.pdf`
- These match document records 18/19 for curriculum 10 in the disposable browser
  SQLite database. They are absent from its intended isolated document directory.
- Development still has 9 curricula / 17 documents / 45 audits / 30 notifications;
  no durable table data loss/change was found. This does NOT prove the database
  file was never touched. Its physical hash and modification time changed.
- Browser launch used DB_DATABASE plus LARAVEL_STORAGE_PATH overrides. Database
  records were isolated, but the effective HTTP documents disk root was not
  verified before upload and demonstrably was not isolated. This is a QA setup
  defect, not a proven vulnerability in public download authorization.
- Root cause of the SQLite file hash change remains unconfirmed. Do not describe
  it as harmless or restore the file automatically merely because table hashes match.
- Nothing was deleted, moved, reseeded or restored after detection. Evidence is
  retained under ignored `storage/logs/phase12d-*`. QA processes are no longer running.

Severity **High**: failed QA isolation/integrity gate. Before resuming, investigate
read-only, preserve evidence and agree a narrowly scoped recovery. Verify actual
HTTP DB identity AND `Storage::disk('documents')->path(...)` in a private QA-only
bootstrap before any further mutations; do not rely solely on inherited env vars.
Do not introduce a public debug endpoint. Rerun the full integrity cycle afterward.

## Completed evidence before STOP

### Testing isolation and integration

Existing TestCase guard is unchanged: before providers/RefreshDatabase it requires
uncached testing config, only SQLite :memory:, no DB_URL override/production connection.
Guard tests: **6 tests / 27 assertions PASS**, including rejected cached/persistent DB
configuration with a disposable sentinel. Default phpunit.xml remains unchanged.

New tests: **6 tests / 340 assertions PASS** across:
- Phase12IntegrationTest: login, create metadata/required SK/ordinary PDF, semester,
  course attachment, submit, approval, University Admin publication, previous-version
  archive, actors/timestamps/audits/recipients, public ordinary PDF and denied public SK.
  Direct approval plus two revision/resubmission cycles; readiness checked again,
  escaped notes/history, no stale current note and preserved attachment snapshot.
- All ten Faculty monitoring scenarios: distinct-program counts, eligible targets,
  manual dispatch/cooldown/history/authorized notification targets and eligibility
  after submission. Automatic Monev repeated execution coexists with manual messages.
- ReleaseUpgradeRehearsalTest: nullable metadata/document_type additive upgrade
  preserves legacy rows/dates and ordinary-document default in SQLite :memory:.
- RequestForgeryProtectionTest: real PreventRequestForgery checks enabled (unit-test
  bypass overridden); missing token fallback rejects login/reminder/publication,
  PUT metadata, DELETE course and logout with 419; valid logout token succeeds.
  Mutation routes retain web middleware and no GET alias; GET logout is 405.
  This tests token fallback, not a claim that Laravel 13 same-origin checks require
  a token in every valid same-origin browser request.

Critical targeted regression: **220 tests / 2,967 assertions PASS** (integration,
publication, Faculty completeness/reminders, Monev, Notification Center, isolation,
readiness, snapshot, workflow, authentication/authorization, public integration).
Existing Monev tests cover exact +2/+4 years, catch-up, leap-day, WITA boundaries,
inactive/unrelated recipients and repeated execution.

Full suite: **NOT VERIFIED**. Earlier invocation's terminal result was not retained
across continuation; final rerun was interrupted on integrity failure. Do not infer
806 tests / 8,870 assertions PASS from arithmetic. Baseline remains the last known
full passing result until a safe full run completes.

### Independent MySQL concurrency and migration rehearsal

Intended production engine: MySQL according to technical/deployment documents;
actual hosting engine/version NOT VERIFIED. Local existing binary MySQL **8.0.30**
was run as a separate disposable instance, loopback **33316**, unique data directory
`storage/logs/phase12d-mysql/data`. Existing database services were not reconfigured.
No existing database or hosting credentials used.

Standalone `php tests/mysql-concurrency.php` is outside PHPUnit suites. It refuses
other data directories/ports, cached config and invalid database names; creates a
new random `simkur_phase12d_<12 hex>` database after verifying server identity.
Default PHPUnit isolation is neither disabled nor relaxed. Runtime root with empty
password is ONLY for this loopback disposable instance, never a production recipe.
The script does not provision/install/start a system service. For reproduction,
first provision an empty disposable instance at its exact guarded path/port, then
run the harness; do not point it at development or hosting. Retain result.json,
and stop only that isolated server after use. Do not drop arbitrary existing schemas.

Final successful evidence: `storage/logs/phase12d-mysql/result.json`:
- 18 migrations fresh on InnoDB PASS.
- Two PHP processes / independent MySQL connection IDs. Parent program lock forces
  overlap; performance_schema recorded 2-3 simultaneous lock waits per scenario.
- Same publication: one success, one domain rejection.
- Different approved versions: both serialize successfully; exactly one published,
  previous versions archived; 3 publication + 3 archival audits and 6 notifications.
- Two different Faculty actors / different messages: one dispatch, one cooldown
  rejection; one audit and one complete recipient notification group.
- Automatic Monev: both workers complete, exactly 6 notifications for 3 recipients
  and 2 milestones, no duplicate recipient/milestone.
- Injected audit failure: notification/audit rollback, subsequent retry succeeds.
- Additive metadata/document_type upgrade preserves representative old records/dates.

No deadlock occurred in these scenarios. This is not exhaustive deadlock proof:
manual reminder transaction retries up to 3 attempts; publication/Monev default
transaction rollback without custom retry. No speculative locking change made.
MySQL warnings for optional component/ICU paths were nonfatal; regex/replication,
MariaDB and actual hosting version were not tested. This is not production load QA.

### Focused security and performance audit

Policies/Form Requests/services and existing forged-request tests preserve role,
active user, scope, nested resource, status and owner boundaries. No application
runtime dd/dump/var_dump/ray or raw Blade user HTML (`{!!`) found by scoped scan.
No application Concurrency:: usage found for the Laravel advisory trigger.
Named notification targets remain authorized; HTTP/HTTPS URL whitelist and escaping
remain in place. Private SK/public PDF protections and upload failure compensation
are covered by existing regressions. DB/filesystem remain non-atomic.

Route inventory: 87 local routes including development Boost; 86 under production
configuration, no Boost route. No duplicate names/method+URI or debug/test routes
in the application inventory. Vendor local tooling is not claimed to be production
exposure. Tracked-file secret-pattern scan found no candidates for private keys,
AWS/GitHub tokens, populated APP_KEY/DB_PASSWORD, tracked .env/SQLite/private uploads.
This is a limited current-file scan, NOT proof of clean Git history or a pentest.

Performance evidence: existing query-growth tests cover public search/home monitoring,
Faculty listing/detail/readiness, history, dashboard and notifications. Faculty
summary scans versions in chunks of 200 and retains per-program state; pages are 15,
dispatch history 10. Readiness is shared/batched. Monev chunks programs by 100 but
recipient checks/writes grow with recipients and milestones. No caching/index change
introduced. Larger datasets/notification JSON histories need production-like profiling;
no throughput/latency SLA or real production load benchmark is claimed.

### Dependency findings (unresolved)

Composer platform requirements PASS (PHP 8.3.25). `composer audit --format=json`
returned **15 advisories across 7 installed packages**, exit 1. Raw evidence:
`storage/logs/phase12d-composer-audit.json`. Security readiness is BLOCKED pending
applicability triage and separately approved patch/testing; no dependency was updated.
This is High release-triage priority, not a fabricated CVSS for every advisory.

- `laravel/framework`: CVE-2026-128083.
- `symfony/http-foundation`: CVE-2026-121619, CVE-2026-133748, CVE-2026-135802, CVE-2026-135801, CVE-2026-118514.
- `symfony/http-kernel`: CVE-2026-133743, CVE-2026-123339.
- `symfony/mailer`: CVE-2026-133751, CVE-2026-133755.
- `symfony/mime`: CVE-2026-45070.
- `symfony/routing`: CVE-2026-133746, CVE-2026-133754, CVE-2026-118516.
- `symfony/yaml`: CVE-2026-123792.

Laravel task-output issue is rated Low by its advisory and depends on process
Concurrency usage; none found in app code. Source:
https://github.com/advisories/GHSA-63hm-g96r-2m2q .
Symfony base-URL issue depends on deployment/front-controller configuration:
https://symfony.com/cve-2026-135802 . Proper document root must be verified on hosting;
local route success does not prove the host is unaffected. Symfony routing advisory:
https://symfony.com/cve-2026-133746 . Do not assume installed-component advisories
prove an exploitable application endpoint, or dismiss them without triage.

Low documentation defects fixed: README seeder/idempotency contradiction and stale
Kaprodi publication guidance in README/checklist/sitemap/technical/user-flow;
Phase 12B UI note updated to acknowledge Phase 12C reminder controls.

### Browser and build evidence, with failed isolation caveat

Chrome headless exercised 1440/1024/768/390/360 widths; screenshots in ignored
storage/logs. Automated page-width checks and representative screenshot inspection
found no page-level horizontal overflow. Actual forms performed create SK/PDF,
semester/course/attachment, submit, revision/resubmit, approval/publication and logout.
Faculty reminder/history/cooldown, notification, dashboards, master pages and public
search/detail/PDF were viewed. Left mobile drawer Escape/backdrop/keyboard focus
were exercised. Test script initially used obsolete notification/search URLs and
was corrected to existing routes; those were QA script errors, not app defects.
Small mobile metadata table labels wrap within narrow cells; no redesign performed.

**Browser QA is NOT an isolation pass** because its uploads reached development
storage. Preserve screenshots as partial UI evidence only. Physical device testing,
full accessibility/zoom/contrast audit and production browser QA remain unverified.

Node **24.22.3**, npm **11.19.1**, tracked package-lock: npm ci PASS (0 reported npm
vulnerabilities), npm run build PASS (Vite 8.3.8). Existing optional fontaine warning;
no new dependency. Pint PASS after formatting new tests/harness; final later
whitespace-only formatting applied, no app code changed.
Config cache, route cache, view cache and optimize clear PASS with isolated cache
paths/private QA configuration. Initial Windows absolute cache override was rejected;
relative workspace cache paths were used successfully. No default config cache remains.
Scheduler registered daily 08:00 Asia/Makassar; existing command not run in production.

## Deployment, release notes and remaining gates

See updated DEPLOYMENT and RELEASE-CHECKLIST for cPanel upgrade, APP_KEY preservation,
DB/PDF/config backup + restore drill, pending migration inspection, public document
root/private SK, upload limits, cache/cron checks and separate code/asset/config/DB/file
rollback. Never duplicate cron without inspection or copy demo DB/PDF/users into hosting.

Proposed tag **v1.3.0-workflow** was unused in local tags at audit time; recheck remote
before eventual approval. No tag created. Release notes for the candidate:
- Kaprodi review/revision/approval; University Admin confirmed publication.
- Faculty completeness monitoring and scoped manual reminders with 24h cooldown.
- Latest revision note plus retained history, required ratification URL/date/private SK.
- Automatic Minor +2y / Reconstruction +4y reminders, WITA scheduler.
- Fail-fast test DB guard and expanded integration/concurrency evidence.
- Legacy null metadata remains readable, approved incomplete data blocked by readiness;
  preserve old actors/timestamps/snapshots, no automatic production repair/backfill.

| Decision | Status | Reason |
|---|---|---|
| Local implementation | CONDITIONAL | Scoped tests pass; no application mutation required, integrity incident unresolved |
| Integration testing | BLOCKED | Full-suite result missing and QA isolation gate failed |
| Security | BLOCKED | Dependency advisories unresolved; focused checks are not a pentest |
| Engine/concurrency | CONDITIONAL | Local MySQL 8.0.30 PASS, hosting version unknown |
| Deployment preparation | CONDITIONAL | Runbook prepared; release gates and backup restore proof remain |
| Production verification | NOT TESTED | No hosting access/deploy/smoke test performed |

Next work must address the integrity incident first, safely isolate browser runtime
paths, then rerun targeted/full validation and before/after fingerprints. Production
release additionally requires dependency triage/remediation, hosting-version rehearsal,
operator backup restore verification and approval. Do not deploy from this report.

Testing-best-practices skill was unavailable; existing PHPUnit/Laravel conventions
used under prior user authorization. No replacement skill/dependency fabricated.
