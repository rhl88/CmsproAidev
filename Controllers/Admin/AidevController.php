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
        return view('cmspro.aidev::Admin.mcp');
    }

    public function mcpService()
    {
        return view('cmspro.aidev::Admin.mcp-service');
    }
}
