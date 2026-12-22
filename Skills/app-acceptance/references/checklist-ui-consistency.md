# 表单与界面一致性实现契约（开发 / 维护 / 验收三阶段共用）

> **定位**：本文件是表单页与设置页的**实现规格**，不是只在发版前使用的验收清单。新建、改造、维护任何 `Views/Admin/**/form.blade.php` 或 `settings/index.blade.php` 之前，必须先读本文件对应 U 条目再动手。
> 依据：`rules/CMSPRO-UI开发规范.md`（下称"UI 规范"）、`rules/应用视图规范.md`（下称"视图规范"）
> **冲突裁决**：U58／U60／U62 优先于上述两份规范的旧写法——两份规范中原有的"控件下方灰字（`layui-form-mid layui-word-aux`）"写法已被 U60 废止，等价实现为本文件 U62 的名称右侧提示图标 + `layer.tips`。
> 检查对象：`code/app/Apps/{AppName}/Views/` 下全部 `.blade.php`（下称"视图文件"）
> 判定级别：**[严重]** 一票否决 / **[强制]** 必须整改 / **[建议]** 优化项

---

## 2.1 页面完整结构

| # | 检查项 | 级别 | 检查方法 |
|---|--------|------|----------|
| U1 | 列表页与**模式A 独立表单页**为完整 HTML：`<!DOCTYPE html>`、`<html>`、`<head>`（charset/viewport/title/公共CSS）、`<body>`。模式B 的 `form.blade.php` 是 `@include` 片段（隐藏容器，转 U49 检查），**不适用本条** | [强制] | 逐个读视图文件核对；先按 U50 判定该应用采用的表单模式再判本条（视图规范2.1/2.2） |
| U2 | 后台/用户端视图禁止 `@extends('layouts.admin')` / `@extends('layouts.user')`（iframe 独立入口会导致布局嵌套），须为独立完整 HTML | [严重] | Grep 视图目录：`@extends\(` 应无 layouts.admin/layouts.user 命中（开发文档19.6·第二十章第17条） |
| U3 | 列表页包含 `pear-container` 容器 + 两类卡片：搜索条件卡、表格卡（`layui-card` + `layui-card-body`） | [强制] | 读列表页核对（视图规范2.1·UI 规范4.4） |
| U4 | 视图文件扩展名 `.blade.php`，目录结构 `Admin/User/Home` 端目录 + 功能模块子目录 + 视图文件；端目录 PascalCase，**功能子目录小写复数、多词用连字符**（`posts/`、`open-types/`），视图文件用固定语义名 `index/form/detail/_片段`（不带模块名前缀）；同一端目录下禁止混用命名风格（与 C31 交叉核对） | [强制] | LS Views 目录核对（视图规范1.3/1.4·开发文档第六章；存量应用不强制迁移，但禁止同层混用） |

## 2.2 表单页（iframe 弹窗）布局

> ⚠️ **本节 U5–U8 仅适用「模式A 独立表单页」**（完整 HTML 页面，经 `layer.open({type:2, content:URL})` 以 iframe 打开）。「模式B `@include` 片段」不含 `<html>`/`<body>`、按钮由 `layer.open` 的 `btn` 数组提供，U5–U8 判 **N/A** 并转 U49 检查。U9–U11、U54 两种模式均适用。先按 U50 判定模式，再执行本节。

| # | 检查项 | 级别 | 检查方法 |
|---|--------|------|----------|
| U5 | 固定底部按钮栏 + 内容区自适应滚动布局：`html,body{height:100%;margin:0;overflow:hidden}`；含 `box-sizing:border-box` 声明；`.layui-form{height:100%}` | [强制] | 读 form.blade.php 的 `<style>` 块核对（视图规范3.2，标注"必须遵循"） |
| U6 | 内容区 `.layui-form > .layui-row { height: calc(100vh - 52px); overflow-y: auto; padding: 15px; }`；减数与按钮栏高度一致 | [强制] | 核对 calc 值与 `.bottom` 高度匹配（视图规范3.2） |
| U7 | `.bottom { height: 52px; }` 不加 padding、不加 line-height；内部按钮用 `.button-container` 包装，且 `.button-container` 禁止上下 padding（如 `padding: 10px 15px` 会使按钮在 52px 按钮栏内不垂直居中；右侧间距用 `padding-right`，垂直居中用 `line-height: 52px` 或不写由行内对齐自然居中）；`.layui-row` 与 `.bottom` 为 `.layui-form` 同级直接子元素 | [强制] | 读样式核对（视图规范3.2 明确禁止项） |
| U8 | 禁止用 `position: fixed` / `sticky` 固定按钮栏 | [强制] | Grep 视图文件：`position:\s*(fixed\|sticky)` 结合上下文判断（视图规范3.2） |
| U9 | 表单标签不换行：`.layui-form-label { white-space: nowrap; }` 已声明 | [强制] | Grep：`white-space:\s*nowrap`（视图规范3.3） |
| U10 | 禁止覆盖 Layui 表单默认尺寸：`.layui-form-label` 的 width（含 `width: unset`）、`.layui-input-block` 的 margin-left | [强制] | Grep：`\.layui-form-label[^}]*width` 与 `\.layui-input-block[^}]*margin-left`（视图规范3.3·7.3） |
| U11 | 视图配置值带默认值：`{{ $configs['key'] ?? '默认值' }}`，避免首次安装无记录显示空白 | [强制] | Grep：`\$configs\[[^\]]+\]\]?\s*\}\}` 排查无 `??` 的用法（开发文档12A.4） |
| U54 | 弹窗表单底部操作按钮区（提交/清空/关闭/取消）始终固定在弹窗右下角，不随内容滚动：内容超出一屏时只有内容区自身滚动，底栏（高 52px、`text-align:right`、上方 1px 分隔线）恒定贴底且不被内容遮挡；模式A 按 U5–U8 结构实现；模式B 优先用 `layer.open` 的 `btn` 数组（layer 默认右下固定），若自绘底栏则须独立于可滚动内容区，禁止把按钮放在滚动内容末尾 | [强制] | 运行时实测（静态读样式不能替代）：打开内容超过一屏的弹窗表单（新增/编辑各一次），分别在滚动到顶部、中部、底部时目视底部按钮位置，须始终位于右下角且与内容区有分隔线；出现按钮随内容滚出视口、按钮被内容压住、需滚到底才能看到按钮即不通过。正例：`resources/views/admin/user/form.blade.php`（新增用户弹窗，滚动全程按钮固定在右下角）（UI 规范5.2.5·视图规范3.2） |

## 2.3 Layui 模板与 Blade 语法

| # | 检查项 | 级别 | 检查方法 |
|---|--------|------|----------|
| U12 | `<script type="text/html">` 内的 Layui 模板（`{{# }}`、`{{ d.field }}`）必须用 `@verbatim`/`@endverbatim` 包裹；只包裹模板内容，不包裹整个 script 标签 | [严重] | 逐个读含 `<script type="text/html">` 的视图核对配对（视图规范5.1/5.2） |
| U13 | `@verbatim` 块内不得出现 Blade 语法（`{{ csrf_token() }}`、`{{ $var }}`、`{{ asset() }}` 等），否则原样输出不解析 | [严重] | [人工] 读 @verbatim 块内容排查；页面若显示未替换的 `{{ }}` 即范围过大（视图规范5.2·7.1） |
| U14 | Blade 注释（`{{-- --}}`）中禁止出现 `@verbatim`、`@endverbatim`、`@section`、`@yield`、`@extends` 等指令关键字（会导致整个 script 块被静默移除） | [严重] | Grep：`\{\{--.*@(verbatim\|endverbatim\|section\|yield\|extends)`（开发文档第二十章第18条） |
| U15 | 普通 `<script>` 中 Layui 的 `{{ }}` 使用 `@{{ }}` 转义 | [强制] | [人工] 读页面级 JS 排查（CMSPRO 项目约束） |
| U16 | 使用 `@json` 时空默认值用 `[]` 而非 `{}`（避免 Blade 编译歧义） | [强制] | Grep：`@json\([^)]*\?\? ['"]\{` （CMSPRO 项目约束） |

## 2.4 公共资源引用

| # | 检查项 | 级别 | 检查方法 |
|---|--------|------|----------|
| U17 | 引入公共 CSS：pear.css、font-awesome(4.7.0)、admin.css、variables.css、reset.css | [强制] | Grep 视图文件核对引用清单（视图规范6.1） |
| U18 | 引入公共 JS：layui.js、pear.js | [强制] | Grep 核对（视图规范6.2） |
| U19 | 所有 CSS/JS 通过 `{{ asset() }}` 引用本地路径 | [严重] | Grep：`(src\|href)=["'](?!\{\{ asset)` 结合人工判断（UI 规范7.2） |
| U20 | 禁止任何外部资源引用：CDN 域名（cdn.、unpkg.com、jsdelivr.net、bootcdn、googleapis）、远程字体、http(s) 开头资源（asset() 生成除外） | [严重] | Grep 视图目录：`https?://[^"']*\.(css\|js\|woff\|svg)\|cdn\.\|unpkg\.com\|jsdelivr\|bootcdn\|googleapis`（UI 规范7.1/7.4/7.5·8.4 验收不通过项） |
| U21 | 第三方库（echarts、qrcodejs 等）已下载到应用 `Assets/`，通过 `public/apps/{appId}/` 访问 | [强制] | LS Assets 目录 + Grep 引用路径核对（UI 规范7.3） |
| U22 | Assets/ 仅存放应用自带静态资源，不含运行时生成文件（上传文件应放 storage/ 等独立目录，避免升级清除） | [强制] | LS Assets 目录核对（开发文档第六章·第二十章第20条） |

## 2.5 色彩规范

| # | 检查项 | 级别 | 检查方法 |
|---|--------|------|----------|
| U23 | 主色通过 `var(--global-primary-color)` 引用，禁止硬编码主色值 `#16baaa`；圆角统一 `var(--global-border-radius)` | [强制] | Grep 视图目录：`#16baaa`（忽略大小写）应无命中（UI 规范4.1.1·6.3） |
| U24 | 自定义颜色仅从语义色板选取（信息蓝 #1e9fff、成功绿 #16b777、危险红 #ff5722、警告橙 #ffb800、中性灰 #5f5f5f、边框灰 #e6e6e6、背景灰 whitesmoke），禁止色板外随机色 | [强制] | Grep：`#[0-9a-fA-F]{3,6}` 收集全部硬编码色值，逐一比对色板（UI 规范4.1.2） |
| U25 | 语义色不挪用（如红色表示"正常"）；状态色优先 Layui 内置类 `layui-badge layui-bg-green/gray/orange/blue` | [强制] | [人工] 读状态列模板核对（UI 规范4.1.2/4.1.3） |
| U26 | 前台 H5/官网类应用建立 `:root` Design Token 体系，页面引用 `var(--xxx)`，禁止散落魔法数值与内联硬编码色值（`style="color:#xxx"`） | [强制] | Grep：`style="[^"]*#` 排查内联色值（UI 规范10.1/10.2/13.1/13.2，仅前台应用适用） |

## 2.6 字体与字号

| # | 检查项 | 级别 | 检查方法 |
|---|--------|------|----------|
| U27 | 使用系统字体栈（Layui 默认），禁止自定义字体族、禁止引入外部字体（Google Fonts 等） | [强制] | Grep：`font-family` 与 `@font-face`、`fonts\.` 核对（UI 规范4.2.1） |
| U28 | 字号层级规范：页面标题 20px / 区块标题 16px / 正文 14px / 辅助 12px；正文统一 14px，禁止随意放大缩小 | [建议] | Grep：`font-size` 收集值核对层级（UI 规范4.2.2） |

## 2.7 图标规范

| # | 检查项 | 级别 | 检查方法 |
|---|--------|------|----------|
| U29 | 界面图标仅使用 FontAwesome（`fa fa-xxx`）或 Layui（`layui-icon layui-icon-xxx`），禁止 emoji、Unicode 符号、自绘图片 | [严重] | Grep 视图目录常见功能 emoji：按钮/菜单/状态/提示/空状态等场景逐一排查（UI 规范2.1/第三章·8.4 验收不通过项） |
| U30 | 官方图标库已有对应图标时禁止创建 SVG；确需 SVG 时：`viewBox="0 0 24 24"`、`stroke-width="2"`、`fill="none"`、`currentColor` 继承色、存放 `Assets/icons/`、禁止外部 SVG 链接（iconfont 在线地址） | [强制] | Glob `Assets/icons/*.svg` 抽查 + Grep 外链（UI 规范2.6） |
| U31 | 同一功能全局使用同一图标，禁止同一功能不同页面不同图标；按钮推荐"图标+文字"组合 | [建议] | [人工] 跨页面对比新增/编辑/删除等操作图标（UI 规范2.5·2.3.3） |
| U32 | 菜单图标统一 FontAwesome，16px，颜色继承菜单文字色 | [强制] | 读 manifest menus 的 icon 字段核对（UI 规范5.8） |

## 2.8 组件配置规范

| # | 检查项 | 级别 | 检查方法 |
|---|--------|------|----------|
| U33 | 表格配置 `skin: false`（统一 th/td 盒模型防错位） | [强制] | Grep：`skin:\s*false`（视图规范5.4·UI 规范5.4.2） |
| U34 | 分页为完整 page 配置对象（layout/groups/limit/limits），禁止 `page: true` 简写 | [强制] | Grep：`page:\s*true` 应无命中；核对完整对象（UI 规范5.4.2） |
| U35 | cols 至少一列不设 width（弹性列）；弹性列不得放在 `fixed: 'right'` 列上 | [强制] | 读 table.render 的 cols 定义核对（视图规范5.4） |
| U36 | 表格配置 `parseData` 明确数据解析，字段映射与后端响应结构一致 | [强制] | 读 parseData 与 API 响应比对（视图规范5.4·CMSPRO 约束） |
| U37 | 状态列统一 `layui-badge` + `layui-bg-*` 语义色，禁止 emoji 或彩色文字 | [强制] | 读状态列模板核对（UI 规范5.6） |
| U38 | 表单结构规范：`layui-form` + `lay-filter` + `layui-form-item` + `layui-form-label` + `layui-input-block`；必填 `lay-verify="required"`；占位符"请输入/请选择+字段名" | [强制] | 读 form.blade.php 核对（UI 规范5.2） |
| U39 | 下拉框按规范处理：JS 动态填充 option 的 select 加 `lay-ignore` 用原生渲染；静态 option 可走 Layui 美化 | [强制] | [人工] 读动态填充下拉框场景（CMSPRO 项目约束） |
| U52 | 表单控件全部经 Layui 渲染且渲染成功，禁止原生控件直接暴露：单行/多行文本用 `layui-input`/`layui-textarea`；下拉框、单选、复选、开关经 `form.render()` 美化为 Layui 样式；文件选择用 Layui upload 模块按钮，无裸露原生 `input[type=file]` | [强制] | 逐个打开表单页与表单弹窗（模式A/B 均含）目视核对每类控件外观，出现浏览器原生样式（默认 select 下拉、原生 checkbox/radio、裸文件选择框、无样式文本框）即不通过；命中后定位根因：① 控件不在 `layui-form` 容器内；② JS 未调用 `form.render()` / `form.render('select')`；③ layer.open 动态插入、tab 切换、JS 动态填充 option 后未重新 render；④ 静态 option 的 select 误用 `lay-ignore`（U39 动态填充场景按 lay-ignore 原生渲染属合规）（UI 规范5.2.3） |
| U53 | 应用设置页设置项按功能 Tab 归类：用 `layui-tab`（`layui-tab-title` + `layui-tab-item`）按功能分组展示（分组与 manifest `config_groups` 对应，如过滤设置/日志设置），禁止全部设置项平铺无分组；保存组织二选一：每个配置 Tab 独立 `layui-form`（含 lay-filter）+ 独立保存按钮（lay-submit lay-filter），或单一 form 包裹全部 Tab + Tab 外统一保存栏（须提示保存范围）；非配置类管理功能（如时段管理）同样以 Tab 归入设置页 | [强制] | 读 `Views/Admin/settings/index.blade.php` 核对：① `layui-tab`/`layui-tab-title`/`layui-tab-item` 结构存在且分组标题清晰；② 保存按钮与 form 组织清晰（每 Tab 独立保存或统一保存栏）；③ 设置项平铺无 Tab 分组即不通过。正例一：CmsproChildrehab `Views/Admin/settings/index.blade.php`（基础设置/小程序设置/微信配置/时段管理/隐私接口指引 5 个 Tab，每个配置 Tab 独立 form + 独立保存按钮）；正例二：CmsproSensitivewords `Views/Admin/settings/index.blade.php`（过滤设置/日志设置/钩子接入/词库设置 4 个 Tab，单一 form + 底部统一保存栏并提示「保存将对四个分页的全部配置生效」） |
| U55 | 列表页搜索条件区采用「控件直接平铺」形态：`form.layui-form` 内每个筛选项只用 `div.layui-inline > div.layui-input-inline` 包裹控件，字段含义靠 placeholder（如「商品名称」）或首个 option（如「全部分类」）表达；禁止在控件左侧用 `layui-form-label` 显示字段名——「表单名+表单控件」宽度翻倍，筛选项稍多整块搜索区即折行成多行；查询/重置按钮同样放在 `layui-inline` 内与控件同排 | [强制] | 读列表页搜索区结构核对：搜索 `form` 范围内不得出现 `layui-form-label`；页面访问目视搜索区横排单行（屏宽不足时可整体换行，但不得每个筛选项各占一行）。正例：CmsproPointshop `Views/Admin/goods/index.blade.php`（商品名称输入框 + 分类/商品类型/价格类型/状态四个下拉 + 查询/重置按钮同排，无字段标签）（UI 规范5.2.4·视图规范2.1） |
| U56 | 列表搜索需要日期区间（开始/结束）时，必须使用 Layui 时间范围选择：单个输入框 + `laydate.render({ elem: '#date-range', range: '~' })`（或 `range: true`），提交值为「开始 分隔符 结束」，后端按分隔符拆分解析；禁止并排放两个独立日期输入框（分别对 `#startDate`/`#endDate` 各渲染一次 laydate） | [强制] | 机检 + 目视：① Grep 列表页 `laydate.render`，出现两次且分别绑定 start/end 类字段即命中反例；② 搜索区应只有一个日期区间输入框，点击后弹出左右双月范围面板，选定后回填「开始 ~ 结束」。反例：CmsproSensitivewords `Views/Admin/hit-logs/index.blade.php`（开始日期/结束日期两个独立输入框，各渲染一次 laydate）（UI 规范5.2.3·视图规范2.1） |
| U57 | 应用设置页「保存设置」按钮始终固定在页面底部、不随内容滚动（居右/居中/居左均可，推荐居右）：底部固定栏 `position: fixed; bottom: 0; left: 0; right: 0; height: 52px; background: #fff; border-top: 1px solid #e6e6e6; z-index: 999`，内容区留出底部间距（如 `padding-bottom: 70px`）避免最后一个设置项被遮挡；每 Tab 独立保存的页面，其保存按钮栏同样须在各 Tab 滚动时保持可见，不得滚出视口。注意：设置页为整页滚动场景可用 `position: fixed`；弹窗场景仍按 U54 用内容区自滚，不用 fixed | [强制] | 页面访问实测：设置页分别滚动到顶部、中部、底部，目视保存按钮始终贴在页面底部；检查内容末尾已留白、未被底栏压住。若按钮移出 `layui-form` 容器，`lay-submit` 的 `data.field` 将收集不到字段，须改为按字段名读取或保留表单内提交（回填验证保存后数据正确）。正例：NiurenYiyuan `Views/Admin/settings/index.blade.php`（`.bottom-bar` fixed 底部居中 + `.settings-wrap` padding-bottom:70px，按钮位于 form 外按字段名取值）（UI 规范5.9·视图规范3.5） |
| U40 | 弹窗配置规范：`shade: [0.5, '#000']`、`shadeClose: 0`、`closeBtn: 1`；禁止 `cancel: function(){ return false; }`（拦截关闭与 ESC） | [强制] | Grep：`layer.open` 上下文核对三项配置（CMSPRO 项目约束） |
| U41 | iframe 表单弹窗显式指定 `area` 尺寸：功能表单（新增/编辑等）优先大面积 `area: ['96%','96%']`，简单小表单可用固定尺寸（如 `area: ['550px','450px']`），禁止不指定尺寸 | [强制] | Grep：`area:\s*\[` 核对尺寸声明（UI 规范5.5·视图规范3.2） |
| U42 | 空状态使用 48px 大图标 + 提示文字（图标色 #999 弱化），禁止 emoji | [建议] | [人工] 页面访问核对（UI 规范5.7） |
| U43 | 列表页工具栏操作按钮（`layui-btn-container` 内的新增/导入/批量操作等）统一使用小按钮 `layui-btn-sm`，禁止默认尺寸 `layui-btn` 大按钮及 `layui-btn-lg`；表格操作列按钮（templet 内编辑/删除等行内操作）统一 `layui-btn-xs` 且不携带图标（纯文字）；同一操作区按钮尺寸保持一致；主操作居右/首位；危险操作红色 `layui-btn-danger` | [强制] | 机检：① Grep 视图 `layui-btn-container` 上下文，核对每个操作按钮 class 含 `layui-btn-sm`；② Grep 操作列模板（含 `lay-event` 的 a/button），核对 class 含 `layui-btn-xs` 且标签内无 `<i class=` 图标；③ 页面访问目视工具栏与操作列按钮尺寸。正例：CmsproSensitivewords `words/index.blade.php`——工具栏「新增词条」等用 `layui-btn-sm`、操作列「编辑」「删除」用 `layui-btn-xs` 纯文字无图标（UI 规范5.1.2·5.1.3） |
| U44 | 间距遵循 5px 倍数体系（5/10/15/20）：页面内边距 15px、卡片间距 15px、元素内间距 10px；禁止魔法数字间距 | [建议] | Grep：`padding|margin` 收集非 5 倍数值核对（UI 规范4.3） |
| U45 | 内容以 `layui-card` 组织，使用 Layui 栅格（`layui-row`/`layui-col-md*`）响应式布局 | [强制] | 读页面结构核对（UI 规范4.4） |
| U58 | 表单名称（`layui-form-label` 文案）**不得超过 5 个汉字**（硬上限，建议 4 个汉字，无例外）：`.layui-form-label` 内容区固定 80px（正文 14px 下约容纳 5 个汉字），第 6 个汉字必换行掉到第二行，破坏表单对齐；超限先精简文案（如「启用短信通知」→「短信通知」、「预约提交模板」→「提交模板」），仍需保留的说明改由名称右侧提示图标 tips 承载（U62），禁止把说明塞回标签或铺在控件下方（U60）；`white-space: nowrap` 仅为样式兜底（与 U9 交叉核对），不得以「已加 nowrap」为由放任超长文案。**设置项名称同受本条约束**：manifest / 配置声明中的设置项 `name` 会在设置页原样渲染为 `layui-form-label`，须逐条核字数 | [强制] | 机检 + 目视：① Grep 视图目录 `<label class="layui-form-label"[^>]*>([^<]+)</label>` 剔除 `<i>` 图标后逐条提取标签文案并统计汉字数，超过 5 个汉字即不通过（无「建议 4 个」的放宽空间）；② 动态渲染的设置页（标签由 JS/循环拼装）改查 manifest / 配置声明中设置项 `name` 字段逐条核字数；③ 含英文/数字/符号的混合标签按渲染宽度目视是否换行判定；④ 页面目视表单标签无折行到第二行（视图规范3.3·UI 规范5.2.2） |
| U59 | 新增/编辑及其它表单类功能（导入/配置/审核等）一律以 `layer.open` 弹窗打开（模式A/B 均可），禁止 `<a href>` / `location.href` 直接跳转表单整页——A 链接跳转后需浏览器返回，列表搜索条件、分页、滚动位置全部丢失，交互繁琐；弹窗交互闭环（关闭窗口取消或创建/保存提交），关闭后列表状态保留（配合 `end` 回调刷新） | [强制] | ① Grep 视图目录 `location\.href\s*=` 与 `<a[^>]+href=`，命中 create/edit/add/form 类表单路由即反例；② [人工] 页面实测：从列表点新增/编辑应弹出弹窗而非整页跳转，关闭弹窗后列表搜索条件/分页/滚动位置原样保留（视图规范3·UI 规范5.5） |
| U60 | 表单字段描述（辅助说明）**统一由表单名称右侧的提示图标 + 悬停 tips 展示**（图标实现见 U62），表单正文只保留「标签 + 控件」两列，禁止在控件下方/右侧铺灰色小字作为字段描述的默认形态：① 合规——`<label class="layui-form-label">站点名称<i class="layui-icon layui-icon-tips field-tips" data-tips="显示在前台侧栏、浏览器标题与页脚的站点名称"></i></label>`，鼠标移入图标弹出 `layer.tips` 显示说明；② 反例——`<div class="form-tips">…</div>`、`<div class="layui-word-aux">…</div>` 紧跟控件之后铺字段说明；③ 例外——后端动态输出的状态/引导文案（如依赖检测结果 `#xxx_dependency_message`、加载提示）不属于字段描述，可保留灰色小字；④ `layui-form-mid layui-word-aux` 紧跟开关/单选/复选仍属禁止形态（`.layui-form-mid` 为 `float:left`，会与控件挤在同一行） | [强制] | 机检 + 目视：① Grep 视图目录，字段标签含 `field-tips` + `data-tips` 即合规；② 命中 `form-tips`／`layui-word-aux` 的文案逐条判断是否属后端动态状态/引导，静态字段描述铺灰字即反例；③ 页面逐个打开表单/设置页，鼠标移到名称右侧问号图标应弹出灰色 tips、文案与字段含义一致、移开即关闭；④ Grep `layui-form-mid`，其前同容器内存在 `lay-skin="switch"` / radio / checkbox 即反例。正例：NiurenInkblog `Views/Admin/Settings/index.blade.php`（UI 规范4.2.2·5.2.2） |
| U61 | 表单页/设置页的 Tab 与正文区域须为白色卡片背景：正文包裹在 `layui-card` + `layui-card-body` 或自定义白色卡片容器（`background:#fff` + 圆角 + 内边距，如 `.setting-card{background:#fff;border-radius:6px;padding:20px 24px 10px}`）内，Tab（`layui-tab`）位于卡片内部；禁止 `<body>`/表单直接裸露在页面灰底（whitesmoke）上、Tab 与表单项无白色卡片包裹 | [强制] | 读视图核对：① 页面根容器为 `pear-container`，其内存在 `layui-card`/`layui-card-body` 或 `background:#fff` 的卡片容器；② `layui-tab` 结构位于该卡片容器内部；③ 页面访问目视：Tab 栏与表单正文整体落在白色卡片内，卡片外为页面灰底，无表单元素直接贴灰底。正例：框架系统设置页 `resources/views/admin/setting/index.blade.php`（`pear-container` → `layui-row` → `.setting-card` 白卡片 → `layui-tab` 分组 + 表单项 + 提交/重置按钮；字段描述由名称右侧提示图标 tips 承载，见 U60/U62）（UI 规范4.4·视图规范2.1） |
| U62 | 表单名称提示图标的实现细则（U60 配套强制项）：① 位置——图标置于 `label.layui-form-label` 内、紧跟名称文字，不另起一列、不放到控件旁：`<i class="layui-icon layui-icon-tips field-tips" data-tips="描述文案"></i>`；② 样式——`.field-tips{font-size:14px;color:#5f5f5f;cursor:help;margin-left:4px;vertical-align:middle}`、`.field-tips:hover{color:#1e9fff}`；③ 交互——jQuery 事件委托：`mouseenter` 调 `layer.tips($icon.attr('data-tips'), $icon, { tips: [1, '#5f5f5f'], time: 8000, maxWidth: 320 })`，`mouseleave` 调 `layer.closeAll('tips')`；`tips: 1` 使气泡朝上，避免压住下一行控件；④ 文案——`data-tips` 必填且写明用途／取值范围／影响（如「显示在前台侧栏、浏览器标题与页脚的站点名称」），禁止空值或「说明」「描述」等占位词；禁止用原生 `title` 属性替代（样式不统一、触屏不可用）；⑤ 设置页标签由配置项动态渲染时，`data-tips` 取配置项的说明字段一并输出，不得丢弃 | [强制] | 读视图 + 页面实测：① Grep `field-tips` / `data-tips`，核对图标在 label 内、样式与事件委托齐备；② Grep `title=` 排查以原生 title 冒充 tips；③ 逐个悬停问号图标，tips 正常弹出、文案完整、移开即关闭，不得为占位词；④ 弹窗/窄屏下 tips 不被裁切、不遮挡控件。正例：NiurenInkblog `Views/Admin/Settings/index.blade.php` |

## 2.9 日期时间显示

| # | 检查项 | 级别 | 检查方法 |
|---|--------|------|----------|
| U46 | 界面渲染文本中所有日期时间显示为 `Y-m-d H:i:s` 格式（如 `2026-11-15 09:20:51`），禁止 ISO 8601（`2026-11-15T03:20:12.000000Z`）、英文可读格式、时间戳直显 | [严重] | 页面逐屏访问目视核对每处日期渲染（列表、详情、表单回填、弹窗）；发现异常时 Grep 前端 `format\|toDateString\|templet` 定位格式化逻辑。界面显示正常不代表 API 输出合规，API 原始输出另由 U51 实测（CMSPRO 规则第1章） |
| U47 | 后端所有含时间字段的模型逐一配置 `$casts`（如 `'create_time' => 'datetime:Y-m-d H:i:s'`）或重写 `serializeDate()`；模型漏配时 Laravel 序列化默认输出 ISO 8601，是 U51 不通过的首要根因；前端/Controller 不做二次 format | [强制] | 逐个读 Models 下全部模型，与迁移文件时间字段清单交叉比对 casts 覆盖度（含 `create_time`/`update_time`），禁止抽查；漏配模型即使当前界面显示正常也须记录（CMSPRO 规则第1章） |

## 2.10 表单实现模式与分页参数（常见问题回归防护）

> 依据：开发文档第六章「表单页的两种实现模式」、《应用视图规范》§1.4/§3、`rules/CMSPRO-v5-应用开发常见问题.md` 第13章。

| # | 检查项 | 级别 | 检查方法 |
|---|--------|------|----------|
| U48 | 后台列表 `table.render` 声明 `request: { pageName: 'page', limitName: 'per_page' }`，与后端 Service 统一读取的 `per_page` 对齐；后端新增分页接口一律读 `per_page`，不得读 `limit` | [强制] | Grep 视图目录 `table.render` 上下文核对 `limitName`；Grep Services 核对分页参数名（常见问题第13章：Layui 默认发 `limit`，后端读 `per_page` 取不到 → 回退默认 15 条，每页条数设置全部失效；与 U34/P2 交叉核对） |
| U49 | 模式B（`@include` 片段）的 `form.blade.php`：仅含隐藏容器（`<div id="xxxFormTpl" style="display:none;">`），不输出 `<!DOCTYPE>`/`<html>`/`<body>`；由 `index.blade.php` 末尾 `@include('{命名空间}::Admin.{模块}.form')` 注入；以 `layer.open({type:1, content:$('#xxxFormTpl').html()})` 打开并在 `success` 回调回填数据；片段内 laytpl 模板仍须 `@verbatim` 包裹（与 U12 交叉核对），且不重复 `layui.use` | [强制] | 读 form.blade.php 首行与 index.blade.php 末尾 `@include`、`openForm()` 实现核对（开发文档第六章·模式B；参考 NiurenInkblog `Views/Admin/`） |
| U50 | 同一应用内表单实现模式保持统一（模式A 独立页面 / 模式B `@include` 片段），不混用；模式选型与场景匹配：富文本、图集、多 Tab、需独立 URL → 模式A；简单弹窗、零额外请求 → 模式B | [建议] | [人工] 抽读 2–3 个功能模块的 form.blade.php 与对应控制器（是否含 `create()`/`edit()`）判定模式一致性（开发文档第六章·两种模式对比表；参考 CmsproDemo `Views/Admin/projects/`） |

## 2.11 界面渲染 API 时间输出格式（专项实测）

> 依据：`rules/01-CMSPRO开发规范.md` 第1章（日期时间统一 `Y-m-d H:i:s`，禁止 ISO 8601）。
> 背景：模型漏配 `$casts`、Controller/Service 手动拼装 JSON、第三方回调 ISO 8601 日期直存直出等场景，会使界面渲染 API 输出 `2026-11-15T03:20:12.000000Z` 形态的时间；前端 templet 格式化正确仅掩盖问题，不改变 API 输出不合规的事实。

| # | 检查项 | 级别 | 检查方法 |
|---|--------|------|----------|
| U51 | 界面渲染所依赖的全部 API（Admin/User/Home 三端的列表、详情、设置、导出等）响应 JSON 原文中，所有时间类字段一律输出 `Y-m-d H:i:s`（如 `"create_time": "2026-11-15 09:20:51"`）；出现任何 ISO 8601 形态（`2026-11-15T03:20:12.000000Z`、`+08:00` 时区偏移）即不通过。判定以 API 原始响应为准，不以前端格式化后的显示文本为准 | [严重] | 逐接口实测（禁止仅代码抽查）：① 取证：浏览器 DevTools Network 抓取三端页面加载的全部 XHR/fetch 响应，或按 `laravel-testing` 技能写测试逐接口请求断言；② 对响应 JSON 原文执行正则 `/\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/`（拦截 `T` 分隔形态）与 `/\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}/`（拦截时区偏移形态），均应零命中；③ 抽查时间字段值匹配 `/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/`；④ 命中 ISO 8601 时按 U47 定位漏配 `$casts` 的模型、按 S15 定位手动拼装响应处（CMSPRO 规则第1章） |
