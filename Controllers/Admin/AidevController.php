<?php

namespace App\Apps\CmsproAidev\Controllers\Admin;

use App\Apps\CmsproAidev\Services\AidevService;
use Illuminate\Routing\Controller;

class AidevController extends Controller
{
    public function __construct(protected AidevService $aidevService) {}

    public function index()
    {
        // 系统已内置免费模型（Kilo/Zen），无需配置 API 密钥即可使用
        return view('cmspro.aidev::Admin.index');
    }

    public function manage()
    {
        return view('cmspro.aidev::Admin.manage');
    }

    public function models()
    {
        return view('cmspro.aidev::Admin.models');
    }

    public function search()
    {
        return view('cmspro.aidev::Admin.search');
    }

    public function mcp()
    {
        // MCP 功能单页（2.15.1 起）：Tab 区分「提供 MCP 服务 / 对接 MCP 服务」，支持 ?tab=provide|connect 直达
        return view('cmspro.aidev::Admin.mcp');
    }

    public function mcpService()
    {
        // 旧「MCP 服务」页已并入 mcp 单页的「提供 MCP 服务」Tab，重定向兼容旧链接
        return redirect('/admin/cmspro/aidev/mcp?tab=provide');
    }
}
