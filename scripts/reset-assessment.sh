#!/usr/bin/env bash
#
# Archives the current working copy and database, then returns the project to the tagged
# start state with fresh demo data.
#
# Usage: scripts/reset-assessment.sh [--yes] [--candidate <label>]
#
# Environment:
#   REPO_DIR     Path to the repository (default: git toplevel of the current directory)
#   ARCHIVE_DIR  Where archives are written (default: $HOME/assessment-archief)

set -euo pipefail

readonly START_TAG="start"
readonly MAIN_BRANCH="main"
readonly DDEV_PROJECT="voorraadbeheer"
readonly EXPECTED_VEHICLES=50
readonly EXPECTED_BRANCHES=3
readonly EXPECTED_USERS=3
readonly EXPECTED_LOTS=0
readonly EXPECTED_FIRST_VEHICLE="Volvo XC40"

assume_yes=false
candidate="kandidaat"

while [[ $# -gt 0 ]]; do
    case "$1" in
        --yes|-y)
            assume_yes=true
            shift
            ;;
        --candidate)
            if [[ $# -lt 2 || -z "$2" ]]; then
                echo "--candidate needs a label." >&2
                exit 2
            fi
            candidate="$2"
            shift 2
            ;;
        -h|--help)
            sed -n '2,10p' "$0" | sed 's/^# \{0,1\}//'
            exit 0
            ;;
        *)
            echo "Unknown option: $1" >&2
            exit 2
            ;;
    esac
done

candidate="$(printf '%s' "$candidate" | tr -c 'A-Za-z0-9._-' '-')"

REPO_DIR="${REPO_DIR:-$(git rev-parse --show-toplevel 2>/dev/null || true)}"
if [[ -z "$REPO_DIR" || ! -d "$REPO_DIR/.git" ]]; then
    echo "Could not find the repository. Run this from inside it or set REPO_DIR." >&2
    exit 1
fi
REPO_DIR="$(cd "$REPO_DIR" && pwd)"
ARCHIVE_DIR="${ARCHIVE_DIR:-$HOME/assessment-archief}"

timestamp="$(date +%Y%m%d-%H%M%S)"
code_archive="$ARCHIVE_DIR/$timestamp-$candidate.tar.gz"
db_archive="$ARCHIVE_DIR/$timestamp-$candidate.sql.gz"

step() {
    printf '\n==> %s\n' "$1"
}

assert_ddev_project() {
    local description
    description="$(cd "$REPO_DIR" && ddev describe -j 2>/dev/null || true)"
    if ! grep -q "\"name\":\"$DDEV_PROJECT\"" <<< "$description" \
        || ! grep -q "\"approot\":\"$REPO_DIR\"" <<< "$description"; then
        echo "The DDEV project in $REPO_DIR is not '$DDEV_PROJECT'. Aborting." >&2
        exit 1
    fi
}

if ! git -C "$REPO_DIR" rev-parse -q --verify "refs/tags/$START_TAG" >/dev/null; then
    echo "Tag '$START_TAG' does not exist in $REPO_DIR. Aborting." >&2
    exit 1
fi

echo "Repository:  $REPO_DIR"
echo "Archive:     $code_archive"
echo "Database:    $db_archive"
echo
echo "This archives the current work and then DELETES all changes, branches, tags and data,"
echo "returning the project to tag '$START_TAG'."

if [[ "$assume_yes" != true ]]; then
    read -r -p "Continue? [y/N] " answer
    if [[ ! "$answer" =~ ^[yYjJ]$ ]]; then
        echo "Cancelled."
        exit 1
    fi
fi

mkdir -p "$ARCHIVE_DIR"
cd "$REPO_DIR"

step "1. Archiving the working directory"
tar --exclude='./vendor' --exclude='./node_modules' -czf "$code_archive" -C "$REPO_DIR" .
echo "Written: $code_archive"

step "2. Exporting the database"
ddev start
assert_ddev_project
ddev export-db --file="$db_archive"
echo "Written: $db_archive"

step "3. Stopping DDEV"
ddev stop

step "4. Resetting git"
git checkout -q -f "$MAIN_BRANCH"
git reset -q --hard "$START_TAG"
git for-each-ref --format='%(refname:short)' refs/heads/ | while read -r branch; do
    if [[ "$branch" != "$MAIN_BRANCH" ]]; then
        git branch -q -D "$branch"
    fi
done
git tag -l | while read -r tag; do
    if [[ "$tag" != "$START_TAG" ]]; then
        git tag -d "$tag" >/dev/null
    fi
done
git stash clear
git remote | while read -r remote; do
    git remote remove "$remote"
done
git clean -ffdxq -e vendor -e node_modules
git reflog expire --expire=now --all
git gc --prune=now --quiet

step "5. Starting DDEV and restoring .env"
ddev start
assert_ddev_project
cp .env.example .env
ddev artisan key:generate --force

step "6. Installing dependencies"
ddev composer install --no-interaction
ddev npm install
ddev npm run build

step "7. Rebuilding the databases"
assert_ddev_project
ddev artisan migrate:fresh --seed --force
ddev mysql -uroot -proot -e "DROP DATABASE IF EXISTS testing; CREATE DATABASE testing; GRANT ALL ON testing.* TO 'db'@'%';"
ddev artisan optimize:clear
ddev restart

step "8. Verifying"
failures=0

check() {
    local label="$1"
    local expected="$2"
    local actual="$3"
    if [[ "$expected" == "$actual" ]]; then
        printf 'OK    %s\n' "$label"
    else
        printf 'FAIL  %s (expected: %s, actual: %s)\n' "$label" "$expected" "$actual"
        failures=$((failures + 1))
    fi
}

check "HEAD is tag $START_TAG" "$(git rev-list -n1 "$START_TAG")" "$(git rev-parse HEAD)"
check "Working tree is clean" "" "$(git status --porcelain)"
check "Only branch $MAIN_BRANCH" "$MAIN_BRANCH" "$(git for-each-ref --format='%(refname:short)' refs/heads/ | tr '\n' ' ' | sed 's/ $//')"
check "Only tag $START_TAG" "$START_TAG" "$(git tag -l | tr '\n' ' ' | sed 's/ $//')"
check "No remotes" "" "$(git remote)"

counts="$(ddev artisan tinker --execute '
    $first = App\Models\Vehicle::query()->where("stock_number", "VH-0001")->first();
    echo implode("|", [
        App\Models\Vehicle::query()->count(),
        App\Models\Branch::query()->count(),
        App\Models\User::query()->count(),
        App\Models\Lot::query()->count(),
        $first === null ? "" : $first->make . " " . $first->model,
    ]);
' 2>/dev/null | tail -n1)"
IFS='|' read -r vehicles branches users lots first_vehicle <<< "$counts"

check "Vehicles" "$EXPECTED_VEHICLES" "${vehicles:-}"
check "Branches" "$EXPECTED_BRANCHES" "${branches:-}"
check "Users" "$EXPECTED_USERS" "${users:-}"
check "Lots" "$EXPECTED_LOTS" "${lots:-}"
check "VH-0001" "$EXPECTED_FIRST_VEHICLE" "${first_vehicle:-}"
check "Code archive exists" "yes" "$([[ -s "$code_archive" ]] && echo yes || echo no)"
check "Database export exists" "yes" "$([[ -s "$db_archive" ]] && echo yes || echo no)"

echo
if [[ "$failures" -gt 0 ]]; then
    echo "RESET FAILED: $failures check(s) failed."
    exit 1
fi

echo "RESET OK. The project is back at tag '$START_TAG'."
