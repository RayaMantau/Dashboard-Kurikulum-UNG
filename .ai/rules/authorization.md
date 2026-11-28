# Authorization Rules

## Phase 12C - Pengingat manual

FacultyReminderService only: active faculty_admin + active stored Faculty + active
own Prodi, exact target. Recipients active study_program_admin with both matching
Prodi and Faculty. Never trust recipient/sender scope input. No content/workflow
permissions added. Recheck actor/unit/recipient/target inside locked transaction.
History limited current Faculty and dispatch snapshot faculty_id. Notification
owner sees historical text but changed scope/role/deleted target removes action.


## Phase 12B - Faculty Curriculum Completeness Monitoring

Faculty completeness monitoring requires active faculty_admin and active assigned
Faculty, and includes only its active StudyPrograms. Use existing view Policies
for detail. Never expose private document downloads just because readiness checks
existence. Public and University monitoring keep their own visibility contracts.


## Source of Truth

Authorization requirements are documented in:

- `docs/PERMISSIONS.md`
- `docs/TECHNICAL-SPEC.md`

Use Laravel Policies and appropriate middleware.

Do not rely on hidden UI elements for security.

## Scope

### Admin Prodi

Can access only data belonging to their assigned study program.

### Kaprodi

Can review curriculum only for their assigned study program. Cannot publish.

### Admin Fakultas

Can view and monitor study programs and curricula within their assigned faculty.

### Admin Universitas

Has global administrative access according to the approved permission matrix.

Global access does not automatically mean permission to edit curriculum content.
Phase 12A: only active University Admin may publish approved curricula, after
readiness validation. Read-only publication inspection includes private SK download.

## Security Order

For protected operations, follow:

1. Authentication
2. Authorization
3. Scope validation
4. Input validation
5. File validation
6. Business-rule validation
7. Audit logging

Never skip authorization because a route or UI element appears inaccessible.

## Ownership

Never trust a `study_program_id` or `faculty_id` supplied by the client.

Determine the user's permitted scope from the authenticated user and server-side authorization rules.