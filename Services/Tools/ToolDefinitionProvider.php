<?php

namespace App\Apps\CmsproAidev\Services\Tools;

/**
 * 工具定义提供者（自 ToolService 拆出，优化点 6 纯重构）
 *
 * 18 个工具的 OpenAI function calling 定义（纯数据）。
 * 禁用过滤与动态注入由 ToolService 门面完成。
 */
class ToolDefinitionProvider
{
    public function all(): array
    {
        return [
            [
                'type' => 'function',
                'function' => [
                    'name' => 'file_search',
                    'description' => '在项目目录中搜索文件名，返回匹配的文件列表。默认子串匹配；开启 use_glob 后支持通配符（如 *.php、*Test.php）',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'keyword' => [
                                'type' => 'string',
                                'description' => '搜索关键词（默认子串匹配）或通配符模式（use_glob=true 时，如 data_*.json）',
                            ],
                            'use_glob' => [
                                'type' => 'boolean',
                                'description' => '是否按通配符模式匹配（可选，默认 false）',
                            ],
                        ],
                        'required' => ['keyword'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'file_read',
                    'description' => '读取项目中的文件内容，返回带行号的文本（格式：行号→内容）。大文件建议用 offset/limit 分段读取。注意：content 中的行号前缀仅用于定位参考，使用 edit_file 时 old_string/new_string 传原始内容（不含行号）',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'path' => [
                                'type' => 'string',
                                'description' => '相对于项目根目录的文件路径',
                            ],
                            'offset' => [
                                'type' => 'integer',
                                'description' => '起始行号（1-based，可选）。与 limit 配合读取文件片段，支持大文件',
                            ],
                            'limit' => [
                                'type' => 'integer',
                                'description' => '读取行数（可选，默认 500，上限 2000）。仅 offset 或 limit 存在时启用分段模式',
                            ],
                        ],
                        'required' => ['path'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'file_write',
                    'description' => '创建或覆盖项目中的文件（仅限 app/Apps/ 目录，写入前自动备份已有文件）。注意：禁止写 app/Apps/CmsproAidev/（AI 助手自身应用，受保护）',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'path' => [
                                'type' => 'string',
                                'description' => '相对于项目根目录的文件路径',
                            ],
                            'content' => [
                                'type' => 'string',
                                'description' => '要写入的文件内容',
                            ],
                        ],
                        'required' => ['path', 'content'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'edit_file',
                    'description' => '局部编辑项目中的文件：将 old_string 替换为 new_string（仅限 app/Apps/ 目录，编辑前自动备份）。old_string 优先精确匹配，未命中时自动回退模糊匹配（行trim/块锚定/空白归一），响应 match_strategy 字段标注实际命中策略；多处命中且未设 replace_all 时报错。优先用此工具修改文件（而非 file_write 整文件重写），可避免误改无关代码',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'path' => [
                                'type' => 'string',
                                'description' => '相对于项目根目录的文件路径',
                            ],
                            'old_string' => [
                                'type' => 'string',
                                'description' => '要替换的原文（应与文件内容一致，含缩进和换行；轻微空白差异可被模糊匹配兜底）',
                            ],
                            'new_string' => [
                                'type' => 'string',
                                'description' => '替换后的新内容',
                            ],
                            'replace_all' => [
                                'type' => 'boolean',
                                'description' => '是否替换全部匹配（可选，默认 false。false 时要求 old_string 唯一匹配）',
                            ],
                        ],
                        'required' => ['path', 'old_string', 'new_string'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'file_delete',
                    'description' => '删除项目中的文件（仅限 app/Apps/ 目录，仅文件不可删目录，删除前自动备份）。支持批量：传 paths 路径数组一次删除多个文件（上限 50，单个失败不影响其余）。注意：禁止删 app/Apps/CmsproAidev/（AI 助手自身应用，受保护）',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'path' => [
                                'type' => 'string',
                                'description' => '相对于项目根目录的文件路径（单个删除）',
                            ],
                            'paths' => [
                                'type' => 'array',
                                'items' => [
                                    'type' => 'string',
                                ],
                                'description' => '批量删除：文件路径数组（与 path 二选一，同时提供时合并去重，上限 50 个）',
                            ],
                        ],
                        'required' => [],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'code_search',
                    'description' => '在项目文件中搜索内容，返回匹配的文件、行号和行内容。默认纯文本匹配；开启 regex 后按正则表达式匹配（如 /function\s+\w+Controller/）；开启 symbol 后按代码符号索引快速定位类/接口/Trait/方法/常量定义',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'query' => [
                                'type' => 'string',
                                'description' => '要搜索的文本内容；regex=true 时为带分隔符的正则表达式（如 /function\s+\w+/）；symbol=true 时为符号名或其片段（如 UserService、rebuildProject）',
                            ],
                            'file_pattern' => [
                                'type' => 'string',
                                'description' => '文件名过滤模式，如 *.php（可选，默认搜索所有文件；仅文本/正则模式生效）',
                            ],
                            'regex' => [
                                'type' => 'boolean',
                                'description' => '是否按正则表达式匹配（可选，默认 false）',
                            ],
                            'symbol' => [
                                'type' => 'boolean',
                                'description' => '是否按代码符号索引检索（可选，默认 false）。适合快速定位类/方法定义位置，无需全文扫描',
                            ],
                        ],
                        'required' => ['query'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'list_directory',
                    'description' => '列出指定目录下的文件和子目录（仅一级）',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'path' => [
                                'type' => 'string',
                                'description' => '相对于项目根目录的路径（可选，默认为项目根目录）',
                            ],
                        ],
                        'required' => [],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'parse_file',
                    'description' => '解析项目中的结构化文件：PHP 返回命名空间/类/方法签名，JSON 返回校验后的结构，Markdown 返回标题大纲，CSV 返回表格数据（前100行）',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'path' => [
                                'type' => 'string',
                                'description' => '相对于项目根目录的文件路径（支持 .php/.json/.md/.csv）',
                            ],
                        ],
                        'required' => ['path'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'get_diagnostics',
                    'description' => '检查 PHP 文件语法错误（php -l），毫秒级快速反馈。写入或编辑 PHP 文件后建议立即调用，及早发现语法错误（比跑测试快得多）',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'path' => [
                                'type' => 'string',
                                'description' => '相对于项目根目录的 PHP 文件路径',
                            ],
                        ],
                        'required' => ['path'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'php_sandbox',
                    'description' => '在独立隔离进程中执行 PHP 代码片段，用于快速验证逻辑（10秒超时，无法访问框架容器，可使用 echo/print 输出结果）',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'code' => [
                                'type' => 'string',
                                'description' => '要执行的 PHP 代码（不含 <?php 标签）',
                            ],
                        ],
                        'required' => ['code'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'run_command',
                    'description' => '在独立 CLI 进程中执行白名单内的 Artisan 命令，支持 test/db:table 等依赖终端环境的命令，可附带参数（如 test --filter=TestName）。【必须直接写命令名，禁止带 php artisan 前缀，也禁止 php --version、mkdir、cp、rm 等 shell/php 裸命令】——白名单外一律拦截返回「命令不在白名单内，禁止执行」；查 PHP 版本/环境用 about 命令。执行 migrate 系列写库命令时【必须】显式附加 --force（如 migrate --path=xxx --force），否则存在待运行迁移时会返回退出码 1 导致执行失败；创建目录/文件请改用 file_write（会自动递归创建目录）。超时：普通 60 秒、test 300 秒。白名单：' . implode(', ', CommandTools::getAllowedCommands()),
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'command' => [
                                'type' => 'string',
                                'description' => '要执行的 Artisan 命令名称',
                            ],
                        ],
                        'required' => ['command'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'http_request',
                    'description' => '发起外部 HTTP 请求（GET/POST），用于对接第三方 API 文档或示例。禁止请求内网地址，响应上限 64KB',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'url' => [
                                'type' => 'string',
                                'description' => '完整请求地址（http/https）',
                            ],
                            'method' => [
                                'type' => 'string',
                                'enum' => ['GET', 'POST'],
                                'description' => '请求方法（可选，默认 GET）',
                            ],
                            'headers' => [
                                'type' => 'object',
                                'description' => '附加请求头键值对（可选）',
                            ],
                            'body' => [
                                'type' => 'string',
                                'description' => 'POST 请求体（可选）',
                            ],
                        ],
                        'required' => ['url'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'db_query',
                    'description' => '执行只读 MySQL 数据库查询（仅 SELECT/EXPLAIN/SHOW）。注意：数据库为 MySQL，禁止使用 sqlite_master 等 SQLite 方言；查表清单用 SHOW TABLES，查建表语句用 SHOW CREATE TABLE 表名。SELECT 无 LIMIT 时自动追加 LIMIT 100',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'sql' => [
                                'type' => 'string',
                                'description' => 'MySQL 只读 SQL（SELECT/EXPLAIN/SHOW）',
                            ],
                        ],
                        'required' => ['sql'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'generate_image',
                    'description' => 'AI 生成图片（Web 页面配图用）。自动按附件规范保存到 public/uploads/{应用id}/{年}/{月}/{日}/{随机名}.png，返回 path 与 url；模板中以 {{ asset(\'uploads/{应用id}/...\') }} 引用返回的 url',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'prompt' => [
                                'type' => 'string',
                                'description' => '图片生成提示词：主体、风格、氛围、用途（如：Web 首页横幅，现代科技公司办公室，自然采光，极简设计）',
                            ],
                            'image_size' => [
                                'type' => 'string',
                                'enum' => ['square_hd', 'square', 'portrait_4_3', 'portrait_16_9', 'landscape_4_3', 'landscape_16_9'],
                                'description' => '图片尺寸比例（可选，默认 square）',
                            ],
                        ],
                        'required' => ['prompt'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'fetch_page',
                    'description' => '模拟浏览器访问指定 URL，抓取页面并返回可读内容（含标题与状态码）。默认将 HTML 转换为 Markdown（保留标题/链接/图片/代码块结构，大幅降低 token 消耗），format=raw 返回剥离 script/style 后的原始 HTML。与 http_request 不同，本工具允许访问 localhost/内网地址（本地开发环境验收刚需）',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'url' => [
                                'type' => 'string',
                                'description' => '完整页面地址（http/https），支持本地开发地址如 http://www.cmspro.com/some/page',
                            ],
                            'format' => [
                                'type' => 'string',
                                'enum' => ['markdown', 'raw'],
                                'description' => '返回格式（可选，默认 markdown）：markdown 转换 HTML 结构为 Markdown；raw 返回剥离 script/style 的原始 HTML',
                            ],
                        ],
                        'required' => ['url'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'todo_write',
                    'description' => '创建/更新任务计划清单（整表覆盖式：每次传入全部步骤的最新状态）。多步骤任务（≥2 步）必须先用本工具列出步骤（status 均为 pending），执行中逐步更新状态：开始一步置为 in_progress，完成一步立即置为 completed 再进行下一步',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'todos' => [
                                'type' => 'array',
                                'description' => '步骤清单（全量覆盖），每项含 content（≤200字）与 status',
                                'items' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'content' => [
                                            'type' => 'string',
                                            'description' => '步骤内容，简明描述这一步做什么',
                                        ],
                                        'status' => [
                                            'type' => 'string',
                                            'enum' => ['pending', 'in_progress', 'completed'],
                                            'description' => '步骤状态：pending 待开始 / in_progress 进行中 / completed 已完成',
                                        ],
                                    ],
                                    'required' => ['content', 'status'],
                                ],
                            ],
                        ],
                        'required' => ['todos'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'ask_user',
                    'description' => '向用户提出问题并给出选项（单选/多选），支持多步骤向导（如：第一步单选 → 第二步多选 → 最后文本补充）。适用于：需求歧义、技术选型、破坏性操作确认。调用后本轮对话结束，等待用户完成后继续。',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'question' => [
                                'type' => 'string',
                                'description' => '问题正文，完整清晰（单步模式）',
                            ],
                            'header' => [
                                'type' => 'string',
                                'description' => '短标签，不超过12字符；多步模式作为卡片总标题',
                            ],
                            'choices' => [
                                'type' => 'array',
                                'description' => '选项列表，2-4 项（单步模式）',
                                'items' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'label' => [
                                            'type' => 'string',
                                            'description' => '选项标题，1-5 词',
                                        ],
                                        'description' => [
                                            'type' => 'string',
                                            'description' => '选项说明，可选',
                                        ],
                                    ],
                                    'required' => ['label'],
                                ],
                            ],
                            'multi_select' => [
                                'type' => 'boolean',
                                'description' => '是否多选，默认 false（单步模式）',
                            ],
                            'steps' => [
                                'type' => 'array',
                                'description' => '多步骤向导，1-4 步，用户逐步完成（下一步/上一步）。提供 steps 时忽略顶层 question/choices',
                                'items' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'header' => [
                                            'type' => 'string',
                                            'description' => '步骤短标签',
                                        ],
                                        'question' => [
                                            'type' => 'string',
                                            'description' => '步骤问题正文',
                                        ],
                                        'type' => [
                                            'type' => 'string',
                                            'enum' => ['choice', 'text'],
                                            'description' => 'choice=选项步骤（默认，需 choices），text=多行文本补充（最多 1 步，建议放最后）',
                                        ],
                                        'choices' => [
                                            'type' => 'array',
                                            'description' => '本步骤选项列表，2-4 项（type=choice 时）',
                                            'items' => [
                                                'type' => 'object',
                                                'properties' => [
                                                    'label' => ['type' => 'string', 'description' => '选项标题'],
                                                    'description' => ['type' => 'string', 'description' => '选项说明，可选'],
                                                ],
                                                'required' => ['label'],
                                            ],
                                        ],
                                        'multi_select' => [
                                            'type' => 'boolean',
                                            'description' => '本步骤是否多选，默认 false',
                                        ],
                                        'optional' => [
                                            'type' => 'boolean',
                                            'description' => 'text 步骤是否选填，默认 true',
                                        ],
                                    ],
                                    'required' => ['question'],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'git_commit',
                    'description' => '将当前项目应用目录的指定文件改动提交到当前 Git 分支（受控提交：仅暂存 paths 中显式列出的文件，禁止全量提交；仅 commit 不 push）。需求/修复完成且测试通过后应立即调用本工具提交，保持原子性。提交信息 message 必须符合 CMSPRO 规范：type(scope): subject 中文格式——type 取 feat/fix/docs/style/refactor/perf/test/chore/revert；scope 为小写应用标识（如 aidev/demo，多 scope 用逗号）；subject 用中文简述"为什么改"（如 feat(demo): 新增项目标签筛选功能）。paths 须为仓库内已存在的文件相对路径（新文件先用 file_write 创建），单次上限 50 个',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'paths' => [
                                'type' => 'array',
                                'items' => [
                                    'type' => 'string',
                                ],
                                'description' => '本次改动涉及的具体文件路径数组（相对应用目录，如 Tests/Feature/GitCommitToolTest.php；禁止 .. 穿越/绝对路径）',
                            ],
                            'message' => [
                                'type' => 'string',
                                'description' => '提交信息，type(scope): subject 中文格式（如 fix(aidev): 修复会话审批卡片不显示批准按钮）',
                            ],
                        ],
                        'required' => ['paths', 'message'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'Task',
                    'description' => '将复杂任务拆解为子代理执行。子代理拥有独立的工具循环，适合需要多步骤、可独立完成的子任务（如：分析某个模块、生成某个组件的代码）。子代理执行完成后结果会回到主对话。',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'title' => ['type' => 'string', 'description' => '子任务标题，简明扼要'],
                            'instruction' => ['type' => 'string', 'description' => '子任务详细指令，说明需要完成什么、产出什么'],
                        ],
                        'required' => ['title'],
                    ],
                ],
            ],
        ];
    }}
