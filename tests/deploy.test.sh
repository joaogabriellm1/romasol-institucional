#!/usr/bin/env bash
set -Eeuo pipefail

# Linux integration test: a real PHP web process simulates the app's basedir.
# No external service, credentials, CRM lead or notification is involved.
REPO_ROOT=$(cd -- "$(dirname -- "$0")/.." && pwd -P)
TEST_BASE=/tmp
ENV_SEPARATOR=:
WINDOWS_TEST=false
if command -v cygpath >/dev/null 2>&1; then
  # Git Bash + a portable Windows PHP can exercise deployment locally too.
  # NTFS permissions aren't POSIX permissions; Linux CI checks those separately.
  TEST_BASE=$(cygpath -am /tmp)
  ENV_SEPARATOR=';'
  WINDOWS_TEST=true
  export TAR_OPTIONS=--force-local
fi
TEST_ROOT=$(mktemp -d "$TEST_BASE/romasol-deploy-test.XXXXXXXX")
SERVER_PID=

cleanup() {
  if [[ -n "$SERVER_PID" ]]; then
    kill "$SERVER_PID" 2>/dev/null || true
    wait "$SERVER_PID" 2>/dev/null || true
  fi
  case "$TEST_ROOT" in
    "$TEST_BASE"/romasol-deploy-test.*) rm -rf -- "$TEST_ROOT" ;;
  esac
}
trap cleanup EXIT

# Exercise the exact remote shell block embedded in the workflow.
WORKFLOW_DEPLOY="$TEST_ROOT/workflow-deploy.sh"
awk '
  { sub(/\r$/, "") }
  /^          # BEGIN REMOTE DEPLOY$/ { capture = 1; next }
  /^          # END REMOTE DEPLOY$/ { capture = 0 }
  capture { sub(/^          /, ""); print }
' "$REPO_ROOT/.github/workflows/astro-ssg-ci-cd.yml" > "$WORKFLOW_DEPLOY"
test -s "$WORKFLOW_DEPLOY"
bash -n "$WORKFLOW_DEPLOY"

# Exercise the generated SSH command locally, including its empty third argument.
check_target_failure() {
  local name=$1 explicit_target=$2 message=$3
  local fixture="$TEST_ROOT/$name" result=0 command
  mkdir -p "$fixture/home" "$fixture/upload"
  if [[ "$name" == ambiguous-target ]]; then
    mkdir -p "$fixture/home/first.configr.cloud/www" "$fixture/home/second.configr.cloud/www"
  fi
  printf -v command 'bash -s -- %q %q %q %q' "$fixture/upload" 'http://127.0.0.1' "$explicit_target" /
  HOME="$fixture/home" bash -c "$command" < "$WORKFLOW_DEPLOY" > "$fixture/deploy.log" 2>&1 || result=$?
  [[ "$result" != 0 ]]
  grep -Fq -- "$message" "$fixture/deploy.log"
  printf 'PASS: %s\n' "$name"
}
check_target_failure missing-target '' 'Set the GitHub Actions variable SERVER_WWW_DIR'
check_target_failure explicit-missing-target "$TEST_ROOT/does-not-exist/www" 'Application directory does not exist'
check_target_failure ambiguous-target '' 'Set the GitHub Actions variable SERVER_WWW_DIR'

run_case() {
  local name=$1 allow_private=$2 new_status=$3 expect_success=$4
  local had_env=${5:-true}
  local valid_env=${6:-true}
  local restrictive_archive=${7:-false}
  local restrictive_previous=${8:-false}
  local base_path=${9:-/energia-solar/}
  local root="$TEST_ROOT/$name"
  local www="$root/app/www"
  local target_mode=${10:-explicit}
  [[ "$target_mode" != auto ]] || www="$root/home/example.configr.cloud/www"
  local target="$www${base_path%/}" private="$(dirname -- "$www")/private" work="$root/upload" release="$root/new"
  local other="$www/other-app"
  [[ "$base_path" != / ]] || other="$www/energia-solar"
  mkdir -p "$target/api/_internal" "$target/_astro/nested" "$work" "$release/api/_internal" "$release/_astro/nested"
  mkdir -p "$other"
  printf 'other-application' > "$other/index.html"
  printf 'unrelated-file' > "$target/keep.txt"
  chmod 600 "$other/index.html" "$target/keep.txt"
  chmod 700 "$work"
  printf 'previous-site' > "$target/index.html"
  printf '<?php http_response_code(405);' > "$target/api/lead.php"
  printf 'previous-asset' > "$target/_astro/nested/site.css"
  # A rollback must not make legacy credentials world-readable.
  printf 'fake-legacy-secret' > "$target/api/_internal/server-config.php"
  printf 'FAKE_LEGACY_SECRET=not-a-real-credential\n' > "$target/.env"
  chmod 600 "$target/api/_internal/server-config.php" "$target/.env"
  find "$target" -type d -exec chmod 755 -- {} +
  chmod 644 "$target/index.html" "$target/api/lead.php" "$target/_astro/nested/site.css"
  if [[ "$restrictive_previous" == true ]]; then
    find "$target" -type d -exec chmod 700 -- {} +
    find "$target" -type f -exec chmod 600 -- {} +
  fi
  if [[ "$had_env" == true ]]; then
    mkdir "$private"
    chmod 700 "$private"
    local mode=true
    [[ "$valid_env" == true ]] || mode=typo
    printf '%s\n' "LEAD_EMAIL_ONLY=\"$mode\"" 'LEAD_NOTIFICATION_EMAIL="test@example.com"' \
      'LEAD_FROM_EMAIL="sender@example.com"' 'MANUAL_VALUE="preserve-me"' > "$private/.env"
    chmod 600 "$private/.env"
    cp "$private/.env" "$root/original.env"
  fi

  printf 'new-site' > "$release/index.html"
  printf 'new-asset' > "$release/_astro/nested/site.css"
  printf 'new-file' > "$release/new.txt"
  printf '<?php http_response_code(%s);' "$new_status" > "$release/api/lead.php"
  cp "$REPO_ROOT/public/api/_internal/environment.php" "$release/api/_internal/"
  if [[ "$restrictive_archive" == true ]]; then
    find "$release" -type d -exec chmod 700 -- {} +
    find "$release" -type f -exec chmod 600 -- {} +
  fi
  tar -czf "$work/site.tar.gz" -C "$release" .

  local port allowed="$target"
  local -a router=()
  case "$name" in
    web-probe-not-found)
      printf '%s\n' '<?php if (str_contains($_SERVER["REQUEST_URI"], "env-check-")) { http_response_code(404); echo "Not found"; return true; } return false;' > "$target/test-router.php"
      router=("$target/test-router.php") ;;
    web-probe-redirect)
      printf '%s\n' '<?php if (str_contains($_SERVER["REQUEST_URI"], "env-check-") && !isset($_GET["checked"])) { header("Location: " . $_SERVER["REQUEST_URI"] . "?checked=1", true, 302); return true; } return false;' > "$target/test-router.php"
      router=("$target/test-router.php") ;;
  esac
  port=$(php -r '$s=stream_socket_server("tcp://127.0.0.1:0"); echo substr(strrchr(stream_socket_get_name($s, false), ":"), 1);')
  [[ "$allow_private" != true ]] || allowed="$allowed$ENV_SEPARATOR$private"
  php -d "open_basedir=\"$www$ENV_SEPARATOR$allowed\"" -S "127.0.0.1:$port" -t "$www" "${router[@]}" > "$root/php.log" 2>&1 &
  SERVER_PID=$!
  for attempt in {1..50}; do
    if curl --silent --fail "http://127.0.0.1:$port${base_path}index.html" >/dev/null; then break; fi
    sleep 0.1
  done

  local result=0
  if [[ "$target_mode" == auto ]]; then
    HOME="$root/home" bash "$WORKFLOW_DEPLOY" "$work" "http://127.0.0.1:$port" '' "$base_path" > "$root/deploy.log" 2>&1 || result=$?
  else
    bash "$WORKFLOW_DEPLOY" "$work" "http://127.0.0.1:$port" "$www" "$base_path" > "$root/deploy.log" 2>&1 || result=$?
  fi
  if [[ "$expect_success" == true ]]; then
    if [[ "$result" != 0 ]]; then
      cat "$root/deploy.log" >&2
      cat "$root/php.log" >&2
      return 1
    fi
    [[ "$(< "$target/index.html")" == new-site ]]
    [[ "$(< "$target/_astro/nested/site.css")" == new-asset ]]
    [[ "$(< "$target/new.txt")" == new-file ]]
  else
    [[ "$result" != 0 ]]
    [[ "$(< "$target/index.html")" == previous-site ]]
    [[ "$(< "$target/_astro/nested/site.css")" == previous-asset ]]
    [[ "$(< "$target/api/_internal/server-config.php")" == fake-legacy-secret ]]
    [[ ! -e "$target/new.txt" ]]
  fi
  if [[ "$name" == web-probe-not-found ]]; then
    grep -Fq 'PHP readiness URL returned HTTP 404' "$root/deploy.log"
    grep -Fq 'Check SERVER_SITE_URL' "$root/deploy.log"
  elif [[ "$name" == blocked-open-basedir ]]; then
    grep -Fq 'PHP readiness returned HTTP 503' "$root/deploy.log"
  fi
  [[ "$(< "$target/.env")" == FAKE_LEGACY_SECRET=not-a-real-credential ]]
  [[ "$(< "$other/index.html")" == other-application ]]
  [[ "$(< "$target/keep.txt")" == unrelated-file ]]
  local expected_asset=previous-asset
  [[ "$expect_success" != true ]] || expected_asset=new-asset
  [[ "$(curl --silent --show-error --fail "http://127.0.0.1:$port${base_path}_astro/nested/site.css")" == "$expected_asset" ]]
  if [[ "$WINDOWS_TEST" == false ]]; then
    # The PHP test server uses the deploy user, so HTTP alone cannot catch
    # files that nginx/LiteSpeed (another user) would refuse to serve.
    for directory in "$target" "$target/api" "$target/api/_internal" "$target/_astro" "$target/_astro/nested"; do
      [[ "$(stat -c %a "$directory")" == 755 ]]
    done
    for file in "$target/index.html" "$target/api/lead.php" "$target/_astro/nested/site.css"; do
      [[ "$(stat -c %a "$file")" == 644 ]]
    done
    [[ "$(stat -c %a "$work")" == 700 ]]
    [[ "$(stat -c %a "$target/.env")" == 600 ]]
    [[ "$(stat -c %a "$target/api/_internal/server-config.php")" == 600 ]]
    [[ "$(stat -c %a "$other/index.html")" == 600 ]]
    # restrictive_previous deliberately changes all files in the target.
    [[ "$(stat -c %a "$target/keep.txt")" == 600 ]]
  fi
  if [[ "$had_env" == true ]]; then
    # Deploy must preserve the manually managed file in success AND failure.
    cmp -- "$root/original.env" "$private/.env"
    if [[ "$WINDOWS_TEST" == false ]]; then
      [[ "$(stat -c %a "$private/.env")" == 600 ]]
      [[ "$(stat -c %a "$private")" == 700 ]]
    fi
  else
    [[ ! -e "$private" ]]
  fi
  [[ -z "$(find "$target/api" -maxdepth 1 -name 'env-check-*' -print -quit)" ]]
  kill "$SERVER_PID"
  wait "$SERVER_PID" 2>/dev/null || true
  SERVER_PID=
  printf 'PASS: %s\n' "$name"
}

run_case successful-deploy true 405 true
run_case web-probe-not-found true 405 false
run_case web-probe-redirect true 405 true
run_case auto-detected-application true 405 true true true false false / auto
run_case root-application-preserves-lp true 405 true true true false false /
run_case blocked-open-basedir false 405 false
run_case rollback-after-publish true 500 false
run_case missing-manual-env true 405 false false
run_case invalid-manual-env true 405 false true false
run_case restrictive-release-permissions true 405 true true true true
run_case rollback-with-restrictive-release true 500 false true true true
run_case rollback-repairs-restrictive-backup true 500 false true true true true
