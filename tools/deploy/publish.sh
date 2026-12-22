#!/usr/bin/env bash
set -euo pipefail

# Use a separate index so the deployment branch only ever contains the signed build.
ref=refs/heads/codex/reg-release
if [[ "$(git ls-remote origin refs/heads/main | cut -f1)" != "$GITHUB_SHA" ]]; then
  echo "This run has been superseded by a newer main."
  exit 0
fi
root=$(node tools/package-release.cjs)
bundle=$(mktemp -d)
mv "$root/site" "$bundle/site"
rm "$bundle/site/server/config.local.php.example"
php tools/deploy/sign.php "$bundle"
unset REG_RELEASE_SEED
parent=()
if [[ -n "$(git ls-remote origin "$ref")" ]]; then
  git fetch --no-tags --depth=1 origin "$ref"
  parent=(-p "$(git rev-parse FETCH_HEAD)")
fi
export GIT_INDEX_FILE="$bundle.index"
git --work-tree="$bundle" add -f -A -- .
tree=$(git write-tree)
git ls-tree --name-only "$tree" | diff -u <(printf 'manifest.json\nmanifest.sig\nsite\n') -
commit=$(git -c user.name='github-actions[bot]' -c user.email='41898282+github-actions[bot]@users.noreply.github.com' commit-tree "$tree" "${parent[@]}" -m "Release $GITHUB_SHA")
git push origin "$commit:$ref"
echo "published=true" >> "$GITHUB_OUTPUT"
