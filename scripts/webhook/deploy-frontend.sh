#!/usr/bin/env bash
set -euo pipefail

tag=${1:?缺少版本标签}
digest=${2:?缺少压缩包 SHA256}
[[ "$tag" =~ ^v[0-9]+\.[0-9]+\.[0-9]+$ && "$digest" =~ ^[0-9a-f]{64}$ ]] || exit 1
site=${FRONTEND_DIR:-/data/wwwroot/remeo.cn}
[[ -d "$site" && -w "$site" && ! -e "$site/artisan" && ! -L "$site/assets" ]] || {
  echo "请检查前端站点目录和写权限"
  exit 1
}

echo "部署前端 $tag ($digest)"
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
archive="dist-$tag.tar.gz"
gh release download "$tag" -R zgia/remeo-frontend -p "$archive" -D "$tmp"
cd "$tmp"
printf '%s  %s\n' "$digest" "$archive" | sha256sum -c -
mkdir dist
tar -xzf "$archive" -C dist --no-same-owner --no-same-permissions
[[ -s dist/index.html && -d dist/assets && -z "$(find dist ! -type d ! -type f -print -quit)" ]] || {
  echo "前端发布包结构异常"
  exit 1
}
grep -qE 'src="/assets/[^"]+\.js"' dist/index.html || { echo "缺少 Vite 入口脚本"; exit 1; }
while read -r asset; do
  [[ -s "dist$asset" ]] || { echo "缺少首页资源 $asset"; exit 1; }
done < <(grep -oE '(src|href)="/assets/[^"]+"' dist/index.html | cut -d'"' -f2)

# 保留站点配置与旧页面依赖的哈希资源。rsync 使用临时文件替换入口。
rsync -rc --exclude='/index.html' --exclude='.*' --exclude='/api' --exclude='/file' dist/ "$site/"
rsync -c dist/index.html "$site/index.html"
echo "前端 $tag 部署完成"
