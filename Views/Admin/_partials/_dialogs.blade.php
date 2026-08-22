<!-- Diff 预览面板 -->
<div class="diff-viewer" id="diffViewer">
    <div class="diff-viewer-header">
        <h4 id="diffTitle" style="margin:0;">代码差异预览</h4>
        <button class="pear-btn pear-btn-sm" onclick="aidev.closeDiffViewer()"><i class="fa fa-times"></i> 关闭</button>
    </div>
    <div class="diff-stats" id="diffStats"></div>
    <div class="diff-viewer-body" id="diffBody"></div>
</div>

<!-- 新建项目弹窗 -->
<div id="newProjectDialog" style="display: none; padding: 0;">
    <form class="layui-form new-project-form" lay-filter="newProjectForm">
        <div class="layui-form-item">
            <label class="layui-form-label">项目名称</label>
            <div class="layui-input-block">
                <input type="text" name="name" required lay-verify="required" placeholder="如：博客应用开发" class="layui-input">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">应用ID</label>
            <div class="layui-input-block">
                <input type="text" name="app_id" required lay-verify="required" placeholder="如：cmspro.blog" class="layui-input">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">描述</label>
            <div class="layui-input-block">
                <textarea name="description" placeholder="应用功能描述" class="layui-textarea"></textarea>
            </div>
        </div>
        <div class="layui-form-item" style="text-align: right; padding-right: 30px;">
            <button class="pear-btn" type="button" onclick="aidev.closeNewProjectDialog()">取消</button>
            <button class="pear-btn pear-btn-primary" lay-submit lay-filter="createProject">创建</button>
        </div>
    </form>
</div>

<!-- 编辑项目弹窗 -->
<div id="editProjectDialog" style="display: none; padding: 0;">
    <form class="layui-form new-project-form" lay-filter="editProjectForm">
        <input type="hidden" name="id">
        <div class="layui-form-item">
            <label class="layui-form-label">项目名称</label>
            <div class="layui-input-block">
                <input type="text" name="name" required lay-verify="required" placeholder="如：博客应用开发" class="layui-input">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">应用ID</label>
            <div class="layui-input-block">
                <input type="text" name="app_id" class="layui-input disabled-input" disabled>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">描述</label>
            <div class="layui-input-block">
                <textarea name="description" placeholder="应用功能描述" class="layui-textarea"></textarea>
            </div>
        </div>
        <div class="layui-form-item form-actions-right">
            <button class="layui-btn layui-btn-primary" type="button" onclick="aidev.closeEditProjectDialog()">取消</button>
            <button class="layui-btn" lay-submit lay-filter="editProject">保存</button>
        </div>
    </form>
</div>

<!-- 导入应用弹窗 -->
<div id="importAppDialog" style="display: none; padding: 0;">
    <div class="import-app-wrap">
        <div class="warning-box">
            <i class="fa fa-exclamation-triangle"></i>
            导入已安装应用后，如通过AI修改代码，将导致本地应用与应用市场版本不一致，后续应用市场更新可能覆盖您的修改。
        </div>
        <div class="layui-form-item" style="margin-bottom: 10px;" lay-filter="importAppForm">
            <div class="layui-input-block" style="margin-left: 0;">
                <input type="text" id="importAppSearch" class="layui-input" placeholder="搜索应用名称..." lay-affix="search" style="height: 32px; font-size: 13px;">
            </div>
        </div>
        <div id="installedAppList" class="installed-app-list">
            <div class="app-list-loading">加载中...</div>
        </div>
    </div>
</div>
