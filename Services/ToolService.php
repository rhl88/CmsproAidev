<?php

namespace App\Apps\CmsproAidev\Services;

use App\Apps\CmsproAidev\Models\ToolSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * AI 工具服务 - Agent 开发通用标准工具体系
 *
 * 统一工具调用规范：
 * 1. 工具定义遵循 OpenAI function calling 协议（type=function + name/description/parameters）；
 * 2. 所有工具入参为对象（object）类型，必填参数通过 required 声明；
 * 3. 所有工具返回统一结构：成功 ['success' => true, ...数据体]，失败 ['success' => false, 'error' => string]；
 * 4. 文件类工具仅允许操作 app/Apps/ 目录（file_read/code_search 可读项目根），路径穿越一律拒绝；
 * 5. 执行类工具（沙盒/命令/HTTP/SQL）均带超时与白名单/只读约束，禁止破坏性操作。
 *
 * 工具清单：
 * - 文件读写：file_read / file_write / file_delete
 * - 文件检索：file_search / code_search / list_directory
 * - 文件解析：parse_file（JSON 结构 / Markdown 大纲 / CSV 表格）
 * - 代码沙盒：php_sandbox（独立进程执行 PHP 片段，超时保护）
 * - 命令执行：run_command（Artisan 白名单）
 * - HTTP 请求：http_request（GET/POST，内网地址拦截）
 * - 数据库查询：db_query（只读 SELECT，强制 LIMIT）
 * - 任务计划：todo_write（整表覆盖式更新步骤清单及状态，SOLO 模式计划卡片数据源）
 */
class ToolService
{
    /**
     * 允许执行的 Artisan 命令白名单（按功能分组，单一数据源：校验/工具描述/设置页展示共用）
     *
     * 排除项及理由：
     * - db:wipe / migrate:fresh / migrate:refresh / migrate:reset：删库级破坏性操作
     * - serve / tinker / pail / db / dev：交互式或长驻进程，Web(FPM) 环境不适用
     * - key:generate / down / up：环境级高危操作
     * - make:model / make:controller 等：违反应用模块化架构（应用代码须手写在 app/Apps/ 下）
     */
    public const COMMAND_GROUPS = [
        '迁移管理' => [
            'migrate', 'migrate:status', 'migrate:rollback',
            'db:seed',
        ],
        '缓存与清理' => [
            'cache:clear', 'cache:forget', 'config:clear', 'view:clear', 'view:cache',
            'route:clear', 'optimize', 'optimize:clear', 'clear-compiled', 'package:discover',
        ],
        '路由与存储' => [
            'route:list', 'storage:link',
        ],
        '测试' => [
            'test', 'make:test', 'make:migration',
        ],
        '数据库与模型（只读）' => [
            'db:show', 'db:table', 'db:monitor', 'model:show',
        ],
        '环境与调试（只读）' => [
            'about', 'env', 'config:show', 'event:list', 'schedule:list', 'channel:list',
        ],
        '队列运维' => [
            'queue:failed', 'queue:monitor', 'queue:restart', 'queue:retry',
            'queue:prune-failed', 'queue:prune-batches', 'auth:clear-resets',
        ],
    ];

    /**
     * 全量白名单命令（扁平数组，校验用）
     *
     * @return string[]
     */
    public static function getAllowedCommands(): array
    {
        return array_values(array_merge(...array_values(self::COMMAND_GROUPS)));
    }

    /**
     * 命令分组清单（设置页展示用）
     *
     * @return array<int, array{group: string, commands: string[]}>
     */
    public static function getCommandGroups(): array
    {
        $groups = [];
        foreach (self::COMMAND_GROUPS as $group => $commands) {
            $groups[] = ['group' => $group, 'commands' => array_values($commands)];
        }
        return $groups;
    }

    /**
     * 沙盒 PHP 代码最大执行时长（秒）与输出上限（字节）
     */
    private const SANDBOX_TIMEOUT = 10;
    private const SANDBOX_MAX_OUTPUT = 65536;

    /**
     * HTTP 请求超时（秒）与响应体上限（字节）
     */
    private const HTTP_TIMEOUT = 15;
    private const HTTP_MAX_BODY = 65536;

    /**
     * 数据库查询单次返回最大行数
     */
    private const DB_MAX_ROWS = 100;

    /**
     * Artisan 命令执行超时（秒）：普通命令 / 测试套件
     */
    private const COMMAND_TIMEOUT = 60;
    private const COMMAND_TIMEOUT_TEST = 300;

    /**
     * 命令输出上限（字节）
     */
    private const COMMAND_MAX_OUTPUT = 65536;

    /**
     * 取消标志缓存前缀与 TTL（秒）
     */
    private const CANCEL_CACHE_PREFIX = 'aidev:tool_cancel:';
    private const CANCEL_CACHE_TTL = 300;

    /**
     * 当前正在执行的工具调用 ID（用于取消检测）
     */
    private ?string $currentCallId = null;

    /**
     * 长任务进度回调（SSE keep-alive 维持连接）
     */
    private $onProgress = null;

    /**
     * 当前会话 ID（由控制器在流式对话时注入，供子代理记录使用）
     */
    private ?int $sessionId = null;

    /**
     * keep-alive 心跳间隔（秒）：长任务执行期间定期回调，避免代理/浏览器空闲超时断开
     */
    private const KEEPALIVE_INTERVAL = 15;

    /**
     * 审批模式常量：confirm=需人工审批
     */
    public const APPROVAL_MODE_CONFIRM = 'confirm';

    /**
     * 判断工具是否需要人工审批后才执行
     * 规则：工具已启用且审批模式为 confirm 时需审批；无记录/未启用/auto 模式均直接执行
     * （run_command 的 confirm 安全默认由安装种子保证）
     */
    public function needsApproval(string $toolName): bool
    {
        try {
            $setting = ToolSetting::where('tool_name', $toolName)->first();
            return $setting !== null
                && (int) $setting->enabled === 1
                && $setting->approval_mode === self::APPROVAL_MODE_CONFIRM;
        } catch (\Throwable $e) {
            // 表不存在等异常场景按无需审批处理，保证对话链路不中断
            return false;
        }
    }

    /**
     * 获取工具定义（OpenAI function calling 格式）
     *
     * @param bool $includeDisabled 是否包含被禁用的工具（默认 false，对话链路只传启用工具；
     *                             工具设置页传 true 取全量定义，保证禁用后仍可重新启用）
     */
    public function getToolDefinitions(bool $includeDisabled = false): array
    {
        $definitions = [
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
                    'description' => '在独立 CLI 进程中执行白名单内的 Artisan 命令，支持 test/db:table 等依赖终端环境的命令，可附带参数（如 test --filter=TestName）。【必须直接写命令名，禁止带 php artisan 前缀，也禁止 php --version、mkdir、cp、rm 等 shell/php 裸命令】——白名单外一律拦截返回「命令不在白名单内，禁止执行」；查 PHP 版本/环境用 about 命令。执行 migrate 系列写库命令时【必须】显式附加 --force（如 migrate --path=xxx --force），否则存在待运行迁移时会返回退出码 1 导致执行失败；创建目录/文件请改用 file_write（会自动递归创建目录）。超时：普通 60 秒、test 300 秒。白名单：' . implode(', ', self::getAllowedCommands()),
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

        // 过滤被禁用的工具（设置页取全量定义时跳过）
        if ($includeDisabled) {
            return $definitions;
        }
        try {
            $disabled = ToolSetting::where('enabled', 0)
                ->pluck('tool_name')
                ->all();
            if (!empty($disabled)) {
                $definitions = array_values(array_filter($definitions, function ($def) use ($disabled) {
                    $name = $def['function']['name'] ?? '';
                    return !in_array($name, $disabled, true);
                }));
            }
        } catch (\Throwable $e) {
            // 表不存在时忽略（新装场景）
        }

        return $definitions;
    }

    /**
     * 执行工具调用
     *
     * @param string $callId 当前工具调用 ID（用于取消检测）
     * @param callable|null $onProgress 长任务进度回调（每 15 秒调用一次，用于 SSE keep-alive 维持连接）
     */
    public function executeTool(string $toolName, array $arguments, int $projectId, ?string $callId = null, ?callable $onProgress = null): array
    {
        $this->currentCallId = $callId;
        $this->onProgress = $onProgress;
        // 防御性拦截：被禁用的工具即使被调用也拒绝执行（与 getToolDefinitions 过滤保持一致）
        try {
            $disabled = ToolSetting::where('enabled', 0)
                ->pluck('tool_name')
                ->all();
            if (in_array($toolName, $disabled, true)) {
                return ['success' => false, 'error' => "工具 {$toolName} 已被禁用"];
            }
        } catch (\Throwable $e) {
            // 表不存在时忽略（新装场景）
        }
        try {
            $projectFreeTools = ['run_command', 'php_sandbox', 'http_request', 'db_query', 'ask_user', 'generate_image', 'fetch_page'];
            $readonlyTools = ['file_read', 'file_search', 'code_search', 'list_directory', 'parse_file', 'get_diagnostics'];

            if (!in_array($toolName, $projectFreeTools, true)) {
                // 默认根：选中项目且应用目录存在 → 项目目录（相对路径优先按项目解析）
                // 回退根：只读工具 → 项目根 base_path()（可读 docs/、框架代码）；写工具 → app/Apps/
                $projectPath = $this->resolveProjectPath($projectId);
                if ($projectPath) {
                    $rootPath = $projectPath;
                } elseif (in_array($toolName, $readonlyTools, true)) {
                    $rootPath = base_path();
                } else {
                    $rootPath = base_path('app/Apps');
                }
            } else {
                $rootPath = base_path();
            }

            $result = match ($toolName) {
                'file_search' => $this->executeFileSearch($rootPath, $arguments),
                'file_read' => $this->executeFileRead($rootPath, $arguments),
                'file_write' => $this->executeFileWrite($rootPath, $arguments),
                'edit_file' => $this->executeEditFile($rootPath, $arguments),
                'file_delete' => $this->executeFileDelete($rootPath, $arguments),
                'code_search' => $this->executeCodeSearch($rootPath, $arguments, $projectId),
                'list_directory' => $this->executeListDirectory($rootPath, $arguments),
                'parse_file' => $this->executeParseFile($rootPath, $arguments),
                'get_diagnostics' => $this->executeGetDiagnostics($rootPath, $arguments),
                'php_sandbox' => $this->executePhpSandbox($arguments),
                'run_command' => $this->executeRunCommand($arguments),
                'http_request' => $this->executeHttpRequest($arguments),
                'db_query' => $this->executeDbQuery($arguments),
                'generate_image' => $this->executeGenerateImage($this->resolveProjectPath($projectId) ?: base_path(), $arguments),
                'fetch_page' => $this->executeFetchPage($arguments),
                'todo_write' => $this->executeTodoWrite($arguments),
                'ask_user' => $this->executeAskUser($arguments),
                'Task' => $this->executeTaskSubAgent($arguments, $projectId),
                default => ['success' => false, 'error' => "未知工具：{$toolName}"],
            };

            // 写入钩子：文件写/编/删成功后同步代码符号索引（失败不影响工具结果）
            $this->syncCodeIndexAfterWrite($toolName, $result, $projectId);

            return $result;
        } catch (\Throwable $e) {
            Log::error('工具执行失败', ['tool' => $toolName, 'error' => $e->getMessage()]);
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * 设置当前会话 ID
     */
    public function setSessionId(?int $sessionId): void
    {
        $this->sessionId = $sessionId;
    }

    /**
     * 获取当前会话 ID
     */
    private function currentSessionId(): ?int
    {
        return $this->sessionId;
    }

    /**
     * 执行 Task 子代理
     * 单层简化版：创建子任务记录，构建独立上下文调用 AI，结果返回给主会话
     */
    private function executeTaskSubAgent(array $arguments, int $projectId): array
    {
        $subAgentService = app(SubAgentService::class);
        $title = (string) ($arguments['title'] ?? '');
        $instruction = isset($arguments['instruction']) ? (string) $arguments['instruction'] : null;

        $validation = $subAgentService->validate($title, $instruction);
        if (!$validation['valid']) {
            return ['success' => false, 'error' => $validation['error']];
        }

        try {
            // 创建子任务记录
            $sessionId = $this->currentSessionId() ?: 0;
            $subtask = $subAgentService->create($sessionId, $title, $instruction);
            $subAgentService->finish($subtask->id, 'running');

            // 构建子代理消息并调用 AI
            $messages = $subAgentService->buildMessages($title, $instruction);
            $aidevService = app(AidevService::class);
            $response = $aidevService->chat($messages, null, $projectId);

            if (!$response['success']) {
                $subAgentService->finish($subtask->id, 'failed', $response['message'] ?? '子代理执行失败');
                return ['success' => false, 'error' => $response['message'] ?? '子代理执行失败'];
            }

            $result = $response['content'] ?? '';
            $subAgentService->finish($subtask->id, 'completed', $result);

            return [
                'success' => true,
                'subtask_id' => $subtask->id,
                'title' => $title,
                'result' => $result,
            ];
        } catch (\Throwable $e) {
            Log::error('子代理执行失败', ['error' => $e->getMessage()]);
            // 子任务已创建时标记为失败，避免状态永久停留在 running
            if (isset($subtask) && $subtask->id) {
                $subAgentService->finish($subtask->id, 'failed', '子代理执行异常：' . $e->getMessage());
            }
            return ['success' => false, 'error' => '子代理执行失败：' . $e->getMessage()];
        }
    }

    /**
     * 搜索文件名
     */
    private function executeFileSearch(string $rootPath, array $arguments): array
    {
        $keyword = $arguments['keyword'] ?? '';
        if (empty($keyword)) {
            return ['success' => false, 'error' => '搜索关键词不能为空'];
        }

        $results = [];
        $limit = 20;
        $useGlob = !empty($arguments['use_glob']);
        $keywordLower = strtolower($keyword);
        $this->searchFilesRecursive($rootPath, $keywordLower, $results, '', $limit, $useGlob);

        // 当前搜索根（项目目录）无结果时，自动扩大到项目根（覆盖 docs/ 等文档检索）
        if (count($results) === 0) {
            $baseReal = realpath(base_path());
            if ($baseReal !== false && realpath($rootPath) !== $baseReal) {
                $this->searchFilesRecursive($baseReal, $keywordLower, $results, '', $limit, $useGlob);
            }
        }

        return ['success' => true, 'results' => $results, 'count' => count($results)];
    }

    /**
     * 递归搜索文件
     */
    private function searchFilesRecursive(string $dir, string $keyword, array &$results, string $relativePath, int $limit, bool $useGlob = false): void
    {
        if (count($results) >= $limit) {
            return;
        }

        $items = @scandir($dir);
        if ($items === false) {
            return;
        }
        $excludeDirs = ['.git', 'vendor', 'node_modules', 'storage'];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $fullPath = $dir . DIRECTORY_SEPARATOR . $item;
            $relPath = $relativePath === '' ? $item : $relativePath . '/' . $item;

            if (is_dir($fullPath)) {
                if (in_array($item, $excludeDirs, true)) {
                    continue;
                }
                $this->searchFilesRecursive($fullPath, $keyword, $results, $relPath, $limit, $useGlob);
            } else {
                $matched = $useGlob
                    ? fnmatch($keyword, $item)
                    : stripos($item, $keyword) !== false;
                if ($matched) {
                    $results[] = [
                        'path' => $relPath,
                        'name' => $item,
                        'is_dir' => false,
                    ];
                    if (count($results) >= $limit) {
                        return;
                    }
                }
            }
        }
    }

    /**
     * 敏感文件名黑名单：禁止读取，防止密钥/凭证泄露到对话记录
     */
    private const SENSITIVE_FILES = [
        '.env', '.env.local', '.env.production', '.env.testing',
        'auth.json', 'id_rsa', 'id_dsa', '.npmrc', '.pgpass',
    ];

    /**
     * 判断文件是否为敏感文件（按文件名匹配，忽略大小写）
     */
    private function isSensitiveFile(string $fullPath): bool
    {
        $basename = strtolower(basename($fullPath));
        foreach (self::SENSITIVE_FILES as $sensitive) {
            if ($basename === strtolower($sensitive)) {
                return true;
            }
        }
        // .env 开头的变体（如 .env.xxx）
        if (str_starts_with($basename, '.env')) {
            return true;
        }
        // .pem / .key 证书私钥文件
        if (str_ends_with($basename, '.pem') || str_ends_with($basename, '.key')) {
            return true;
        }
        return false;
    }

    /**
     * 读取文件内容
     */
    private function executeFileRead(string $rootPath, array $arguments): array
    {
        $path = $arguments['path'] ?? '';
        if (empty($path)) {
            return ['success' => false, 'error' => '文件路径不能为空'];
        }

        $fullPath = $this->resolveSecurePath($rootPath, $path);
        if ($fullPath === null || !file_exists($fullPath) || !is_file($fullPath)) {
            return ['success' => false, 'error' => '文件不存在或路径非法'];
        }

        if ($this->isSensitiveFile($fullPath)) {
            return ['success' => false, 'error' => '该文件包含敏感信息，禁止读取'];
        }

        $fileSize = filesize($fullPath);
        $offset = isset($arguments['offset']) ? max(1, (int) $arguments['offset']) : null;
        $limit = isset($arguments['limit']) ? max(1, min(2000, (int) $arguments['limit'])) : null;
        $sliced = $offset !== null || $limit !== null;

        if ($sliced) {
            // 分段模式：按行读取（SplFileObject seek），支持大文件，不受 1MB 限制
            $lines = [];
            $totalLines = 0;
            $file = new \SplFileObject($fullPath, 'r');
            $rawLines = [];
            foreach ($file as $line) {
                $rawLines[] = $line;
            }
            // SplFileObject 对以换行结尾的文件会多迭代出一个空条目，剔除之（中间空行是 "\n" 不受影响）
            if (count($rawLines) > 0 && $rawLines[count($rawLines) - 1] === '') {
                array_pop($rawLines);
            }
            foreach ($rawLines as $i => $line) {
                $totalLines = $i + 1;
                $lineNo = $totalLines;
                if ($offset !== null && $lineNo < $offset) {
                    continue;
                }
                if ($limit !== null && count($lines) >= $limit) {
                    continue;
                }
                $lines[$lineNo] = rtrim($line, "\r\n");
            }
            $startLine = $offset ?? 1;
            $endLine = $lines === [] ? max(0, $startLine - 1) : max(array_keys($lines));
            $hasMore = $endLine < $totalLines;
            $numbered = $this->formatNumberedLines($lines);
        } else {
            // 全文模式：保留 1MB 上限
            if ($fileSize > 1048576) {
                return ['success' => false, 'error' => '文件超过1MB，请用 offset/limit 参数分段读取'];
            }
            $raw = file_get_contents($fullPath);
            $allLines = $raw === '' ? [] : explode("\n", rtrim($raw, "\n"));
            $totalLines = count($allLines);
            $lines = [];
            foreach ($allLines as $i => $line) {
                $lines[$i + 1] = $line;
            }
            $startLine = 1;
            $endLine = $totalLines;
            $hasMore = false;
            $numbered = $this->formatNumberedLines($lines);
        }

        return [
            'success' => true,
            'path' => $path,
            'content' => $numbered,
            'size' => $fileSize,
            'total_lines' => $totalLines,
            'start_line' => $startLine,
            'end_line' => $endLine,
            'has_more' => $hasMore,
        ];
    }

    /**
     * 行集合格式化为带行号文本（行号右对齐 + → 分隔，与 TRAE Read 一致）
     *
     * @param array<int, string> $lines 行号 => 行内容
     */
    private function formatNumberedLines(array $lines): string
    {
        if ($lines === []) {
            return '';
        }
        $maxWidth = strlen((string) max(array_keys($lines)));
        $out = [];
        foreach ($lines as $no => $text) {
            $out[] = str_pad((string) $no, $maxWidth, ' ', STR_PAD_LEFT) . "\u{2192}" . $text;
        }
        return implode("\n", $out);
    }

    /**
     * 写入文件（仅限 app/Apps/ 目录）
     */
    private function executeFileWrite(string $rootPath, array $arguments): array
    {
        $path = $arguments['path'] ?? '';

        if (empty($path)) {
            return ['success' => false, 'error' => '文件路径不能为空'];
        }
        if (!array_key_exists('content', $arguments)) {
            return ['success' => false, 'error' => '文件内容不能为空'];
        }
        $content = $arguments['content'];

        // 校验路径必须在 app/Apps/ 目录下
        $appsRoot = realpath(base_path('app/Apps'));
        if ($appsRoot === false) {
            return ['success' => false, 'error' => 'app/Apps/ 目录不存在'];
        }

        $fullPath = $this->resolveSecurePath($rootPath, $path);
        if ($fullPath === null) {
            return ['success' => false, 'error' => '非法文件路径'];
        }

        // 二次校验：写入路径必须在 app/Apps/ 下
        $normalizedFull = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $fullPath);
        $normalizedApps = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $appsRoot) . DIRECTORY_SEPARATOR;
        if (!str_starts_with($normalizedFull, $normalizedApps)) {
            return ['success' => false, 'error' => '只能写入 app/Apps/ 目录下的文件'];
        }

        // 自我保护：禁止修改 AI 助手自身应用（CmsproAidev），防止 AI 破坏自己的工具体系
        if ($this->isSelfAppPath($normalizedFull, $normalizedApps)) {
            return ['success' => false, 'error' => '禁止修改 AI 开发助手自身应用（app/Apps/CmsproAidev/）的任何文件，自身功能调整需人工在代码库中完成'];
        }

        // 备份已有文件，并统计变更行数（create：全增行；update：对比旧内容）
        $backup = null;
        $linesAdded = 0;
        $linesDeleted = 0;
        if (file_exists($fullPath)) {
            $oldContent = file_get_contents($fullPath);
            $backupDir = storage_path('aidev_backups/' . date('Ymd_His'));
            if (!is_dir($backupDir)) {
                mkdir($backupDir, 0755, true);
            }
            $backupPath = $backupDir . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], '_', $path) . '.bak';
            copy($fullPath, $backupPath);
            $backup = $backupPath;

            $lineStats = app(DiffService::class)->countChanges((string) $oldContent, (string) $content);
            $linesAdded = $lineStats['lines_added'];
            $linesDeleted = $lineStats['lines_deleted'];
        } else {
            $lineStats = app(DiffService::class)->countChanges('', (string) $content);
            $linesAdded = $lineStats['lines_added'];
        }

        // 创建不存在的目录
        $dir = dirname($fullPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        file_put_contents($fullPath, $content);

        return [
            'success' => true,
            'path' => $path,
            'size' => strlen($content),
            'backup' => $backup,
            'lines_added' => $linesAdded,
            'lines_deleted' => $linesDeleted,
        ];
    }

    /**
     * 局部编辑文件（str_replace 精确替换，仅限 app/Apps/ 目录）
     *
     * old_string 须唯一匹配（多处匹配报错，需更长上下文或 replace_all）；
     * 编辑前自动备份并统计变更行数（与 file_write 同构，支持 Diff 回滚）
     */
    private function executeEditFile(string $rootPath, array $arguments): array
    {
        $path = $arguments['path'] ?? '';
        $oldString = (string) ($arguments['old_string'] ?? '');
        $newString = (string) ($arguments['new_string'] ?? '');
        $replaceAll = !empty($arguments['replace_all']);

        if ($path === '') {
            return ['success' => false, 'error' => '文件路径不能为空'];
        }
        if ($oldString === '') {
            return ['success' => false, 'error' => 'old_string 不能为空'];
        }

        // 路径与权限校验：与 file_write 完全一致（app/Apps/ 边界 + 自我保护）
        $appsRoot = realpath(base_path('app/Apps'));
        if ($appsRoot === false) {
            return ['success' => false, 'error' => 'app/Apps/ 目录不存在'];
        }
        $fullPath = $this->resolveSecurePath($rootPath, $path);
        if ($fullPath === null || !file_exists($fullPath) || !is_file($fullPath)) {
            return ['success' => false, 'error' => '文件不存在或路径非法'];
        }
        $normalizedFull = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $fullPath);
        $normalizedApps = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $appsRoot) . DIRECTORY_SEPARATOR;
        if (!str_starts_with($normalizedFull, $normalizedApps)) {
            return ['success' => false, 'error' => '只能编辑 app/Apps/ 目录下的文件'];
        }
        if ($this->isSelfAppPath($normalizedFull, $normalizedApps)) {
            return ['success' => false, 'error' => '禁止修改 AI 开发助手自身应用（app/Apps/CmsproAidev/）的任何文件'];
        }

        // 匹配定位：精确匹配 → 模糊回退链（行trim / 块锚定 / 空白归一）
        $oldContent = file_get_contents($fullPath);
        $located = null;
        foreach (['exact', 'line_trim', 'block_anchor', 'whitespace_normalized'] as $strategy) {
            $spans = $this->locateEditSpans($oldContent, $oldString, $strategy);
            if ($spans !== []) {
                $located = ['strategy' => $strategy, 'spans' => $spans];
                break;
            }
        }
        if ($located === null) {
            return ['success' => false, 'error' => '未找到 old_string（已依次尝试精确匹配与模糊匹配：行trim/块锚定/空白归一均未命中。请核对文件当前内容，注意行号前缀不应包含在 old_string 中）'];
        }
        $occurrences = count($located['spans']);
        if ($occurrences > 1 && !$replaceAll) {
            return ['success' => false, 'error' => "old_string 在文件中匹配 {$occurrences} 处（策略：{$located['strategy']}），无法唯一定位。请扩大上下文使其唯一，或设置 replace_all=true"];
        }

        // 备份 + 变更行数统计
        $backupDir = storage_path('aidev_backups/' . date('Ymd_His'));
        if (!is_dir($backupDir)) {
            mkdir($backupDir, 0755, true);
        }
        $backupPath = $backupDir . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], '_', $path) . '.bak';
        copy($fullPath, $backupPath);

        // 从后往前逐区间替换，保证偏移量不因前序替换失效
        $newContent = $oldContent;
        foreach (array_reverse($located['spans']) as [$spanStart, $spanLen]) {
            $newContent = substr_replace($newContent, $newString, $spanStart, $spanLen);
        }

        $lineStats = app(DiffService::class)->countChanges($oldContent, $newContent);
        file_put_contents($fullPath, $newContent);

        return [
            'success' => true,
            'path' => $path,
            'occurrences' => $occurrences,
            'match_strategy' => $located['strategy'],
            'backup' => $backupPath,
            'lines_added' => $lineStats['lines_added'],
            'lines_deleted' => $lineStats['lines_deleted'],
            'size' => strlen($newContent),
        ];
    }

    /**
     * 按指定策略在内容中定位 old_string 的全部匹配区间
     *
     * 策略说明（参考 baotacode/aicode 的搜索替换回退链）：
     * - exact                精确字节匹配
     * - line_trim            逐行 strip 后相等（容忍行首缩进/行尾空白差异，缩进灵活性由此覆盖）
     * - block_anchor         首末行精确锚定 + 中间行 Levenshtein 相似度（容忍中间行轻微漂移）
     * - whitespace_normalized 空白序列归一（容忍连续空格/制表符数量差异）
     *
     * @return array<int, array{0: int, 1: int}> 匹配区间列表 [字节偏移, 长度]
     */
    private function locateEditSpans(string $content, string $oldString, string $strategy): array
    {
        if ($strategy === 'exact') {
            $spans = [];
            $len = strlen($oldString);
            $offset = 0;
            while (($pos = strpos($content, $oldString, $offset)) !== false) {
                $spans[] = [$pos, $len];
                $offset = $pos + $len;
            }
            return $spans;
        }

        [$contentLines, $lineOffsets] = $this->splitContentLines($content);
        $needleLines = explode("\n", $oldString);
        if ($needleLines !== [] && end($needleLines) === '') {
            array_pop($needleLines); // 尾部空行不参与匹配
        }
        if ($needleLines === [] || count($needleLines) > count($contentLines)) {
            return [];
        }

        if ($strategy === 'line_trim') {
            $needleCount = count($needleLines);
            $spans = [];
            for ($i = 0; $i + $needleCount <= count($contentLines); $i++) {
                $matched = true;
                for ($j = 0; $j < $needleCount; $j++) {
                    if (trim($contentLines[$i + $j]) !== trim($needleLines[$j])) {
                        $matched = false;
                        break;
                    }
                }
                if ($matched) {
                    $spans[] = $this->lineSpan($contentLines, $lineOffsets, $i, $i + $needleCount - 1);
                }
            }
            return $spans;
        }

        if ($strategy === 'block_anchor') {
            $span = $this->blockAnchorSpan($contentLines, $lineOffsets, $needleLines);
            return $span === null ? [] : [$span];
        }

        if ($strategy === 'whitespace_normalized') {
            return $this->whitespaceNormalizedSpans($contentLines, $lineOffsets, $needleLines);
        }

        return [];
    }

    /**
     * 内容按换行切分，附带每行起始字节偏移
     *
     * @return array{0: string[], 1: int[]} [行数组, 行起始偏移数组]
     */
    private function splitContentLines(string $content): array
    {
        $lines = explode("\n", $content);
        $offsets = [];
        $curr = 0;
        foreach ($lines as $line) {
            $offsets[] = $curr;
            $curr += strlen($line) + 1;
        }
        return [$lines, $offsets];
    }

    /**
     * 行区间 → 字节区间（首行行首到末行行尾，不含换行符）
     *
     * @return array{0: int, 1: int} [字节偏移, 长度]
     */
    private function lineSpan(array $lines, array $offsets, int $first, int $last): array
    {
        $start = $offsets[$first];
        $end = $offsets[$last] + strlen($lines[$last]);
        return [$start, $end - $start];
    }

    /**
     * 块锚定定位：old_string（≥3行）的首末行 strip 后在内容中精确锚定，
     * 中间行按 Levenshtein 相似度校验（均值 ≥0.3 才认可），避免误替换无关代码块
     *
     * @param string[] $contentLines 内容行数组
     * @param int[] $lineOffsets 行起始偏移数组
     * @param string[] $needleLines old_string 行数组（尾部空行已移除）
     * @return array{0: int, 1: int}|null 命中区间，未命中返回 null
     */
    private function blockAnchorSpan(array $contentLines, array $lineOffsets, array $needleLines): ?array
    {
        $needleCount = count($needleLines);
        if ($needleCount < 3) {
            return null;
        }
        $firstAnchor = trim($needleLines[0]);
        $lastAnchor = trim($needleLines[$needleCount - 1]);
        if ($firstAnchor === '' || $lastAnchor === '' || $firstAnchor === $lastAnchor) {
            return null;
        }

        // 候选区间：首行锚定后，向后找第一处末行锚定（j ≥ i+2 保证中间至少一行）
        $candidates = [];
        $contentCount = count($contentLines);
        for ($i = 0; $i < $contentCount; $i++) {
            if (trim($contentLines[$i]) !== $firstAnchor) {
                continue;
            }
            for ($j = $i + 2; $j < $contentCount; $j++) {
                if (trim($contentLines[$j]) === $lastAnchor) {
                    $candidates[] = [$i, $j];
                    break;
                }
            }
        }
        if ($candidates === []) {
            return null;
        }

        // 多候选时取中间行相似度最高者（相似度阈值 0.3，防止误替换）
        $best = null;
        $bestSimilarity = -1.0;
        foreach ($candidates as [$startLine, $endLine]) {
            $similarity = $this->blockMiddleSimilarity($contentLines, $needleLines, $startLine, $endLine);
            if ($similarity > $bestSimilarity) {
                $bestSimilarity = $similarity;
                $best = [$startLine, $endLine];
            }
        }
        if ($best === null || $bestSimilarity < 0.3) {
            return null;
        }

        return $this->lineSpan($contentLines, $lineOffsets, $best[0], $best[1]);
    }

    /**
     * 块锚定中间行相似度：首末锚行之间的行逐行 strip 后按 Levenshtein 距离计算相似度均值
     */
    private function blockMiddleSimilarity(array $contentLines, array $needleLines, int $startLine, int $endLine): float
    {
        $needleCount = count($needleLines);
        $actualCount = $endLine - $startLine + 1;
        $similarity = 0.0;
        $checked = 0;
        $limit = min($needleCount - 1, $actualCount - 1);
        for ($j = 1; $j < $limit; $j++) {
            $contentLine = trim($contentLines[$startLine + $j]);
            $needleLine = trim($needleLines[$j]);
            $maxLen = max(strlen($contentLine), strlen($needleLine));
            if ($maxLen === 0) {
                continue;
            }
            // PHP levenshtein 仅支持短字符串，超长时截断前 255 字符估算
            if ($maxLen > 255) {
                $contentLine = substr($contentLine, 0, 255);
                $needleLine = substr($needleLine, 0, 255);
                $maxLen = 255;
            }
            $checked++;
            $similarity += 1.0 - (levenshtein($contentLine, $needleLine) / $maxLen);
        }
        return $checked === 0 ? 1.0 : $similarity / $checked;
    }

    /**
     * 空白归一定位：多行 needle 按等行数窗口归一比较；单行 needle 按词序列（\s+ 间隔）行内定位
     *
     * @param string[] $contentLines 内容行数组
     * @param int[] $lineOffsets 行起始偏移数组
     * @param string[] $needleLines old_string 行数组（尾部空行已移除）
     * @return array<int, array{0: int, 1: int}> 匹配区间列表
     */
    private function whitespaceNormalizedSpans(array $contentLines, array $lineOffsets, array $needleLines): array
    {
        $normalize = function (string $text): string {
            return trim((string) preg_replace('/\s+/', ' ', $text));
        };

        // 多行：等行数窗口，归一化后整体相等
        if (count($needleLines) > 1) {
            $normalizedNeedle = $normalize(implode("\n", $needleLines));
            $spans = [];
            $needleCount = count($needleLines);
            for ($i = 0; $i + $needleCount <= count($contentLines); $i++) {
                $block = implode("\n", array_slice($contentLines, $i, $needleCount));
                if ($normalize($block) === $normalizedNeedle) {
                    $spans[] = $this->lineSpan($contentLines, $lineOffsets, $i, $i + $needleCount - 1);
                }
            }
            return $spans;
        }

        // 单行：词序列按 \s+ 间隔在行内正则定位（单词无法做空白归一，跳过）
        $words = preg_split('/\s+/', trim($needleLines[0]), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($words) < 2) {
            return [];
        }
        $pattern = '/(' . implode('\s+', array_map(fn (string $w) => preg_quote($w, '/'), $words)) . ')/';
        $spans = [];
        foreach ($contentLines as $idx => $line) {
            if (preg_match($pattern, $line, $m, PREG_OFFSET_CAPTURE) === 1) {
                $spans[] = [$lineOffsets[$idx] + $m[1][1], strlen($m[1][0])];
            }
        }
        return $spans;
    }

    /**
     * 判断路径是否落在 AI 助手自身应用目录（app/Apps/CmsproAidev/）内
     *
     * 自我保护：AI 不得修改/删除自身应用文件，防止破坏自己的工具体系导致失控
     *
     * @param string $normalizedFull 已规范化（DIRECTORY_SEPARATOR）的绝对路径
     * @param string $normalizedApps 已规范化的 app/Apps/ 绝对前缀（含尾分隔符）
     */
    private function isSelfAppPath(string $normalizedFull, string $normalizedApps): bool
    {
        $selfPrefix = $normalizedApps . 'CmsproAidev' . DIRECTORY_SEPARATOR;
        return str_starts_with($normalizedFull, $selfPrefix);
    }

    /**
     * 写入钩子：文件写/编/删成功后同步代码符号索引（v2.11.0）
     * 仅在项目上下文存在时生效；索引失败静默降级，不影响工具执行结果
     */
    private function syncCodeIndexAfterWrite(string $toolName, array $result, ?int $projectId): void
    {
        if (empty($projectId) || empty($result['success'])) {
            return;
        }
        if (!in_array($toolName, ['file_write', 'edit_file', 'file_delete'], true)) {
            return;
        }

        try {
            $indexService = app(CodeIndexService::class);
            if ($toolName === 'file_delete') {
                // 批量删除：遍历 results 中成功项；单文件：直接 path
                if (isset($result['results']) && is_array($result['results'])) {
                    foreach ($result['results'] as $single) {
                        if (!empty($single['success']) && !empty($single['path'])) {
                            $indexService->removeFile((int) $projectId, $single['path']);
                        }
                    }
                } elseif (!empty($result['path'])) {
                    $indexService->removeFile((int) $projectId, $result['path']);
                }
                return;
            }

            if (!empty($result['path'])) {
                $indexService->indexFile((int) $projectId, $result['path']);
            }
        } catch (\Throwable $e) {
            Log::warning('代码索引同步失败', ['tool' => $toolName, 'project_id' => $projectId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * 在文件内容中搜索指定文本；symbol=true 时优先走代码符号索引快速定位
     */
    private function executeCodeSearch(string $rootPath, array $arguments, ?int $projectId = null): array
    {
        $query = $arguments['query'] ?? '';
        $filePattern = $arguments['file_pattern'] ?? '';
        $useRegex = !empty($arguments['regex']);
        $useSymbol = !empty($arguments['symbol']);

        if (empty($query)) {
            return ['success' => false, 'error' => '搜索内容不能为空'];
        }

        // 符号模式：查代码索引（类/接口/Trait/方法/常量），索引无结果回退文本搜索
        if ($useSymbol) {
            $symbols = app(CodeIndexService::class)->searchSymbols($projectId, $query, 30);
            if (!empty($symbols)) {
                return ['success' => true, 'mode' => 'symbol', 'results' => $symbols, 'count' => count($symbols)];
            }
        }

        // 正则模式：预校验 pattern 有效性（须含分隔符，如 /pattern/）
        if ($useRegex && @preg_match($query, '') === false) {
            return ['success' => false, 'error' => '无效的正则表达式（须带分隔符，如 /function\s+\w+/）'];
        }

        $results = [];
        $limit = 30;
        $excludeDirs = ['.git', 'vendor', 'node_modules', 'storage'];

        $this->searchCodeRecursive($rootPath, $query, $useRegex, $filePattern, $excludeDirs, $results, '', $limit);

        // 当前搜索根（项目目录）无结果时，自动扩大到项目根
        if (count($results) === 0) {
            $baseReal = realpath(base_path());
            if ($baseReal !== false && realpath($rootPath) !== $baseReal) {
                $this->searchCodeRecursive($baseReal, $query, $useRegex, $filePattern, $excludeDirs, $results, '', $limit);
            }
        }

        return ['success' => true, 'results' => $results, 'count' => count($results)];
    }

    /**
     * 递归搜索代码内容（纯文本 strpos 或正则 preg_match）
     */
    private function searchCodeRecursive(
        string $dir,
        string $query,
        bool $useRegex,
        string $filePattern,
        array $excludeDirs,
        array &$results,
        string $relativePath,
        int $limit
    ): void {
        if (count($results) >= $limit) {
            return;
        }

        $items = scandir($dir);
        foreach ($items as $item) {
            if (count($results) >= $limit) {
                return;
            }
            if ($item === '.' || $item === '..') {
                continue;
            }

            $fullPath = $dir . DIRECTORY_SEPARATOR . $item;
            $relPath = $relativePath === '' ? $item : $relativePath . '/' . $item;

            if (is_dir($fullPath)) {
                if (in_array($item, $excludeDirs)) {
                    continue;
                }
                $this->searchCodeRecursive($fullPath, $query, $useRegex, $filePattern, $excludeDirs, $results, $relPath, $limit);
                continue;
            }

            // 文件名过滤
            if (!empty($filePattern) && !fnmatch($filePattern, $item)) {
                continue;
            }

            // 跳过1MB以上文件
            if (filesize($fullPath) > 1048576) {
                continue;
            }

            // 搜索文件内容
            $content = file_get_contents($fullPath);
            $lines = explode("\n", $content);
            foreach ($lines as $lineNum => $line) {
                if (count($results) >= $limit) {
                    return;
                }
                $matched = $useRegex
                    ? @preg_match($query, $line) === 1
                    : strpos($line, $query) !== false;
                if ($matched) {
                    $results[] = [
                        'path' => $relPath,
                        'line_number' => $lineNum + 1,
                        'line_content' => trim($line),
                    ];
                }
            }
        }
    }

    /**
     * 执行 Artisan 命令（白名单机制，独立 CLI 进程）
     *
     * 说明：Artisan::call() 在 Web(FPM) 环境下无 argv/STDIN，导致 test、db:table 等
     * 依赖终端上下文的命令报错。这里通过 proc_open 以 PHP_BINARY 启动独立 artisan
     * 进程执行，与 php_sandbox 一致的进程管理方式（超时保护 + 输出截断）。
     */
    private function executeRunCommand(array $arguments): array
    {
        $command = trim($arguments['command'] ?? '');
        if (empty($command)) {
            return ['success' => false, 'error' => '命令不能为空'];
        }

        // 去除 "php artisan " 前缀
        $command = preg_replace('/^php\s+artisan\s+/i', '', $command);

        // 解析命令名
        $parts = preg_split('/\s+/', $command);
        $commandName = $parts[0] ?? '';

        // 白名单校验
        if (!in_array($commandName, self::getAllowedCommands(), true)) {
            return ['success' => false, 'error' => '命令不在白名单内，禁止执行：' . $commandName];
        }

        // 测试命令耗时较长，单独放宽超时
        $timeout = $commandName === 'test' ? self::COMMAND_TIMEOUT_TEST : self::COMMAND_TIMEOUT;

        // 独立 CLI 进程执行（PHP_BINARY 绝对路径 + artisan 入口，保证 argv/STDIN 存在）
        $phpBinary = PHP_BINARY ?: 'php';
        $artisan = base_path('artisan');
        $cmdLine = escapeshellarg($phpBinary) . ' ' . escapeshellarg($artisan) . ' ' . $command;

        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open($cmdLine, $descriptors, $pipes);
        if (!is_resource($process)) {
            return ['success' => false, 'error' => '命令进程启动失败'];
        }

        // 关闭 stdin：避免交互式命令（如 db:table 确认提示）挂起等待输入
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $stdout = '';
        $stderr = '';
        $start = microtime(true);
        $lastKeepAlive = $start;

        while (true) {
            // 检查取消标志
            if ($this->currentCallId !== null && $this->isCancelled($this->currentCallId)) {
                proc_terminate($process);
                $this->clearCancel($this->currentCallId);
                proc_close($process);
                return ['success' => false, 'error' => '用户已取消命令执行'];
            }

            // keep-alive：长任务执行期间定期回调，维持 SSE 连接不被代理/浏览器空闲超时断开
            if ($this->onProgress !== null && microtime(true) - $lastKeepAlive >= self::KEEPALIVE_INTERVAL) {
                $lastKeepAlive = microtime(true);
                call_user_func($this->onProgress);
            }

            $stdout .= fread($pipes[1], 8192);
            $stderr .= fread($pipes[2], 8192);
            $status = proc_get_status($process);
            if (!$status['running']) {
                // 进程退出后管道可能仍有缓冲：切阻塞模式读空至 EOF（写端已关，不会死锁）
                stream_set_blocking($pipes[1], true);
                stream_set_blocking($pipes[2], true);
                while (!feof($pipes[1])) { $stdout .= fread($pipes[1], 8192); }
                while (!feof($pipes[2])) { $stderr .= fread($pipes[2], 8192); }
                $this->clearCancel($this->currentCallId);
                break;
            }
            if (microtime(true) - $start > $timeout) {
                proc_terminate($process);
                $this->clearCancel($this->currentCallId);
                proc_close($process);
                return ['success' => false, 'error' => '命令执行超时（' . $timeout . '秒），已强制终止'];
            }
            usleep(50000);
        }

        $exitCode = $status['exitcode'] ?? -1;
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        // 输出截断，防止超长输出撑爆上下文
        if (strlen($stdout) > self::COMMAND_MAX_OUTPUT) {
            $stdout = substr($stdout, 0, self::COMMAND_MAX_OUTPUT) . "\n... (输出已截断)";
        }

        // 退出码非 0 视为失败（PHPUnit 断言失败也会非 0），但保留输出供定位
        if ($exitCode !== 0) {
            $msg = trim($stderr) ?: ('退出码 ' . $exitCode);
            return [
                'success' => false,
                'command' => $commandName,
                'error' => '命令执行失败：' . $msg,
                'output' => $stdout,
                'exit_code' => $exitCode,
            ];
        }

        return [
            'success' => true,
            'command' => $commandName,
            'output' => $stdout,
            'exit_code' => $exitCode,
        ];
    }

    /**
     * 列出目录下的文件和子目录（一级）
     */
    private function executeListDirectory(string $rootPath, array $arguments): array
    {
        $relativePath = $arguments['path'] ?? '';
        $targetPath = $relativePath === '' ? $rootPath : $this->resolveSecurePath($rootPath, $relativePath);

        if ($targetPath === null || !is_dir($targetPath)) {
            return ['success' => false, 'error' => '目录不存在或路径非法'];
        }

        $results = [];
        $items = scandir($targetPath);

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $fullPath = $targetPath . DIRECTORY_SEPARATOR . $item;
            $itemRelPath = $relativePath === '' ? $item : $relativePath . '/' . $item;

            $results[] = [
                'name' => $item,
                'path' => $itemRelPath,
                'is_dir' => is_dir($fullPath),
                'size' => is_file($fullPath) ? filesize($fullPath) : null,
            ];
        }

        return ['success' => true, 'results' => $results, 'count' => count($results)];
    }

    /**
     * 删除文件（仅限 app/Apps/ 目录，仅文件，删除前备份）
     */
    private function executeFileDelete(string $rootPath, array $arguments): array
    {
        // 兼容单文件 path 与批量 paths（去重合并）
        $paths = [];
        if (isset($arguments['path']) && is_string($arguments['path']) && $arguments['path'] !== '') {
            $paths[] = $arguments['path'];
        }
        if (array_key_exists('paths', $arguments)) {
            if (!is_array($arguments['paths'])) {
                return ['success' => false, 'error' => 'paths 必须为字符串数组'];
            }
            foreach ($arguments['paths'] as $batchPath) {
                if (is_string($batchPath) && $batchPath !== '') {
                    $paths[] = $batchPath;
                }
            }
        }
        $paths = array_values(array_unique($paths));
        if ($paths === []) {
            return ['success' => false, 'error' => '文件路径不能为空（传 path 删除单个文件，或传 paths 数组批量删除）'];
        }
        if (count($paths) > 50) {
            return ['success' => false, 'error' => '单次最多删除 50 个文件，请分批操作'];
        }

        // 单文件：保持原有响应结构（含具体错误信息）
        if (count($paths) === 1) {
            return $this->deleteSingleFile($rootPath, $paths[0]);
        }

        // 批量：逐个删除并汇总，单个失败不中断其余文件
        $results = [];
        $deletedCount = 0;
        $failedCount = 0;
        $linesDeleted = 0;
        foreach ($paths as $batchPath) {
            $single = $this->deleteSingleFile($rootPath, $batchPath);
            if (!empty($single['success'])) {
                $deletedCount++;
                $linesDeleted += (int) ($single['lines_deleted'] ?? 0);
            } else {
                $failedCount++;
            }
            $results[] = $single;
        }

        $result = [
            'success' => $failedCount === 0,
            'paths' => $paths,
            'deleted_count' => $deletedCount,
            'failed_count' => $failedCount,
            'lines_deleted' => $linesDeleted,
            'results' => $results,
        ];
        if ($failedCount > 0) {
            $result['error'] = "{$failedCount} 个文件删除失败，详见 results";
        }
        return $result;
    }

    /**
     * 删除单个文件：路径校验（app/Apps/ 边界 + 自我保护）→ 备份 → 删除 → 行数统计
     */
    private function deleteSingleFile(string $rootPath, string $path): array
    {
        $appsRoot = realpath(base_path('app/Apps'));
        if ($appsRoot === false) {
            return ['success' => false, 'error' => 'app/Apps/ 目录不存在'];
        }

        $fullPath = $this->resolveSecurePath($rootPath, $path);
        if ($fullPath === null || !file_exists($fullPath) || !is_file($fullPath)) {
            return ['success' => false, 'error' => '文件不存在或路径非法'];
        }

        // 二次校验：删除路径必须在 app/Apps/ 下
        $normalizedFull = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $fullPath);
        $normalizedApps = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $appsRoot) . DIRECTORY_SEPARATOR;
        if (!str_starts_with($normalizedFull, $normalizedApps)) {
            return ['success' => false, 'error' => '只能删除 app/Apps/ 目录下的文件'];
        }

        // 自我保护：禁止删除 AI 助手自身应用（CmsproAidev）的任何文件
        if ($this->isSelfAppPath($normalizedFull, $normalizedApps)) {
            return ['success' => false, 'error' => '禁止删除 AI 开发助手自身应用（app/Apps/CmsproAidev/）的任何文件，自身功能调整需人工在代码库中完成'];
        }

        // 删除前备份，并统计被删除的行数
        $backupDir = storage_path('aidev_backups/' . date('Ymd_His'));
        if (!is_dir($backupDir)) {
            mkdir($backupDir, 0755, true);
        }
        $backupPath = $backupDir . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], '_', $path) . '.bak';
        copy($fullPath, $backupPath);

        $lineStats = app(DiffService::class)->countChanges((string) file_get_contents($fullPath), '');

        if (!unlink($fullPath)) {
            return ['success' => false, 'error' => '文件删除失败'];
        }

        return [
            'success' => true,
            'path' => $path,
            'backup' => $backupPath,
            'lines_added' => 0,
            'lines_deleted' => $lineStats['lines_deleted'],
        ];
    }

    /**
     * PHP 语法检查（php -l 独立进程）
     *
     * 写入/编辑 PHP 文件后的毫秒级快速反馈：解析错误输出中的行号与错误描述
     */
    private function executeGetDiagnostics(string $rootPath, array $arguments): array
    {
        $path = $arguments['path'] ?? '';
        if ($path === '') {
            return ['success' => false, 'error' => '文件路径不能为空'];
        }
        if (!preg_match('/\.php$/i', $path)) {
            return ['success' => false, 'error' => '仅支持检查 .php 文件'];
        }

        $fullPath = $this->resolveSecurePath($rootPath, $path);
        if ($fullPath === null || !file_exists($fullPath) || !is_file($fullPath)) {
            return ['success' => false, 'error' => '文件不存在或路径非法'];
        }

        $phpBinary = PHP_BINARY ?: 'php';
        $output = [];
        $exitCode = 0;
        exec(escapeshellarg($phpBinary) . ' -l ' . escapeshellarg($fullPath) . ' 2>&1', $output, $exitCode);
        $message = trim(implode("\n", $output));

        if ($exitCode === 0) {
            return ['success' => true, 'ok' => true, 'message' => $message];
        }

        // 解析错误行号（PHP 输出格式：... in <file> on line <N>）
        $errorLine = null;
        if (preg_match('/on line (\d+)/', $message, $m)) {
            $errorLine = (int) $m[1];
        }
        // 错误信息去掉绝对路径前缀，只保留相对路径与错误描述
        $message = str_replace($fullPath, $path, $message);

        return [
            'success' => true,
            'ok' => false,
            'error_message' => $message,
            'error_line' => $errorLine,
        ];
    }

    /**
     * AI 生成图片：按附件规范保存到 public/uploads/{应用id}/{年}/{月}/{日}/{随机文件名}
     *
     * 应用 id 取目标项目 manifest.json 的 id 字段；无项目（或 manifest 缺失）时兜底 cmspro.aidev。
     * 参考《CmsPro-v5-应用开发文档.md》附件上传路径规范（强制）。
     */
    private function executeGenerateImage(string $rootPath, array $arguments): array
    {
        $prompt = trim((string) ($arguments['prompt'] ?? ''));
        $allowedSizes = ['square_hd', 'square', 'portrait_4_3', 'portrait_16_9', 'landscape_4_3', 'landscape_16_9'];
        $imageSize = $arguments['image_size'] ?? 'square';

        if ($prompt === '') {
            return ['success' => false, 'error' => '图片生成提示词（prompt）不能为空'];
        }
        if (!in_array($imageSize, $allowedSizes, true)) {
            return ['success' => false, 'error' => '无效的 image_size，可选值：' . implode(' / ', $allowedSizes)];
        }

        try {
            $client = new \GuzzleHttp\Client(['timeout' => 120, 'verify' => false]);
            $url = 'https://trae-api-cn.mchost.guru/api/ide/v1/text_to_image'
                . '?prompt=' . rawurlencode($prompt)
                . '&image_size=' . rawurlencode($imageSize);
            $response = $client->get($url);
            $body = (string) $response->getBody();
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => '图片生成请求失败：' . $e->getMessage()];
        }

        if ($response->getStatusCode() !== 200 || $body === '') {
            return ['success' => false, 'error' => '图片生成失败（HTTP ' . $response->getStatusCode() . '）'];
        }

        [$relativePath, $accessUrl] = $this->buildAttachmentPath($rootPath);
        $fullPath = base_path($relativePath);
        $dir = dirname($fullPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        file_put_contents($fullPath, $body);

        return [
            'success' => true,
            'path' => $relativePath,
            'url' => $accessUrl,
            'size' => strlen($body),
            'image_size' => $imageSize,
        ];
    }

    /**
     * 构造符合附件规范的保存路径（不落盘）
     *
     * @param string $rootPath 目标项目应用目录（用于读取 manifest.json 应用 id），无项目时传项目根
     * @return array{0: string, 1: string} [项目根相对路径 public/uploads/{应用id}/{年}/{月}/{日}/{随机名}.png, 访问 URL /uploads/...]
     */
    private function buildAttachmentPath(string $rootPath): array
    {
        $appId = 'cmspro.aidev';
        $manifest = rtrim($rootPath, '/\\') . '/manifest.json';
        if (is_file($manifest)) {
            $decoded = json_decode((string) file_get_contents($manifest), true);
            if (is_array($decoded) && !empty($decoded['id']) && is_string($decoded['id'])) {
                $appId = $decoded['id'];
            }
        }

        $fileName = \Illuminate\Support\Str::random(40) . '.png';
        $relativePath = 'public/uploads/' . $appId . '/' . date('Y/m/d') . '/' . $fileName;

        return [$relativePath, '/' . $relativePath];
    }

    /**
     * 模拟浏览器访问：抓取页面 HTML，转换为 Markdown 返回可读内容
     *
     * 与 http_request 的关键差异：允许 localhost/内网地址（本地开发环境验收刚需）
     */
    private function executeFetchPage(array $arguments): array
    {
        $url = trim((string) ($arguments['url'] ?? ''));
        if ($url === '') {
            return ['success' => false, 'error' => 'URL 不能为空'];
        }
        if (!preg_match('#^https?://#i', $url)) {
            return ['success' => false, 'error' => 'URL 必须以 http/https 开头'];
        }
        $format = $arguments['format'] ?? 'markdown';
        if (!in_array($format, ['markdown', 'raw'], true)) {
            return ['success' => false, 'error' => '无效的 format，可选值：markdown / raw'];
        }

        try {
            $client = new \GuzzleHttp\Client([
                'timeout' => 30,
                'verify' => false,
                'headers' => [
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) CmsproAidev/2.9.0',
                ],
            ]);
            $response = $client->get($url);
            $contentType = $response->getHeaderLine('Content-Type');
            $body = (string) $response->getBody();
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => '页面抓取失败：' . $e->getMessage()];
        }

        $statusCode = $response->getStatusCode();
        $title = null;
        if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $body, $m)) {
            $title = trim(html_entity_decode(strip_tags($m[1])));
        }

        if (str_contains($contentType, 'text/html')) {
            if ($format === 'markdown') {
                // HTML → Markdown：保留标题/链接/图片/代码块结构，大幅降低 token 噪音
                $body = $this->htmlToMarkdown($body);
            } else {
                // raw：仅剥离 script/style/noscript 块与注释
                $body = preg_replace('/<(script|style|noscript)\b[^>]*>.*?<\/\1\s*>/is', '', $body) ?? $body;
                $body = preg_replace('/<!--.*?-->/s', '', $body) ?? $body;
            }
        }
        $maxLen = 131072; // 128KB
        $truncated = strlen($body) > $maxLen;
        if ($truncated) {
            $body = substr($body, 0, $maxLen) . "\n... (内容已截断)";
        }

        return [
            'success' => true,
            'url' => $url,
            'status_code' => $statusCode,
            'content_type' => $contentType ?: null,
            'title' => $title,
            'format' => $format,
            'content' => $body,
            'truncated' => $truncated,
        ];
    }

    /**
     * HTML 转 Markdown（参考 baotacode/aicode webfetch 的轻量转换）
     *
     * 保留语义结构：h1-h6 标题、链接、图片、代码块、粗斜体、列表；
     * 剥离 script/style/noscript 与注释，解码 HTML 实体，折叠多余空行
     */
    private function htmlToMarkdown(string $html): string
    {
        // 移除脚本/样式块、注释与 head 区（title 已单独提取，避免正文残留头部文本）
        $html = preg_replace('/<(script|style|noscript)\b[^>]*>.*?<\/\1\s*>/is', '', $html) ?? $html;
        $html = preg_replace('/<head\b[^>]*>.*?<\/head\s*>/is', '', $html) ?? $html;
        $html = preg_replace('/<!--.*?-->/s', '', $html) ?? $html;

        // 标题 h1-h6 → # 前缀
        for ($i = 1; $i <= 6; $i++) {
            $html = preg_replace(
                '/<h' . $i . '[^>]*>(.*?)<\/h' . $i . '>/is',
                "\n" . str_repeat('#', $i) . ' $1' . "\n",
                $html
            ) ?? $html;
        }

        // 段落与换行（\b 防止 <p> 误匹配 <pre>）
        $html = preg_replace('/<p\b[^>]*>(.*?)<\/p>/is', "\n$1\n", $html) ?? $html;
        $html = preg_replace('/<br\s*\/?>/i', "\n", $html) ?? $html;

        // 粗体 / 斜体（\b 防止 <b> 误匹配 <body>、<i> 误匹配 <img>）
        $html = preg_replace('/<(b|strong)\b[^>]*>(.*?)<\/\1>/is', '**$2**', $html) ?? $html;
        $html = preg_replace('/<(i|em)\b[^>]*>(.*?)<\/\1>/is', '*$2*', $html) ?? $html;

        // 链接 / 图片
        $html = preg_replace('/<a\b[^>]*href="([^"]*)"[^>]*>(.*?)<\/a>/is', '[$2]($1)', $html) ?? $html;
        $html = preg_replace('/<img\b[^>]*src="([^"]*)"[^>]*alt="([^"]*)"[^>]*>/is', '![$2]($1)', $html) ?? $html;
        $html = preg_replace('/<img\b[^>]*src="([^"]*)"[^>]*>/i', '![]($1)', $html) ?? $html;

        // 代码块（pre+code）与行内代码
        $html = preg_replace('/<pre\b[^>]*>\s*<code\b[^>]*>(.*?)<\/code>\s*<\/pre>/is', "\n```\n$1\n```\n", $html) ?? $html;
        $html = preg_replace('/<code\b[^>]*>(.*?)<\/code>/is', '`$1`', $html) ?? $html;

        // 列表（\b 防止 <li> 误匹配 <link>）
        $html = preg_replace('/<li\b[^>]*>(.*?)<\/li>/is', '- $1' . "\n", $html) ?? $html;
        $html = preg_replace('/<\/?(ul|ol)\b[^>]*>/i', '', $html) ?? $html;

        // 剥离剩余标签并解码实体
        $html = preg_replace('/<[^>]+>/', '', $html) ?? $html;
        $html = str_replace('&nbsp;', ' ', $html);
        $html = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // 折叠连续空行
        $html = preg_replace('/\n{3,}/', "\n\n", $html) ?? $html;

        return trim($html);
    }

    /**
     * 更新任务计划步骤清单（整表覆盖式，SOLO 模式计划卡片数据源）
     *
     * @param array $arguments{todos: array<int, array{content: string, status: string}>}
     */
    private function executeTodoWrite(array $arguments): array
    {
        $todos = $arguments['todos'] ?? null;
        if (!is_array($todos) || $todos === []) {
            return ['success' => false, 'error' => 'todos 不能为空，且必须为数组'];
        }
        if (count($todos) > 50) {
            return ['success' => false, 'error' => '步骤数量超过上限（50）'];
        }

        $validStatuses = ['pending', 'in_progress', 'completed'];
        $normalized = [];
        foreach ($todos as $index => $todo) {
            if (!is_array($todo)) {
                return ['success' => false, 'error' => "第 {$index} 项必须是对象（含 content/status）"];
            }
            $content = trim((string) ($todo['content'] ?? ''));
            if ($content === '') {
                return ['success' => false, 'error' => "第 {$index} 项 content 不能为空"];
            }
            if (mb_strlen($content) > 200) {
                $content = mb_substr($content, 0, 200);
            }
            $status = $todo['status'] ?? 'pending';
            if (!in_array($status, $validStatuses, true)) {
                return ['success' => false, 'error' => "第 {$index} 项 status 无效（仅支持 pending/in_progress/completed）"];
            }
            $normalized[] = ['content' => $content, 'status' => $status];
        }

        return [
            'success' => true,
            'todos' => $normalized,
            'count' => count($normalized),
        ];
    }

    /**
     * 向用户提出选项询问（ask_user）
     * 工具本身无副作用：校验参数后返回提示信息，
     * 交互卡片由前端依据 tool_call 事件参数渲染
     */
    private function executeAskUser(array $arguments): array
    {
        // 多步骤模式：steps 数组（每步 choice 选项步骤 / text 文本补充步骤）
        if (array_key_exists('steps', $arguments)) {
            return $this->validateAskUserSteps($arguments['steps']);
        }

        // 单步模式：顶层 question + choices
        $question = trim((string) ($arguments['question'] ?? ''));
        if ($question === '') {
            return ['success' => false, 'error' => 'question 不能为空'];
        }

        $choices = $arguments['choices'] ?? [];
        if (!is_array($choices) || count($choices) < 2) {
            return ['success' => false, 'error' => 'choices 必须为 2-4 项的数组'];
        }
        if (count($choices) > 4) {
            return ['success' => false, 'error' => 'choices 最多 4 项'];
        }
        foreach ($choices as $i => $choice) {
            $label = is_array($choice) ? trim((string) ($choice['label'] ?? '')) : '';
            if ($label === '') {
                return ['success' => false, 'error' => '第 ' . ($i + 1) . ' 个选项缺少 label'];
            }
        }

        $count = count($choices);
        $multi = !empty($arguments['multi_select']);

        return [
            'success' => true,
            'result' => [
                'message' => sprintf(
                    '已向用户展示 %d 个选项（%s），等待选择后继续',
                    $count,
                    $multi ? '多选' : '单选'
                ),
            ],
        ];
    }

    /**
     * 校验 ask_user 多步骤向导参数
     * 规则：1-4 步；choice 步骤 question 非空 + choices 2-4 项且有 label；
     * text 步骤最多 1 个（通常放最后，选填）
     */
    private function validateAskUserSteps(mixed $steps): array
    {
        if (!is_array($steps) || count($steps) < 1) {
            return ['success' => false, 'error' => 'steps 必须为 1-4 步的数组'];
        }
        if (count($steps) > 4) {
            return ['success' => false, 'error' => 'steps 最多 4 步'];
        }

        $choiceSteps = 0;
        $textSteps = 0;
        foreach ($steps as $i => $step) {
            $no = $i + 1;
            if (!is_array($step)) {
                return ['success' => false, 'error' => '第 ' . $no . ' 步必须是对象'];
            }
            $question = trim((string) ($step['question'] ?? ''));
            if ($question === '') {
                return ['success' => false, 'error' => '第 ' . $no . ' 步 question 不能为空'];
            }
            $type = $step['type'] ?? 'choice';
            if ($type === 'text') {
                $textSteps++;
                if ($textSteps > 1) {
                    return ['success' => false, 'error' => 'text 步骤最多 1 个'];
                }
                continue;
            }
            if ($type !== 'choice') {
                return ['success' => false, 'error' => '第 ' . $no . ' 步 type 仅支持 choice/text'];
            }
            $choiceSteps++;
            $choices = $step['choices'] ?? [];
            if (!is_array($choices) || count($choices) < 2) {
                return ['success' => false, 'error' => '第 ' . $no . ' 步 choices 必须为 2-4 项的数组'];
            }
            if (count($choices) > 4) {
                return ['success' => false, 'error' => '第 ' . $no . ' 步 choices 最多 4 项'];
            }
            foreach ($choices as $j => $choice) {
                $label = is_array($choice) ? trim((string) ($choice['label'] ?? '')) : '';
                if ($label === '') {
                    return ['success' => false, 'error' => '第 ' . $no . ' 步第 ' . ($j + 1) . ' 个选项缺少 label'];
                }
            }
        }

        return [
            'success' => true,
            'result' => [
                'message' => sprintf(
                    '已向用户展示 %d 步向导（%d 个选择步骤%s），等待用户逐步完成后继续',
                    count($steps),
                    $choiceSteps,
                    $textSteps > 0 ? '、1 个文本补充' : ''
                ),
            ],
        ];
    }

    /**
     * 解析结构化文件（JSON 结构 / Markdown 大纲 / CSV 表格）
     */
    private function executeParseFile(string $rootPath, array $arguments): array
    {
        $path = $arguments['path'] ?? '';
        if (empty($path)) {
            return ['success' => false, 'error' => '文件路径不能为空'];
        }

        $fullPath = $this->resolveSecurePath($rootPath, $path);
        if ($fullPath === null || !file_exists($fullPath) || !is_file($fullPath)) {
            return ['success' => false, 'error' => '文件不存在或路径非法'];
        }
        if ($this->isSensitiveFile($fullPath)) {
            return ['success' => false, 'error' => '该文件包含敏感信息，禁止读取'];
        }

        $extension = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
        return match ($extension) {
            'php' => $this->parsePhpFile($fullPath, $path),
            'json' => $this->parseJsonFile($fullPath, $path),
            'md' => $this->parseMarkdownFile($fullPath, $path),
            'csv' => $this->parseCsvFile($fullPath, $path),
            default => ['success' => false, 'error' => '不支持的文件类型，仅支持 .php/.json/.md/.csv'],
        };
    }

    /**
     * 解析 PHP 文件：返回命名空间、use 导入、类/接口/枚举/trait 与公开方法签名
     */
    private function parsePhpFile(string $fullPath, string $path): array
    {
        $content = file_get_contents($fullPath);
        if ($content === false) {
            return ['success' => false, 'error' => '文件读取失败'];
        }

        $structure = [
            'namespace' => null,
            'uses' => [],
            'declarations' => [],
        ];

        if (preg_match('/^\s*namespace\s+([\w\\\\]+)\s*;/m', $content, $nsMatch)) {
            $structure['namespace'] = $nsMatch[1];
        }

        preg_match_all('/^\s*use\s+([\w\\\\]+(?:\s+as\s+\w+)?)\s*;/m', $content, $useMatches);
        $structure['uses'] = $useMatches[1] ?? [];

        // 类/接口/枚举/trait 声明（含继承与实现）
        preg_match_all(
            '/^\s*(?:abstract\s+|final\s+|readonly\s+)*(class|interface|enum|trait)\s+(\w+)([^\{]*)/m',
            $content,
            $declMatches,
            PREG_SET_ORDER
        );
        foreach ($declMatches as $decl) {
            $declaration = [
                'type' => $decl[1],
                'name' => $decl[2],
                'extends' => null,
                'implements' => [],
                'methods' => [],
            ];
            $signaturePart = trim(preg_replace('/\s+/', ' ', $decl[3]));
            if (preg_match('/extends\s+([\w\\\\]+)/', $signaturePart, $extMatch)) {
                $declaration['extends'] = $extMatch[1];
            }
            if (preg_match('/implements\s+([\w\\\\,\s]+)/', $signaturePart, $implMatch)) {
                $declaration['implements'] = array_map('trim', explode(',', $implMatch[1]));
            }

            // 方法签名（可见性修饰的 function）
            preg_match_all(
                '/^\s*(?:public|protected|private)(?:\s+static(?:\s+final|\s+abstract)?|\s+final|\s+abstract)*\s+function\s+(\w+)\s*\(([^)]*)\)/m',
                $content,
                $methodMatches,
                PREG_SET_ORDER
            );
            foreach ($methodMatches as $method) {
                $declaration['methods'][] = [
                    'name' => $method[1],
                    'params' => trim(preg_replace('/\s+/', ' ', $method[2])),
                ];
            }
            $structure['declarations'][] = $declaration;
        }

        return [
            'success' => true,
            'path' => $path,
            'type' => 'php',
            'structure' => $structure,
        ];
    }

    /**
     * 解析 JSON 文件：校验合法性并返回结构摘要
     */
    private function parseJsonFile(string $fullPath, string $path): array
    {
        $content = file_get_contents($fullPath);
        $data = json_decode($content, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return ['success' => false, 'error' => 'JSON 解析失败：' . json_last_error_msg()];
        }
        return [
            'success' => true,
            'path' => $path,
            'type' => 'json',
            'structure' => $data,
        ];
    }

    /**
     * 解析 Markdown 文件：返回标题大纲与统计信息
     */
    private function parseMarkdownFile(string $fullPath, string $path): array
    {
        $lines = explode("\n", file_get_contents($fullPath));
        $headings = [];
        foreach ($lines as $lineNum => $line) {
            if (preg_match('/^(#{1,6})\s+(.+?)\s*$/', $line, $m)) {
                $headings[] = [
                    'level' => strlen($m[1]),
                    'text' => $m[2],
                    'line' => $lineNum + 1,
                ];
            }
        }
        return [
            'success' => true,
            'path' => $path,
            'type' => 'markdown',
            'headings' => $headings,
            'total_lines' => count($lines),
        ];
    }

    /**
     * 解析 CSV 文件：返回表格数据（前 100 行）
     */
    private function parseCsvFile(string $fullPath, string $path): array
    {
        $rows = [];
        $handle = fopen($fullPath, 'r');
        if ($handle === false) {
            return ['success' => false, 'error' => '文件打开失败'];
        }
        while (($row = fgetcsv($handle)) !== false && count($rows) < self::DB_MAX_ROWS) {
            $rows[] = $row;
        }
        fclose($handle);
        return [
            'success' => true,
            'path' => $path,
            'type' => 'csv',
            'headers' => $rows[0] ?? [],
            'rows' => array_slice($rows, 1),
            'row_count' => max(0, count($rows) - 1),
        ];
    }

    /**
     * 代码沙盒：独立进程执行 PHP 片段，超时强制终止
     */
    private function executePhpSandbox(array $arguments): array
    {
        $code = $arguments['code'] ?? '';
        if (trim($code) === '') {
            return ['success' => false, 'error' => '代码不能为空'];
        }
        // 禁止跨进程的危险调用（沙盒仅用于纯逻辑验证）
        $banned = ['exec(', 'shell_exec(', 'system(', 'passthru(', 'proc_open(', 'popen('];
        foreach ($banned as $fn) {
            if (stripos($code, $fn) !== false) {
                return ['success' => false, 'error' => '沙盒禁止调用进程执行函数：' . trim($fn, '(')];
            }
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'aidev_sb_') . '.php';
        file_put_contents($tmpFile, '<?php ' . $code);

        // 使用当前 PHP 解释器绝对路径，避免 Web 环境 PATH 中无 php 命令
        $phpBinary = PHP_BINARY ?: 'php';

        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open(escapeshellarg($phpBinary) . ' ' . escapeshellarg($tmpFile), $descriptors, $pipes);
        if (!is_resource($process)) {
            unlink($tmpFile);
            return ['success' => false, 'error' => '沙盒进程启动失败'];
        }

        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $stdout = '';
        $stderr = '';
        $start = microtime(true);
        $lastKeepAlive = $start;

        while (true) {
            // 检查取消标志
            if ($this->currentCallId !== null && $this->isCancelled($this->currentCallId)) {
                proc_terminate($process);
                $this->clearCancel($this->currentCallId);
                foreach ($pipes as $pipe) { @fclose($pipe); }
                proc_close($process);
                unlink($tmpFile);
                return ['success' => false, 'error' => '用户已取消代码执行'];
            }

            // keep-alive：长任务执行期间定期回调，维持 SSE 连接不被代理/浏览器空闲超时断开
            if ($this->onProgress !== null && microtime(true) - $lastKeepAlive >= self::KEEPALIVE_INTERVAL) {
                $lastKeepAlive = microtime(true);
                call_user_func($this->onProgress);
            }

            $stdout .= fread($pipes[1], 8192);
            $stderr .= fread($pipes[2], 8192);
            $status = proc_get_status($process);
            if (!$status['running']) {
                $this->clearCancel($this->currentCallId);
                break;
            }
            if (microtime(true) - $start > self::SANDBOX_TIMEOUT) {
                proc_terminate($process);
                $this->clearCancel($this->currentCallId);
                proc_close($process);
                unlink($tmpFile);
                return ['success' => false, 'error' => '代码执行超时（' . self::SANDBOX_TIMEOUT . '秒），已强制终止'];
            }
            usleep(50000);
        }

        $exitCode = $status['exitcode'] ?? -1;
        foreach ($pipes as $pipe) {
            fclose($pipe);
        }
        proc_close($process);
        unlink($tmpFile);

        return [
            'success' => $exitCode === 0,
            'output' => mb_substr($stdout, 0, self::SANDBOX_MAX_OUTPUT),
            'error_output' => $stderr !== '' ? mb_substr($stderr, 0, self::SANDBOX_MAX_OUTPUT) : null,
            'exit_code' => $exitCode,
        ];
    }

    /**
     * HTTP 请求：GET/POST，内网地址拦截，响应体截断
     */
    private function executeHttpRequest(array $arguments): array
    {
        $url = trim($arguments['url'] ?? '');
        $method = strtoupper($arguments['method'] ?? 'GET');
        if (!in_array($method, ['GET', 'POST'], true)) {
            return ['success' => false, 'error' => '仅支持 GET/POST 方法'];
        }
        if (!preg_match('#^https?://#i', $url)) {
            return ['success' => false, 'error' => 'URL 必须以 http/https 开头'];
        }

        // SSRF 基础防护：拦截内网地址与 localhost
        $host = parse_url($url, PHP_URL_HOST) ?: '';
        $bannedHosts = ['localhost', '0.0.0.0', '[::1]'];
        if (in_array(strtolower($host), $bannedHosts, true)
            || preg_match('/^(127\.|10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.)/', $host)) {
            return ['success' => false, 'error' => '禁止请求内网地址'];
        }

        try {
            $client = new \GuzzleHttp\Client(['timeout' => self::HTTP_TIMEOUT, 'verify' => false]);
            $options = [];
            if (!empty($arguments['headers']) && is_array($arguments['headers'])) {
                $options['headers'] = $arguments['headers'];
            }
            if ($method === 'POST' && isset($arguments['body'])) {
                $options['body'] = (string) $arguments['body'];
            }
            $response = $client->request($method, $url, $options);

            return [
                'success' => true,
                'status_code' => $response->getStatusCode(),
                'headers' => $response->getHeaders(),
                'body' => mb_substr($response->getBody()->getContents(), 0, self::HTTP_MAX_BODY),
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => 'HTTP 请求失败：' . $e->getMessage()];
        }
    }

    /**
     * 数据库只读查询：仅 SELECT/EXPLAIN/SHOW，强制 LIMIT
     */
    private function executeDbQuery(array $arguments): array
    {
        $sql = trim($arguments['sql'] ?? '');
        if ($sql === '') {
            return ['success' => false, 'error' => 'SQL 不能为空'];
        }

        // 只读校验（禁止多语句与写操作），\b 词边界兼容 select*from 等无空格写法
        $sqlLower = strtolower($sql);
        if (!preg_match('/^\s*(select|explain|show)\b/i', $sql)) {
            return ['success' => false, 'error' => '仅允许 SELECT/EXPLAIN/SHOW 只读查询'];
        }
        if (str_contains($sqlLower, ';') && trim(substr($sql, strpos($sql, ';') + 1)) !== '') {
            return ['success' => false, 'error' => '禁止执行多条 SQL 语句'];
        }

        // 仅 SELECT 自动追加 LIMIT；SHOW/EXPLAIN 语法不支持尾部 LIMIT（如 SHOW TABLES LIMIT 会语法错误）
        if (preg_match('/^\s*select\b/i', $sql) && !preg_match('/\blimit\s+\d+/i', $sql)) {
            $sql .= ' LIMIT ' . self::DB_MAX_ROWS;
        }

        try {
            $rows = DB::select($sql);
            return [
                'success' => true,
                'sql' => $sql,
                'row_count' => count($rows),
                'rows' => array_slice($rows, 0, self::DB_MAX_ROWS),
            ];
        } catch (\Throwable $e) {
            // 错误信息附带方言提示，避免 AI 反复用 sqlite_master 等 SQLite 语法
            $hint = str_contains($e->getMessage(), 'sqlite_master')
                ? '（当前数据库为 MySQL：查表清单用 SHOW TABLES，查建表语句用 SHOW CREATE TABLE 表名，禁止 sqlite_master 等 SQLite 方言）'
                : '';
            return ['success' => false, 'error' => '查询失败：' . $e->getMessage() . $hint];
        }
    }

    /**
     * 解析项目根路径
     */
    private function resolveProjectPath(int $projectId): ?string
    {
        $projectService = app(ProjectService::class);
        return $projectService->getAppRootPath($projectId);
    }

    /**
     * 路径安全校验与解析：防止路径穿越，确保最终路径在 Laravel 项目根内
     *
     * 解析规则：
     * 1. 绝对路径（X:\ 或 / 开头）：realpath 校验在项目根内
     * 2. 相对路径：先按默认根（项目应用目录）解析；不存在时回退到项目根 base_path() 解析（覆盖 docs/ 等根目录路径）
     * 3. 以 app/Apps/ 开头的相对路径：始终按项目根解析（可跨应用访问）
     * 4. 写操作的 app/Apps/ 边界由 executeFileWrite/executeFileDelete 二次校验兜底
     */
    private function resolveSecurePath(string $rootPath, string $relativePath): ?string
    {
        // 禁止显式路径穿越
        if (str_contains($relativePath, '..')) {
            return null;
        }

        // 归一化：反斜杠转斜线、剥首部 ./ 与 .
        $normalized = str_replace('\\', '/', trim($relativePath));
        while (str_starts_with($normalized, './')) {
            $normalized = substr($normalized, 2);
        }
        if ($normalized === '.' || $normalized === '') {
            return realpath($rootPath) ?: null;
        }
        $normalized = ltrim($normalized, '/');

        $baseReal = realpath(base_path());
        if ($baseReal === false) {
            return null;
        }
        $basePrefix = $baseReal . DIRECTORY_SEPARATOR;

        // 绝对路径：校验真实路径在项目根内
        $isAbsolute = preg_match('/^([a-zA-Z]:\/|\/)/', $normalized) === 1;
        if ($isAbsolute) {
            $candidate = str_replace('/', DIRECTORY_SEPARATOR, $normalized);
            if (file_exists($candidate)) {
                $real = realpath($candidate);
                return ($real !== false && ($real === $baseReal || str_starts_with($real, $basePrefix))) ? $real : null;
            }
            // 不存在的绝对路径：校验其父目录在项目根内（file_write 新建场景）
            $dir = dirname($candidate);
            $realDir = realpath($dir);
            return ($realDir !== false && str_starts_with($realDir, $basePrefix)) ? $candidate : null;
        }

        // 相对路径候选：app/Apps/ 开头强制项目根解析，否则默认根优先、项目根回退
        // docs 或 docs/ 开头且项目根无 docs 目录时，映射到应用内文档副本（app/Apps/CmsproAidev/doc/）
        $appDocDir = 'app/Apps/CmsproAidev/doc/';
        if ($normalized === 'docs' && !is_dir($baseReal . '/docs')) {
            $normalized = rtrim($appDocDir, '/');
        } elseif (str_starts_with($normalized, 'docs/') && !is_dir($baseReal . '/docs')) {
            $normalized = $appDocDir . substr($normalized, strlen('docs/'));
        }
        $candidates = [];
        if ($normalized === 'app/Apps' || str_starts_with($normalized, 'app/Apps/')) {
            $candidates[] = $baseReal . '/' . $normalized;
        } else {
            $candidates[] = rtrim($rootPath, '/\\') . '/' . $normalized;
            if (realpath($rootPath) !== $baseReal) {
                $candidates[] = $baseReal . '/' . $normalized;
            }
        }

        // skills/ 开头的相对路径：追加应用自带技能目录候选（superpowers 指引按
        // skills/<name>/SKILL.md 读取技能，而应用技能副本实际位于 Skills/ 目录）。
        // 置于候选末尾兜底：项目内真实存在同名 skills/ 路径时仍按原路径优先命中
        $lowerNorm = strtolower($normalized);
        if ($lowerNorm === 'skills' || str_starts_with($lowerNorm, 'skills/')) {
            $candidates[] = $baseReal . '/app/Apps/CmsproAidev/Skills' . substr($normalized, 6);
        }

        // 第一轮：优先返回真实存在且在项目根内的候选（避免不存在的候选抢占回退机会）
        foreach ($candidates as $candidate) {
            $candidate = str_replace('/', DIRECTORY_SEPARATOR, $candidate);
            if (file_exists($candidate)) {
                $real = realpath($candidate);
                if ($real !== false && ($real === $baseReal || str_starts_with($real, $basePrefix))) {
                    return $real;
                }
            }
        }

        // 第二轮：候选均不存在时，放行第一个父目录合法的候选（供 file_write 创建新文件/全新应用目录树，写边界由二次校验兜底）
        foreach ($candidates as $candidate) {
            $candidate = str_replace('/', DIRECTORY_SEPARATOR, $candidate);
            $dir = dirname($candidate);
            $realDir = is_dir($dir) ? realpath($dir) : false;
            if ($realDir !== false && str_starts_with($realDir, $basePrefix)) {
                return $candidate;
            }
            // 父目录也不存在：做字符串前缀校验（供 file_write 创建全新应用目录树）
            $normalizedDir = str_replace('/', DIRECTORY_SEPARATOR, $dir);
            if ($normalizedDir === $baseReal || str_starts_with($normalizedDir, $basePrefix)) {
                return $candidate;
            }
        }

        return null;
    }

    // ---- 取消标志（跨进程 Redis 缓存） ----

    /**
     * 标记指定 call_id 的工具调用为已取消
     */
    public static function markCancel(string $callId): void
    {
        Cache::put(self::CANCEL_CACHE_PREFIX . $callId, true, self::CANCEL_CACHE_TTL);
    }

    /**
     * 检查指定 call_id 是否已被取消
     */
    private static function isCancelled(?string $callId): bool
    {
        if ($callId === null || $callId === '') {
            return false;
        }
        return (bool) Cache::get(self::CANCEL_CACHE_PREFIX . $callId, false);
    }

    /**
     * 清除指定 call_id 的取消标志
     */
    private static function clearCancel(?string $callId): void
    {
        if ($callId === null || $callId === '') {
            return;
        }
        Cache::forget(self::CANCEL_CACHE_PREFIX . $callId);
    }
}
