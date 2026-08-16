---
name: "cmspro-release"
description: "生成 CmsPro v5 系统安装包。当用户要求发布系统版本、制作安装程序、打包发布版本时调用此技能。输出目录为 版本存档/程序/。"
---

# CmsPro 系统安装包生成技能

## 技能概述

本技能用于将 CmsPro v5 系统代码打包为可分发的**系统安装包**，供全新环境一键初始化部署。安装包基于四步向导式 Web 安装程序（install.php），支持环境自动检测、数据库初始化、应用自动安装、管理员账号创建等全流程。

## 输出目标

| 项目 | 值 |
|------|------|
| **源码目录** | `e:\wwwroot\cmspro\code\` |
| **输出目录** | `e:\wwwroot\cmspro\版本存档\程序\` |
| **命名格式** | `CmsPro-v{版本号}-安装包-{日期}.zip` |

---

## 一、安装包文件清单

### 1.1 必须包含的文件

```
CmsPro-v5.x-安装包/
├── public/
│   ├── index.php                    # 入口文件（含安装锁检测重定向）
│   ├── install.php                  # 四步向导安装引导主程序
│   ├── install.sql                  # 24 张核心系统表建表脚本
│   ├── install.md                   # 步骤 1 展示的系统介绍文档
│   ├── Admin/                       # 后台 UI 资源
│   │   └── css/                     # Layui 样式
│   ├── CmsProUi/                    # 前端组件库（Layui + Pear Admin）
│   ├── Images/                      # 系统图片资源（logo、图标等）
│   ├── favicon.ico                  # 网站图标
│   └── site.webmanifest             # PWA 网站清单
├── Rewrite/                         # Web 服务器伪静态规则
│   ├── .htaccess                    # Apache 伪静态（复制到 public/）
│   ├── nginx.txt                    # Nginx 伪静态配置
│   ├── web.config.txt               # IIS 伪静态配置
│   └── readme.txt                   # 使用说明
├── app/
│   ├── Console/
│   │   └── Commands/
│   │       ├── AppInstallCommand.php    # app:install 命令
│   │       └── CreateAdminCommand.php   # admin:create 命令
│   ├── Services/
│   │   └── AppInstallerService.php      # 应用安装服务（含菜单注册逻辑）
│   └── Apps/                           # 默认预装的系统应用
│       ├── finance/                     # 财务管理
│       │   ├── manifest.json
│       │   └── Install.php（如有）
│       ├── points/                      # 积分管理
│       ├── onlinepay/                   # 在线支付
│       ├── versionmgr/                  # 版本管理
│       │   ├── manifest.json            # parent:1 + children 结构
│       │   └── Install.php              # 含 SystemVersion::where() 修复
│       └── Friendlink/                  # 友情链接
│           └── manifest.json
├── bootstrap/
│   └── app.php
├── config/
│   ├── app.php
│   ├── auth.php
│   ├── database.php
│   ├── filesystems.php
│   └── logging.php
├── database/
│   ├── seeders/
│   │   ├── DatabaseSeeder.php
│   │   ├── AdminMenuSeeder.php          # 菜单种子数据（已移除市场管理）
│   │   ├── AdminRoleSeeder.php
│   │   ├── AdminPermissionSeeder.php
│   │   └── ...                          # 其他 Seeder
│   └── migrations/                      # 迁移文件（保留但不执行）
├── resources/
│   └── views/
├── routes/
│   ├── web.php
│   └── api.php
├── .env.example                        # 环境变量模板
├── artisan                             # Laravel CLI 工具
├── composer.json                       # PHP 依赖声明
├── composer.lock                       # 依赖版本锁定
└── README.md                           # 安装说明（可选）
```

### 1.2 排除规则

以下文件/目录**禁止纳入**安装包：

| 排除项 | 原因 |
|--------|------|
| `.env` | 包含敏感配置，由 install.php 自动生成 |
| `.env.*` | 同上 |
| `vendor/` | Composer 依赖，部署时通过 `composer install --no-dev` 安装 |
| `storage/` | 运行时生成，含日志/缓存/session |
| `storage/logs/*` | 日志文件 |
| `storage/framework/cache/*` | 缓存文件 |
| `storage/framework/sessions/*` | Session 文件 |
| `public/Uploads/*` | 用户上传内容 |
| `*.log` | 日志文件 |
| `.git/` | 版本控制 |
| `node_modules/` | 前端依赖（如有） |
| `tests/` | 测试代码 |
| `public/install_debug.log` | 安装调试日志 |

---

## 二、安装流程说明

### 2.1 四步向导架构

| 步骤 | 名称 | 功能 | 关键逻辑 |
|------|------|------|----------|
| Step 1 | 系统介绍 | 展示 install.md 内容，了解 CmsPro 系统 | 静态展示 |
| Step 2 | 环境检测 | 检测 PHP/MySQL/扩展/目录权限 | AJAX 可重新检测 |
| Step 3 | 安装配置 | 收集数据库信息+管理员账号 | 表单验证 |
| Step 4 | 执行安装 | 10 步自动化安装 | 核心流程 |

### 2.2 核心安装步骤（Step 4 内部）

```
Step 0:  生成 .env 配置文件
Step 1:  生成 APP_KEY（php artisan key:generate）
Step 2:  测试数据库连接（PDO）
Step 3:  初始化数据库表结构（importSchemaSql → install.sql，24 条 SQL）
Step 4:  数据填充（php artisan db:seed --force）
Step 5:  安装 5 个系统应用（php artisan app:install × 5）
         → finance / points / onlinepay / versionmgr / friendlink
Step 6:  标记系统应用（UPDATE apps SET is_system = 1）
Step 7:  归类应用菜单
         → 业务应用一级目录归到「管理」(id=25) 下（仅 type=1, terminal_type=admin）
         → versionmgr 由 manifest.json parent:1 自然挂到「系统」下
Step 8:  创建管理员账号（php artisan admin:create）
Step 9:  生成安装锁（storage/installed.lock）
```

### 2.3 关键技术细节

#### php-cgi 自动切换

```php
// 宝塔 CGI 模式下 PHP_BINARY 返回 php-cgi.exe，无法执行 Artisan
if (str_contains(strtolower(basename($phpPath)), 'php-cgi')) {
    $cliPhp = dirname($phpPath) . DIRECTORY_SEPARATOR . 'php.exe';
    if (file_exists($cliPhp)) $phpPath = $cliPhp;
}
```

#### SQL 解析（Windows 兼容）

```php
// 统一换行符 CRLF → LF
$sqlContent = str_replace(["\r\n", "\r"], "\n", $sqlContent);
$parts = explode(";\n", $sqlContent);
// 逐行过滤注释行（-- 和 /* ... */），提取纯 SQL
```

#### 应用依赖链处理

```php
// 每个 app:install 成功后立即启用，解决 onlinepay 依赖问题
$installPdo->prepare("UPDATE apps SET status = 1 WHERE app_id = ?")->execute([$appId]);
```

#### 菜单归类条件（仅移动后台一级目录）

```sql
UPDATE admin_menus SET parent_id = 25
WHERE app_id IN ('finance','onlinepay','points','friendlink')
AND terminal_type = 'admin' AND type = 1;
```

---

## 三、默认预装应用

| 应用 ID | 应用名称 | 归属分类 | 说明 |
|---------|----------|----------|------|
| `finance` | 财务管理 | 管理 | 业务类应用 |
| `points` | 积分管理 | 管理 | 业务类应用 |
| `onlinepay` | 在线支付 | 管理 | 业务类应用 |
| `versionmgr` | 版本管理 | 系统 | 系统工具（parent:1 + children 文件夹） |
| `Friendlink` | 友情链接 | 管理 | 业务类应用 |

### 菜单层级结构预期

```
系统 (id=1, sort=99)
├── 系统账号
├── 系统设置
├── 系统维护
├── 版本管理 (folder, from versionmgr manifest)
│   ├── 版本总览
│   ├── 升级管理
│   └── 升级历史
└── ...

管理 (id=25, sort=2)
├── 内容管理 (id=30)
├── 应用 (id=34)
├── 财务管理 (from finance, folder)
│   └── ...
├── 积分管理 (from points, folder)
│   └── ...
├── 在线支付 (from onlinepay, folder)
│   └── ...
└── 友情链接 (from Friendlink, folder)
    └── ...
```

---

## 四、执行流程

### 4.1 前置检查

在开始打包前，必须验证以下条件：

- [ ] `code/public/install.php` 存在且语法正确（`php -l` 通过）
- [ ] `code/public/install.sql` 存在且包含 24 条 CREATE TABLE
- [ ] `code/app/Services/AppInstallerService.php` 已修复 parent+children 菜单创建逻辑
- [ ] 5 个系统应用的 `manifest.json` 存在且格式正确
- [ ] `code/database/seeders/AdminMenuSeeder.php` 已移除市场管理菜单
- [ ] `code/app/Apps/Versionmgr/Install.php` 中已使用 `SystemVersion::where()`（非 `static::where()`）

### 4.2 打包命令

```powershell
# PowerShell 示例
$version = "5.0.0"        # 从 composer.json 或用户输入获取
$date = Get-Date -Format "yyyyMMdd"
$packageName = "CmsPro-v${version}-安装包-${date}"
$outputDir = "e:\wwwroot\cmspro\版本存档\程序"
$sourceDir = "e:\wwwroot\cmspro\code"

# 使用 Compress-Archive 或 7z 打包
# 注意：排除 storage/, .env, .git, *.log 等
```

### 4.3 包内验证清单

打包完成后，解压到临时目录并验证：

- [ ] `public/install.php` 可正常访问
- [ ] `public/install.sql` 包含完整建表语句
- [ ] `artisan` 文件存在
- [ ] `app/Apps/` 下包含 5 个系统应用目录
- [ ] `Rewrite/` 目录包含完整的伪静态规则文件
- [ ] `composer.json` 和 `composer.lock` 存在（用于安装依赖）

---

## 五、与 code-archive 技能的关系

| 技能 | 用途 | 输出位置 | 触发时机 |
|------|------|----------|----------|
| **cmspro-release（本技能）** | 全新系统安装包 | `版本存档/程序/` | 发布新版本、首次部署 |
| **code-archive** | 增量升级包 | `storage/upgrades/` | 日常开发修改后 |

**区别**：
- 本技能产出的是**完整安装包**，用于从零开始的全新部署
- code-archive 产出的是**增量升级包**，用于已有系统的版本更新
- 本技能**包含** `app/Apps/` 下的系统应用；code-archive **排除**

---

## 六、安全检查清单

打包前必须确认以下安全事项：

- [ ] `.env` 文件未被打包进去
- [ ] `storage/logs/` 目录下无敏感日志泄露
- [ ] 无硬编码密码/密钥/TOKEN
- [ ] `config/auth.php` 和 `config/sanctum.php` 未被篡改
- [ ] Versionmgr 的 `Install.php` 无 SQL 注入风险
- [ ] install.php 的数据库参数经过 PDO 参数化处理

---

## 七、版本号获取方式

优先级从高到低：

1. **用户显式指定**：用户在调用时传入版本号
2. **composer.json**：读取 `code/composer.json` 中的 `version` 字段
3. **默认值**：使用 `5.0.0` 作为基础版本号

---

## 八、常见问题

### Q1：是否需要包含 vendor 目录？

**不需要**。安装包为精简版，不包含 vendor/ 目录。部署时需先执行 Composer 安装依赖：

```bash
# 安装生产依赖（不含开发依赖）
composer install --optimize-autoloader --no-dev --no-interaction
```

> 如服务器在国内，建议先配置镜像源加速：
> ```bash
> composer config repo.packagist composer https://mirrors.aliyun.com/composer/
> ```

### Q2：安装包大小预估？

| 组成部分 | 预估大小 |
|----------|----------|
| Laravel 框架代码（不含 vendor） | ~5-8 MB |
| 后台 UI 资源 (Admin/CmsProUi) | ~15-20 MB |
| 5 个系统应用 | ~2-5 MB |
| Rewrite 伪静态规则 | < 10 KB |
| **精简版总计** | **~25-35 MB** |

### Q3：如何处理测试环境的同步？

每次修改核心安装文件后，需要同步到测试环境：
- 源码：`e:\wwwroot\cmspro\code\`
- 测试：`E:\wwwroot\test.loc.cmspro.cn\`

需同步的关键文件：
- `public/install.php`
- `public/install.sql`
- `app/Services/AppInstallerService.php`
- `app/Apps/*/Install.php`（如有修改）
- `app/Console/Commands/*.php`（如有修改）
- `database/seeders/*.php`（如有修改）
