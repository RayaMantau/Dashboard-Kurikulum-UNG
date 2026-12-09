# Phase 15B — Public Portal Redesign

Validation date **9 December 2026**. Status **COMPLETE for local development**. Branch `phase15b-public-portal-redesign`. Authorized scope is local development of the intermediate public portal. The approved requirements and twelve Phase 15 rules are recorded in [Phase 15 Business Rules](PHASE-15-BUSINESS-RULES.md). The nineteen Phase 14 rules continue to govern persisted Monev obligations and academic history. [Phase 14 Business Rules](PHASE-14-BUSINESS-RULES.md)

## Public navigation and homepage

Desktop and mobile share one primary menu. Beranda opens `home` and Mata Kuliah opens the existing `search` route. The semester course view uses the Mata Kuliah active state. Repositori Dokumen is visible with **Belum tersedia** and has no URL or tab stop. Phase 15C activates it when the repository route is ready. Masuk stays in the header access area and signed-in users retain Dashboard Internal. The brand leads to Beranda. The footer retains its institutional information and the hero describes the portal. Neither surface carried Faculty, Study Program or monitoring navigation links before this phase.

The homepage retains the UNG logo, full name and maroon design. It removes Gambaran Akademik / Kurikulum dalam angka and Lingkup Keilmuan / Fakultas di UNG, including the statistical counts and Faculty preview query. **Kurikulum Aktif Terbaru** has exactly six columns.

| Position | Heading | Value |
| --- | --- | --- |
| 1 | Fakultas | Active Faculty name |
| 2 | Program Studi | Active Study Program and a link to the published curriculum detail |
| 3 | Tahun Perbaikan Kurikulum | Stored `curricula.year`, with a fallback for a missing value |
| 4 | Tanggal Pengesahan | Stored ratification date in Indonesian, or **Belum ditetapkan** |
| 5 | Link File Kurikulum | **Unduh PDF** or **PDF belum tersedia** |
| 6 | Monev Kurikulum | Existing public calendar period and persisted due dates, or **Belum dapat dihitung** |

### Filters and query behavior

- `faculty_id` and `study_program_id` are optional GET identifiers. The default choices are **Semua Fakultas** and **Semua Program Studi**. Active Study Programs with active parents may appear as options even when they have no eligible publication. Their result count is zero.
- A selected Faculty scopes the displayed Study Program options. JavaScript refreshes the options and clears an incompatible selection when Faculty changes. Without JavaScript, choose Semua Program Studi and apply the new Faculty before selecting one of its programs. **Reset Filter** removes both filters and the page number.
- Unknown, inactive, nonpositive, malformed, array and repeated filter values, as well as mismatched relationships, return HTTP 422. The form displays an error for the affected field and withholds results. Users can correct the choice or reset the form.
- The filtered database query determines the count and paginates 15 rows at a time. Pagination appends only validated filters. Ordering is Faculty name and ID, then Study Program name and ID. Eligible programs have at least one Published curriculum. If legacy duplicate publications exist, the existing `published_at DESC, id DESC` tie-break selects the displayed entry without modifying the records.
- The populated fixture issued nine SQL queries for filter choices, count/page, Faculty, current curricula, ordinary document records, current cycles and obligations. The SQLite regression held the same count with one and eleven populated results. Document presence checks use local storage only for ordinary documents from the current page.

### Attachments, authorization and Monev

The attachment link selects the highest-ID ordinary curriculum record with an eligible private-disk path and a present local file, and can fall back to an older eligible file. The existing download endpoint rechecks parent scope, version status, ownership, document type and safe file access. The homepage uses download wording because the endpoint returns an attachment. Legacy external URLs remain stored and available through existing detail surfaces, with no automatic remote fetch or fallback in the homepage column. The authorized same-origin viewer belongs to Phase 15E.

SK, private Monev files and report details stay outside the public projection. Other private academic versions, review notes and audit data remain outside the homepage results. Monev uses the existing public projection over the current persisted cycle and obligations. Minor and Regular versions preserve the Reconstruction deadline. Verified reports awaiting publication and completed obligations retain the Phase 14 behavior and private details. Legacy unresolved anchors display the neutral public label. The portal read path performs no workflow writes.

## Retained public routes

All entries are GET routes. The directory and version breadcrumbs retain the context of the page. The Notification Center's existing internal route names and scope rules remain in effect.

| Named route | Path |
| --- | --- |
| `home` | `/` |
| `search` | `/search` |
| `faculties.index`, `faculties.show` | `/fakultas`, `/fakultas/{faculty:slug}` |
| `study-programs.index`, `study-programs.show` | `/prodi`, `/prodi/{studyProgram:slug}` |
| `monitoring.index` | `/monitoring-kurikulum` |
| `study-programs.curricula.index` | `/prodi/{studyProgram:slug}/kurikulum` |
| `study-programs.curricula.show` | `/prodi/{studyProgram:slug}/kurikulum/{curriculum}` |
| `study-programs.curricula.semesters.show` | `/prodi/{studyProgram:slug}/kurikulum/{curriculum}/semester/{semester}` |
| `study-programs.curricula.documents.download` | `/prodi/{studyProgram:slug}/kurikulum/{curriculum}/dokumen/{document}/download` |

## Validation

| Check | Result |
| --- | --- |
| Focused PHPUnit | Pass. 359 tests and 4,897 assertions. Zero failures, errors, skips, incomplete tests or warnings. |
| Full PHPUnit | Pass. 886 tests and 9,994 assertions. Zero failures, errors, skips, incomplete tests or warnings. The suite added 3 tests and 67 assertions over the Phase 14G baseline. |
| Historical Phase 14G baseline | 883 tests and 9,927 assertions. Phase 15A was a static review. |
| MySQL 8.0.30 / Laravel MySQL | Pass. Disposable loopback schema, 25 migrations and 28 tables. Nine queries on the populated homepage fixture. |
| MariaDB 10.11.19 / Laravel MariaDB and MySQL | Both passed on disposable loopback schemas. Each had 25 migrations and 28 tables, with nine queries on the populated homepage fixture. |
| Chromium | Pass at 360, 1024 and 1440 px. Verified logo, menu, active states, Masuk, removed sections, column order, dependent and combined filters, result count, reset, pagination, empty and neutral Monev states, deep links, attachment download, private access denial, focus, keyboard drawer closure and page overflow. Verified server-rendered filtering with portal JavaScript blocked. |
| Vite and formatting | Production build, Laravel Pint and Git whitespace checks passed. Vite reported the existing optional optimized font fallback advisory. |
| Development SQLite | Physical SHA-256 before and after was `cc2157a57092c80a756d2270168dd8b681acbb652a0a8b3d6f628222fffbdccd`. The schema and all 19 table fingerprints matched. Integrity and foreign key checks passed. |
| Private files | Inventory and SHA-256 matched for 35 private documents, six other private files and two quarantine files. |

The focused run covered the public catalog, course search, Faculty and Study Program deep links, monitoring, document authorization, Phase 14 Monev behavior, internal authentication and authorization. Existing workspace, update drafts, snapshots, publication, verification and revocation, rollover, reminder deduplication and reconciliation, historical resolution and Faculty manual reminder tests ran in the full suite.

The engine harness exercised filters, counts, stable page boundaries, persisted Monev dates, current and archived attachment access and SK denial. Initial MariaDB runs exposed a harness schema enumeration error across two disposable schemas and a MySQL port collision on retry. Using a database-local table count and new loopback ports produced a clean three-driver run. Phase 14G migration, recovery and concurrency results are historical evidence. [Phase 14G Validation](PHASE-14G-VALIDATION.md) · [Phase 14G Upgrade Rehearsal](PHASE-14G-UPGRADE-REHEARSAL.md)

The first two browser attempts stopped on harness text assertions. The third passed at 360 px and then stopped on a Node HTTP client assertion. The final run used complete reads through Node's HTTP client and passed all viewport segments and the no-JavaScript check.

Before runtime, the development SQLite database was inspected read-only with `immutable=1`, with schema, table and file fingerprints recorded. PHPUnit required uncached SQLite `:memory:`, array cache and sessions, and disposable storage and log paths. Browser and console QA verified uncached configuration and paths under dedicated synthetic run directories. SQL engines used disposable loopback instances with verified schema, data directory and port. Evidence is under ignored `storage/logs/phase15b/`.

## Changed files

- Application reads and downloads — `HomeController.php`, `CurriculumMonitoringService.php`, `DocumentService.php`.
- Portal views and styles — public homepage, public layout, public header, shared monitoring table, `public/public.css` and `public/public.js`.
- Regression coverage — `MonitoringRequirementsTest`, `MonevProgressTest`, `MonevReportTest`, `PublicCurriculumDocumentTest`, `PublicFacultyTest`, `PublicHomepageTest`, `PublicPortalIntegrationTest`, `PublicStudyProgramTest` and `UiPolishTest`.
- Specifications — `PRD.md`, `USER-FLOW.md`, `SITEMAP.md`, `UI-SPEC.md`, `TECHNICAL-SPEC.md`, `PHASE-15-IMPLEMENTATION-PLAN.md` and this validation report.

## Phase 15C and release boundary

Phase 15C requires separate approval and owner disposition of legacy classification exceptions. Use the shared effective file authorization for repository results, counts and downloads, and verify eligible archived URLs and bytes before activating the menu item. The viewer, RPS persistence, logout refinement, mandatory effective year and Semester sidebar remain scheduled for their respective phases. The prior optional Multiplex `ws@8.22.2` advisory remains a Phase 15G release consideration.

Phase 15B is an intermediate local development snapshot. Production access, migration and deployment remain prohibited. Phase 14H follows the combined Phase 14 and 15 candidate and requires separate release authorization.
