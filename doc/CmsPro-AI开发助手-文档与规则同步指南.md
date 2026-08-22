# CmsproAidev 文档与规则同步指南

> 版本：1.0.0 | 更新日期：2026-08-20
> 用途：将 CMSPRO 项目根的规范文档与 `.trae` 规则/技能同步到本应用，使 AI 开发助手内置最新的规范知识。**下次同步时只需把本指南交给执行者，按第五章流程操作即可，无需额外上下文。**

---

## 一、同步机制总览

本应用（`app/Apps/CmsproAidev/`）通过三个目录承载外部规范知识，并在安装/升级时由 `Install.php` 的 `seedRulesAndSkills()` 幂等写入数据库（`app_cmspro_aidev_rules` / `app_cmspro_aidev_skills` 表），供 `AidevService::getSystemPrompt()` 按需注入对话：

| 应用内目录 | 承载内容 | 数据库去向 |
|------------|----------|-----------|
| `app/Apps/CmsproAidev/doc/` | 三份 CmsPro 规范文档副本（人工查阅 + 供 AI 检索） | 不入库，作为文档资料 |
| `app/Apps/CmsproAidev/Rules/` | 项目根 `.trae/rules/` 行为准则副本 | `rules` 表（按 `source` 查重，幂等更新 content） |
| `app/Apps/CmsproAidev/Skills/` | 项目根 `.trae/skills/` 适用技能的 `SKILL.md` 副本 | `skills` 表（按 `name` 查重，幂等更新 content） |

## 二、同步映射表（源 → 目标）

### 2.1 规范文档（3 份）

| 源（项目根） | 目标（应用内） |
|--------------|----------------|
| `docs/CmsPro-v5-应用开发文档.md` | `app/Apps/CmsproAidev/doc/CmsPro-v5-应用开发文档.md` |
| `docs/CMSPRO-UI开发规范.md` | `app/Apps/CmsproAidev/doc/CMSPRO-UI开发规范.md` |
| `docs/应用视图规范.md` | `app/Apps/CmsproAidev/doc/应用视图规范.md` |

### 2.2 规则文件（3 份，全量同步）

| 源（项目根 `.trae`） | 目标（应用内） | 展示名 |
|----|------|--------|
| `.trae/rules/CLAUDE.md` | `app/Apps/CmsproAidev/Rules/CLAUDE.md` | CLAUDE.md - 编码行为准则 |
| `.trae/rules/CMSPRO.md` | `app/Apps/CmsproAidev/Rules/CMSPRO.md` | CMSPRO.md - PHP开发编码规范 |
| `.trae/rules/superpowers-zh.md` | `app/Apps/CmsproAidev/Rules/superpowers-zh.md` | Superpowers-ZH - 技能框架 |

### 2.3 技能（按筛选原则同步）

| 源（项目根 `.trae`） | 目标（应用内） | 说明 |
|----|------|------|
| `.trae/skills/{skill}/SKILL.md` | `app/Apps/CmsproAidev/Skills/{skill}/SKILL.md` | 主文件，入库 |
| `.trae/skills/{skill}/references/*.md` 等附属 md | `app/Apps/CmsproAidev/Skills/{skill}/` 同结构 | 包内资料，不入库 |
| （无源，应用独有） | `app/Apps/CmsproAidev/Skills/cmspro-release/`、`app/Apps/CmsproAidev/Skills/code-archive/` | CmsPro 专属技能，仅在应用内维护 |

**当前已同步技能清单（30 个，含 2 个应用独有）**：

using-superpowers、systematic-debugging、verification-before-completion、brainstorming、writing-plans、executing-plans、subagent-driven-development、dispatching-parallel-agents、test-driven-development、karpathy-guidelines、dev-standards、frontend-dev、database-change-management、chinese-code-review、chinese-commit-conventions、chinese-documentation、chinese-git-workflow、requesting-code-review、receiving-code-review、using-git-worktrees、finishing-a-development-branch、code-archive（独有）、cmspro-release（独有）、mcp-builder、workflow-runner、writing-skills、app-maintenance、app-technical-analysis、laravel-testing、app-acceptance

## 三、技能筛选原则

**纳入**：通用开发方法论（TDD/调试/计划/审查）、中文协作规范、CmsPro 应用开发专属技能（app-maintenance、app-technical-analysis、app-acceptance、laravel-testing、cmspro-release、code-archive）。

**排除**（禁止同步进应用）：

| 排除项 | 原因 |
|--------|------|
| `.trae/skills/reverse-skill/` | 逆向工程/破解/CTF 类，与 CmsPro 应用开发无关 |
| `brainstorming/scripts/`（server.cjs 等） | Node.js 运行产物，项目仅保留 PHP 技术栈；且含 `.server.log`/`.server.pid` 垃圾文件 |
| 各技能目录内的非 md 产物（jar/exe/log/pid 等） | 运行产物或二进制，不入应用包 |

**新增技能判定**：`.trae/skills/` 出现新技能时，若其内容适用于 CmsPro 应用开发场景（PHP/Laravel/Layui/应用生命周期），则纳入；同步时需在 `Install.php` 的 `$skills` 清单中追加条目（见 4.2）。

## 四、种子机制（Install.php）

### 4.1 规则种子

固定 3 文件清单（`$builtinRules`），读取 `Rules/{source}` 全文，按 `source` 字段查重：存在则仅更新 `content` 与 `update_time`，不存在则插入（`is_builtin=1, enabled=1, priority=10`）。

### 4.2 技能种子

固定清单（`$skills` 数组），读取 `Skills/{name}/SKILL.md` 全文，按 `name` 字段查重：存在则仅更新 `content`，不存在则插入（`trigger_condition`/`description`/`priority` 取清单值）。

**新增技能必须同步修改 `Install.php`**，在 `$skills` 数组末尾追加：

```php
['name' => '技能目录名', 'trigger_condition' => '触发条件（中文）', 'description' => '技能简介（中文）', 'priority' => 下一可用序号],
```

## 五、同步操作流程（下次更新照此执行）

```
步骤 1：对比差异（在项目根 e:\wwwroot\cmspro 执行 PowerShell）
  → 对 3 份文档、3 份规则、各技能 SKILL.md 计算 MD5，与应用内副本比对
  → 列出 .trae/skills 顶层目录与 app/Apps/CmsproAidev/Skills/ 的差集，识别新增技能候选

步骤 2：复制变更文件（源为项目根，目标为应用内副本目录）
  → 文档：docs/*.md → app/Apps/CmsproAidev/doc/
  → 规则：.trae/rules/*.md → app/Apps/CmsproAidev/Rules/
  → 技能：.trae/skills/{skill}/SKILL.md → app/Apps/CmsproAidev/Skills/{skill}/SKILL.md（含已同步技能的附属 md 变更）
  → 新技能：整目录复制（剔除排除项，见第三章）

步骤 3：规则内容本地化（强制，仅针对 Rules/CMSPRO.md 与入库技能）
  → ① 绝对路径本地化：开发机盘符路径（e:\wwwroot\cmspro\...）在正式环境不存在，规则入库注入对话后 AI 无法按绝对路径定位文件
    · 文件引用：e:\wwwroot\cmspro\.trae\... → 相对项目根的 .trae/...；e:\wwwroot\cmspro\code\... → 相对仓库根（如 app/Apps/...）
    · 纯位置描述：直接去掉盘符前缀，改为「项目根」「code 目录」等相对表述
  → ② 文档引用路径修正（docs/ → doc/）：应用内规范文档副本位于 app/Apps/CmsproAidev/doc/（CmsPro-v5-应用开发文档.md、应用视图规范.md、CMSPRO-UI开发规范.md 三份），规则与技能中引用的 `docs/CmsPro-v5-应用开发文档.md`、`docs/应用视图规范.md` 等须改为 `doc/...`，使 AI 在应用包内可直接定位；应用 doc/ 中不存在副本的文档（如 CmsPro-v5-升级包制作规范.md、CmsPro-v5-发布部署指南.md）保持 docs/ 引用不变
  → ③ 开发环境域名统一为可读表述：规则中硬编码的开发环境域名（如 `http://www.cmspro.com`）替换为「当前开发信息」中的开发环境访问地址，AI 对话时从 rules 表「当前开发信息」段读取实际值，避免打包机域名误导（保存机制见 DevSettingApiController）
  → 其余规则文件（CLAUDE.md、superpowers-zh.md）与技能文件同步后核对，发现绝对路径与上述 docs/ 引用一并本地化

步骤 4：新增技能时更新 Install.php
  → $skills 清单追加条目（触发条件/描述/优先级参考技能 SKILL.md 头部 frontmatter）

步骤 5：版本升级
  → manifest.json 的 version 字段 +0.0.1（仅内容同步）或更高（新增技能等结构性变化）

步骤 6：刷新数据库种子
  → 执行 Install::upgrade($from, $to)（幂等，会同时刷新 rules/skills 表 content 并插入新技能）
  → 同步更新 apps 表该应用 version 字段

步骤 7：验证
  → hash 复核：源与目标全部一致（CMSPRO.md 除外——以本地化后的内容为准，见步骤 3）
  → 数据库复核：rules 表 3 条内置记录 content 已更新；skills 表内置记录数 = 清单数，新技能已插入
  → php artisan test --filter=Aidev 全绿

步骤 8：收尾
  → 本指南第六章追加同步记录
  → 应用文档（CmsPro-AI开发助手应用文档.md）版本历史追加记录
  → 应用目录内 git 提交（中文规范提交，只 add 本次变更文件）
```

## 六、同步记录

| 日期 | 应用版本 | 同步内容 |
|------|----------|----------|
| 2026-08-20 | 2.8.1 | 三份规范文档同步（UI规范+8KB、视图规范+5KB、开发文档+7.5KB）；CMSPRO.md 规则同步（+104 行：新增应用独立仓库提交与框架级 Git 提交推送策略章节）；superpowers-zh.md 同步（+6 行：中文思考强制要求）；app-maintenance/brainstorming SKILL.md 同步（独立仓库提交流程/视觉伴侣流程）；**新增 app-acceptance 技能**（六维度验收 + 6 份维度清单，priority 30） |
| 2026-08-21 | 2.11.0 | 新增第五章步骤 3「规则路径本地化」（强制）：同步后 CMSPRO.md 绝对路径须转相对路径，正式环境无开发机盘符路径；本次已将 Rules/CMSPRO.md 中 5 处绝对路径本地化并刷新 rules 表 content |
| 2026-08-22 | 2.11.5 | 步骤 3 升级为「规则内容本地化」：新增 ② 文档引用路径修正（docs/ → doc/，应用内规范文档位于 app/Apps/CmsproAidev/doc/）与 ③ 开发环境域名统一为「当前开发信息」可读表述；Rules/CMSPRO.md 的 `docs/` 路径改为 `doc/`、硬编码开发环境域名替换为「当前开发信息中的开发环境访问地址」；同步将 Config/aidev.php、app-maintenance/app-acceptance/app-technical-analysis 技能及 app-acceptance references 清单中的 docs/ 引用统一为 doc/，并刷新 rules/skills 表 content |
