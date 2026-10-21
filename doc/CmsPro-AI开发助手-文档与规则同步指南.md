# CmsproAidev 文档与规则同步指南

> 版本：2.0.0 | 更新日期：2026-10-21
> 用途：说明 CMSPRO 规则技能包（`docs/规则技能包/`）如何保持最新——**自 v2.11.9 起改为在线拉取，规则/技能更新不再需要重新发布本应用**。

---

## 一、机制演进（重要）

**旧机制（v2.11.8 及以前）**：规则与技能内容以副本形式放在应用包内（`Rules/`、`Skills/`），由 `Install.php::seedRulesAndSkills()` 在安装/升级时种入数据库。规则技能包每次更新，都得改应用包内文件并发布一次应用版本——滞后且成本高。

**新机制（v2.11.9 起）**：规则技能包移到版本服务（Versionsvr）统一发布，本应用通过 HTTP 在线拉取并同步，**与发版彻底解耦**。

| | 发布端（Versionsvr） | 消费端（CmsproAidev） |
|---|---|---|
| 入口 | 「助手规则」菜单 | 开发助手「规则管理」页 → 检查更新 / 同步规则技能包 |
| 动作 | 上传规则技能包 ZIP → 校验 → 发布 | 检查最新版 → 下载 → 清空重建本地规则/技能 |
| 公共接口 | `/api/versionsvr/assistant-rules/latest`、`.../download/{version}` | `/api/admin/cmspro/aidev/rules-package/{check,status,sync}` |
| 版本记录 | `app_versionsvr_assistant_rules_release` 表 | `dev_settings.rules_package_version` 字段 |

## 二、日常维护流程（规则技能包更新后照此执行）

```
步骤 1：在规则技能包仓库内更新内容并提交
  → 仓库：docs/规则技能包/（独立 Git 仓库，gitee:holley/cmsproaitool）
  → 规则：rules/<文件名>.md；技能：skills/<目录名>/SKILL.md（含 references/ 等附属文件）
  → 同步更新 README.md 的版本号与变更记录、AGENTS.md 摘要

步骤 2：把规则技能包打包为 ZIP
  → 需含 rules/ 与 skills/ 两个目录（可整体打包，也可多套一层包裹目录，发布端会自动识别）
  → 排除 .git/ 目录，减少体积

步骤 3：在版本服务（v5.cmspro.cn）后台上传发布
  → 菜单「版本服务 → 助手规则」→ 填写版本号（留空自动生成 YYYYMMDD+3位序号）、更新说明、备注
  → 上传 ZIP → 发布端自动校验结构并重建规范化发布包 → 默认已发布

步骤 4：各站点开发助手同步
  → 菜单「开发助手 → 规则管理」→ 点「检查更新」查看远端版本与包内容清单
  → 点「同步规则技能包」执行同步（清空全部内置项后全量重建，同步前自动备份）
```

## 三、同步行为细则

### 3.1 目录约定（固定，不做逐文件对比）

| 包内路径 | 映射 | 标识来源 |
|----------|------|----------|
| `rules/<文件名>.md` | 一条规则 | 取文件名（不含扩展名），写入 `rules.source`；展示名取正文首个 H1 |
| `skills/<目录名>/SKILL.md` | 一个技能（附属文件一并落盘） | 取目录名，写入 `skills.name`；触发条件取 frontmatter `description` |

`rules/README.md`、`rules/index.md` 视为说明文件，不入库。

### 3.2 清空与重建

同步时**清空全部内置项**（`rules.is_builtin=1` 与 `skills.is_builtin=1`）后按包内容全量写入——规则包是内置规则/技能的唯一真源。

> **原子性（v2.11.11 起）**：清空与写入整体置于数据库事务内，任一步失败即整体回滚，不会出现「已清空但未写回」的半成品状态；版本号也仅在同步全部成功后才记录。

**关键影响：包内没有的技能会被删除。** 历史上应用包自带的 superpowers 系列（using-superpowers、brainstorming、test-driven-development、systematic-debugging、verification-before-completion 等）与 CMSPRO 专有技能（cmspro-release、code-archive、frontend-dev、mcp-builder、workflow-runner、writing-skills 等）**若未纳入规则包，同步后将不在内置技能中**。如仍需使用，须先把对应技能补进规则技能包再发布。

> **当前规则包实际内容（v1.2.3 时点）**：7 条规则 + 9 个技能。9 个技能为 app-acceptance、app-maintenance、app-technical-analysis、chinese-code-review、chinese-commit-conventions、chinese-documentation、database-change-management、dev-standards、laravel-testing。原应用自带的 21 个技能不在包内，**同步后将被删除**（如需保留，请先补进规则包）。

用户自定义规则/技能（`is_builtin=0`）不受影响，始终保留。

### 3.2.1 内容体积与数据库列容量（v2.11.11）

规则包含体积远超普通文本的规范文档，`content` 列必须为 **MEDIUMTEXT**（MySQL 上限 16MB）而非 TEXT（64KB）：

| 文件 | 体积 |
|------|------|
| `CmsPro-v5-应用开发文档.md` | 约 301KB |
| `CMSPRO-UI开发规范.md` | 约 70KB |
| `应用视图规范.md` | 约 51KB |
| `CMSPRO-v5-应用开发常见问题.md` | 约 43KB |

- 建表即用 `mediumText`；存量库由 `Install::upgradeRuleSkillContentColumns()` 幂等升级（TEXT → MEDIUMTEXT，仅 MySQL）。
- 同步前会按列实际类型做**体积预检**，超限时给出「请先升级应用以扩容该列」的明确提示，不再落库到一半才报 1406。
- **历史问题**：v2.11.9/2.11.10 因 `content` 为 TEXT，同步 70KB 的 UI 规范时触发 `Data too long for column 'content'`；又因当时未事务化，清空已生效而写入中断，导致内置规则/技能丢失。两层问题均已在 v2.11.11 修复。

### 3.2.2 大文档的 Token 影响（须知悉）

全部启用的规则会**逐条全文注入每轮对话的 system prompt**（`AidevService::getSystemPrompt()`）。当前 7 条规则合计约 498KB，相比原先 3 条规则（约 36KB）固定开销大幅上升：

- 对话费用与上下文占用显著增加；
- 部分上下文窗口较小的模型可能因此超限。

如需控制开销，可在「规则管理」中把大文档（如 301KB 的开发文档）单独置为**不启用**——记录仍保留，需要时可随时启用。

### 3.3 自动备份

每次同步前，被清空的内置规则/技能全量备份到：

```
storage/app_cmspro_aidev/rules_backup/<时间戳>/{rules.json, skills.json}
```

备份内容为完整记录（含 name/source/content/priority/enabled），可用于人工恢复。

### 3.4 环境信息回填

规则包内 `rules/01-CMSPRO开发规范.md` 的「当前开发信息」段为**占位符模板**（本包不内置任何环境地址与账号）。同步写入后，应用按 `dev_settings` 中的本站点真实值回填该段，使 AI 对话时按实际环境工作。首次使用引导（开发信息页）保存后亦会触发回填。

### 3.5 升级种子守卫

完成过规则包同步的站点（`dev_settings.rules_package_version` 非空），应用升级时 `Install::seedRulesAndSkills()` **整体跳过**文件种子——否则应用包内的旧文件会把同步结果覆盖回去。未同步过的站点行为不变（照常文件种子）。

## 四、故障排查

| 现象 | 原因与处理 |
|------|-----------|
| 检查更新提示「远程版本服务不可用」 | 站点出网受限或 `config('apps.market.api_url')` 指向不对（默认为 `https://v5.cmspro.cn`）；确认网络与配置 |
| 提示「版本服务未返回可用规则技能包」 | 版本服务上尚无已发布的规则技能包，先在「助手规则」页上传发布 |
| 提示「超出数据库 content 列容量…请先升级应用以扩容该列」 | `content` 列仍是 TEXT（64KB）；执行一次应用升级（`Install::upgrade()`）即可自动扩为 MEDIUMTEXT |
| 报错 `Data too long for column 'content'` | 同上（v2.11.11 前的旧版本会出现）；升级应用扩容后重试 |
| 同步后技能变少 | 属预期行为——规则包未覆盖的内置技能被清空（见 3.2）；从 `rules_backup` 备份恢复或把技能补进规则包 |
| 同步失败后规则/技能被清空 | v2.11.11 起不会发生（清空+写入已事务化，失败自动回滚）；若是旧版本，从 `storage/app_cmspro_aidev/rules_backup/<时间戳>/` 还原 |
| 备份目录不见了 | v2.11.11 前的测试会在跑全量回归时误删该目录（已修复）；可直接用应用包内 `Rules/`、`Skills/` 作参照手工重建，或用 `Install::seedRulesAndSkills()` 重种 |
| 报错 `1406 Data too long for column 'trigger_condition'` | v2.11.11 前的截断值（255）大于列宽（200）所致；升级应用即可（截断值已对齐列宽） |
| 对话费用或上下文占用明显上升 | 规则包的大文档（301KB 开发文档等）全量注入 system prompt 所致，见 3.2.2；可在规则管理中停用大文档 |
| 同步后 AI 读到的环境地址是占位符 | `dev_settings` 未配置站点地址；到「开发信息」页填写后再同步，或保存即触发回填 |
| 上传被拒「未找到 rules/ 或 skills/ 目录」 | ZIP 内缺少标准目录；按 3.1 的目录约定重新打包 |

## 四·补、数据恢复

每次同步前，被清空的内置规则/技能会全量备份到 `storage/app_cmspro_aidev/rules_backup/<时间戳>/{rules.json, skills.json}`（含 name/source/content/priority/enabled 完整字段）。

恢复方式：

```php
$backup = storage_path('app_cmspro_aidev/rules_backup/20261021_171649');
$skills = json_decode(file_get_contents($backup.'/skills.json'), true);
foreach ($skills as $s) {
    \App\Apps\CmsproAidev\Models\Skill::create([
        'name' => $s['name'],
        'trigger_condition' => $s['trigger_condition'] ?? '',
        'description' => $s['description'] ?? '',
        'content' => $s['content'],
        'priority' => $s['priority'] ?? 0,
        'enabled' => $s['enabled'] ?? 1,
        'is_builtin' => 1,
    ]);
}
```

> 应用包内的 `Rules/*.md` 与 `Skills/<名>/SKILL.md` 也是完整源文件，可作为第二份参照（内容与备份同源）。
>
> 注意：恢复出的内置项若不在规则包内，**下次同步时会再次被清空**——如需长期保留，应补进规则技能包并重新发布。

### 已知事故记录（v2.11.11 ~ v2.11.12 修复）

| 问题 | 根因 | 修复 |
|------|------|------|
| 同步报 `1406 Data too long for column 'content'`，且失败后 `rules` 仅剩 3 条、`skills` 归零 | ①`content` 为 TEXT（64KB），规则包内 301KB 的开发文档等超限；②清空+写入未事务化，中断后留下半成品 | ①扩为 MEDIUMTEXT + 幂等升级；②整体事务化，失败回滚 |
| 恢复功能报 `1406 Data too long for column 'trigger_condition'` | `parseSkillFrontmatter()` 截断到 255 字符，而该列定义为 `string(200)`；描述较长的技能（如 karpathy-guidelines 约 250 字符）写入即超限。**该缺陷同样会让正常同步失败**，只是当时包内技能描述均 ≤172 字符而未被触发 | 截断值改为与列宽一致的 200（提取为常量 `TRIGGER_CONDITION_LIMIT`），并新增超长描述回归测试 |
| 测试跑全量回归时，生产的备份目录被清空 | `RulePackageSyncTest::tearDown()` 在 `storage_path()` 下无条件删除 `rules_backup`——该路径测试与生产共用 | 改为「只删本次测试新建的目录」，并用哨兵目录测试锁定边界 |

> **教训**：SQLite（测试环境）不校验 `string(N)` 宽度，此类「写入长度超列宽」的缺陷**只在 MySQL 上暴露**。新增写入字段时，务必核对截断值与列定义一致，并尽量补一条超长内容用例。

## 五、规则内容本地化（发布端注意）

规则包面向**任何 AI 编码工具**分发，包内所有引用均为相对路径，不含环境地址与账号。因此：

- 包内 `rules/01-CMSPRO开发规范.md` 的「当前开发信息」段保持占位符，各站点同步后由应用回填（见 3.4）——**不要**在包内写死任何站点地址。
- 包内规则引用的规范文档路径以包内 `rules/`、`skills/` 相对位置为准（如 `rules/CmsPro-v5-应用开发文档.md`）。
- 应用内 `doc/` 副本（CmsPro-v5-应用开发文档.md、应用视图规范.md、CMSPRO-UI开发规范.md 等）为便于 AI 检索的资料副本，与应用包一同分发；规则包更新后如涉及这些文档，按需同步刷新 `doc/` 副本以示一致。

## 六、同步记录

| 日期 | 应用版本 | 同步内容 |
|------|----------|----------|
| 2026-08-20 | 2.8.1 | 三份规范文档同步（UI规范+8KB、视图规范+5KB、开发文档+7.5KB）；CMSPRO.md 规则同步（+104 行：新增应用独立仓库提交与框架级 Git 提交推送策略章节）；superpowers-zh.md 同步（+6 行：中文思考强制要求）；app-maintenance/brainstorming SKILL.md 同步（独立仓库提交流程/视觉伴侣流程）；**新增 app-acceptance 技能**（六维度验收 + 6 份维度清单，priority 30） |
| 2026-08-21 | 2.11.0 | 新增第五章步骤 3「规则路径本地化」（强制）：同步后 CMSPRO.md 绝对路径须转相对路径，正式环境无开发机盘符路径；本次已将 Rules/CMSPRO.md 中 5 处绝对路径本地化并刷新 rules 表 content |
| 2026-08-22 | 2.11.5 | 步骤 3 升级为「规则内容本地化」：新增 ② 文档引用路径修正（docs/ → doc/）与 ③ 开发环境域名统一为「当前开发信息」可读表述；Rules/CMSPRO.md 的 `docs/` 路径改为 `doc/`、硬编码开发环境域名替换为「当前开发信息中的开发环境访问地址」；同步将 Config/aidev.php、app-maintenance/app-acceptance/app-technical-analysis 技能及 app-acceptance references 清单中的 docs/ 引用统一为 doc/，并刷新 rules/skills 表 content |
| 2026-10-16 | 2.11.7 | 同步规则技能包（`docs/规则技能包/`，v1.2.3）最新版：① Rules/CMSPRO.md 合并规则包新增内容并本地化；② doc/ 三份规范文档覆盖为规则包版本，新增 `CMSPRO-v5-应用开发常见问题.md`；③ Skills/ 同步 app-acceptance、app-maintenance、app-technical-analysis、database-change-management、laravel-testing；④ 应用版本 2.11.6 → 2.11.7 |
| 2026-10-21 | 2.11.11 | **修复同步失败与数据丢失**：①`rules.content` / `skills.content` 由 TEXT 扩为 MEDIUMTEXT（MySQL 上限 64KB → 16MB）——规则包中 `CmsPro-v5-应用开发文档.md`（301KB）、`CMSPRO-UI开发规范.md`（70KB）等远超 TEXT 上限，写入触发 `1406 Data too long` 并中断；`Install::upgradeRuleSkillContentColumns()` 幂等升级存量库；②同步的清空+写入整体事务化，失败自动回滚，杜绝「已清空但未写回」的半成品；③新增同步前体积预检，超限时给出「请先升级应用以扩容该列」的明确提示；④版本号仅在同步全部成功后记录。另补充「数据恢复」章节与 Token 影响说明（7 条规则合计约 498KB，全量注入 system prompt）。测试：RulePackageSyncTest 新增 3 用例（大文件写入/事务回滚/失败不记录版本），全量回归 384 通过 |
| 2026-10-21 | 2.11.9 | **同步机制改为在线拉取**（本指南 2.0.0）：新增 `RulePackageSyncService` 与检查/状态/同步三接口，开发助手「规则管理」页新增「检查更新」「同步规则技能包」入口；同步时清空全部内置项后按规则包全量重建（同步前自动备份至 `storage/app_cmspro_aidev/rules_backup/`），用户自定义项保留；规则包版本记录于 `dev_settings.rules_package_version`，应用升级时据此跳过文件种子；环境信息由应用回填至包内规则文件的「当前开发信息」段。配套发布端：Versionsvr 新增「助手规则」菜单与公共 API（版本服务 1.4.0 → 1.5.0） |