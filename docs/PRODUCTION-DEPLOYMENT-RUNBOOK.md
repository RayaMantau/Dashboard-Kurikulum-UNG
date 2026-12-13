# Combined Phase 16 deployment — controlled operator procedure

**NO-GO until separately authorized.** This is a future write procedure. Use [decision gates and release inventory](PHASE-14H-COMBINED-RELEASE-READINESS.md), [preflight](PRODUCTION-PREFLIGHT-RUNBOOK.md) and [recovery](PRODUCTION-RECOVERY-RUNBOOK.md) together. Any failed gate stops advancement. Keep the outer gate closed and consult recovery. Never run setup, seeders, fresh/reset/rollback migrations, composer update or key generation. Never replace production .env or mirror public over public_html.

## 1. Approve and stage

1. Owner records approved tag, immutable target SHA and authenticated origin/artifact digest, maintenance start/end WITA, rollback deadline, incident authority, communication plan, smoke accounts and explicit approval for backup, restore proof, migration, service changes and tests. Avoid the 08:00 window. Require current audits and valid regression evidence. No tag is created here.
2. Repeat preflight A–E. Verify actual production identity, historical ledger, platform, data exceptions, effective upload limits and capacity. Require disposition for each exception, proof of web PHP, correct .env/key custody, no unknown overrides and provider ability to gate traffic and reload web PHP. The commands assume confirmed old SHA, clean Git source, no hooks with side effects and standard split roots. Otherwise stop and adapt under review.
3. In the approved window, use a dedicated Bash session and the verified preflight variables. Confirm origin privately without printing credentials. Transfer the frozen build and static files by authenticated SFTP into a fresh private STAGE/public directory outside both roots. Copy the independently approved 19-line asset checksum block into STAGE/assets.sha256 and the two lock lines into STAGE/locks.sha256. Review paths against the inventory. Reject links, extra files and path traversal. No server Node process or dev server.

```bash
set -euo pipefail
umask 077
cd "$APP"
OLD=95445d5b0986de9e22e6b4b038606d321fc5432d
TARGET=e9bf908abc51857a13724ad1cf82af9052b3a103
TAG=v1.4.0-monev-rps
test "$(git rev-parse HEAD)" = "$OLD"
git status --porcelain=v1 -uall
STAGE=$(mktemp -d "$HOME/simkur-stage.XXXXXXXX")
mkdir "$STAGE/public"
printf '%s\n' "$STAGE"
```

After transfer and explicit tag publication by the release owner, retrieve only the approved tag from the verified origin. This writes Git metadata. Verify signature when signed, otherwise require independently authenticated SHA/tag binding. If the approved target differs, stop for reviewed freeze amendment.

```bash
git fetch --no-tags origin "refs/tags/$TAG:refs/tags/$TAG"
test "$(git rev-parse "$TAG^{commit}")" = "$TARGET"
git diff --name-status "$OLD" "$TARGET" -- database/migrations public
test -z "$(git ls-tree -r --name-only "$TARGET" -- .env public/hot)"
test "$(wc -l < "$STAGE/assets.sha256")" -eq 19
test "$(find "$STAGE/public" -type f | wc -l)" -eq 19
test -z "$(find "$STAGE/public" -type l -print -quit)"
(cd "$STAGE/public" && sha256sum -c ../assets.sha256)
for f in composer.json composer.lock package-lock.json; do
  git show "$TARGET:$f" > "$STAGE/$f"
done
(cd "$STAGE" && sha256sum -c locks.sha256 && "$PHP" "$COMPOSER" --no-plugins --no-scripts check-platform-reqs --lock --no-dev)
```

Require exact pending list and reviewed changes including hosting bootstrap compatibility. Compare both manifests, CSS URLs and preloads to the nine frozen assets. Verify STAGE files are regular files and destination parents resolve inside intended roots. Confirm handler fingerprint, modes and ownership. If any listed static path is hosting-owned, resolve conflict before copying.

## 2. Freeze and verify backup

Run [recovery sections 1–3](PRODUCTION-RECOVERY-RUNBOOK.md) in order. Record original cron before pause. Gate externally, stop all writers, drain, preserve existing maintenance state and take matched backup. Repeat frozen legacy projections and physical checks. Verify archive, isolated import, original rows, private bytes, old boot as authorized and remaining window. No checkout until the recovery lead signs off. Keep B and STAGE outside both trees. In the production shell retain B, inventory_tree and project_rows. Confirm .env, public_html/index.php, .htaccess, .user.ini and handler remain identical.

```bash
sha256sum "$APP/.env" "$WEB/index.php" "$WEB/.htaccess" "$WEB/.user.ini" > "$STAGE/protected"
test "$(git rev-parse HEAD)" = "$OLD"
git status --porcelain=v1 -uall > "$STAGE/status"
test ! -s "$STAGE/status"
```

## 3. Switch source under maintenance

For the confirmed clean in-place Git layout use detached approved revision. Review ignored-file collisions first. Preserve the outer gate throughout. Keep maintenance and storage files intact. Move only identified generated cache files outside APP before boot to avoid stale providers. Review custom cache paths first.

```bash
git checkout --no-overwrite-ignore --detach "$TARGET"
test "$(git rev-parse HEAD)" = "$TARGET"
sha256sum -c "$STAGE/locks.sha256"
mkdir "$STAGE/old-cache"
for f in bootstrap/cache/config.php bootstrap/cache/events.php bootstrap/cache/routes-*.php bootstrap/cache/packages.php bootstrap/cache/services.php; do
  if test -f "$f"; then mv -- "$f" "$STAGE/old-cache/"; fi
done
umask 027
"$PHP" "$COMPOSER" install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-plugins --no-scripts
"$PHP" "$COMPOSER" --no-plugins --no-scripts check-platform-reqs --no-dev
sha256sum -c "$STAGE/locks.sha256"
"$PHP" artisan package:discover --no-interaction
"$PHP" artisan --version --no-interaction
"$PHP" artisan migrate:status --no-interaction
```

Require PHP web user access under approved host modes, Laravel 13.46.0 and exactly ledger entries 19–28 pending on the verified production connection. Discovery is explicit because Composer scripts are disabled. Check package asset requirements against staging. Confirm no writers restarted. Do not use application-wide cache flush on database or shared cache.

```bash
"$PHP" artisan migrate --force --no-interaction
"$PHP" artisan migrate:status --no-interaction
```

Run preflight F and repeat legacy checks. Verify 28/30, every constraint and unique index against candidate schema, history, correct visibility and anchors, no loss of original reviews, notification read state or audit. Reuse recovery section 2 functions before cache and smoke actions.

```bash
project_rows "$RO" "$DB" "$STAGE" > "$STAGE/after.rows"
diff -u "$B/original.rows" "$STAGE/after.rows" > "$STAGE/row-diff" || test "$?" = 1
inventory_tree "$APP/storage/app" > "$STAGE/after.files"
cmp "$B/private.files" "$STAGE/after.files"
```

Review row-diff privately. Expect only migrations to gain ten rows. Compare first 18 names, IDs and batches separately. Investigate any other change including transient tables. Stop for discrepancies or partially committed DDL. Never assume a failed migration rolled back.

## 4. Publish assets, then caches

APP/public supports Laravel manifest reads. WEB serves requests. Check both even when a customized entry binds the public path. No hot marker or symlinked asset destinations. Confirm hosting accepts 0755 public directories and 0644 public files. Keep previous hashes available, preserving custom files. The loop assumes reviewed regular paths, independent roots and exclusive access. It replaces the two manifests last while gated.

```bash
for root in "$APP/public" "$WEB"; do
  test ! -e "$root/hot"
  for dir in build build/assets images; do
    if test ! -d "$root/$dir"; then mkdir -m 0755 "$root/$dir"; fi
  done
  for src in "$STAGE"/public/build/assets/*; do
    install -m 0644 "$src" "$root/build/assets/$(basename "$src")"
  done
  for rel in brand.css internal.css internal.js public.css public.js robots.txt favicon.ico images/ung-logo.png build/fonts-manifest.json build/manifest.json; do
    install -m 0644 "$STAGE/public/$rel" "$root/$rel"
  done
  (cd "$root" && sha256sum -c "$STAGE/assets.sha256")
done
sha256sum -c "$STAGE/protected"
"$PHP" artisan config:cache --no-interaction
"$PHP" artisan route:cache --no-interaction
"$PHP" artisan view:cache --no-interaction
"$PHP" artisan config:show app.timezone --no-interaction
"$PHP" artisan config:show database.default --no-interaction
"$PHP" artisan schedule:list --no-interaction
```

Recheck external handler hash and owner, web read access, private storage and bootstrap/cache write access under actual PHP identity. Do not grant world write. Reload PHP/OPcache through provider as needed. Inspect any cache failure before proceeding. schedule:list can write database cache locks. Require Asia/Makassar and expected driver. If any file is missing, keep closed, retrieve the same authenticated artifact and reverify the complete set in both roots. Check HTTPS status, MIME and uncached bytes through the gated origin including both JS files, styles, fonts and logo. A 200 HTML fallback fails.

## 5. Restricted smoke and reopening

Keep the provider gate except approved smoke clients. If application maintenance was enabled specifically for this deployment, lift it behind that gate using `"$PHP" artisan up --no-interaction`. Respect any prior maintenance hold. Record role, browser, time, expected/actual, sanitized status and pass/fail/unavailable. HTTP can write sessions, login timestamps and audits. Require authorized accounts and owner-approved samples. No academic changes, publication, withdrawal, classifications, reminder sends or uploads. Use isolated evidence for missing scenarios and record live coverage gaps.

- [ ] Anonymous Beranda, Mata Kuliah and Repositori Dokumen are the three menus. Test Faculty, dependent Prodi, reset and empty results. Verify Fakultas, Program Studi, Tahun Perbaikan Kurikulum, Tanggal Pengesahan, Link File Kurikulum and Monev Kurikulum in order.
- [ ] Eligible current and historical PDF and available RPS open inline. Buka PDF and Unduh PDF work, including attachment disposition. Check private no-store, same-origin framing, HEAD without body and authorized Range returning full PDF. SK shows only safe locked metadata. No public Monev, internal or withdrawn bytes via viewer, direct content or download. Missing content shows safe unavailable state.
- [ ] Admin Prodi dashboard and own workspace, Semester version, mandatory Tahun Berlaku marker, editable-version RPS controls, Monev submission availability and own repository. No other Prodi.
- [ ] Kaprodi own dashboard and Submitted review, own published/archive reads and Monev report access. No publication controls.
- [ ] Admin Fakultas dashboard, active faculty scope, progress and authorized published/archive and report access. No cross-faculty access.
- [ ] LPMPP university dashboard, publication readiness, verification queue, historical review and restricted document access. Inspect availability only. Verify a known denied resource per applicable role with approved samples.
- [ ] For each role check internal HTML private/no-store, POST Keluar returning to Beranda, protected bookmarked URLs, second tab, Back, Forward and refresh. Verify server denial of the prior session with an approved ephemeral browser test harness retaining cookies only in memory. Never capture tokens. Check proxy caching and cookie scope if stale content appears. Denial of a fresh anonymous request alone cannot prove old-session invalidation.

On pass obtain reopening approval. Restore only previously approved workers with new code and verified queue. Restore one scheduler entry at coordinated reopening, avoiding unintended immediate dispatch. Verify no other maintenance holds, then lift external gate, repeat public and authorized login/logout smoke via normal ingress. On any regression reclose and use incident procedure including post-cutover writes.

## 6. Scheduler and closure

The old and new console routes use daily 08:00 and overlap prevention. Candidate timezone is MonevObligation::TIMEZONE (Asia/Makassar). Compare saved cron with cPanel Cron Jobs and wrappers. Example only for confirmed paths, if approved and no existing equivalent. Use a protected log outside WEB. Never append a second entry.

```cron
* * * * * cd /home/mcicolde/dashboard-kurikulum && /opt/cpanel/ea-php83/root/usr/bin/php artisan schedule:run --no-interaction >> /home/mcicolde/dashboard-kurikulum/storage/logs/scheduler.log 2>&1
```

1. Record schedule:list registration for `curriculum:send-monev-reminders` at `0 8 * * *`. Keep app timezone Asia/Makassar. Leave OS and MariaDB timezone unchanged.
2. Confirm exactly one minute tick in provider cron history. Around the next natural 08:00 WITA collect scheduler task name, start, completion and exit status from protected execution logs. A cron tick alone proves no child success. If output is discarded, request authorized provider process evidence or separately approved instrumentation. Do not force a run or clear locks.
3. Capture the following aggregates before and after the natural run and again after the next eligible run. Compare authorized recipient and due-obligation evidence privately. Separate new notifications from links to matched old notices. Review withheld counts when available and ambiguous cases with LPMPP. A zero-eligible day leaves delivery unobserved.

```sql
START TRANSACTION READ ONLY;
SELECT event_type,COUNT(*),MAX(created_at) FROM monev_reminder_deliveries GROUP BY event_type;
SELECT type,COUNT(*),MAX(created_at) FROM notifications WHERE type IN ('monev_minor_due','reconstruction_due') GROUP BY type;
SELECT COUNT(*) FROM monev_reminder_deliveries d LEFT JOIN notifications n ON n.id=d.notification_id
 WHERE n.id IS NULL OR n.user_id<>d.recipient_id OR n.type<>d.event_type;
SELECT monev_obligation_id,event_type,recipient_id,COUNT(*) FROM monev_reminder_deliveries
 GROUP BY monev_obligation_id,event_type,recipient_id HAVING COUNT(*)>1;
ROLLBACK;
```

4. Expect zero mismatches and duplicates. Compare actual notification IDs, recipient, event and due date across runs within the protected console. A delivery row can reference a historical notification. Record separately registration, invocation, actual command success, new in-app delivery and deduplication. No evidence of receipt or read is implied.
5. Record signed owner decision, SHA/tag, lock and artifact hashes, backup digest and restore timing, ledger, exceptions, permissions, cron evidence, smoke results, incident references and follow-up owners. Securely retire temporary staging and credentials after the recovery window. Keep backup and original private evidence under retention policy.
