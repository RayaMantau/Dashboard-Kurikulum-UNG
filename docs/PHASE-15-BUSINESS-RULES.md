# Phase 15 — Approved Business Rules

The stakeholder approved R15-01 through R15-10 and BR-15-01 through BR-15-12. Phase 15A records these decisions and authorizes architecture review only. Technical proposals and release sequencing are in the [architecture review](PHASE-15A-ARCHITECTURE-REVIEW.md) and [implementation plan](PHASE-15-IMPLEMENTATION-PLAN.md).

## Confirmed stakeholder revisions

| ID | Requirement |
| --- | --- |
| R15-01 | The anonymous primary navigation has Beranda, Mata Kuliah and Repositori Dokumen, plus the Masuk action. Fakultas, Program Studi and Monitoring Kurikulum leave the primary menu. Retain organizational data and homepage Monev information. |
| R15-02 | Remove the homepage sections Gambaran Akademik / Kurikulum dalam Angka and Lingkup Keilmuan / Fakultas di UNG. Check for duplicate concepts and account for any removal of other useful content. |
| R15-03 | Add Fakultas and Program Studi filters to Kurikulum Aktif Terbaru. Use dependent options where appropriate, server validation and pagination. Support all eligible programs across faculties. |
| R15-04 | Show exactly six columns in order: Fakultas, Program Studi, Tahun Perbaikan Kurikulum, Tanggal Pengesahan, Link File Kurikulum, Monev Kurikulum. Remove Dokumen. Use active published curricula and persisted Phase 14 schedules. A new Minor or Regular ratification date leaves the cycle deadlines intact. |
| R15-05 | Sensitive document access requires authentication, an active user and authorization for the role, organizational scope, resource and workflow state. |
| R15-06 | Clicking an eligible course with an accessible RPS opens its PDF in SIMKUR UNG. Courses remain readable when an RPS is unavailable. |
| R15-07 | Link File Kurikulum opens an authorized local curriculum PDF in SIMKUR UNG. Preserve external-link metadata. |
| R15-08 | Investigate Admin logout using evidence. Successful logout removes authentication and takes the user to Beranda. Subsequent protected requests require authentication. |
| R15-09 | Require Tahun Berlaku throughout academic entry, editing and workflow validation. Preserve historical academic evidence and handle missing legacy years explicitly. |
| R15-10 | Provide an Admin Prodi Semester sidebar entry that resolves the appropriate authorized version and respects workflow locks and historical immutability. |

## Approved rules

| ID | Business rule |
| --- | --- |
| BR-15-01 | Active Admin Prodi manages RPS for authorized editable curriculum versions in the assigned Prodi. Keep the existing four roles. |
| BR-15-02 | RPS is optional at submission, review, approval and publication, including when every course lacks RPS. Show a readable unavailable state. |
| BR-15-03 | RPS belongs to a curriculum version through its course assignment. Preserve authorized historical access. Changes in a later version leave earlier files and metadata intact. |
| BR-15-04 | Public RPS requires an eligible curriculum, explicit public permission for the file and all existing academic visibility conditions. Uploaded drafts remain internal. A separate verification workflow requires owner approval if a need is established. |
| BR-15-05 | The public repository may show eligible SK as locked, using existence and safe academic context only. Exclude original sensitive titles or filenames, paths, personal data, confidential metadata, Monev evidence, internal drafts and private workflow notes. |
| BR-15-06 | Internal file access is available only to active authorized users, with Admin Prodi and Kaprodi scoped to their assigned Prodi, Admin Fakultas to its assigned Faculty, and Admin Universitas / LPMPP to its authorized university scope. Existing narrower document or workflow permissions still apply. |
| BR-15-07 | SK and Monev evidence are always internal. Admin Prodi may classify ordinary curriculum PDFs and RPS during authorized preparation. Public delivery also requires LPMPP publication and existing academic eligibility. Preserve published and archived document immutability. |
| BR-15-08 | Anonymous visitors may view and download eligible public PDFs. Apply the same authorization to viewer, content, download, supported ranges and direct URLs. |
| BR-15-09 | Admin Prodi provides a local curriculum PDF for the viewer. Preserve the external URL, its existing workflow requirement and historical metadata. Keep remote URLs as metadata and show an unavailable state plus authorized guidance for missing local content. Stronger publication checks for local bytes or public eligibility require review. |
| BR-15-10 | Previously published archived curriculum PDFs and RPS may appear publicly when visibility and academic scope permit. Unpublished historical drafts remain internal. |
| BR-15-11 | The approved RPS upload limit is 10 MB. The proposed implementation uses the Monev convention of 10 MiB, 10,485,760 bytes or 10,240 KiB. Verify effective hosting limits before release. |
| BR-15-12 | Creating an update draft copies eligible RPS to the corresponding cloned assignments. Independent ownership or an equivalently safe immutable design must protect historical files from draft replacement or deletion. |
| BR-15-13 | Active LPMPP University Admin may withdraw public access to an ordinary curriculum PDF or RPS with a mandatory reason and audit record. Preserve the original document and bytes, curriculum publication, academic history, reviews, Monev cycles and verification evidence. |
| BR-15-14 | A withdrawn document stays restricted. A corrected replacement follows the authorized update, Kaprodi review and LPMPP publication workflow. |
| BR-15-15 | Ambiguous historical ordinary curriculum documents stay internal pending LPMPP examination. A limited Public or Internal decision requires a reason and audit evidence. Explicit classifications and withdrawn evidence are outside this action. |
| BR-15-16 | Retain all replaced and removed committed draft RPS bytes privately. Cleanup may remove unreferenced temporary files owned by a failed operation. |
| BR-15-17 | Active LPMPP University Admin may return an eligible Approved legacy curriculum without a valid Tahun Berlaku to Revision with a reason and audit evidence. Admin Prodi corrects the year and Kaprodi reviews the resubmission before publication. |
| BR-15-18 | Self-hosted PDF.js may be implemented after genuine target mobile testing demonstrates that native in-page viewing fails, subject to dependency security and compatibility assessment. |
| BR-15-19 | Preserve metadata for missing historical PDFs and show a safe unavailable state. Recovery requires verified bytes of the exact original document. Use the authorized update workflow if exact restoration is unavailable. |
| BR-15-20 | Existing local-document readiness requirements apply. A valid ordinary PDF may remain Internal, and RPS remains optional. |

## Boundaries for implementation

- Ordinary curriculum PDFs and RPS can qualify for public delivery. SK and Monev primary files and attachments remain internal. Review notes, verification notes, revocations, resolutions and audit history are confidential records outside the public document projection.
- Tahun Berlaku and Tahun Perbaikan are separate academic values. Preserve legitimate same-year versions and use recorded evidence for historical corrections. Dates and either year field cannot substitute for each other or reschedule Monev.
- Semester access follows the version. Admin Prodi edits authorized Draft or Revision work. Submitted, Approved, Published and Archived versions are read-only where existing scope permits. Conflicts and archived-only history retain Phase 14 handling.
- BR-15-13 through BR-15-20 govern the approved Phase 15G exceptions and retention policy. Changes outside those exceptions require owner approval.
- All 19 [Phase 14 business rules](PHASE-14-BUSINESS-RULES.md) remain effective. R15-09 adds the uniform year requirement anticipated by BR-14-11 while keeping its academic meaning. BR-15-11 covers RPS, while BR-14-08 and BR-14-19 continue to govern Monev uploads. Verified-report publication, Minor completion, reconstruction rollover, historical retention and restricted recovery remain in force.
