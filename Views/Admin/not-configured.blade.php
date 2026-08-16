<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>AI开发助手 - 未配置</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        .pear-container.not-configured-page { padding: 15px; }
        .not-configured-card .layui-card-body { text-align: center; padding: 60px 20px; }
        .not-configured-icon { font-size: 48px; color: #c9cdd4; display: block; margin-bottom: 30px; }
        .not-configured-title { color: #5f5f5f; margin-bottom: 15px; font-size: 20px; }
        .not-configured-desc { color: #999; margin-bottom: 30px; }
    </style>
</head>
<body>
<div class="pear-container not-configured-page">
    <div class="layui-card not-configured-card">
        <div class="layui-card-body">
            <i class="fa fa-cog not-configured-icon"></i>
            <h2 class="not-configured-title">AI开发助手尚未配置</h2>
            <p class="not-configured-desc">请先在模型管理中配置模型和 API 密钥</p>
            <a href="{{ url('admin/cmspro/aidev/models') }}" class="layui-btn layui-btn-lg">
                <i class="fa fa-server"></i> 前往模型管理
            </a>
        </div>
    </div>
</div>
</body>
</html>
