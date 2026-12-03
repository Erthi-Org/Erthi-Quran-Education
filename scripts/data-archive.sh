#!/usr/bin/env bash
set -euo pipefail
if [[ $# -lt 2 || $# -gt 3 ]]; then
  echo "Usage: $0 backup ARCHIVE | restore ARCHIVE https://NEW-SERVER" >&2
  exit 2
fi
operation="$1"
archive="$(realpath -m -- "$2")"
cd "$(dirname "$0")/.."
umask 077
scratch="$(mktemp -d)"
partial=''
resume_web=''
cleanup() {
  local result=$?
  if [[ -n "$resume_web" ]] && ! docker compose start web; then
    result=1
  fi
  if [[ -n "$partial" ]]; then
    rm -f -- "$partial"
  fi
  rm -rf -- "$scratch"
  exit "$result"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

case "$operation" in
  backup)
    [[ $# -eq 2 && ! -e "$archive" ]]
    partial="$(mktemp -- "$(dirname "$archive")/.erthi-archive.XXXXXXXX")"
    if [[ -n "$(docker compose ps --status running -q web)" ]]; then
      resume_web=1
      docker compose stop web
    fi
    docker compose exec -T db sh -ec '
      export MYSQL_PWD="$MYSQL_PASSWORD"
      exec mysqldump --single-transaction --quick --no-tablespaces --set-gtid-purged=OFF \
        --default-character-set=utf8mb4 -u "$MYSQL_USER" "$MYSQL_DATABASE"
    ' > "$scratch/database.sql"
    docker compose run --rm --no-deps -T --entrypoint tar web \
      -C /var/www/html -czf - config.php uploads > "$scratch/files.tar.gz"
    tar -C "$scratch" -czf "$partial" database.sql files.tar.gz
    ln -- "$partial" "$archive"
    ;;
  restore)
    [[ $# -eq 3 && "$3" =~ ^https://[^/?#[:space:]]+(/[^?#[:space:]]*)?$ ]]
    restore_url="${3%/}"
    if [[ -n "$(docker compose ps -q web)" ]]; then
      echo "Use a fresh checkout and database for the restore." >&2
      exit 1
    fi
    tar -xOzf "$archive" database.sql > "$scratch/database.sql"
    tar -xOzf "$archive" files.tar.gz > "$scratch/files.tar.gz"
    gzip -t "$scratch/files.tar.gz"
    test -s "$scratch/database.sql"
    docker compose up -d --wait db
    tables="$(docker compose exec -T db sh -ec '
      MYSQL_PWD="$MYSQL_PASSWORD" mysql -N -u "$MYSQL_USER" "$MYSQL_DATABASE" -e "SHOW TABLES"
    ')"
    if [[ -n "$tables" ]]; then
      echo "Restore requires an empty application database." >&2
      exit 1
    fi
    docker compose run --rm --no-deps -T --entrypoint sh web -ec 'test ! -s /var/www/html/config.php'
    docker compose exec -T db sh -ec '
      MYSQL_PWD="$MYSQL_PASSWORD" mysql --default-character-set=utf8mb4 -u "$MYSQL_USER" "$MYSQL_DATABASE"
    ' < "$scratch/database.sql"
    docker compose run --rm --no-deps -T --entrypoint tar web \
      -C /var/www/html -xzf - < "$scratch/files.tar.gz"
    docker compose run --rm --no-deps -T -e "ERTHI_RESTORE_URL=$restore_url" --entrypoint php web <<'PHP'
<?php
require '/var/www/html/config.php';
$db = new PDO("mysql:host={$databaseServer};dbname={$databaseName};charset=utf8mb4", $databaseUsername, $databasePassword);
$db->beginTransaction();
$db->prepare("UPDATE gibbonSetting SET value=? WHERE scope='System' AND name='absoluteURL'")
    ->execute([getenv('ERTHI_RESTORE_URL')]);
$db->exec("DELETE FROM gibbonSession");
if ($db->query("SHOW TABLES LIKE 'qhAppSession'")->fetchColumn()) {
    $db->exec("DELETE FROM qhAppSession");
}
$db->commit();
PHP
    ;;
  *)
    echo "Choose backup or restore." >&2
    exit 2
    ;;
esac
