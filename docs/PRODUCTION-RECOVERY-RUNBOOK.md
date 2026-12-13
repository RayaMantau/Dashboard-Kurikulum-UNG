# Phase 16 — matched backup, restore and recovery

**Future authorized operations only.** These commands write files and isolated database records. [Synthetic rehearsal](PHASE-15G-UPGRADE-REHEARSAL.md) passed. No production snapshot has been taken or proven. Assign an owner, operator and recovery lead. Agree maximum downtime, decision deadline, protected retention, off-host destination and reconciliation authority before starting. Stop on any error or unexpected path. Keep all manifests and logs private.

## 1. Establish one recovery point

Use verified [preflight](PRODUCTION-PREFLIGHT-RUNBOOK.md) APP, WEB, PHP, DB and RO in a dedicated Bash session. Confirm real directories, no nested mounts, external Git worktree, untracked external dependencies or private links outside coverage. Inventory symlinks privately and back up separately approved external targets, ACLs, host PHP settings and cPanel configuration exports. Require secure storage outside all document roots, no public aliases, restricted ownership and adequate quota. Use encrypted storage for .env, dumps, cron, cached config and logs. The example assumes confirmed local MariaDB, standard names and InnoDB tables.

```bash
set -euo pipefail
umask 077
export GIT_OPTIONAL_LOCKS=0 MYSQL_HISTFILE=/dev/null
cd "$APP"
test "$(pwd -P)" = "$APP"
test "$(realpath "$WEB")" = "$WEB"
B=$(mktemp -d "$HOME/simkur-backup.XXXXXXXX")
chmod 700 "$B"
crontab -l > "$B/cron.before"
git rev-parse HEAD > "$B/revision"
git status --porcelain=v1 -uall > "$B/status"
git tag --points-at HEAD > "$B/tags"
git symbolic-ref -q --short HEAD > "$B/branch" || echo detached > "$B/branch"
sha256sum composer.lock package-lock.json > "$B/locks"
find "$APP" "$WEB" -type l -ls > "$B/links"
```

If no crontab exists verify independently and record absence. Preserve the original before pausing only relevant entries. Save protected panel exports in B before sealing. Block traffic at provider level on all origins including direct access, API and file routes, with a static maintenance response outside both trees. Preserve any existing maintenance state. Pause cron, supervisors, imports, manual writers and queue intake, drain active jobs, requests and transactions. Check provider process list, database activity, job counts and no competing deployment or DDL. Keep background log writers out of these trees. Stop if the freeze cannot be demonstrated. Avoid application maintenance commands before capture when the outer gate suffices.

## 2. Capture while frozen

Use an approved dump account with the privileges needed for the verified objects. Never put credentials in command arguments. Inspect definitions for triggers, events, routines, views, definers and external dependencies before any restore. Unexpected objects or nontransactional tables require a provider-approved consistent backup and isolated restore plan.

```bash
date -u > "$B/frozen.utc"
read -r -p 'Dump account: ' DUMP_USER
mariadb-dump --no-defaults --protocol=socket -u "$DUMP_USER" -p --single-transaction --quick --skip-lock-tables --hex-blob --triggers --routines --events --no-tablespaces "$DB" > "$B/database.sql"
test -s "$B/database.sql"
mariadb --no-defaults --protocol=socket -u "$RO" -p -BN "$DB" -e 'SELECT migration,batch FROM migrations ORDER BY id' > "$B/ledger"
tar -C "$APP" -czf "$B/application.tgz" .
tar -C "$WEB" -czf "$B/web.tgz" .
inventory_tree() (
  cd "$1"
  find . -type f -print0 | LC_ALL=C sort -z | xargs -0 -r sha256sum
)
inventory_tree "$APP" > "$B/application.files"
inventory_tree "$WEB" > "$B/web.files"
inventory_tree "$APP/storage/app" > "$B/private.files"
```

The application archive includes Git state, ignored files, vendor, lockfiles, .env and caches, entire storage including detached draft RPS, SK, Monev, quarantine within the tree, and application public/build. The web archive includes all hidden configuration, handler, index, rewrites and existing assets. Confirm both archives contain expected entries. Include any separately inventoried storage before sealing.

For a dedicated verified v1.3 database, freeze column projections so added fields cannot mask altered old values. Check the generated file privately before use. Require ordinary alphanumeric/underscore identifiers, no omitted columns or truncated groups. Each statement must be a single SELECT. The following intentionally includes sensitive tables only in a private hash stream. Use the same client, encoding, timezone and session settings for all comparisons. No debug logging.

```bash
mariadb --no-defaults --protocol=socket -u "$RO" -p -BN "$DB" > "$B/projections" <<'SQL'
SELECT CONCAT('SELECT ',GROUP_CONCAT(CONCAT(CHAR(96),COLUMN_NAME,CHAR(96)) ORDER BY ORDINAL_POSITION), ' FROM ',CHAR(96),TABLE_NAME,CHAR(96))
FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
AND TABLE_NAME REGEXP '^[A-Za-z0-9_]+$' GROUP BY TABLE_NAME ORDER BY TABLE_NAME;
SQL
test "$(wc -l < "$B/projections")" -eq 19
```

For repeated comparisons define this function in each approved shell. It prompts once per projection. Use a protected temporary client option file provisioned by the operator if needed in place of interactive prompts. Keep it outside the backup and revoke it promptly. Sorting uses a restricted temporary directory on encrypted storage. Check sufficient space.

```bash
project_rows() (
  set -euo pipefail
  export TMPDIR="$3"
  while IFS= read -r query; do
    printf '%s ' "$query"
    mariadb --no-defaults --protocol=socket --default-character-set=utf8mb4 -u "$1" -p -BN "$2" -e "$query" | LC_ALL=C sort | sha256sum
  done < "$B/projections"
)
project_rows "$RO" "$DB" "$B" > "$B/original.rows"
test "$(wc -l < "$B/original.rows")" -eq 19
(cd "$B" && gzip -t application.tgz && gzip -t web.tgz && tar -tzf application.tgz >/dev/null && tar -tzf web.tgz >/dev/null)
(cd "$B" && find . -type f ! -path './SHA256SUMS' -print0 | LC_ALL=C sort -z | xargs -0 -r sha256sum > SHA256SUMS && sha256sum -c SHA256SUMS >/dev/null)
sha256sum "$B/SHA256SUMS"
```

Record that final digest independently with capture time, host and revision. Seal read-only under restricted custody. Transfer an encrypted copy via authenticated SFTP to approved separate storage, keys held separately. Verify the independent digest, decrypt and verify all checksums there. If off-host handling is restricted, require documented owner-approved equivalent protection. Never edit a sealed set or use it as a working directory.

## 3. Prove restore before source changes

On a segregated host with no production connectivity, public mapping, mail, scheduler, queue workers or external cache access, use a fresh compatible MariaDB instance with event scheduler disabled. Provision an empty database matching original charset/collation and a temporary account limited to that database. Review SQL for database switches, definers, destructive cross-schema operations and client directives. Resolve issues with provider before import. Never point this shell at production. Mount the verified backup read-only. Confirm archive paths, links and permissions are safe before extraction.

```bash
set -euo pipefail
umask 077
export MYSQL_HISTFILE=/dev/null GIT_OPTIONAL_LOCKS=0
read -r -p 'Verified snapshot directory: ' B
read -r -p 'Independent SHA256SUMS digest: ' EXPECTED
test "$(sha256sum "$B/SHA256SUMS" | cut -d' ' -f1)" = "$EXPECTED"
(cd "$B" && sha256sum -c SHA256SUMS >/dev/null)
R=$(mktemp -d "$HOME/simkur-proof.XXXXXXXX")
mkdir "$R/app" "$R/web"
tar -xzf "$B/application.tgz" -C "$R/app" --no-same-owner
tar -xzf "$B/web.tgz" -C "$R/web" --no-same-owner
(cd "$R/app" && sha256sum -c "$B/application.files" >/dev/null)
(cd "$R/web" && sha256sum -c "$B/web.files" >/dev/null)
test "$(git -C "$R/app" rev-parse HEAD)" = "$(cat "$B/revision")"
read -r -p 'Isolated database: ' PROOF_DB
read -r -p 'Isolated account: ' PROOF_USER
test "$(mariadb --no-defaults --protocol=socket -u "$PROOF_USER" -p -BN "$PROOF_DB" -e 'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')" = 0
mariadb --no-defaults --protocol=socket -u "$PROOF_USER" -p "$PROOF_DB" < "$B/database.sql"
mariadb-check --no-defaults --protocol=socket -u "$PROOF_USER" -p --check "$PROOF_DB" > "$R/check.log"
```

Redefine inventory_tree and project_rows from section 2, then compare before boot.

```bash
inventory_tree "$R/app/storage/app" > "$R/private.files"
cmp "$B/private.files" "$R/private.files"
project_rows "$PROOF_USER" "$PROOF_DB" "$R" > "$R/restored.rows"
cmp "$B/original.rows" "$R/restored.rows"
mariadb --no-defaults --protocol=socket -u "$PROOF_USER" -p -BN "$PROOF_DB" -e 'SELECT migration,batch FROM migrations ORDER BY id' > "$R/ledger"
cmp "$B/ledger" "$R/ledger"
```

Review check.log, compare all table definitions, indexes, generated expressions, FK rules, counts and old projections with the source. Require zero import errors, 18/19, matching vendor and configuration hashes and no unexplained differences. Verify symlinks and permissions separately.

Before any boot, isolate a working copy. Secure the restored production .env and cached PHP configuration outside it. Replace absolute paths and links, provision isolated credentials, separate private storage, session/cache namespaces, non-delivering mail and disabled integrations. Use an isolated test key unless approved encrypted-data testing requires controlled key access. Verify no production references including environment overrides and cached routes. With separate boot permission use compatible PHP from the isolated application directory for `php artisan --version --no-interaction` and `php artisan migrate:status --no-interaction`. Confirm old public reads, scoped private file hashes and SK denial on a protected local origin. Record exceptions and elapsed restore time. Revoke temporary credentials, remove isolated resources through approved secure disposal, retain sealed evidence. Failure or insufficient window means hold.

## 4. Incident decisions

First close the outer gate again, stop all writers and capture a **second** matched incident set including current files, private evidence, DB, logs, failed DDL, cron state and cutover timestamps. Use current schema and counts for that set. Preserve the original separately. Record the last successful gate.

| Failure | Decision while closed |
| --- | --- |
| Before source change | Confirm old revision, dependencies, files, DB and maintenance state unchanged. Abort, restore paused services only after old smoke passes. |
| Install or boot failure before DDL | Application-only rollback if DB and storage are proven unchanged. Stage old source, exact vendor, configuration and both asset roots from verified set in fresh paths. Verify checksums and boot before switching. |
| Migration failed or partial DDL | Compare ledger, SHOW CREATE TABLE for affected tables, columns, indexes, FKs and backfill counts with migration code. InnoDB may commit DDL before ledger insertion. No blind retry, ledger edits or down migrations. Reproduce on isolated incident copy. Resume only with reviewed idempotent steps and explicit approval, otherwise matched restore. |
| Assets missing or mismatched | Keep traffic closed. Restage matching files and manifests, rehash both trees and protected entries, retest. A complete compatible prior asset set is usable only with proven matching code. |
| Boot, authorization, logout or smoke failure after DDL | Fail closed, especially document delivery. Prefer reviewed forward repair. A database-compatible code rollback requires isolated proof of reads, writes, constraints, session/cache behavior and all current denials. Never assume v1.3 honors new restrictions. |
| Missing private evidence | Keep affected access unavailable. Check owner, version, assignment, root and path against independent manifest. Stage exact verified original bytes privately, verify size, hash and format, rule out aliases and existing destination. Only with approval restore without overwrite, rehash and retest authorization. Preserve metadata and withdrawal. If identity is uncertain use the academic update process. |
| After reopening or any new writes | Preserve delta first. Do not overwrite live data with the old snapshot. Follow reconciliation below. |

**Matched restore** requires owner decision, no unreconciled writes and proof that old policies are safe. Repeat section 3 into a fresh recovery database and directories with production-grade access controls. Restore matching environment through protected operator configuration, preserve original key, verify target identity and paths, restore both public trees and hosting overrides, rebuild compatible caches and reset workers under the gate. Use provider-assisted coordinated path/database switch, retaining the failed instance. Verify private hashes, schema, role smoke, session safety, denial rules and one cron before reopening. Keep restricted paths blocked if old policy cannot enforce them.

**Post-cutover reconciliation** compares both sets and available provider transaction logs from freeze through re-quiescence. Include inserts, edits, deletions, generated IDs, files including detached drafts, publication and review history, withdrawals and copy lineage, audit, attempts, verifications, deliveries, read state, sessions and queued work. Have LPMPP and the owner approve record-level disposition and conflicts. Rehearse dependency-ordered replay on an isolated compatible target, checking ownership, FK integrity, hashes, denial and deduplication. Prevent resurrected sessions, duplicate jobs and notifications. If evidence cannot be represented safely, keep closed and repair forward. Require independent comparison and explicit reopening approval.
