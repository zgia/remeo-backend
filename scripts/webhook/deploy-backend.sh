#!/usr/bin/env bash
set -euo pipefail

tag=${1:?缺少版本标签}
commit=${2:?缺少提交 SHA}
[[ "$tag" =~ ^v[0-9]+\.[0-9]+\.[0-9]+$ && "$commit" =~ ^[0-9a-f]{40}$ ]] || exit 1
export GIT_TERMINAL_PROMPT=0
cd "${BACKEND_DIR:-/data/wwwroot/remeo}"
[[ -f artisan && -f .env && -d .git ]] || { echo "请检查后端目录和 .env"; exit 1; }
command -v composer >/dev/null
php -r 'exit(PHP_VERSION_ID >= 80500 ? 0 : 1);'
git diff --quiet HEAD -- || { echo "存在未提交的改动，停止部署"; exit 1; }

echo "部署后端 $tag ($commit)，原提交 $(git rev-parse HEAD)"
ref="refs/tags/$tag"
git fetch --no-tags origin "$ref:$ref"
[[ "$(git rev-parse "$ref^{commit}")" == "$commit" ]] || { echo "标签与通过测试的提交不一致"; exit 1; }
git checkout --detach --no-overwrite-ignore "$commit"

composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress
php artisan config:cache
php artisan route:cache
if [[ "${RUN_MIGRATIONS:-0}" == 1 ]]; then
  php artisan migrate --force
else
  echo "未启用自动数据库迁移"
fi
echo "后端 $tag 部署完成"
