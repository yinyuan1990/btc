# Bug 修复清单

## Bug #1: 承兑商申请上传身份证照片不显示预览
**文件**: `blockchain-project/app/Http/Controllers/Api/Escrow/UploadController.php`
**问题**: 上传接口返回的图片 URL 使用 `APP_URL`（配置为 127.0.0.1），前端无法加载
**修复**: 强制使用当前请求的真实域名拼接 URL，不再依赖 APP_URL 配置

## Bug #2 + #4: 后台 KYC 审核页不显示照片 / 收不到提交信息
**文件**: `blockchain-project/app/Http/Controllers/Admin/UserController.php`
**问题**:
1. `pendingKyc()` 查询 SQL 使用了不存在的列名：`real_name`→实际为 `realname`；`id_card_front/back/hand`→实际为 `front_img/back_img/hand_img`；`auth_id`→实际为 `id`
2. `approveKyc()`/`rejectKyc()` 用 `where('auth_id', $id)` 查不到记录（主键是 `id`）
3. `approveKyc()` 写入不存在的 `auth_level` 列；`rejectKyc()` 写入不存在的 `reason` 列（实际为 `remark`）

**修复**: 修正所有列名为数据库实际列名，添加 SQL alias 保持前端字段名兼容

## Bug #3: 提交实名认证上传中消失，无成功/失败提示
**文件**:
- `blockchain-project/app/Http/Controllers/Api/Escrow/MerchantApplyController.php` — 被拒绝后重新提交分支缺少 `DB::beginTransaction()`，导致 `DB::commit()` 报错
- `web-frontend/src/app/(main)/kyc/page.tsx` — API 路径写错（`/user/kyc/status` 应为 `/escrow/user/kyc/status`）；`uploadImage` 返回值路径多了一层 `.data`；`onSubmit` catch 分支只 console.error 没有 toast

**修复**: 后端加上 `DB::beginTransaction()`；前端修正 API 路径、响应路径、添加 toast 错误提示

## Bug #5: 被拒绝后账户冻结，无法再次申请
**文件**:
- `blockchain-project/app/Http/Controllers/Api/Admin/MerchantManageController.php` — `approve()` 拒绝时错设为 `STATUS_FROZEN`（冻结），应为 `STATUS_REJECTED`（拒绝）
- `blockchain-project/app/Http/Controllers/Api/Escrow/MerchantApplyController.php` — 重新申请条件只允许 `STATUS_REJECTED`，不允许 `STATUS_FROZEN`
- `web-frontend/src/app/(main)/merchant/apply/page.tsx` — 前端只处理 status=2（拒绝），未处理 status=3（冻结）
- `web-frontend/src/app/(main)/merchant/page.tsx` — 同上

**修复**: 后端审核拒绝改为 REJECTED；申请接口同时允许 REJECTED 和 FROZEN 重新提交；前端增加 FROZEN 状态展示和提示

## Bug #6: 字体太淡看不清
**文件**:
- `web-frontend/src/app/globals.css` — `--foreground` 从 90% 提高到 95%，`--muted-foreground` 从 50% 提高到 65%
- `admin-frontend/src/index.css` — 添加 `color: rgba(0,0,0,0.88)` 提升默认对比度

## Bug #7: 审核通过后「返回承兑商中心」跳 404
**文件**: `web-frontend/src/app/(main)/merchant/page.tsx`
**问题**: 状态判断写错——`statusData?.data?.status` 应为 `statusData?.status`（queryFn 已做了 `return res.data`），导致 status===1（已通过）时条件永远 false，被重定向到申请页
**修复**: 修正数据路径

## Bug #8: 承兑商资产添加银行卡/支付宝收款方式失败
**文件**: `blockchain-project/app/Http/Controllers/Api/Escrow/MerchantPaymentMethodController.php`
**问题**: User model 主键是 `user_id`，但代码写了 `$user->id`（4 处），查不到商户记录
**修复**: 全部改为 `$user->user_id`

## Bug #9: 验证码登录输入验证码后无法登录
**文件**:
- `blockchain-project/app/Http/Controllers/Api/V1/LoginController.php` — 新增 `loginBySms()` 方法
- `blockchain-project/routes/yx_api.php` — 注册 `POST auth/login` 路由

**问题**: 前端调用 `POST /auth/login` 发送 `{phone, code}`，但后端没有这个接口
**修复**: 新增短信验证码登录方法（校验验证码 + JWT 签发 + 承兑商标识），注册对应路由

## Bug #10: 后台对话框输入文字不显示
**文件**: `admin-frontend/src/index.css`
**问题**: 全局 CSS 强制所有 `.ant-input` 使用 `color: #ffffff !important`（白色文字），而 Modal 背景是白色 → 白字白底看不见
**修复**: 移除全局白色文字覆盖，改为让 AntD 使用默认深色文字；显式为 Modal 内输入框设置深色文字

---

## 新增文件（Docker 部署）

| 文件 | 说明 |
|------|------|
| `docker-compose.yml` | 全部服务编排 |
| `docker/php/Dockerfile` | PHP 7.4 + 扩展 |
| `docker/php/php.ini` | PHP 配置 |
| `docker/php/supervisord.conf` | Supervisor 配置（FPM + 队列） |
| `docker/php/entrypoint.sh` | 容器启动脚本 |
| `docker/nginx/Dockerfile` | Nginx 反代 |
| `docker/nginx/default.conf` | Nginx 站点配置 |
| `docker/mysql/my.cnf` | MySQL 配置 |
| `docker/web-frontend/Dockerfile` | Next.js 构建+运行 |
| `docker/admin-frontend/Dockerfile` | Vite 构建 + Nginx 静态服务 |
| `docker/admin-frontend/nginx.conf` | Admin SPA nginx 配置 |
| `.env.docker` | Docker 环境变量模板 |
| `deploy.sh` | 一键部署脚本 |
| `DEPLOY.md` | 部署步骤文档 |
