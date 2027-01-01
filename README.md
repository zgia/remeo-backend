# 脑膜瘤数据库 API

独立 Laravel 13.42 项目，要求 PHP 8.5。前端位于相邻 `remeo-frontend`。

生产环境参见[推送标签自动部署](#推送标签自动部署)，包含前后端共用的服务器配置。

查询、事务、路由、认证、Hash、会话、CSRF、HTTP 客户端、日志和请求校验均使用 Laravel 原生能力；业务接口保留原有的数组返回结构，不以 Eloquent 实体替换响应格式。

## 本地运行

```bash
composer install
cp .env.example .env
php artisan key:generate
# 配好独立数据库与 Cookie 域名后执行
php artisan migrate
```

本机已经配置 Nginx：`http://localhost:8977` → 本项目 `public/`，开发数据库为 `new_remeo`。
前端开发代理指向 8977。前端生产构建若通过 Nginx 的 8766 访问，需要 `/api/`、`/file/` 同样代理至 8977。

开发库独立部署，不与历史后端共用一个库。密码登录成功时 Laravel 会把该账户的密码原地升级为默认散列（`rehash_on_login`），而历史后端只识别 `md5(md5(password) + salt)`；共用一库会让这些账户在历史后端逐步无法登录，新增字段与表对历史代码也不可见。

```bash
php vendor/bin/phpunit
php vendor/bin/phpstan analyse --memory-limit=2G
php vendor/bin/pint --test app routes
```

测试强制使用 SQLite `:memory:`，逐次创建测试表，不连接业务库、不执行数据库重置命令。

`new_remeo` 等真实库的数据形态（软删除的医生/医院、空字符串、NULL 日期）由只读冒烟覆盖。命令复用真实路由与中间件，只发送 GET，整轮包在一个事务里并回滚：

```bash
php artisan remeo:smoke            # 断言组出现 5xx 或 Warning 日志时退出码非 0
php artisan remeo:smoke --strict   # 边界探测组的发现也计为失败
```

默认使用账号 3（`SUPER_USERS` 中的开发账号），可用 `--user` 指定；production 环境默认拒绝执行，需要显式 `--force`。

## 推送标签自动部署

前后端各自发布。在某个仓库推送 `v1.6.0` 这样的三段式正式标签，只更新该仓库对应的目录。两个仓库可以用不同的版本号。随版本联动的接口改动建议先发布向后兼容的后端，确认成功后再发布前端。

| 仓库 | GitHub Actions | 服务器操作 |
| --- | --- | --- |
| [remeo-backend](.github/workflows/release.yml) | PHP 8.5 安装锁定依赖，执行 SQLite 测试并发布 Release | `/data/wwwroot/remeo` 拉取标签，核对通过测试的提交，切换到该提交，安装生产依赖，重建配置和路由缓存 |
| [remeo-frontend](https://github.com/zgia/remeo-frontend) | 类型检查、Vite 构建，发布 `dist-<tag>.tar.gz` | 下载并核对 SHA-256，将压缩包内容同步至 `/data/wwwroot/remeo.cn/`，最后替换 `index.html` |

推送 `v1.5`、`v1.6.0-rc.1` 等标签只发布 Release。两个部署 Secret 都为空时也只发布 Release，正式版本只配置一个 Secret 会报错。请限制两个仓库正式标签的创建、修改和删除权限，避免重复使用标签。

### 服务器一次性配置

适用于已运行的 Linux + systemd + Nginx 站点。保持前端根目录、后端 `public/`、`/api/` 和 `/file/` 原有转发配置。前端目录只提供静态文件，禁止执行 PHP 等服务器脚本。无需在前端目录克隆源码或安装 Node.js。

1. 用日常部署的非 root 账号登录，确认有两个目录的写权限。后端目录须为本仓库的 Git 工作区，`origin` 支持无交互拉取，已跟踪文件无本地改动。确认生产 `.env`、`storage/`、`public/file/`、`bootstrap/cache/` 的配置和权限，并备份现有站点及数据库。部署脚本不会清空这些目录。
2. 准备 Bash、Git、PHP 8.5 CLI 及项目扩展、Composer、GitHub CLI、GNU tar、sha256sum、rsync 和 [adnanh/webhook](https://github.com/adnanh/webhook) 2.8.2。用部署账号确认 `gh auth status` 正常、可读取前端仓库 Release。服务不加载登录 shell，检查 `command -v webhook` 是否为 `/usr/bin/webhook`。
3. 两个仓库的工作流合并后，从后端仓库提取[服务器脚本](scripts/webhook)。下面的安装步骤不切换当前线上代码。脚本安装在站点外，后续修改这些脚本或服务模板时需重新安装并重启服务。

```bash
cd /data/wwwroot/remeo
git fetch origin master
config=$(mktemp -d)
git archive FETCH_HEAD scripts/webhook | tar -x -C "$config"
cd "$config/scripts/webhook"
sudo install -d -m 755 /etc/remeo
sudo install -m 644 hooks.yaml nginx.conf /etc/remeo/
sudo install -m 755 deploy.php deploy-backend.sh deploy-frontend.sh /etc/remeo/
sudo install -m 644 remeo-webhook@.service /etc/systemd/system/
sudo touch /etc/remeo/webhook.env
sudo chmod 600 /etc/remeo/webhook.env
sudoedit /etc/remeo/webhook.env
```

分别运行两次 `openssl rand -hex 32`，将两个不同的值写入环境文件，密钥不要放入仓库或 URL。若 PHP、Composer 等不在默认路径，可在同一文件添加完整的 `PATH`。

```ini
BACKEND_DEPLOY_SECRET=替换为后端密钥
FRONTEND_DEPLOY_SECRET=替换为前端密钥
RUN_MIGRATIONS=0
```

**默认不执行数据库迁移。** 如果新版本依赖新增字段，发布前先安排相应迁移，或确认目标数据库、备份及迁移内容后设置 `RUN_MIGRATIONS=1` 并重启服务。开启后每次后端部署都会执行 `php artisan migrate --force`。

以下命令中的 `$USER` 应为部署账号。如果当前通过 root 登录，请先切换到有相应权限的部署账号，或将服务名中的 `$USER` 明确替换为该账号名。

```bash
sudo systemctl daemon-reload
sudo systemctl enable --now "remeo-webhook@$USER.service"
sudo systemctl status "remeo-webhook@$USER.service"
```

### 生产 Nginx 配置

编辑 `/etc/nginx/sites-enabled/remeo.conf`，在 `listen 443 ssl;` 所在的 `server` 中找到前端 `root`，在其下方新增一行 `include`。保留原有的 `include ext_config;`、`location /`、`/api/` 和 `/file/`，80 和 6789 两个 `server` 均无需修改。

```nginx
root /data/wwwroot/remeo.cn/;
include /etc/remeo/nginx.conf;
```

[nginx.conf](scripts/webhook/nginx.conf) 精确匹配两个回调地址，直接转发到 `127.0.0.1:9002`。这里的 `proxy_pass` 末尾不加斜杠，确保 Webhook 收到完整路径。若端口冲突，同步调整服务和两处代理。使用 `https://remeo.cn`，避免 HTTP 或 `www` 重定向。

检查配置并重载，确认两次无签名 POST 均返回 403。如果返回 200 和首页 HTML，检查是否在正确的 HTTPS 站点引入了配置。若返回 502，检查 Webhook 服务和端口。

```bash
sudo nginx -t && sudo systemctl reload nginx
for target in backend frontend; do
  curl -i -H 'Content-Type: application/json' -d '{}' "https://remeo.cn/hooks/remeo-$target"
done
```

### GitHub 配置与发布

分别在两个仓库的 **Settings → Secrets and variables → Actions** 添加以下 Repository secrets。使用直达的 HTTPS 地址，密钥只填值。Actions 在 Release 发布成功后发送带 HMAC-SHA256 签名的 POST，无需在 GitHub 的 Webhooks 页面添加回调。

| 仓库 | `DEPLOY_URL` | `DEPLOY_SECRET` |
| --- | --- | --- |
| remeo-backend | `https://remeo.cn/hooks/remeo-backend` | `BACKEND_DEPLOY_SECRET` 的值 |
| remeo-frontend | `https://remeo.cn/hooks/remeo-frontend` | `FRONTEND_DEPLOY_SECRET` 的值 |

在要发布的仓库确认 HEAD 已包含工作流及本次改动，再选一个未使用的版本号。

```bash
git fetch origin --tags
git tag --list 'v*' --sort=-v:refname
git tag v1.6.0
git push origin refs/tags/v1.6.0
```

Actions 摘要显示 `Deployed backend v1.6.0` 或 `Deployed frontend v1.6.0` 表示对应脚本成功退出。发布后检查站点首页、登录和后端健康检查。前端保留旧哈希资源供已打开的页面使用，按磁盘使用情况定期清理过期资源。

### 排障与恢复

- 前后端分别加锁。单个仓库只接受与服务器时间相差 5 分钟内、时间戳递增的请求。保持服务器时钟同步，等上一个版本完成再发布同一仓库的新版本。
- Actions 最长等待 10 分钟。超时后服务端可能仍在执行，先检查 `sudo journalctl -u "remeo-webhook@$USER.service" -n 50` 和 `sudo tail -n 100 /var/lib/remeo-webhook/{backend,frontend}.log`。更新环境文件后执行 `sudo systemctl restart "remeo-webhook@$USER.service"`。
- 后端原地切换提交，安装依赖或缓存失败可能留下部分更新。排除故障后可在 Actions 选择 **Re-run failed jobs**。需要恢复上一版本时，先确认数据库兼容，再重新运行上一版本的部署作业或手动执行下列命令。替换占位值，使用已核对的提交和附件摘要。手动执行时不要同时触发自动部署。

```bash
/etc/remeo/deploy-backend.sh v1.6.0 '提交的完整40位SHA'
/etc/remeo/deploy-frontend.sh v1.6.0 '压缩包的64位SHA256'
```

## 架构

- `routes/web.php`：业务接口沿用原路径，统一使用 Laravel 会话及 CSRF 中间件；分组规则见下文。
- `app/Controller/`：通过构造器注入业务 Service；输入校验使用 `app/Http/Requests/` 的 FormRequest，直接返回 Laravel JSON/文件响应。
- `app/Providers/AppServiceProvider.php`：注册认证 Provider 与 Gate；管理权限由路由 `can` 中间件执行。
- `app/Function/functions.php`：业务辅助函数。
- `app/Service/`：患者、医院、医生、影像、手术、病理、复查、随访及导出；事务由 Service 使用 `DB` 管理。
- `app/Repositories/`：医院名称、患者统计、用户查询、字典、权限和日志等有业务职责的仓库，内部直接使用 Laravel 查询构建器与 Eloquent。
- `app/Models/`：覆盖 18 张业务表，显式指定表名，时间字段统一为 `created_at/updated_at/deleted_at`，由框架与字段默认值维护；读取与写入统一经 `Model::query()`。
- `app/Models/User.php`：Eloquent 身份模型，映射现有 `user` 表。
- `app/Auth/LegacyUserProvider.php`：兼容历史账户密码散列；验证成功后由 Laravel 升级为默认散列。
- `database/migrations/`：实际 18 张业务表的基线及密码字段升级。

本项目没有机构端/运营端或 Team 模型，数据隔离使用原业务的 `hospitalid`。权限沿用超级用户、操作员、跨院查看及下载权限。接口保持 `code: 0` 成功响应，不引入其他项目的业务枚举和响应码。

## 认证与会话

所有接口返回 `{code, msg, data}`，成功码为 `0`。前端发送 `Accept: application/json`，并启用 Axios 的 `withCredentials` 与 `withXSRFToken`。

| 方法 | 路径 | 说明 |
| --- | --- | --- |
| GET | `/signin/csrf` | 建立会话并返回 `XSRF-TOKEN` Cookie |
| GET | `/signin/captcha` | 返回 `data.img`（JPEG Data URI） |
| POST | `/signin/login` | `mobile`、原始 `password`、图形验证码 `captcha`，成功返回 `data.user`，不返回 JWT |
| GET | `/signin/is-login` | 返回当前用户与权限；未登录返回 HTTP 401 |
| POST | `/signin/logout` | 注销服务端会话、轮换 CSRF Token |
| POST | `/signin/change-password` | `password/password1/password2`，使用 `current_password` 规则 |
| GET | `/signin/send-sms-code` | 发送短信验证码，受限于每分钟 3 次 |
| POST | `/signin/reset-password` | 短信重置密码，受限于每分钟 3 次 |

验证码在 Cookie 会话中保存，响应禁止缓存且不返回答案或校验密钥。配置取 `config/captcha.php` 默认项（当前 4 位、不区分大小写、60 秒有效）：刷新后旧图失效，校验尝试即消耗验证码，密码错误也必须换图。缺失、错误、过期或来自其他会话时返回 HTTP 422，中文提示位于 `data.errors.captcha`。验证码接口每 IP 每分钟最多 30 次，登录每分钟 5 次。前端加载失败可点击重试，登录失败自动刷新，提交过程中禁止重复提交和换图。

短信网关地址由 `ALIYUN_SMS_URL` 提供；日志不记录验证码或新密码。

修改密码后当前会话保留，其他使用旧密码的会话在下一次请求失效。前端不在 localStorage 存放认证凭证，登录信息同步时清除已有的 `token`；缓存姓名不能作为登录证明。

### 请求保护

写请求（POST/DELETE 等）必须携带 `X-XSRF-TOKEN`。CSRF 过期返回 419，参数错误返回 422，限流返回 429。

### 路由认证分组

`routes/web.php` 的业务路由统一放在 `Route::middleware(['auth', 'session.password'])->group(...)` 中：先由 `web` guard 验证会话，再校验登录时保存的密码散列，密码重置后的旧会话返回 HTTP 401。医院和医生管理路由嵌套 `can:manage-administration` 权限组；门诊、住院及下载仍保留各自的医院范围和下载权限检查。

公开入口仅 `/signin/captcha`、`/`、`/index`、`/signin/csrf`、`/signin/login`、`/signin/send-sms-code`、`/signin/reset-password`。`/signin/logout` 允许未登录或已失效会话调用，便于幂等清理，仍受 CSRF 保护。框架健康检查 `/up` 独立于业务路由。新增业务接口应注册在认证组内，不能因增加同控制器的方法而自动公开。

认证使用同源代理下的 Cookie 会话，路由中间件用 `auth` 即可，未安装 Sanctum，不使用 `auth:sanctum`。所有业务路由仍由 `web` 中间件组提供 Session 和 CSRF，请求字段和响应格式保持不变。

### 部署与会话存储

默认使用文件会话（`SESSION_DRIVER=file`）；多节点部署应改用 Laravel 支持的共享会话存储。同站子域部署时配置 `SESSION_DOMAIN=.example.com` 和精确的 `CORS_ALLOWED_ORIGINS`，生产环境必须 HTTPS 且 `SESSION_SECURE_COOKIE=true`。本地开发 `SESSION_DOMAIN` 留空、Secure 关闭；前端走 `/api` 代理可避免跨站 Cookie 限制。

## 接口与数据契约

- 门诊、住院、医院、医生、影像、手术、病理和随访的接口统一使用 kebab-case 命名：读与写共用同一资源路径，由 HTTP 方法区分（如 `POST /inhospital/situation` 写入、`GET /inhospital/situation` 读取、`DELETE /inhospital/patient` 删除）。集合、导出与分页类接口保留 `items`/`download`/`homepage` 等既有名称。
- GET 参数走 query；POST/DELETE 支持表单体；上传使用 multipart/form-data。
- 影像上传只接收 JPG/PNG，最大 10 MiB。
- 患者查询保留软删除作用域、医院范围及原门诊/住院删除标记。
- 患者基本信息含备注 `remark`（TEXT，可多行，最长 5000 字符）：门诊、住院新增与编辑接口均可提交，缺省保存为空字符串；`GET /outpatient/patient`、`GET /inhospital/patient` 及首页接口原样返回。
- 导出使用 Laravel 文件响应；患者详情导出复用已授权的患者上下文。
- 空病历、缺失可选字典字段、无首诊/随访记录和空日期均做兼容处理。

### 响应与异常

- 控制器通过 `success($message, $data, $status)` / `failure($message, $data, $status)` 返回 JSON，业务码固定为 0 / 1，默认 HTTP 状态分别为 200 / 400；下载直接返回 `BinaryFileResponse`。
- 异常统一由 `bootstrap/app.php` 渲染：预期业务拒绝返回 418，未预期错误返回 500。
- 医院/医生管理使用 `can:manage-administration`，导出使用 `Gate::authorize('download-patient')`，权限不足返回 403 JSON。

### 参数校验

- 表单使用 FormRequest 的 `rules()`、`validated()`；`RegistryRequest` 负责数据表的字段缺省值。错误的嵌套结构返回 422，不会被默认值覆盖。
- 门诊首诊和住院术前的 `POST /outpatient/video`、`POST /inhospital/video` 接受 0–65535 的整数尺寸（mm）。空的数字选项及尺寸按 0 保存，空影像日期按 NULL 保存。校验失败返回 HTTP 422，`data.errors` 按字段提供中文提示。
- 门诊复查和住院随访的 `video.cemrilength/cemriwidth/cemrithick`、`video.t2flairlength/t2flairwidth/t2flairthick` 与数据库 `SMALLINT UNSIGNED` 一致：接受 0–65535 的整数及整数字符串；缺省、null 和空字符串存为 0。负数、小数、越界、布尔值和非法结构返回 422。可选影像日期 `video.videoday` 的缺省、null 和空字符串保存为 NULL，非空值必须是有效的 `Y-m-d` 日期。
- 门诊、住院列表通过 `PatientListRequest` 校验 `realname`、`hospitalid`、页码 `p` 和排序参数。`sort` 可选 `id/realname/age/gender/firstday/hospday/hospcode/hospseq/checkcount/followupcount/lastcheckday/nextcheckday/lastfollowupday/nextfollowupday/created_at/updated_at`；`order` 接受 `ascending/descending/asc/desc/ASC/DESC`。非法参数返回 HTTP 422。
- 分页返回 `total/items`，不切换前端响应格式。

### 写入、事务与文件

- 患者多表写入统一使用 `DB::transaction()`，操作日志在同一事务中保存；数据库和日志异常由框架异常处理器返回 HTTP 500。
- 软删除由 `SoftDeletes` 全局作用域负责（`deleted_at IS NULL`），查询一律通过模型进入；短信日志和操作日志显式编码 JSON。
- 数组契约在调用处显式转换：按主键关联的导出结果使用 `keyBy`，列表保持连续索引，缺失的可选记录保留 `null`。Service 和 Repository 通过 `getAttributes()` 保留原始字段数组（含内部密码校验所需凭据），对外响应隐藏敏感字段。
- 附件使用 `UploadedFile` 和 `Storage` 的 `patient_media` 本地磁盘；`/file/` 地址与目录保留，文件名随机化，数据库写入失败会清理本次文件。
- Excel 和 Word 导出临时文件通过 `Storage::disk('local')` 写入 `exports/`，下载响应发送后删除。
- 新增医生先取得真实用户 ID，再在数据库事务内写入权限。
- 翻译文件使用 `lang/zh_CN.json` 和 `lang/en.json`。

## 验证

自动测试覆盖历史账户散列与默认散列密码、软删除账户、会话注销、密码变化失效、CSRF、医院隔离、分页分组/连接查询、事务回滚、患者创建、门诊首诊/复查、住院手术/病理/随访及 Excel/Word 导出；另外覆盖管理 CRUD、下载 Gate、FormRequest 非法参数与 Storage 影像上传。

真实短信投递与完整人工临床录入验收需使用实际业务场景另行确认。
