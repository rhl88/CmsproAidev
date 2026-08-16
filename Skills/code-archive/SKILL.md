---
name: "code-archive"
description: "代码调整存档与升级包生成。当完成代码修改后自动触发，收集系统核心变更文件、生成upgrade.json清单、打包为cmspro格式升级包，与Versionmgr应用完全对齐用于生产环境覆盖升级。应用模块（app/Apps/）变更不纳入系统升级包，通过Appstore独立处理。"
---

# 代码调整存档与升级包生成技能

本技能用于在每次系统核心代码调整完成后，自动收集变更文件、生成升级清单、打包为可部署的升级包。

**重要**：系统升级包仅包含系统核心代码和系统级数据库迁移（`database/migrations/`），不包含 `app/Apps/` 下的应用模块变更。应用模块的安装、更新、卸载通过应用商店（Appstore）独立处理。

> **格式规范权威来源**：`docs/CmsPro-v5-升级包制作规范.md`

---

## 触发条件

- 完成对 `code/` 目录下系统核心文件的修改后（不含 `app/Apps/`）
- 用户明确要求生成升级包时
- 用户要求存档代码变更时
- 版本发布前整理变更时
- 完成功能开发需要交付生产环境部署包时

> **排除**：`app/Apps/` 下的应用模块变更不触发系统升级包生成，应用更新通过 Appstore 独立处理。

---

## 执行流程

### 第一步：确认版本信息

1. **读取当前版本号（from_version）**：
   - 优先从 `code/storage/upgrades/` 目录下最新的升级包目录名解析（提取 to_version）
   - 其次从 `code/config/app.php` 的 `version` 配置项读取
   - 最后询问用户确认
2. **确定目标版本号（to_version）**：根据变更内容判断版本递增类型：
   - **PATCH**（修订版）：Bug修复、安全补丁、配置微调 → 末位 +1
   - **MINOR**（次版本）：新增功能、新增API → 中位 +1，末位置 0
   - **MAJOR**（主版本）：架构重构、不兼容变更 → 首位 +1，其余置 0
3. **确定构建号（build）**：使用当前日期 `YYYYMMDD`
4. 与用户确认 from_version / to_version / build 三项信息

### 第二步：收集变更文件

1. 使用 `git diff --name-status HEAD~1 HEAD` 或 `git status --short` 获取变更文件列表
2. 按变更类型分类：
   - **A（Added）** → 归入 `files.add[]`
   - **M（Modified）/ R（Renamed）/ C（Copied）** → 归入 `files.modify[]`
   - **D（Deleted）** → 归入 `files.delete[]`
3. 过滤排除项（详见下方「AI 执行约束 → 排除规则」）
4. 安全校验每个文件路径（详见下方「AI 执行约束 → 文件路径安全、敏感文件保护」）
5. 生成变更文件清单

### 第三步：创建升级包目录

在 `code/storage/upgrades/cmspro-{from_version}-to-{to_version}/` 下创建目录结构：

```
cmspro-{from}-to-{to}/
├── upgrade.json              # 升级元数据（核心）
├── migrations/               # 系统级数据库迁移文件
├── files/
│   ├── add/                  # 新增文件按原始相对路径存放
│   ├── modify/               # 修改文件按原始相对路径存放
│   └── delete/               # 仅声明，不复制实际文件
├── scripts/
│   ├── before_upgrade.php    # 升级前脚本（如需）
│   └── after_upgrade.php     # 升级后脚本（如需）
└── changelog.md              # 包内更新日志
```

> 目录结构详细说明见 `docs/CmsPro-v5-升级包制作规范.md` §三。

### 第四步：分类复制变更文件

将变更文件按操作类型复制到对应目录：

```bash
# 新增文件 → files/add/
cp code/app/Services/NewService.php \
   code/storage/upgrades/cmspro-5.0.0-to-5.1.0/files/add/app/Services/NewService.php

# 修改文件 → files/modify/
cp code/app/Services/AppManagerService.php \
   code/storage/upgrades/cmspro-5.0.0-to-5.1.0/files/modify/app/Services/AppManagerService.php

# 删除文件 → 不复制，仅在 upgrade.json 的 files.delete 数组中声明路径
```

关键规则：
- 新增和修改的文件必须实际复制到对应目录
- 删除的文件仅声明路径，不复制内容
- 保持原始相对路径结构（相对于 `code/` 根目录）
- **禁止复制 `app/Apps/` 下的文件**，应用更新通过 Appstore 独立处理

> 文件组织方式见 `docs/CmsPro-v5-升级包制作规范.md` §五。

### 第五步：收集数据库迁移文件

仅收集系统级迁移文件（`database/migrations/`）：

```bash
cp code/database/migrations/2026_05_25_000001_xxx.php \
   code/storage/upgrades/cmspro-5.0.0-to-5.1.0/migrations/2026_05_25_000001_xxx.php
```

收集规则：
1. 从 git diff 中识别 `database/migrations/` 下新增的迁移文件（系统级）
2. 将迁移文件复制到升级包的 `migrations/` 目录
3. 检查每个迁移文件的 `up()` 和 `down()` 方法是否完整
4. 在 upgrade.json 的 `migrations` 数组中记录迁移文件名

> **注意**：`app/Apps/*/Migrations/` 下的应用级迁移文件不纳入系统升级包。迁移规范详见 `docs/CmsPro-v5-升级包制作规范.md` §六。

### 第六步：编写升级前后脚本（可选）

如需升级前后的特殊处理逻辑，编写脚本到 `scripts/` 目录，并在 upgrade.json 中标记 `has_before_script` / `has_after_script`。

> 脚本规范和模板见 `docs/CmsPro-v5-升级包制作规范.md` §七。

### 第七步：生成 upgrade.json

按规范生成完整的升级元数据，checksum 字段留空，待打包完成后计算填充。

> upgrade.json 完整格式和字段说明见 `docs/CmsPro-v5-升级包制作规范.md` §四。

### 第八步：编写包内 changelog.md

在升级包根目录创建 `changelog.md`（随 ZIP 包分发，生产环境可见），包含：
- 发布日期、构建版本、升级要求
- 新增功能、修复问题、变更说明
- 升级注意事项

### 第九步：编写开发侧 changelog

在 `code/storage/upgrades/changelog/` 下创建详细变更记录（开发侧留存），包含：
- 文件变更统计（add/modify/delete/migrations 数量）
- 新增/修改文件完整列表及变更摘要
- 数据库迁移详情
- Git 提交关联
- 测试验证结果

### 第十步：打包压缩

将升级包目录压缩为标准命名格式的 ZIP 文件：

```powershell
cd code/storage/upgrades
Compress-Archive -Path "cmspro-5.0.0-to-5.1.0/*" `
  -DestinationPath "cmspro-5.0.0-to-5.1.0.zip" -Force
```

### 第十一步：计算 checksum 并回写

计算整个 ZIP 文件的 SHA256 校验值，回写到 upgrade.json：

```powershell
$hash = (Get-FileHash "cmspro-5.0.0-to-5.1.0.zip" -Algorithm SHA256).Hash.ToLower()
# 格式：sha256:abcdef123456789...
```

> checksum 计算方法详见 `docs/CmsPro-v5-升级包制作规范.md` §四·4.3。

### 第十二步：自动备份 & 最终校验

1. **自动备份**：将 files/modify 和 files/delete 中声明的当前文件内容备份到 `backups/pre_{to_version}_{timestamp}.json`
2. **完整性校验**（详见 `docs/CmsPro-v5-升级包制作规范.md` §十五 自检清单）：
   - upgrade.json 所有必填字段齐全
   - files.add/modify 中声明的文件在目录中存在
   - migrations 中声明的文件在目录中存在
   - has_before_script / has_after_script 与实际文件一致
   - checksum 与 ZIP 文件实际 SHA256 一致
   - 所有文件路径通过安全校验
3. **预估大小**：计算 ZIP 文件大小，回写 estimated_size 字段

---

## AI 执行约束

生成升级包时必须严格遵守以下约束，违反任何一条即终止流程。

### 系统与应用分离

- `app/Apps/` 下的所有文件**禁止**纳入系统升级包
- `app/Apps/*/Migrations/` 下的应用级迁移**禁止**纳入系统升级包
- `upgrade.json` 的 `files` 和 `migrations` 中**禁止**出现 `app/Apps/` 路径

### 文件路径安全

- 所有文件路径**禁止**包含 `..` 路径穿越字符
- 所有文件路径**禁止**以 `/` 开头（绝对路径攻击）
- 所有文件路径**禁止**包含空字节 `\0`
- 路径均相对于 `code/` 根目录，使用正斜杠 `/`

### 敏感文件保护

以下文件**禁止**纳入升级包或允许被修改/删除：
- `.env` 及其变体
- `config/auth.php`、`config/sanctum.php`
- `database/database.sqlite`
- `app/Apps/` 下的所有文件

### 排除规则

以下文件/目录不纳入升级包：`.env`/`.env.*`、`vendor/`、`node_modules/`、`app/Apps/`、`storage/logs/`、`storage/framework/cache/`、`storage/framework/sessions/`、`public/Uploads/`、`*.log`、`.git/`、`composer.lock`

### 迁移文件

- 仅收集 `database/migrations/` 下的系统级迁移文件
- 迁移文件必须实现 `down()` 方法

---

## 安全检查清单

每次生成升级包时必须执行以下安全检查：

### 路径安全

- [ ] 无 `..` 路径穿越
- [ ] 无绝对路径（以 `/` 开头）
- [ ] 无空字节字符
- [ ] files/delete 不含 `.env`、`config/auth.php`、`config/sanctum.php`
- [ ] files 中不含 `app/Apps/` 下的应用文件
- [ ] migrations 中不含应用级迁移文件

### 内容安全

- [ ] 不包含数据库密码、API 密钥等硬编码凭证
- [ ] 不包含调试代码（var_dump、dd、console.log 残留）
- [ ] PHP 文件不含 `eval()`、`exec()`、`system()` 等危险调用（除非业务必需且有防护）

### 版本安全

- [ ] from_version 正确反映当前系统版本
- [ ] to_version 符合语义化递增规则
- [ ] 迁移文件 down() 方法可实现回滚

---

## 与其他技能的协作

### 与 database-change-management 技能协作

当变更涉及数据库结构变更时：
1. 先按 `database-change-management` 技能规范创建 Laravel 迁移文件
2. 将迁移文件同时放入 `code/database/migrations/`（正常位置）和升级包 `migrations/` 目录
3. 在 upgrade.json 的 `migrations` 数组中记录迁移文件名
4. 确保迁移文件的 `down()` 方法完整可用

### 与 Versionmgr / Versionsvr 的关系

code-archive 生成的系统升级包是 Versionmgr 的输入源，通过 Versionsvr 分发：

```
code-archive（本技能）          Versionmgr（生产侧）             Appstore（应用商店）
┌─────────────────┐            ┌──────────────────────┐        ┌──────────────────┐
│ 收集系统核心变更  │──ZIP包──→ │ 校验 + 执行升级/回滚   │        │ 应用安装/更新/卸载 │
│ 生成 upgrade.json│            │ 备份 + 替换 + migrate  │        │ 应用级迁移自动执行 │
│ 打包 + checksum  │            │ 更新版本记录           │        │ 应用代码独立管理   │
└─────────────────┘            └──────────────────────┘        └──────────────────┘
```

> 完整协作流程和 Versionsvr API 详见 `docs/CmsPro-v5-升级包制作规范.md` §十三、§十四。

---

## Artisan 命令快捷方式

本技能的执行流程已封装为 Artisan 命令：

```bash
# 生成升级包
php artisan upgrade:build 5.1.0 --from=5.0.0 --type=minor --desc="新增支付模块"

# 预览变更（dry-run）
php artisan upgrade:build 5.1.0 --from=5.0.0 --dry-run

# 部署升级包（开发环境验证用）
php artisan upgrade:deploy cmspro-5.0.0-to-5.1.0

# 回滚升级包
php artisan upgrade:rollback cmspro-5.0.0-to-5.1.0
```

> 命令参数详解见 `docs/CmsPro-v5-升级包制作规范.md` §十一。
> 生产环境建议通过 Versionmgr 应用界面执行升级。
