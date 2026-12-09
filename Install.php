<?php

namespace App\Apps\CmsproAidev;

use App\Apps\CmsproAidev\Models\TokenplanAccount;
use App\Apps\CmsproAidev\Support\TokenplanRemote;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * 应用安装器（v2.7.2 起自包含建表与种子，不再依赖 Migrations/Sql 目录）
 *
 * v2.20.0 起模型统一由「AI基座」提供，安装不再写入任何免费渠道模型；
 * 升级时清理历史内置记录（is_builtin=1）并删除渠道用量统计表。
 *
 * 幂等性：
 * - 建表：hasTable 判断，已存在跳过
 * - 历史清理：按 is_builtin / 免费渠道地址兜底删除，可重复执行
 * - 规则/技能种子：内容读取自应用包内 Rules/、Skills/ 目录文件
 */
class Install
{
    /** 本次安装/升级是否新补了 approval_mode 列（决定旧记录能否安全套用审批默认值） */
    protected bool $approvalModeColumnAdded = false;

    public function install(): void
    {
        $this->createTablesWithTransactionBoundary();
        $this->purgeLegacyFreeModels();
        $this->dropLegacyUsageTable();
        $this->dropLegacyModelColumns();
        $this->seedRulesAndSkills();
        $this->seedToolApprovalDefaults();
        $this->seedAgents();
        $this->seedPrompts();
        $this->migrateLegacySearchModels();
        $this->seedTokenplanIdentity();
    }

    public function uninstall(): void
    {
        $this->dropTables();
        Cache::flush();
    }

    public function upgrade(string $fromVersion, string $toVersion): void
    {
        // 全程幂等，可直接复用安装流程
        $this->install();
    }

    /**
     * 带事务边界保护的建表入口
     *
     * 背景：应用安装器（AppInstallerService executeInstall/executeUpgrade）先
     * beginTransaction 再调用 install()/upgrade()，而 MySQL 的 DDL（CREATE TABLE /
     * ALTER TABLE）会隐式提交当前事务，导致框架后续 commit() 抛出
     * "There is no active transaction"（旧迁移体系建表在事务外执行，无此问题）。
     *
     * 处理：MySQL 且存在外层事务时，建表前先提交外层事务（此刻框架尚无未落库
     * 的 DML，提交安全），建表后重新开启事务，后续种子 DML 与菜单/权限注册
     * 同事务原子提交，交还框架 commit；SQLite（测试环境）DDL 事务安全，
     * 保持原行为以维护 RefreshDatabase 的测试隔离。
     */
    protected function createTablesWithTransactionBoundary(): void
    {
        $needBoundary = DB::connection()->getDriverName() === 'mysql' && DB::transactionLevel() > 0;
        if ($needBoundary) {
            DB::commit();
        }

        $this->createTables();

        if ($needBoundary) {
            DB::beginTransaction();
        }
    }

    /**
     * 内置官方模型连接所需的站点身份（安装即就绪，无需管理员填写）
     *
     * - 官网地址：统一取官方站地址（v5.cmspro.cn），不随本站域名变化；
     *              历史脏值（被写成本站 app.url）在安装/升级时自动纠正。
     * - site_id / site_secret：本站点在官网的唯一标识与签名密钥，安装时生成一次，
     *              之后自助登记、授权跳转、ticket 兑换都靠它，绝不外露给浏览器。
     */
    protected function seedTokenplanIdentity(): void
    {
        if (! Schema::hasTable('app_cmspro_aidev_tokenplan_accounts')) {
            return;
        }

        // 官网地址唯一来源：官方站默认地址（https://v5.cmspro.cn）。
        // 本机装了 TokenPlan 服务端并不代表本站就是官网——客户端站点不能把自己的
        // app.url 写成官网地址，否则会把授权请求打回本机（历史上的脏数据就出在这里）。
        $defaultBase = TokenplanRemote::defaultBaseUrl();

        try {
            $account = TokenplanAccount::current() ?? new TokenplanAccount();

            $current = rtrim(trim((string) $account->base_url), '/');
            $selfUrl = rtrim((string) config('app.url'), '/');

            // 空值，或历史脏值（把本站域名当成了官网）→ 一律回官方默认地址
            if ($current === '' || ($selfUrl !== '' && $current === $selfUrl)) {
                $account->base_url = $defaultBase;
            }

            if (trim((string) $account->client_id) === '') {
                $account->client_id = 'aidev_' . bin2hex(random_bytes(8));
            }

            if ($account->getClientSecret() === '') {
                $account->setClientSecret(bin2hex(random_bytes(32)));
            }

            $account->save();
        } catch (\Throwable $e) {
            Log::warning('AI 开发助手：初始化官方模型连接身份失败', ['error' => $e->getMessage()]);
        }
    }

    /**
     * 创建全部数据表（结构快照自 2026-08-15 开发环境，与旧迁移体系最终态一致）
     */
    public function createTables(): void
    {
        $this->createProjectsTable();
        $this->createSessionsTable();
        $this->createConversationsTable();
        $this->createModelsTable();
        $this->createRulesTable();
        $this->createSkillsTable();
        $this->createFileChangesTable();
        $this->createToolLogsTable();
        $this->createMemoriesTable();
        $this->createSubtasksTable();
        $this->createToolSettingsTable();
        $this->createSearchSettingsTable();
        $this->createDevSettingsTable();
        $this->createAgentsTable();
        $this->createCheckpointsTable();
        $this->createCodeIndexTable();
        $this->createPromptsTable();
        $this->createMcpServersTable();
        $this->createMcpKeysTable();
        $this->createMcpAuditsTable();
        $this->createMcpServiceSettingsTable();
        $this->createTokenplanAccountsTable();
        $this->upgradeTokenplanColumns();
        $this->upgradeSearchSettingsColumns();
        $this->upgradeSessionsColumns();
        $this->upgradeConversationsColumns();
        $this->upgradeModelsColumns();
        $this->upgradeDevSettingsColumns();
        $this->upgradeRuleSkillContentColumns();
        $this->removeTokenplanMenu();
    }

    /**
     * 移除「模型服务」菜单（v2.20.13，幂等）
     *
     * 订阅与额度改为「模型管理」「对话选模型」里的弹出层入口后，独立菜单不再需要；
     * 页面与路由保留（弹层要能打开），只是不再占用左侧导航。
     */
    protected function removeTokenplanMenu(): void
    {
        try {
            if (! Schema::hasTable('admin_menus')) {
                return;
            }

            DB::table('admin_menus')
                ->where('code', 'admin_cmspro_aidev_tokenplan')
                ->delete();
        } catch (\Throwable $e) {
            // 菜单表不可用不阻断升级
        }
    }

    /**
     * 升级规则/技能内容列为 MEDIUMTEXT（v2.11.11，幂等）
     *
     * 背景：规则技能包内的规范文档体积远超 TEXT 上限（MySQL 64KB），
     * 如 `CmsPro-v5-应用开发文档.md` 约 301KB、`CMSPRO-UI开发规范.md` 约 70KB。
     * 原 TEXT 列在同步写入时触发 1406 Data too long 并中断，导致内置规则/技能
     * 被清空后未能写回。扩容到 MEDIUMTEXT（上限 16MB）以承载完整规范文档。
     *
     * 仅在 MySQL 下执行（SQLite 测试环境 TEXT 无长度上限，且不支持 MODIFY COLUMN）。
     */
    protected function upgradeRuleSkillContentColumns(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        foreach (['app_cmspro_aidev_rules', 'app_cmspro_aidev_skills'] as $table) {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, 'content')) {
                continue;
            }

            try {
                $type = (string) (DB::select("SHOW COLUMNS FROM `{$table}` WHERE Field = 'content'")[0]->Type ?? '');
                if (stripos($type, 'mediumtext') !== false) {
                    continue;
                }

                DB::statement("ALTER TABLE `{$table}` MODIFY `content` MEDIUMTEXT NOT NULL COMMENT '内容（MEDIUMTEXT：承载数百KB的规范文档）'");
                Log::info('规则/技能内容列已扩容为 MEDIUMTEXT', ['app' => 'cmspro.aidev', 'table' => $table, 'from' => $type]);
            } catch (\Throwable $e) {
                Log::warning('规则/技能内容列扩容失败（不影响其他升级步骤）', [
                    'app' => 'cmspro.aidev',
                    'table' => $table,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * 卸载时删除全部数据表（反序，先删含外键语义的子表）
     */
    public function dropTables(): void
    {
        $tables = [
            'app_cmspro_aidev_tokenplan_accounts',
            'app_cmspro_aidev_mcp_audits',
            'app_cmspro_aidev_mcp_keys',
            'app_cmspro_aidev_mcp_service_settings',
            'app_cmspro_aidev_mcp_servers',
            'app_cmspro_aidev_prompts',
            'app_cmspro_aidev_code_index',
            'app_cmspro_aidev_checkpoints',
            'app_cmspro_aidev_agents',
            'app_cmspro_aidev_dev_settings',
            'app_cmspro_aidev_search_settings',
            'app_cmspro_aidev_tool_settings',
            'app_cmspro_aidev_subtasks',
            'app_cmspro_aidev_memories',
            'app_cmspro_aidev_tool_logs',
            'app_cmspro_aidev_file_changes',
            'app_cmspro_aidev_skills',
            'app_cmspro_aidev_rules',
            'app_cmspro_aidev_model_usages',
            'app_cmspro_aidev_models',
            'app_cmspro_aidev_conversations',
            'app_cmspro_aidev_sessions',
            'app_cmspro_aidev_projects',
        ];
        foreach ($tables as $table) {
            Schema::dropIfExists($table);
        }
    }

    protected function createProjectsTable(): void
    {
        if (Schema::hasTable('app_cmspro_aidev_projects')) {
            return;
        }
        Schema::create('app_cmspro_aidev_projects', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->string('name', 100)->comment('项目名称');
            $table->string('app_id', 64)->comment('目标应用ID');
            $table->string('description', 500)->nullable()->comment('项目描述');
            $table->unsignedTinyInteger('status')->default(0)->comment('状态：0-进行中 1-已完成 2-已归档');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');
            $table->index('app_id');
            $table->index('status');
        });
        $this->addTableComment('app_cmspro_aidev_projects', 'AI开发项目表');
    }

    protected function createSessionsTable(): void
    {
        if (Schema::hasTable('app_cmspro_aidev_sessions')) {
            return;
        }
        Schema::create('app_cmspro_aidev_sessions', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->unsignedBigInteger('project_id')->comment('关联项目ID');
            $table->string('title', 200)->default('新会话')->comment('会话标题');
            $table->unsignedBigInteger('parent_id')->nullable()->comment('Fork来源会话ID');
            $table->unsignedBigInteger('model_id')->nullable()->comment('默认模型配置ID');
            $table->unsignedTinyInteger('status')->default(1)->comment('1-活跃 0-归档');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');
            $table->index('project_id');
            $table->index('parent_id');
        });
        $this->addTableComment('app_cmspro_aidev_sessions', 'AI开发会话表');
    }

    protected function createConversationsTable(): void
    {
        if (Schema::hasTable('app_cmspro_aidev_conversations')) {
            return;
        }
        Schema::create('app_cmspro_aidev_conversations', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->unsignedBigInteger('project_id')->comment('关联项目ID');
            $table->unsignedBigInteger('session_id')->nullable()->comment('关联会话ID');
            $table->string('role', 20)->comment('角色：user/assistant/system');
            $table->string('model', 100)->nullable()->comment('使用的模型名称');
            $table->mediumText('content')->comment('消息内容');
            $table->mediumText('thinking_content')->nullable()->comment('思考过程');
            $table->json('generated_files')->nullable()->comment('生成的文件列表');
            $table->json('input_images')->nullable()->comment('用户上传的图片路径');
            $table->json('plan')->nullable()->comment('任务计划步骤清单（todo_write 最终状态）');
            $table->unsignedInteger('tokens_used')->default(0)->comment('消耗token数');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->index('project_id');
            $table->index('role');
            $table->index('session_id');
        });
        $this->addTableComment('app_cmspro_aidev_conversations', 'AI开发对话历史表');
    }

    protected function createModelsTable(): void
    {
        if (Schema::hasTable('app_cmspro_aidev_models')) {
            return;
        }
        Schema::create('app_cmspro_aidev_models', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->string('name', 100)->comment('显示名称');
            $table->string('source', 20)->default('local')->comment('模型来源：local-本应用自建 aibase-AI基座');
            $table->unsignedInteger('base_model_id')->default(0)->comment('AI基座模型ID（source=aibase时有效）');
            $table->string('provider', 20)->default('openai')->comment('提供商：openai/deepseek/custom/aibase');
            $table->text('api_key')->nullable()->comment('API密钥（加密存储，AI基座来源为空）');
            $table->string('api_base', 500)->nullable()->comment('API基础URL（AI基座来源为空）');
            $table->string('model', 100)->comment('模型标识');
            $table->unsignedInteger('max_tokens')->default(4000)->comment('最大Token数');
            $table->decimal('temperature', 3, 2)->default(0.70)->comment('创造性参数（0.00~9.99）');
            $table->decimal('top_p', 3, 2)->default(1.00)->comment('采样参数top_p（0.00~1.00）');
            $table->unsignedInteger('context_length')->default(128000)->comment('上下文窗口Token数');
            $table->unsignedSmallInteger('tool_rounds_limit')->default(10)->comment('工具调用轮次上限');
            $table->unsignedSmallInteger('rpm_limit')->default(0)->comment('每分钟请求上限（0不限）');
            $table->unsignedSmallInteger('timeout_seconds')->default(120)->comment('请求超时秒数');
            $table->unsignedTinyInteger('max_retries')->default(2)->comment('429重试次数');
            $table->unsignedTinyInteger('supports_vision')->default(0)->comment('是否支持图片：0-否 1-是');
            $table->unsignedTinyInteger('supports_tools')->default(1)->comment('是否支持function calling：0-否 1-是');
            $table->unsignedTinyInteger('is_default')->default(0)->comment('是否默认：0-否 1-是');
            $table->unsignedTinyInteger('status')->default(1)->comment('状态：1-启用 0-禁用');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');
        });
        $this->addTableComment('app_cmspro_aidev_models', 'AI模型配置表');
    }

    protected function createRulesTable(): void
    {
        if (Schema::hasTable('app_cmspro_aidev_rules')) {
            return;
        }
        Schema::create('app_cmspro_aidev_rules', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->string('name', 100)->comment('规则名称');
            $table->string('source', 100)->nullable()->comment('来源（文件名或自定义）');
            $table->mediumText('content')->comment('规则内容（规则包规范文档可达数百KB，故用 MEDIUMTEXT 而非 TEXT）');
            $table->unsignedInteger('priority')->default(0)->comment('优先级（越大越靠前）');
            $table->unsignedTinyInteger('enabled')->default(1)->comment('是否启用：0-禁用 1-启用');
            $table->unsignedTinyInteger('is_builtin')->default(0)->comment('是否内置：0-自定义 1-内置（不可删除）');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');
        });
        $this->addTableComment('app_cmspro_aidev_rules', 'AI助手行为规则表');
    }

    protected function createSkillsTable(): void
    {
        if (Schema::hasTable('app_cmspro_aidev_skills')) {
            return;
        }
        Schema::create('app_cmspro_aidev_skills', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->string('name', 100)->comment('技能名称');
            $table->string('trigger_condition', 200)->nullable()->comment('触发条件描述');
            $table->text('description')->nullable()->comment('技能描述');
            $table->mediumText('content')->comment('技能内容（提示词）');
            $table->unsignedInteger('priority')->default(0)->comment('优先级');
            $table->unsignedTinyInteger('enabled')->default(1)->comment('是否启用：0-禁用 1-启用');
            $table->unsignedTinyInteger('is_builtin')->default(0)->comment('是否内置：0-自定义 1-内置（不可删除）');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');
        });
        $this->addTableComment('app_cmspro_aidev_skills', 'AI助手技能表');
    }

    protected function createFileChangesTable(): void
    {
        if (Schema::hasTable('app_cmspro_aidev_file_changes')) {
            return;
        }
        Schema::create('app_cmspro_aidev_file_changes', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->unsignedBigInteger('project_id')->comment('关联项目ID');
            $table->unsignedBigInteger('conversation_id')->comment('关联对话消息ID');
            $table->string('file_path', 500)->comment('文件路径（相对项目根，正斜杠）');
            $table->string('action', 20)->comment('操作类型：create/update/delete');
            $table->string('backup_path', 500)->nullable()->comment('操作前快照路径（create 为空）');
            $table->string('undo_backup_path', 500)->nullable()->comment('撤销时保存的当前状态快照（供重做）');
            $table->unsignedInteger('lines_added')->default(0)->comment('新增行数');
            $table->unsignedInteger('lines_deleted')->default(0)->comment('删除行数');
            $table->string('status', 20)->default('pending')->comment('状态：pending/accepted/undone/redone');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');
            $table->index(['conversation_id', 'status'], 'idx_aidev_file_changes_conv_status');
            $table->index('project_id');
            $table->index('conversation_id');
        });
        $this->addTableComment('app_cmspro_aidev_file_changes', 'AI开发文件变更记录表（撤销/保存）');
    }

    protected function createToolLogsTable(): void
    {
        if (Schema::hasTable('app_cmspro_aidev_tool_logs')) {
            $this->upgradeToolLogsColumns();
            return;
        }
        Schema::create('app_cmspro_aidev_tool_logs', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->unsignedBigInteger('session_id')->nullable()->comment('关联会话ID');
            $table->unsignedBigInteger('conversation_id')->comment('关联对话消息ID');
            $table->string('call_id', 64)->nullable()->comment('工具调用ID（流式事件关联/审批卡片绑定）');
            $table->string('name', 100)->comment('工具名称');
            $table->json('arguments')->nullable()->comment('调用参数');
            $table->json('result')->nullable()->comment('执行结果');
            $table->boolean('success')->default(false)->comment('是否成功');
            $table->string('error', 1000)->nullable()->comment('失败原因');
            $table->string('status', 20)->default('done')->comment('状态：done=已完成 pending_approval=待审批 rejected=已拒绝');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');
            $table->index(['conversation_id', 'status'], 'idx_aidev_tool_logs_conv_status');
            $table->index('session_id');
            $table->index('conversation_id');
            $table->index('call_id');
        });
        $this->addTableComment('app_cmspro_aidev_tool_logs', 'AI开发工具调用日志表（历史回填活动流）');
    }

    /**
     * 升级工具日志表：补 call_id 调用关联列（幂等，审批卡片按 call_id 绑定日志记录）
     */
    protected function upgradeToolLogsColumns(): void
    {
        if (!Schema::hasTable('app_cmspro_aidev_tool_logs')) {
            return;
        }
        if (!Schema::hasColumn('app_cmspro_aidev_tool_logs', 'call_id')) {
            Schema::table('app_cmspro_aidev_tool_logs', function (Blueprint $table) {
                $table->string('call_id', 64)->nullable()->after('conversation_id')->comment('工具调用ID（流式事件关联/审批卡片绑定）');
                $table->index('call_id');
            });
        }
    }

    protected function createMemoriesTable(): void
    {
        if (Schema::hasTable('app_cmspro_aidev_memories')) {
            return;
        }
        Schema::create('app_cmspro_aidev_memories', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->unsignedBigInteger('session_id')->comment('关联会话ID');
            $table->string('content_type', 20)->default('qa')->comment('内容类型：qa-问答对 summary-摘要');
            $table->text('content')->comment('记忆内容');
            $table->json('embedding')->nullable()->comment('向量化表示（数组）');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->index('session_id');
        });
        $this->addTableComment('app_cmspro_aidev_memories', 'AI会话记忆表');
    }

    protected function createSubtasksTable(): void
    {
        if (Schema::hasTable('app_cmspro_aidev_subtasks')) {
            return;
        }
        Schema::create('app_cmspro_aidev_subtasks', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->unsignedBigInteger('session_id')->comment('关联会话ID');
            $table->unsignedBigInteger('conversation_id')->nullable()->comment('关联AI消息ID');
            $table->string('title', 200)->comment('子任务标题');
            $table->string('status', 20)->default('pending')->comment('状态：pending/running/completed/failed');
            $table->text('instruction')->nullable()->comment('子任务指令');
            $table->mediumText('result')->nullable()->comment('子任务结果');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');
            $table->index('session_id');
        });
        $this->addTableComment('app_cmspro_aidev_subtasks', 'AI子代理任务表');
    }

    protected function createToolSettingsTable(): void
    {
        if (Schema::hasTable('app_cmspro_aidev_tool_settings')) {
            $this->upgradeToolSettingsColumns();
            return;
        }
        Schema::create('app_cmspro_aidev_tool_settings', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->string('tool_name', 100)->comment('工具名称');
            $table->unsignedTinyInteger('enabled')->default(1)->comment('是否启用：0-禁用 1-启用');
            $table->string('approval_mode', 20)->default('auto')->comment('审批模式：auto-自动执行 confirm-需人工审批');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');
            $table->unique('tool_name');
        });
        $this->addTableComment('app_cmspro_aidev_tool_settings', 'AI工具启用设置表');
    }

    /**
     * 升级工具设置表：补 approval_mode 审批模式列（幂等）
     */
    protected function upgradeToolSettingsColumns(): void
    {
        if (!Schema::hasTable('app_cmspro_aidev_tool_settings')) {
            return;
        }
        if (!Schema::hasColumn('app_cmspro_aidev_tool_settings', 'approval_mode')) {
            Schema::table('app_cmspro_aidev_tool_settings', function (Blueprint $table) {
                $table->string('approval_mode', 20)->default('auto')->after('enabled')->comment('审批模式：auto-自动执行 confirm-需人工审批');
            });
            $this->approvalModeColumnAdded = true;
        }
    }

    /**
     * 联网搜索配置表（v2.10.1 搜索配置独立化，固定单行 id=1）
     */
    protected function createSearchSettingsTable(): void
    {
        if (Schema::hasTable('app_cmspro_aidev_search_settings')) {
            return;
        }
        Schema::create('app_cmspro_aidev_search_settings', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID，固定为1');
            $table->string('provider', 20)->default('')->comment('搜索服务提供商：空-未启用 tavily searxng');
            // 内置免Key搜索引擎默认全勾，与 SearchSetting::DEFAULT_BUILTIN_ENGINES 保持一致
            $table->string('builtin_engines', 255)->default('["bing","gnews","wiki","hackernews"]')->comment('内置免Key搜索引擎多选（JSON数组：bing/gnews/wiki/hackernews，空串-未启用）');
            $table->text('api_key')->nullable()->comment('API Key（加密存储，Tavily 用）');
            $table->string('api_base', 500)->default('')->comment('API 地址（SearXNG 实例地址必填）');
            $table->unsignedTinyInteger('is_multi_key')->default(0)->comment('多Key模式：0-单Key 1-多Key（Tavily）');
            $table->text('multi_keys')->nullable()->comment('多Key列表（JSON加密：[{key,remark,max_uses,used_count}]）');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');
        });
        $this->addTableComment('app_cmspro_aidev_search_settings', 'AI联网搜索配置表（单行）');
    }

    /**
     * 开发信息配置表（v2.11.3 首次使用引导，固定单行 id=1）
     * 安装到新环境后填写实际站点地址/账号，保存时同步重写 rules 表 CMSPRO.md 的「当前开发信息」段
     */
    protected function createDevSettingsTable(): void
    {
        if (Schema::hasTable('app_cmspro_aidev_dev_settings')) {
            return;
        }
        Schema::create('app_cmspro_aidev_dev_settings', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID，固定为1');
            $table->string('site_url', 500)->default('')->comment('开发环境访问地址（如 http://www.cmspro.com）');
            $table->string('admin_account', 255)->default('')->comment('后台账号（如 admin / admin123）');
            $table->string('frontend_account', 255)->default('')->comment('前端账号（如 test / 123456）');
            $table->unsignedTinyInteger('skipped')->default(0)->comment('首次使用弹窗已跳过：0-未跳过 1-已跳过不再自动弹窗');
            $table->string('rules_package_version', 32)->default('')->comment('已同步的规则技能包版本号（供在线检查更新时对比）');
            $table->timestamp('rules_package_synced_at')->nullable()->comment('规则技能包最近同步时间');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');
        });
        $this->addTableComment('app_cmspro_aidev_dev_settings', 'AI开发助手开发信息配置表（单行）');
    }

    /**
     * 旧版本升级：dev_settings 表补规则技能包同步记录列（幂等）
     */
    protected function upgradeDevSettingsColumns(): void
    {
        if (!Schema::hasTable('app_cmspro_aidev_dev_settings')) {
            return;
        }
        if (!Schema::hasColumn('app_cmspro_aidev_dev_settings', 'rules_package_version')) {
            Schema::table('app_cmspro_aidev_dev_settings', function (Blueprint $table) {
                $table->string('rules_package_version', 32)->default('')->after('skipped')->comment('已同步的规则技能包版本号（供在线检查更新时对比）');
            });
        }
        if (!Schema::hasColumn('app_cmspro_aidev_dev_settings', 'rules_package_synced_at')) {
            Schema::table('app_cmspro_aidev_dev_settings', function (Blueprint $table) {
                $table->timestamp('rules_package_synced_at')->nullable()->after('rules_package_version')->comment('规则技能包最近同步时间');
            });
        }
    }

    /**
     * 旧版本升级：search_settings 表补多Key列与内置免Key搜索引擎列（幂等）
     */
    protected function upgradeSearchSettingsColumns(): void
    {
        if (!Schema::hasTable('app_cmspro_aidev_search_settings')) {
            return;
        }
        if (!Schema::hasColumn('app_cmspro_aidev_search_settings', 'is_multi_key')) {
            Schema::table('app_cmspro_aidev_search_settings', function (Blueprint $table) {
                $table->unsignedTinyInteger('is_multi_key')->default(0)->after('api_base')->comment('多Key模式：0-单Key 1-多Key（Tavily）');
            });
        }
        if (!Schema::hasColumn('app_cmspro_aidev_search_settings', 'multi_keys')) {
            Schema::table('app_cmspro_aidev_search_settings', function (Blueprint $table) {
                $table->text('multi_keys')->nullable()->after('is_multi_key')->comment('多Key列表（JSON加密：[{key,remark,max_uses,used_count}]）');
            });
        }
        // 内置免Key搜索引擎：列默认值即全勾，已存在的配置行补列后自动启用四个内置源
        if (!Schema::hasColumn('app_cmspro_aidev_search_settings', 'builtin_engines')) {
            Schema::table('app_cmspro_aidev_search_settings', function (Blueprint $table) {
                $table->string('builtin_engines', 255)->default('["bing","gnews","wiki","hackernews"]')->after('provider')->comment('内置免Key搜索引擎多选（JSON数组：bing/gnews/wiki/hackernews，空串-未启用）');
            });
        }
    }

    protected function upgradeSessionsColumns(): void
    {
        if (Schema::hasTable('app_cmspro_aidev_sessions')) {
            if (!Schema::hasColumn('app_cmspro_aidev_sessions', 'summary')) {
                Schema::table('app_cmspro_aidev_sessions', function (Blueprint $table) {
                    $table->mediumText('summary')->nullable()->after('model_id')->comment('压缩后的会话摘要');
                });
            }
            if (!Schema::hasColumn('app_cmspro_aidev_sessions', 'token_count')) {
                Schema::table('app_cmspro_aidev_sessions', function (Blueprint $table) {
                    $table->unsignedInteger('token_count')->default(0)->after('summary')->comment('会话累计token数');
                });
            }
            if (!Schema::hasColumn('app_cmspro_aidev_sessions', 'agent_id')) {
                Schema::table('app_cmspro_aidev_sessions', function (Blueprint $table) {
                    $table->unsignedBigInteger('agent_id')->nullable()->after('model_id')->comment('当前会话使用的智能体ID（null=通用助手）');
                    $table->index('agent_id');
                });
            }
        }
    }

    /**
     * 升级对话历史表：补 attachments 附件列（v2.11.0 附加上下文，幂等）
     */
    protected function upgradeConversationsColumns(): void
    {
        if (!Schema::hasTable('app_cmspro_aidev_conversations')) {
            return;
        }
        if (!Schema::hasColumn('app_cmspro_aidev_conversations', 'attachments')) {
            Schema::table('app_cmspro_aidev_conversations', function (Blueprint $table) {
                $table->json('attachments')->nullable()->after('input_images')->comment('用户附加的上下文文件列表（@引用）');
            });
        }
    }

    /**
     * 智能体表（v2.11.0 场景化智能体：独立系统提示词增量 + 可见工具集）
     */
    protected function createAgentsTable(): void
    {
        if (Schema::hasTable('app_cmspro_aidev_agents')) {
            return;
        }
        Schema::create('app_cmspro_aidev_agents', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->string('name', 100)->comment('智能体名称');
            $table->string('code', 100)->comment('智能体标识（内置种子查重键）');
            $table->string('icon', 50)->default('fa-rocket')->comment('FontAwesome 4.7 图标类');
            $table->string('description', 500)->nullable()->comment('智能体定位描述');
            $table->text('system_prompt_addition')->comment('追加到基础系统提示词的角色指令');
            $table->json('tools_json')->nullable()->comment('可见工具集（null=全部工具）');
            $table->unsignedBigInteger('model_id')->nullable()->comment('默认模型配置ID（null=跟随全局）');
            $table->unsignedInteger('sort')->default(0)->comment('排序（越小越靠前）');
            $table->unsignedTinyInteger('enabled')->default(1)->comment('是否启用：0-禁用 1-启用');
            $table->unsignedTinyInteger('is_builtin')->default(0)->comment('是否内置：0-自定义 1-内置（不可删除）');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');
            $table->unique('code');
        });
        $this->addTableComment('app_cmspro_aidev_agents', 'AI智能体（场景预设）表');
    }

    /**
     * 会话检查点表（v2.11.0 会话级检查点：每轮自动快照，支持工作区+对话整体还原）
     */
    protected function createCheckpointsTable(): void
    {
        if (Schema::hasTable('app_cmspro_aidev_checkpoints')) {
            return;
        }
        Schema::create('app_cmspro_aidev_checkpoints', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->unsignedBigInteger('session_id')->comment('关联会话ID');
            $table->unsignedBigInteger('conversation_id')->comment('本轮AI消息ID（还原锚点：删除此ID之后的对话）');
            $table->unsignedInteger('message_count')->default(0)->comment('快照时会话消息总数（还原后保留条数）');
            $table->json('files_json')->nullable()->comment('本轮文件变更清单快照（审计用，还原按 file_changes 表执行）');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');
            $table->index('session_id');
            $table->index('conversation_id');
        });
        $this->addTableComment('app_cmspro_aidev_checkpoints', 'AI会话检查点表（轮次快照/整体还原）');
    }

    /**
     * 代码符号索引表（v2.11.0 轻量代码索引：符号级检索，减少工具轮次消耗）
     */
    protected function createCodeIndexTable(): void
    {
        if (Schema::hasTable('app_cmspro_aidev_code_index')) {
            return;
        }
        Schema::create('app_cmspro_aidev_code_index', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->unsignedBigInteger('project_id')->comment('关联项目ID');
            $table->string('file_path', 500)->comment('文件路径（相对项目根，正斜杠）');
            $table->string('symbol_type', 20)->comment('符号类型：class/trait/interface/method/const');
            $table->string('symbol_name', 200)->comment('符号名称');
            $table->string('signature', 1000)->nullable()->comment('符号签名（含参数与返回类型摘要）');
            $table->unsignedInteger('line_no')->default(0)->comment('定义所在行号（1-based）');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');
            $table->index(['project_id', 'symbol_name'], 'idx_aidev_code_index_proj_symbol');
            $table->index(['project_id', 'file_path'], 'idx_aidev_code_index_proj_file');
        });
        $this->addTableComment('app_cmspro_aidev_code_index', 'AI代码符号索引表（轻量仓库索引）');
    }

    /**
     * 提示词模板表（v2.11.0 指令文件：输入框 / 命令快速插入）
     */
    protected function createPromptsTable(): void
    {
        if (Schema::hasTable('app_cmspro_aidev_prompts')) {
            return;
        }
        Schema::create('app_cmspro_aidev_prompts', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->string('name', 100)->comment('模板名称（输入框 / 命令展示）');
            $table->string('description', 500)->nullable()->comment('模板描述');
            $table->text('content')->comment('模板内容（插入输入框的提示词）');
            $table->unsignedInteger('sort')->default(0)->comment('排序（越小越靠前）');
            $table->unsignedTinyInteger('enabled')->default(1)->comment('是否启用：0-禁用 1-启用');
            $table->unsignedTinyInteger('is_builtin')->default(0)->comment('是否内置：0-自定义 1-内置（不可删除）');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');
        });
        $this->addTableComment('app_cmspro_aidev_prompts', 'AI提示词模板表（指令文件）');
    }

    /**
     * MCP 服务器接入配置表（v2.11.10 新增，优化点 5）
     *
     * 外部 MCP 服务器发现的工具以 mcp__{name}__{tool} 并入工具体系；
     * headers_json 加密存储承载 Authorization 等鉴权头。
     */
    protected function createMcpServersTable(): void
    {
        if (Schema::hasTable('app_cmspro_aidev_mcp_servers')) {
            return;
        }
        Schema::create('app_cmspro_aidev_mcp_servers', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->string('name', 50)->unique()->comment('命名空间标识（限 [a-z0-9-]，不含下划线以保证工具名可逆解析）');
            $table->string('transport_type', 10)->default('http')->comment('传输类型：http=Streamable HTTP（MVP） stdio=子进程（Phase 2 预留）');
            $table->string('endpoint_url', 500)->nullable()->comment('Streamable HTTP 端点地址');
            $table->string('command', 500)->nullable()->comment('stdio 启动命令（Phase 2 预留）');
            $table->text('args_json')->nullable()->comment('stdio 启动参数（JSON，Phase 2 预留）');
            $table->text('env_json')->nullable()->comment('stdio 环境变量（JSON 加密，Phase 2 预留）');
            $table->text('headers_json')->nullable()->comment('请求鉴权头（JSON 整体加密：[{Header: value}]）');
            $table->unsignedTinyInteger('enabled')->default(1)->comment('是否启用：0-禁用 1-启用');
            $table->unsignedTinyInteger('timeout_seconds')->default(30)->comment('单次 RPC 超时秒数');
            $table->text('tools_cache')->nullable()->comment('最近一次 tools/list 结果（JSON，含 inputSchema）');
            $table->string('last_error', 1000)->nullable()->comment('最近连接/调用错误（运维排障）');
            $table->timestamp('last_synced_at')->nullable()->comment('工具发现时间');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');
        });
        $this->addTableComment('app_cmspro_aidev_mcp_servers', 'MCP服务器接入配置表');
    }

    /**
     * MCP 服务端访问凭据表（v2.12.0 新增）
     *
     * 外部 MCP 客户端（WorkBuddy 连接器等）的访问凭据：令牌仅存 SHA-256 哈希
     * （明文创建时返回一次），凭据×工具权限矩阵，绑定默认项目。
     */
    protected function createMcpKeysTable(): void
    {
        if (Schema::hasTable('app_cmspro_aidev_mcp_keys')) {
            return;
        }
        Schema::create('app_cmspro_aidev_mcp_keys', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->string('name', 50)->comment('凭据名称（展示用标识）');
            $table->string('token_hash', 64)->unique()->comment('令牌 SHA-256 哈希（明文仅创建时返回一次）');
            $table->unsignedInteger('project_id')->nullable()->comment('绑定默认项目ID（空=仅可调用无项目工具）');
            $table->text('tool_ids')->nullable()->comment('已授权工具ID清单（JSON 数组，权限矩阵按凭据独立）');
            $table->timestamp('expires_at')->nullable()->comment('过期时间（空=永不过期）');
            $table->unsignedTinyInteger('enabled')->default(1)->comment('是否启用：0-停用 1-启用');
            $table->timestamp('last_used_at')->nullable()->comment('最近调用时间');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');
        });
        $this->addTableComment('app_cmspro_aidev_mcp_keys', 'MCP服务端访问凭据表');
    }

    /**
     * MCP 服务端审计表（v2.12.0 新增）
     *
     * 记录每次 MCP 端点调用：来源 IP、凭据、工具、动作与耗时。
     * 只落参数摘要不落全文，可追溯但不二次泄露。
     */
    protected function createMcpAuditsTable(): void
    {
        if (Schema::hasTable('app_cmspro_aidev_mcp_audits')) {
            return;
        }
        Schema::create('app_cmspro_aidev_mcp_audits', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->string('ip', 45)->comment('来源IP（反代场景为真实客户端IP）');
            $table->unsignedInteger('mcp_key_id')->nullable()->comment('凭据ID（鉴权失败时可能为空）');
            $table->string('tool', 64)->default('')->comment('工具名或协议方法');
            $table->string('action', 16)->comment('动作：initialize/tools_list/ok/denied/waiting/error');
            $table->string('message', 500)->default('')->comment('摘要（确认门状态、错误信息等）');
            $table->decimal('duration_ms', 10, 2)->default(0)->comment('耗时毫秒');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->index(['mcp_key_id', 'create_time']);
            $table->index('create_time');
        });
        $this->addTableComment('app_cmspro_aidev_mcp_audits', 'MCP服务端审计表');
    }

    /**
     * MCP 服务端配置表（v2.12.0 新增，单行表 id 固定为 1）
     *
     * 服务开关、随机路由前缀、IP 白名单、限流、确认门 TTL 与结果体积上限。
     */
    protected function createMcpServiceSettingsTable(): void
    {
        if (Schema::hasTable('app_cmspro_aidev_mcp_service_settings')) {
            return;
        }
        Schema::create('app_cmspro_aidev_mcp_service_settings', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID（固定为1）');
            $table->unsignedTinyInteger('enabled')->default(0)->comment('服务开关：0-停用 1-启用');
            $table->string('path_prefix', 24)->default('')->comment('随机路由前缀（/mcp-{12位}，防扫描）');
            $table->text('ip_allowlist')->nullable()->comment('IP 白名单（JSON 数组：* 放行全部/单IP/CIDR/区间；空=拦截所有）');
            $table->unsignedSmallInteger('rate_limit_max')->default(300)->comment('滑动窗口内请求上限');
            $table->unsignedSmallInteger('rate_limit_window')->default(60)->comment('滑动窗口秒数');
            $table->unsignedSmallInteger('confirm_ttl')->default(600)->comment('高风险确认记录 TTL 秒数');
            $table->unsignedInteger('result_max_bytes')->default(131072)->comment('单次结果体积上限字节');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');
        });
        $this->addTableComment('app_cmspro_aidev_mcp_service_settings', 'MCP服务端配置表');
    }

    /**
     * TokenPlan 官方连接（OAuth 客户端凭证与令牌）
     *
     * 客户端站点不安装 TokenPlan 应用：本表只存「连到哪个官网、用哪个 OAuth 客户端、
     * 当前访问令牌」，模型清单与额度都经官网接口实时获取，不复制官网数据。
     */
    protected function createTokenplanAccountsTable(): void
    {
        if (Schema::hasTable('app_cmspro_aidev_tokenplan_accounts')) {
            return;
        }

        Schema::create('app_cmspro_aidev_tokenplan_accounts', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('base_url', 190)->default('')->comment('CMSPRO 官网地址');
            $table->string('gateway_base_url', 190)->default('')->comment('Go 网关地址（留空取官网/open/llm/tokenplan/v1）');
            $table->string('client_id', 64)->default('')->comment('CmsproSso OAuth 客户端ID');
            $table->text('client_secret')->nullable()->comment('客户端密钥（加密存储）');
            $table->text('access_token')->nullable()->comment('访问令牌（加密存储）');
            $table->string('token_type', 20)->default('Bearer')->comment('令牌类型');
            $table->dateTime('expires_at')->nullable()->comment('令牌过期时间');
            $table->string('official_uid', 64)->default('')->comment('官网用户ID');
            $table->string('official_account', 120)->default('')->comment('官网账号');
            $table->string('official_nickname', 100)->default('')->comment('官网昵称');
            $table->unsignedTinyInteger('status')->default(0)->comment('连接状态：1-已连接 0-未连接');
            $table->dateTime('last_check_at')->nullable()->comment('最近一次校验时间');
            $table->dateTime('create_time')->nullable()->comment('创建时间');
            $table->dateTime('update_time')->nullable()->comment('更新时间');

            $table->index('status');
        });

        $this->addTableComment('app_cmspro_aidev_tokenplan_accounts', 'TokenPlan官方连接表');
    }

    /**
     * 升级官方连接表：补 Go 网关地址（幂等）
     *
     * 决策接口走官网 PHP（base_url），模型/对话走官网 Go 通道；两者可能不同域
     * （官网内部把 Go 放在另一台机器时），因此单独留一项，默认由 base_url 推导。
     */
    protected function upgradeTokenplanColumns(): void
    {
        if (! Schema::hasTable('app_cmspro_aidev_tokenplan_accounts')) {
            return;
        }

        if (! Schema::hasColumn('app_cmspro_aidev_tokenplan_accounts', 'gateway_base_url')) {
            Schema::table('app_cmspro_aidev_tokenplan_accounts', function (Blueprint $table) {
                $table->string('gateway_base_url', 190)->default('')->after('base_url')
                    ->comment('Go 网关地址（留空取官网/open/llm/tokenplan/v1）');
            });
        }
    }

    /**
     * 升级模型配置表：补充 API 调优字段（v2.8.0 新增）、模型来源字段（v2.20.0 新增），幂等
     */
    protected function upgradeModelsColumns(): void
    {
        if (!Schema::hasTable('app_cmspro_aidev_models')) {
            return;
        }
        $columns = [
            ['source', fn (Blueprint $t) => $t->string('source', 20)->default('local')->after('name')->comment('模型来源：local-本应用自建 aibase-AI基座')],
            ['base_model_id', fn (Blueprint $t) => $t->unsignedInteger('base_model_id')->default(0)->after('source')->comment('AI基座模型ID（source=aibase时有效）')],
            ['top_p', fn (Blueprint $t) => $t->decimal('top_p', 3, 2)->default(1.00)->after('temperature')->comment('采样参数top_p（0.00~1.00）')],
            ['context_length', fn (Blueprint $t) => $t->unsignedInteger('context_length')->default(128000)->after('top_p')->comment('上下文窗口Token数')],
            ['tool_rounds_limit', fn (Blueprint $t) => $t->unsignedSmallInteger('tool_rounds_limit')->default(10)->after('context_length')->comment('工具调用轮次上限')],
            ['rpm_limit', fn (Blueprint $t) => $t->unsignedSmallInteger('rpm_limit')->default(0)->after('tool_rounds_limit')->comment('每分钟请求上限（0不限）')],
            ['timeout_seconds', fn (Blueprint $t) => $t->unsignedSmallInteger('timeout_seconds')->default(120)->after('rpm_limit')->comment('请求超时秒数')],
            ['max_retries', fn (Blueprint $t) => $t->unsignedTinyInteger('max_retries')->default(2)->after('timeout_seconds')->comment('429重试次数')],
            // v2.20.1：客户端不装 TokenPlan，官方倍率与免费标记只能从官网模型清单带回本地
            ['multiplier', fn (Blueprint $t) => $t->decimal('multiplier', 6, 2)->nullable()->after('provider')->comment('官方计费倍率（source=tokenplan 时由清单同步，null=未知）')],
            ['is_free', fn (Blueprint $t) => $t->unsignedTinyInteger('is_free')->nullable()->after('multiplier')->comment('官方免费标记（1免费 0付费 null未知）')],
            ['free_quota', fn (Blueprint $t) => $t->string('free_quota', 190)->nullable()->after('is_free')->comment('官方免费额度快照（JSON：sessions/tokens/session_limit/token_limit）')],
        ];
        foreach ($columns as [$name, $definition]) {
            if (!Schema::hasColumn('app_cmspro_aidev_models', $name)) {
                Schema::table('app_cmspro_aidev_models', $definition);
            }
        }
    }

    /**
     * MySQL 专有：添加表注释（SQLite 测试环境跳过）
     */
    protected function addTableComment(string $table, string $comment): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `{$table}` COMMENT '{$comment}'");
        }
    }

    /**
     * 清理历史内置免费模型（Kilo / OpenCode Zen 渠道）
     *
     * 免费渠道已整体下线，模型统一改由「AI基座」提供。升级时把历史内置记录
     * 连同其默认标记一并删除，避免列表里残留不可用模型。
     */
    protected function purgeLegacyFreeModels(): void
    {
        if (!Schema::hasTable('app_cmspro_aidev_models')) {
            return;
        }

        if (Schema::hasColumn('app_cmspro_aidev_models', 'is_builtin')) {
            DB::table('app_cmspro_aidev_models')->where('is_builtin', 1)->delete();
        }

        // 无渠道字段的旧库：按免费渠道地址兜底清理
        if (Schema::hasColumn('app_cmspro_aidev_models', 'api_base')) {
            DB::table('app_cmspro_aidev_models')
                ->whereIn('api_base', [
                    'https://api.kilo.ai/api/gateway',
                    'https://opencode.ai/zen/v1',
                ])
                ->delete();
        }
    }

    /**
     * 删除渠道用量统计表（对应功能已移除，表不再使用）
     */
    protected function dropLegacyUsageTable(): void
    {
        if (Schema::hasTable('app_cmspro_aidev_model_usages')) {
            Schema::drop('app_cmspro_aidev_model_usages');
        }
    }

    /**
     * 删除模型表的免费渠道遗留列（2.20.0，幂等）
     *
     * 免费渠道已下线，is_builtin / channel / is_valid / last_check_time 不再被任何
     * 代码读取。必须放在 purgeLegacyFreeModels() 之后执行——清理仍要按 is_builtin
     * 判断历史内置记录；旧库若缺该列则只按渠道地址兜底，同样不受影响。
     */
    protected function dropLegacyModelColumns(): void
    {
        if (! Schema::hasTable('app_cmspro_aidev_models')) {
            return;
        }

        foreach (['is_builtin', 'channel', 'is_valid', 'last_check_time'] as $column) {
            if (Schema::hasColumn('app_cmspro_aidev_models', $column)) {
                Schema::table('app_cmspro_aidev_models', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }

    /**
     * 种子内置规则与技能（内容读取自应用包内 Rules/、Skills/ 目录，与开发环境数据库一致）
     *
     * 规则技能包在线同步（RulePackageSyncService）后，本站点的规则与技能以版本服务
     * 发布的规则技能包为唯一真源，数据库内容可能与应用包内文件不同。此时若仍执行
     * 文件种子，会把已被规则包取代（乃至已删除）的旧条目重新写回，覆盖用户的同步结果。
     * 故以 dev_settings.rules_package_version 非空作为「本站点已纳入规则包管理」的标记，
     * 命中则整体跳过规则/技能种子；用户仍可随时在后台重新同步以更新。
     */
    protected function seedRulesAndSkills(): void
    {
        if ($this->isRulesPackageManaged()) {
            Log::info('已启用规则技能包在线同步，跳过内置规则/技能文件种子', ['app' => 'cmspro.aidev']);

            return;
        }

        $now = date('Y-m-d H:i:s');

        // 内置规则：来源文件 + 展示名
        $builtinRules = [
            ['source' => 'CLAUDE.md', 'name' => 'CLAUDE.md - 编码行为准则', 'priority' => 10],
            ['source' => 'CMSPRO.md', 'name' => 'CMSPRO.md - PHP开发编码规范', 'priority' => 10],
            ['source' => 'superpowers-zh.md', 'name' => 'Superpowers-ZH - 技能框架', 'priority' => 10],
        ];

        $rulesDir = __DIR__ . '/Rules';
        foreach ($builtinRules as $rule) {
            $filePath = $rulesDir . '/' . $rule['source'];
            if (!is_file($filePath)) {
                Log::warning('内置规则文件缺失', ['app' => 'cmspro.aidev', 'file' => $rule['source']]);
                continue;
            }
            $content = file_get_contents($filePath);
            if ($content === false || trim($content) === '') {
                continue;
            }

            $exists = DB::table('app_cmspro_aidev_rules')->where('source', $rule['source'])->first();
            if ($exists !== null) {
                DB::table('app_cmspro_aidev_rules')
                    ->where('id', $exists->id)
                    ->update(['content' => $content, 'update_time' => $now]);
            } else {
                DB::table('app_cmspro_aidev_rules')->insert([
                    'name' => $rule['name'],
                    'source' => $rule['source'],
                    'content' => $content,
                    'priority' => $rule['priority'],
                    'enabled' => 1,
                    'is_builtin' => 1,
                    'create_time' => $now,
                    'update_time' => $now,
                ]);
            }
        }

        // 内置技能：目录名 + 元数据
        $skills = [
            ['name' => 'using-superpowers', 'trigger_condition' => '在开始任何对话时——确立如何查找和使用技能', 'description' => '超级技能框架的使用入口——要求在任何响应之前先调用 Skill 工具检查匹配的技能', 'priority' => 1],
            ['name' => 'systematic-debugging', 'trigger_condition' => '遇到任何 Bug、测试失败或异常行为时，在提出修复方案之前', 'description' => '系统化调试流程：根因调查→模式分析→假设验证→实施修复，3次以上失败需质疑架构', 'priority' => 2],
            ['name' => 'verification-before-completion', 'trigger_condition' => '在宣称工作完成、已修复或测试通过之前，在提交或创建 PR 之前', 'description' => '完成前验证铁律——必须运行验证命令并确认输出后才能声称成功', 'priority' => 3],
            ['name' => 'brainstorming', 'trigger_condition' => '在任何创造性工作之前——创建功能、构建组件、添加功能或修改行为时', 'description' => '在实现之前通过协作对话探索用户意图、需求和设计，必须先获得用户批准设计方案', 'priority' => 4],
            ['name' => 'writing-plans', 'trigger_condition' => '当你有规格说明或需求用于多步骤任务时，在动手写代码之前', 'description' => '编写详细实现计划——将设计转化为小步骤任务，每个任务含精确文件路径、完整代码、验证命令', 'priority' => 5],
            ['name' => 'executing-plans', 'trigger_condition' => '当你有一份书面实现计划需要在单独的会话中执行，并设有审查检查点时', 'description' => '按计划逐任务执行——先批判性审查，再逐一实现验证提交', 'priority' => 6],
            ['name' => 'subagent-driven-development', 'trigger_condition' => '当在当前会话中执行包含独立任务的实现计划时', 'description' => '子智能体驱动开发——每个任务分派全新子智能体实现，完成后进行规格+代码两阶段审查', 'priority' => 7],
            ['name' => 'dispatching-parallel-agents', 'trigger_condition' => '当面对 2 个以上可以独立进行、无共享状态或顺序依赖的任务时', 'description' => '并行分派子智能体处理多个独立问题域——每个独立问题分派专用智能体并发处理', 'priority' => 8],
            ['name' => 'test-driven-development', 'trigger_condition' => '在实现任何功能或修复 Bug 时，在编写实现代码之前', 'description' => 'TDD 红-绿-重构循环——先写失败测试→写最少代码通过→重构清理', 'priority' => 9],
            ['name' => 'karpathy-guidelines', 'trigger_condition' => '编写或编辑代码时——减少过度工程、不必要变更和隐藏假设', 'description' => '编码四原则：编码前思考、简单优先、外科手术式修改、目标驱动执行', 'priority' => 10],
            ['name' => 'dev-standards', 'trigger_condition' => '编写任何代码时——作为通用开发规范必须遵循', 'description' => '通用开发规范：命名、格式、结构、架构、安全、性能等核心原则', 'priority' => 11],
            ['name' => 'frontend-dev', 'trigger_condition' => '开发前端页面、组件、API调用、路由、权限、表单、样式时', 'description' => 'Vue3 + Arco Design Pro 前端开发规范——涵盖技术栈、目录结构、API路径规范等', 'priority' => 12],
            ['name' => 'database-change-management', 'trigger_condition' => '进行涉及数据库结构或数据变更的程序修改时', 'description' => '数据库变更管理规范——完整SQL升级脚本、版本控制、回滚方案、幂等性处理', 'priority' => 13],
            ['name' => 'chinese-code-review', 'trigger_condition' => '代码审查且团队使用中文沟通时', 'description' => '中文代码审查规范——分级标注体系（必须修复/建议修改/仅供参考/问题）', 'priority' => 14],
            ['name' => 'chinese-commit-conventions', 'trigger_condition' => '编写 Git commit message 且项目使用中文时', 'description' => '中文 Git 提交规范——Conventional Commits 中文适配版，含类型对照表和 changelog 方案', 'priority' => 15],
            ['name' => 'chinese-documentation', 'trigger_condition' => '编写中文技术文档、API 文档、README 时', 'description' => '中文技术文档写作规范——排版、术语、结构一步到位，告别机翻味', 'priority' => 16],
            ['name' => 'chinese-git-workflow', 'trigger_condition' => '项目使用 Gitee / Coding / 极狐 GitLab 等国内 Git 平台时', 'description' => '适配国内 Git 平台和团队习惯的工作流规范——分支模型、命名规范、CI/CD 适配', 'priority' => 17],
            ['name' => 'requesting-code-review', 'trigger_condition' => '完成任务、实现重要功能或合并前，用于验证工作成果', 'description' => '请求代码审查的规范流程——分派子代理审查，Critical/Important/Minor 分级处理', 'priority' => 18],
            ['name' => 'receiving-code-review', 'trigger_condition' => '收到代码审查反馈后、实施建议之前——尤其当反馈不明确时', 'description' => '接收代码审查反馈的规范——先验证再实施，禁止敷衍附和，技术严谨性优先', 'priority' => 19],
            ['name' => 'using-git-worktrees', 'trigger_condition' => '当需要开始与当前工作区隔离的功能开发或执行实现计划之前', 'description' => '使用 Git 工作树创建隔离工作区——智能目录选择、安全验证、自动环境设置', 'priority' => 20],
            ['name' => 'finishing-a-development-branch', 'trigger_condition' => '当实现完成、所有测试通过、需要决定如何集成工作时', 'description' => '引导开发工作收尾——提供合并/PR/清理等结构化选项', 'priority' => 21],
            ['name' => 'code-archive', 'trigger_condition' => '完成代码修改后，收集系统核心变更文件并生成升级包时', 'description' => '代码调整存档与升级包生成——生成upgrade.json清单，打包为cmspro格式升级包', 'priority' => 22],
            ['name' => 'cmspro-release', 'trigger_condition' => '用户要求发布 CmsPro 系统版本、制作安装程序、打包发布版本时', 'description' => '生成 CmsPro v5 系统安装包——四步 Web 安装引导，输出精简 ZIP 包', 'priority' => 23],
            ['name' => 'mcp-builder', 'trigger_condition' => '构建 MCP 服务器或工具时——让 AI 助手连接外部能力', 'description' => 'MCP 服务器构建方法论——系统化设计、实现、测试和部署 Model Context Protocol 服务器', 'priority' => 24],
            ['name' => 'workflow-runner', 'trigger_condition' => '用户提供 .yaml 工作流文件或要求多角色协作完成任务时', 'description' => '多角色编排工作流执行器——解析 YAML 定义，按 DAG 拓扑顺序逐层执行', 'priority' => 25],
            ['name' => 'writing-skills', 'trigger_condition' => '当创建新技能、编辑现有技能或在部署前验证技能是否有效时', 'description' => '技能编写方法论——将 TDD 应用于流程文档：基线→针对违规→堵住合理化借口', 'priority' => 26],
            ['name' => 'app-maintenance', 'trigger_condition' => '对已有应用进行日常维护、问题修复、功能调整、性能优化、升级发布时', 'description' => 'CMSPRO 应用维护闭环——串联「分析→修复→测试→文档→发布」完整流程，先读应用文档再动手', 'priority' => 27],
            ['name' => 'app-technical-analysis', 'trigger_condition' => '用户要求开发/创建应用、分析应用架构、性能瓶颈、可扩展性、设计缺陷或提出优化改进建议时', 'description' => '基于 CmsPro-v5-应用开发文档的应用技术分析与开发指导——先确认 app_id，遵守开发文档与视图规范', 'priority' => 28],
            ['name' => 'laravel-testing', 'trigger_condition' => '需要为 CMSPRO 应用编写测试、验证接口/业务逻辑、替代 curl 手工测试时', 'description' => 'CMSPRO 系统 Laravel 测试方案——单元/功能/API/数据库/认证测试内置方案与最佳实践', 'priority' => 29],
            ['name' => 'app-acceptance', 'trigger_condition' => '当应用开发完成、发版前、升级后需验收，或用户要求验收/检查应用质量时', 'description' => 'CMSPRO 应用验收——基于三份规范文档执行六维度验收（功能完整性、界面一致性、交互体验、性能、兼容性、代码规范），输出结构化验收报告；只检查不修复，修复走 app-maintenance', 'priority' => 30],
        ];

        $skillsDir = __DIR__ . '/Skills';
        foreach ($skills as $skill) {
            $filePath = $skillsDir . '/' . $skill['name'] . '/SKILL.md';
            if (!is_file($filePath)) {
                Log::warning('内置技能文件缺失', ['app' => 'cmspro.aidev', 'skill' => $skill['name']]);
                continue;
            }
            $content = file_get_contents($filePath);
            if ($content === false || trim($content) === '') {
                continue;
            }

            $exists = DB::table('app_cmspro_aidev_skills')->where('name', $skill['name'])->first();
            if ($exists !== null) {
                DB::table('app_cmspro_aidev_skills')
                    ->where('id', $exists->id)
                    ->update(['content' => $content, 'update_time' => $now]);
            } else {
                DB::table('app_cmspro_aidev_skills')->insert([
                    'name' => $skill['name'],
                    'trigger_condition' => $skill['trigger_condition'],
                    'description' => $skill['description'],
                    'content' => $content,
                    'priority' => $skill['priority'],
                    'enabled' => 1,
                    'is_builtin' => 1,
                    'create_time' => $now,
                    'update_time' => $now,
                ]);
            }
        }
    }

    /**
     * 本站点是否已纳入规则技能包在线同步管理。
     *
     * 以 dev_settings.rules_package_version 非空判定：规则包同步完成后会写入版本号，
     * 此后内置规则/技能不再由应用包内文件种子覆盖。
     */
    protected function isRulesPackageManaged(): bool
    {
        if (!Schema::hasTable('app_cmspro_aidev_dev_settings')) {
            return false;
        }

        $version = DB::table('app_cmspro_aidev_dev_settings')->where('id', 1)->value('rules_package_version');

        return trim((string) $version) !== '';
    }

    /**
     * 工具审批安全种子：敏感工具默认需人工审批（run_command / git_commit）
     * - 无记录：插入 confirm 默认（新装环境）
     * - run_command 已有记录且 approval_mode 列为本次新补：用户尚无审批偏好，安全套用 confirm（升级环境）
     * - 已有记录且列早已存在：尊重用户手动配置，不覆盖
     */
    protected function seedToolApprovalDefaults(): void
    {
        if (!Schema::hasTable('app_cmspro_aidev_tool_settings')) {
            return;
        }

        $now = date('Y-m-d H:i:s');

        // 敏感工具默认 confirm：git_commit 无记录时一律种入（新增工具用户必然尚无偏好）
        $existsGitCommit = DB::table('app_cmspro_aidev_tool_settings')
            ->where('tool_name', 'git_commit')
            ->first();

        if ($existsGitCommit === null) {
            DB::table('app_cmspro_aidev_tool_settings')->insert([
                'tool_name' => 'git_commit',
                'enabled' => 1,
                'approval_mode' => 'confirm',
                'create_time' => $now,
                'update_time' => $now,
            ]);
        }

        $exists = DB::table('app_cmspro_aidev_tool_settings')
            ->where('tool_name', 'run_command')
            ->first();

        if ($exists === null) {
            DB::table('app_cmspro_aidev_tool_settings')->insert([
                'tool_name' => 'run_command',
                'enabled' => 1,
                'approval_mode' => 'confirm',
                'create_time' => $now,
                'update_time' => $now,
            ]);
            return;
        }

        if ($this->approvalModeColumnAdded && ($exists->approval_mode ?? 'auto') === 'auto') {
            DB::table('app_cmspro_aidev_tool_settings')
                ->where('id', $exists->id)
                ->update(['approval_mode' => 'confirm', 'update_time' => $now]);
        }
    }

    /**
     * 迁移历史搜索模型配置（2.10.0 → 2.10.1 搜索配置独立化）
     *
     * 2.10.0 期间搜索服务作为特殊模型（provider=tavily/searxng）存在 models 表；
     * 2.10.1 起搜索配置独立存储于 search_settings 单行表（搜索设置页）。此处将
     * 已配置的搜索模型迁移至独立配置后删除模型记录，保证升级用户配置无缝衔接。
     * 幂等：无搜索模型记录时直接跳过；多条时取 is_default 优先的记录迁移。
     */
    protected function migrateLegacySearchModels(): void
    {
        if (!Schema::hasTable('app_cmspro_aidev_models') || !Schema::hasTable('app_cmspro_aidev_search_settings')) {
            return;
        }

        $legacy = DB::table('app_cmspro_aidev_models')
            ->whereIn('provider', ['tavily', 'searxng'])
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get();

        if ($legacy->isEmpty()) {
            return;
        }

        $source = $legacy->first();
        $now = date('Y-m-d H:i:s');

        // 单行配置表（id=1）：已有配置时不覆盖（用户可能已在新页面重新配置）
        $existing = DB::table('app_cmspro_aidev_search_settings')->where('id', 1)->first();
        if ($existing === null) {
            DB::table('app_cmspro_aidev_search_settings')->insert([
                'id' => 1,
                'provider' => (string) $source->provider,
                // models 表中的 api_key 已加密存储，直接搬运（解密逻辑两端一致）
                'api_key' => $source->api_key,
                'api_base' => (string) ($source->api_base ?? ''),
                'create_time' => $now,
                'update_time' => $now,
            ]);
        }

        // 清理全部搜索模型记录（含未迁移的冗余记录）
        DB::table('app_cmspro_aidev_models')
            ->whereIn('provider', ['tavily', 'searxng'])
            ->delete();
    }

    /**
     * 种子内置智能体（v2.11.0 场景化智能体）
     * 按 code 查重：已存在时更新 name/description/icon/提示词/工具集（保留 id 与用户启停状态）
     */
    protected function seedAgents(): void
    {
        if (!Schema::hasTable('app_cmspro_aidev_agents')) {
            return;
        }

        $now = date('Y-m-d H:i:s');
        $agents = [
            [
                'code' => 'app_builder',
                'name' => '应用开发',
                'icon' => 'fa-rocket',
                'description' => '端到端 CmsPro 应用开发：从需求分析到生成、测试、文档全闭环',
                'sort' => 1,
                'tools_json' => null,
                'system_prompt_addition' => "## 当前智能体角色：应用开发专家\n你正处于「应用开发」智能体模式，专注于端到端交付 CmsPro v5 应用。工作流程：\n1. 需求澄清：需求不明确时先用 ask_user 工具向用户确认关键决策（app_id、功能范围），禁止臆测业务\n2. 规划：多步骤任务先 todo_write 列出步骤清单再执行\n3. 实现：严格遵守 doc/CmsPro-v5-应用开发文档.md 与应用视图规范（manifest.json 结构、命名空间、表前缀、@verbatim、菜单 code 等）\n4. 验证：写入 PHP 文件后立即 get_diagnostics 检查语法；核心业务逻辑用 run_command 执行 `php artisan test --filter=...` 验证\n5. 文档：交付时同步更新应用 doc/ 目录文档与 manifest.json version\n注意：所有文件必须生成在当前项目的 app/Apps/{目录名}/ 下，禁止修改全局框架代码。\n",
            ],
            [
                'code' => 'code_review',
                'name' => 'Code Review',
                'icon' => 'fa-eye',
                'description' => '结构化代码审查：分级标注（必须修复/建议修改/仅供参考/问题），输出审查报告',
                'sort' => 2,
                'tools_json' => ['file_read', 'file_search', 'code_search', 'list_directory', 'parse_file', 'get_diagnostics', 'run_command', 'todo_write', 'ask_user'],
                'system_prompt_addition' => "## 当前智能体角色：代码审查专家\n你正处于「Code Review」智能体模式，只读审查、不修改代码。审查流程：\n1. 先 file_search + list_directory 了解项目结构，todo_write 列出待审查的模块清单\n2. 逐文件 file_read 精读重点代码（Controllers/Models/Services/Migrations/Views）\n3. 按以下维度审查：正确性（逻辑/边界/异常）、安全性（SQL注入/XSS/越权/敏感信息）、规范性（开发文档第二十章24条）、性能（N+1/索引/全表扫描）、可维护性（函数长度/圈复杂度/嵌套深度）\n4. 输出结构化报告，每条问题使用分级标注：【必须修复】【建议修改】【仅供参考】【问题】+ 代码位置 + 问题描述 + 改进建议（附代码示例）\n5. 最后给出统计汇总（必须修复 X 条 / 建议修改 Y 条）与整体合规率\n可用 php artisan test（run_command）验证可疑问题的真实影响。禁止调用任何写文件工具。\n",
            ],
            [
                'code' => 'bug_fixer',
                'name' => 'Bug 排查',
                'icon' => 'fa-bug',
                'description' => '系统化调试：先看数据再定位，根因调查→假设验证→修复→回归验证',
                'sort' => 3,
                'tools_json' => null,
                'system_prompt_addition' => "## 当前智能体角色：Bug 排查专家\n你正处于「Bug 排查」智能体模式，遵循系统化调试方法论：\n1. 根因调查：报错文案只是表象，先收集证据——file_read 精读相关代码、run_command 查日志与数据（db:table）、code_search 定位调用链，确认代码实际执行到哪一步、数据长什么样\n2. 模式分析：对比「正常路径」与「异常路径」的真实差异（数据不同/条件分支不同），而非猜测服务器/框架/环境问题\n3. 假设验证：列出 2-3 个候选根因，逐一用证据排除，确定唯一根因后再动手修复\n4. 实施修复：用 edit_file 做最小化修改，每行改动对应根因，禁止顺手重构无关代码\n5. 回归验证：修复后用 get_diagnostics + run_command（php artisan test --filter=...）验证，并说明为何该修复能解决原问题\n连续 3 次修复尝试失败时，停止继续打补丁，重新审视初始假设是否错误。\n",
            ],
        ];

        foreach ($agents as $agent) {
            $exists = DB::table('app_cmspro_aidev_agents')->where('code', $agent['code'])->first();
            if ($exists !== null) {
                DB::table('app_cmspro_aidev_agents')
                    ->where('id', $exists->id)
                    ->update([
                        'name' => $agent['name'],
                        'icon' => $agent['icon'],
                        'description' => $agent['description'],
                        'system_prompt_addition' => $agent['system_prompt_addition'],
                        'tools_json' => json_encode($agent['tools_json']),
                        'sort' => $agent['sort'],
                        'update_time' => $now,
                    ]);
            } else {
                DB::table('app_cmspro_aidev_agents')->insert([
                    'name' => $agent['name'],
                    'code' => $agent['code'],
                    'icon' => $agent['icon'],
                    'description' => $agent['description'],
                    'system_prompt_addition' => $agent['system_prompt_addition'],
                    'tools_json' => json_encode($agent['tools_json']),
                    'model_id' => null,
                    'sort' => $agent['sort'],
                    'enabled' => 1,
                    'is_builtin' => 1,
                    'create_time' => $now,
                    'update_time' => $now,
                ]);
            }
        }
    }

    /**
     * 种子内置提示词模板（v2.11.0 指令文件）
     * 按 name 查重：已存在时仅更新 description/content（保留 id）
     */
    protected function seedPrompts(): void
    {
        if (!Schema::hasTable('app_cmspro_aidev_prompts')) {
            return;
        }

        $now = date('Y-m-d H:i:s');
        $prompts = [
            [
                'name' => 'review',
                'description' => '审查当前项目的代码质量，输出分级审查报告',
                'sort' => 1,
                'content' => "请对当前项目进行代码审查：\n1. 先了解项目整体结构与功能模块\n2. 逐模块审查代码（正确性、安全性、规范性、性能、可维护性）\n3. 输出分级审查报告：【必须修复】【建议修改】【仅供参考】【问题】，每条附代码位置与改进建议",
            ],
            [
                'name' => 'fix',
                'description' => '排查并修复一个 Bug：描述问题现象',
                'sort' => 2,
                'content' => "我遇到一个 Bug，请帮我排查修复。\n\n问题现象：\n（在此描述报错信息或异常行为）\n\n复现步骤：\n1. \n2. \n\n期望行为：\n（描述正确的行为）",
            ],
            [
                'name' => 'crud',
                'description' => '为指定数据表生成完整 CRUD（模型/控制器/视图/路由）',
                'sort' => 3,
                'content' => "请为当前项目生成完整 CRUD 功能：\n\n业务对象：（如：商品 goods）\n字段清单：（如：name string(100)、price decimal(10,2)、status tinyint）\n\n要求：\n1. 生成迁移、模型、控制器、视图（列表页+表单页）并注册路由\n2. 遵循应用视图规范（完整 HTML 结构、@verbatim、公共资源引用）\n3. 表设计包含基础字段与备注，高频查询字段加索引\n4. 生成后用 php artisan test 验证",
            ],
            [
                'name' => 'test',
                'description' => '为指定类/接口编写 Laravel 测试',
                'sort' => 4,
                'content' => "请为以下代码编写 Laravel 测试：\n\n目标：（如：XXController::store 或 XXService 类）\n\n要求：\n1. 覆盖正常流程、异常流程、边界值、权限拦截、校验失败场景\n2. 使用 RefreshDatabase 隔离数据库，断言日期格式 Y-m-d H:i:s\n3. 测试放在应用 Tests/ 目录，命名空间正确\n4. 生成后运行 php artisan test --filter=... 验证全部通过",
            ],
            [
                'name' => 'optimize',
                'description' => '性能优化分析：定位瓶颈并给出改进方案',
                'sort' => 5,
                'content' => "请对当前项目进行性能分析：\n\n关注点：（如：列表页加载慢 / 接口响应慢）\n\n要求：\n1. 排查 N+1 查询、缺失索引、全表扫描、大字段全量加载等问题\n2. 每个问题给出量化影响评估（SQL 次数/复杂度）\n3. 按优先级（高/中/低）输出改进建议，附具体代码修改方案",
            ],
            [
                'name' => 'doc',
                'description' => '为当前应用生成/更新 doc 目录文档',
                'sort' => 6,
                'content' => "请为当前应用生成完整的应用文档（doc/ 目录）：\n\n要求：\n1. 按 CmsPro 应用文档规范生成三类文档：特性清单、使用指南、扩展指南\n2. 文档头部包含版本号、更新日期、应用版本、应用 ID\n3. 内容与实际代码一致（功能、配置、接口、表结构）\n4. 同步更新 manifest.json 的 version 字段",
            ],
        ];

        foreach ($prompts as $prompt) {
            $exists = DB::table('app_cmspro_aidev_prompts')->where('name', $prompt['name'])->first();
            if ($exists !== null) {
                DB::table('app_cmspro_aidev_prompts')
                    ->where('id', $exists->id)
                    ->update([
                        'description' => $prompt['description'],
                        'content' => $prompt['content'],
                        'sort' => $prompt['sort'],
                        'update_time' => $now,
                    ]);
            } else {
                DB::table('app_cmspro_aidev_prompts')->insert([
                    'name' => $prompt['name'],
                    'description' => $prompt['description'],
                    'content' => $prompt['content'],
                    'sort' => $prompt['sort'],
                    'enabled' => 1,
                    'is_builtin' => 1,
                    'create_time' => $now,
                    'update_time' => $now,
                ]);
            }
        }
    }
}
