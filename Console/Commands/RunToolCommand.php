<?php

namespace App\Apps\CmsproAidev\Console\Commands;

use App\Apps\CmsproAidev\Models\ToolLog;
use App\Apps\CmsproAidev\Services\FileChangeService;
use App\Apps\CmsproAidev\Services\ToolService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * 后台执行已审批的工具
 *
 * 使用场景：php-cgi 等 FastCGI 环境无 fastcgi_finish_request()，HTTP 请求必须等脚本
 * 结束才能把响应发送给 Web 服务器，长命令（尤其 test 300s）若随请求进程执行会阻塞
 * 直到 fastcgi_read_timeout（约 60s）触发 504。AidevApiController::approveTool() 在此类
 * 环境改为派生本命令的独立后台进程（Windows: start /B / Linux: & 后台），请求立即
 * 返回 executing 受理态，前端照常轮询 /tools/{id}/status。
 *
 * 启动参数（工具名/入参/项目/会话）由 approveTool() 经 Cache（Redis）传递，命令取用后
 * 立即删除，避免命令行参数（ps 可见）或日志泄露敏感内容。
 */
class RunToolCommand extends Command
{
    protected $signature = 'aidev:run-tool {logId : 工具调用日志 ID}';

    protected $description = '后台执行已审批的 AI 工具（由工具审批接口在 php-cgi 环境派生的独立进程调用）';

    /** 启动参数在 Cache 中的键名（与 AidevApiController 约定一致） */
    public const PARAMS_CACHE_KEY = 'aidev:tool:params:%d';

    public function handle(): int
    {
        $logId = (int) $this->argument('logId');

        $log = ToolLog::find($logId);
        if ($log === null) {
            $this->error("工具调用记录 {$logId} 不存在");

            return self::FAILURE;
        }

        // 只处理审批通过待执行的状态，其余（done/rejected）直接跳过，避免重复执行
        if ($log->status !== ToolLog::STATUS_EXECUTING) {
            $this->info("工具调用 {$logId} 当前状态为 {$log->status}，跳过");

            return self::SUCCESS;
        }

        $params = Cache::pull(sprintf(self::PARAMS_CACHE_KEY, $logId));
        if (!is_array($params)) {
            $log->update([
                'status' => ToolLog::STATUS_DONE,
                'success' => false,
                'error' => '审批执行参数缺失或已过期，请重新发起审批',
            ]);
            Log::warning('后台工具执行启动参数缺失', ['log_id' => $logId]);

            $this->error('工具执行启动参数缺失或已过期，已回写失败终态');

            return self::FAILURE;
        }

        Log::info('后台工具执行开始', ['log_id' => $logId, 'tool' => $log->name]);

        $toolService = app(ToolService::class);
        $sessionId = (int) ($params['session_id'] ?? $log->session_id);
        if ($sessionId) {
            $toolService->setSessionId($sessionId);
        }
        $projectId = (int) ($params['project_id'] ?? 0);

        try {
            $result = $toolService->executeTool($log->name, $log->arguments ?? [], $projectId);
        } catch (\Throwable $e) {
            Log::error('后台工具执行异常', [
                'log_id' => $logId,
                'error' => $e->getMessage(),
            ]);
            $result = ['success' => false, 'error' => '执行异常：' . $e->getMessage()];
        }

        // 结果字段存工具返回的完整结构：run_command 等工具的结果位于顶层（output/exit_code 等），
        // 而非 result 键下——若仅取 result['result']，run_command 恒为 null，前端无法展示执行结果
        $log->update([
            'result' => !empty($result['success']) ? $result : null,
            'success' => (bool) ($result['success'] ?? false),
            'error' => empty($result['success']) ? ($result['error'] ?? '执行失败') : null,
            'status' => ToolLog::STATUS_DONE,
        ]);

        // 批准执行的文件写入/删除同步落变更记录（与流式链路 trackToolActivity 同构，激活撤销/保存按钮）
        if (in_array($log->name, ['file_write', 'file_delete'], true)
            && !empty($result['success']) && !empty($result['path'])) {
            try {
                app(FileChangeService::class)->recordChanges($projectId, (int) $log->conversation_id, [[
                    'action' => $log->name === 'file_delete'
                        ? 'delete'
                        : (empty($result['backup']) ? 'create' : 'update'),
                    'path' => $result['path'],
                    'backup' => $result['backup'] ?? null,
                    'lines_added' => (int) ($result['lines_added'] ?? 0),
                    'lines_deleted' => (int) ($result['lines_deleted'] ?? 0),
                ]]);
            } catch (\Throwable $e) {
                Log::error('后台工具执行文件变更记录失败', ['error' => $e->getMessage()]);
            }
        }

        $this->info("工具调用 {$logId} 执行完成");

        return self::SUCCESS;
    }
}