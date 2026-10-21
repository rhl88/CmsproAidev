<?php

namespace App\Apps\CmsproAidev\Services;

use App\Apps\CmsproAidev\Models\DevSetting;
use App\Apps\CmsproAidev\Models\Rule;
use App\Apps\CmsproAidev\Models\Skill;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use ZipArchive;

/**
 * 规则技能包在线同步服务。
 *
 * 背景：CMSPRO 规则技能包（docs/规则技能包/）迭代频繁，此前它随开发助手应用包
 * 一起分发，规则一改就得重新发布应用，滞后且成本高。现改为在线拉取：
 * 版本服务（Versionsvr）发布规则技能包 → 开发助手检查最新版 → 下载 → 全量同步本地库。
 * 规则与技能的更新从此与发版解耦。
 *
 * 同步策略（按目录约定，不做逐文件对比）：
 * - 包内 rules/<文件名>.md        → 一条规则，标识取文件名（不含扩展名）
 * - 包内 skills/<目录名>/SKILL.md → 一个技能，标识取目录名，附属文件一并落盘
 * - 清空全部内置项（is_builtin=1）后全量写入，以规则包为唯一真源
 * - 清空前自动备份被删除内容，作为安全网
 * - 环境信息（站点地址/账号）在写入后回填至规则文件的「当前开发信息」段
 */
class RulePackageSyncService
{
    /** 规则包内固定目录名 */
    public const RULES_DIR = 'rules';
    public const SKILLS_DIR = 'skills';

    /** 版本服务公共 API 路径 */
    private const API_LATEST = '/api/versionsvr/assistant-rules/latest';

    /** 技能附属文件落盘根目录（相对应用目录） */
    private const SKILLS_BASE = 'Skills';

    /** 「当前开发信息」段匹配（与 DevSettingApiController 保持一致，兼容 CRLF/LF） */
    private const DEV_SECTION_PATTERN = '/### 当前开发信息\r?\n- 开发环境访问地址：[^\r\n]*\r?\n- 开发环境后台账号：[^\r\n]*\r?\n- 开发环境前端账号：[^\r\n]*/';

    /** 备份目录（相对 storage） */
    private const BACKUP_DIR = 'app_cmspro_aidev/rules_backup';

    /**
     * 从应用包内的源文件恢复内置规则与技能。
     *
     * 应用包自带的 `Rules/`（规则 md）与 `Skills/<名>/SKILL.md`（技能）是内置
     * 内容的**第二份安全网**——它们随应用包分发、不受同步清空影响，与
     * `rules_backup` 快照互为备份。
     *
     * 用途：备份目录被误删、或需要把应用自带内容重新纳入时，可据此重建。
     * 注意：重建出的内置项若不在规则包内，会在下次同步时再次被清空。
     *
     * @param  bool  $includeSkills  是否同时恢复技能（默认含）
     * @return array{rules: int, skills: int}
     */
    public function restoreFromAppPackage(bool $includeSkills = true): array
    {
        $appRoot = base_path('app/Apps/CmsproAidev');
        $rulesDir = $appRoot.'/Rules';
        $skillsDir = $appRoot.'/'.self::SKILLS_BASE;

        $now = date('Y-m-d H:i:s');
        $ruleCount = 0;
        $skillCount = 0;

        DB::transaction(function () use ($rulesDir, $skillsDir, $includeSkills, $now, &$ruleCount, &$skillCount) {
            // 规则：Rules/*.md（内容即文件名对应规则）
            foreach (glob($rulesDir.'/*.md') ?: [] as $file) {
                $source = basename($file);
                if (Rule::where('source', $source)->exists()) {
                    continue;
                }
                $content = (string) file_get_contents($file);
                if (trim($content) === '') {
                    continue;
                }
                Rule::create([
                    'name' => $this->extractTitle($content, $source),
                    'source' => $source,
                    'content' => $content,
                    'priority' => 10,
                    'enabled' => 1,
                    'is_builtin' => 1,
                ]);
                $ruleCount++;
            }

            if (! $includeSkills) {
                return;
            }

            // 技能：Skills/<名>/SKILL.md
            foreach (glob($skillsDir.'/*', GLOB_ONLYDIR) ?: [] as $dir) {
                $skillFile = $dir.'/SKILL.md';
                if (! is_file($skillFile)) {
                    continue;
                }
                $name = basename($dir);
                if (Skill::where('name', $name)->exists()) {
                    continue;
                }
                $content = (string) file_get_contents($skillFile);
                if (trim($content) === '') {
                    continue;
                }
                $meta = $this->parseSkillFrontmatter($content);
                Skill::create([
                    'name' => $name,
                    'trigger_condition' => $meta['description'],
                    'description' => $meta['description'],
                    'content' => $content,
                    'priority' => 50,
                    'enabled' => 1,
                    'is_builtin' => 1,
                ]);
                $skillCount++;
            }
        });

        Log::info('[aidev][rules-sync] 已从应用包源文件恢复内置内容', [
            'rules' => $ruleCount,
            'skills' => $skillCount,
        ]);

        return ['rules' => $ruleCount, 'skills' => $skillCount];
    }

    /**
     * 检查规则技能包更新。
     *
     * @return array{
     *   configured: bool, remote_version: string, local_version: string,
     *   has_update: bool, rule_count: int, skill_count: int,
     *   manifest: array, changelog: string, download_url: string, error: string
     * }
     */
    public function checkUpdate(): array
    {
        $localVersion = (string) DevSetting::fetch()->rules_package_version;

        try {
            $response = $this->httpClient()->get($this->apiUrl(self::API_LATEST));

            if (! $response->successful()) {
                return $this->emptyCheckResult($localVersion, '版本服务返回异常（HTTP '.$response->status().'）');
            }

            $json = $response->json();
            if (($json['code'] ?? -1) !== 0) {
                return $this->emptyCheckResult($localVersion, (string) ($json['message'] ?? '版本服务未返回可用规则技能包'));
            }

            $data = $json['data'] ?? [];
            $remoteVersion = (string) ($data['version'] ?? '');

            return [
                'configured' => true,
                'remote_version' => $remoteVersion,
                'local_version' => $localVersion,
                'has_update' => $remoteVersion !== '' && $this->isNewer($remoteVersion, $localVersion),
                'rule_count' => (int) ($data['rule_count'] ?? 0),
                'skill_count' => (int) ($data['skill_count'] ?? 0),
                'manifest' => [
                    'rules' => (array) ($data['manifest']['rules'] ?? []),
                    'skills' => (array) ($data['manifest']['skills'] ?? []),
                ],
                'changelog' => (string) ($data['changelog'] ?? ''),
                'download_url' => (string) ($data['download_url'] ?? ''),
                'error' => '',
            ];
        } catch (\Throwable $e) {
            Log::warning('[aidev][rules-sync] 检查规则技能包更新失败：'.$e->getMessage());

            return $this->emptyCheckResult($localVersion, '远程版本服务不可用：'.$e->getMessage());
        }
    }

    /**
     * 构造检查更新的空结果（含错误信息）。
     *
     * @return array<string,mixed>
     */
    protected function emptyCheckResult(string $localVersion, string $error): array
    {
        return [
            'configured' => true,
            'remote_version' => '',
            'local_version' => $localVersion,
            'has_update' => false,
            'rule_count' => 0,
            'skill_count' => 0,
            'manifest' => ['rules' => [], 'skills' => []],
            'changelog' => '',
            'download_url' => '',
            'error' => $error,
        ];
    }

    /**
     * 执行同步：下载最新规则技能包并全量对齐本地规则/技能库。
     *
     * @param  string|null  $targetVersion  指定同步的版本号，为空时取最新已发布版本
     * @return array{
     *   version: string, rules: int, skills: int,
     *   backup_path: string, deleted_rules: int, deleted_skills: int
     * }
     *
     * @throws RuntimeException 下载失败、包结构不合法或任一落库步骤失败时
     */
    public function sync(?string $targetVersion = null): array
    {
        $latest = $this->checkUpdate();
        if (empty($latest['configured'])) {
            throw new RuntimeException($latest['error'] ?: '版本服务不可用');
        }
        if ($latest['error'] !== '') {
            throw new RuntimeException($latest['error']);
        }

        $version = $targetVersion !== null && trim($targetVersion) !== ''
            ? trim($targetVersion)
            : $latest['remote_version'];
        if ($version === '') {
            throw new RuntimeException('未获取到可用的规则技能包版本');
        }

        // 1. 下载发布包到临时目录
        $tempDir = storage_path('app_cmspro_aidev/temp');
        if (! File::isDirectory($tempDir)) {
            File::makeDirectory($tempDir, 0755, true);
        }
        $workDir = $tempDir.'/rules_sync_'.uniqid('', true);
        File::makeDirectory($workDir, 0755, true);

        try {
            $zipPath = $workDir.'/package.zip';
            $this->downloadPackage($version, $zipPath);

            // 2. 解包并扫描结构
            $packageDir = $workDir.'/package';
            File::makeDirectory($packageDir, 0755, true);
            $this->extractZip($zipPath, $packageDir);
            $manifest = $this->scanPackage($packageDir);

            if (empty($manifest['rules']) && empty($manifest['skills'])) {
                throw new RuntimeException('规则技能包内既无规则也无技能，已中止同步');
            }

            // 3. 内容体积预检：规则包含数百 KB 的规范文档，超出列容量时提前给出明确提示，
            //    避免落库到一半才报「Data too long」并留下半成品
            $this->assertContentFits($packageDir, $manifest);

            // 4. 清空全部内置项（先备份，备份在事务外——即使后续回滚，备份也保留）
            $backupPath = $this->backupBuiltins();

            // 5. 清空 + 全量写入 + 环境信息回填 + 版本记录，整体置于事务内：
            //    任一步失败即整体回滚，杜绝「已清空但未写回」的半成品状态
            $counts = DB::transaction(function () use ($packageDir, $manifest, $version) {
                [$deletedRules, $deletedSkills] = $this->purgeBuiltins();

                $ruleCount = $this->importRules($packageDir, $manifest['rules']);
                $skillCount = $this->importSkills($packageDir, $manifest['skills']);

                // 全量写入后必须至少写入了一条，否则视为异常（防包结构异常导致清空后无内容）
                if ($ruleCount === 0 && $skillCount === 0) {
                    throw new RuntimeException('规则技能包内容均为空，已回滚以免清空现有规则/技能');
                }

                $this->applyDevInfoToRules();
                DevSetting::recordRulesPackageSync($version);

                return [
                    'deleted_rules' => $deletedRules,
                    'deleted_skills' => $deletedSkills,
                    'rules' => $ruleCount,
                    'skills' => $skillCount,
                ];
            });

            $ruleCount = $counts['rules'];
            $skillCount = $counts['skills'];
            $deletedRules = $counts['deleted_rules'];
            $deletedSkills = $counts['deleted_skills'];

            Log::info('[aidev][rules-sync] 规则技能包同步完成', [
                'version' => $version,
                'rules' => $ruleCount,
                'skills' => $skillCount,
                'deleted_rules' => $deletedRules,
                'deleted_skills' => $deletedSkills,
                'backup' => $backupPath,
            ]);

            return [
                'version' => $version,
                'rules' => $ruleCount,
                'skills' => $skillCount,
                'backup_path' => $backupPath,
                'deleted_rules' => $deletedRules,
                'deleted_skills' => $deletedSkills,
            ];
        } finally {
            File::deleteDirectory($workDir);
        }
    }

    /**
     * 内容体积预检：任一规则/技能内容超出 content 列容量时提前抛出明确错误。
     *
     * @param  array{rules: array<int,string>, skills: array<int,string>}  $manifest
     *
     * @throws RuntimeException 存在超限内容时
     */
    protected function assertContentFits(string $packageDir, array $manifest): void
    {
        $limit = $this->contentColumnLimit();
        if ($limit <= 0) {
            return;
        }

        foreach ($manifest['rules'] as $ruleName) {
            $file = $packageDir.'/'.self::RULES_DIR.'/'.$ruleName.'.md';
            if (is_file($file) && filesize($file) > $limit) {
                throw new RuntimeException(sprintf(
                    '规则文件 %s 体积 %s 超出数据库 content 列容量 %s，请先升级应用以扩容该列',
                    $ruleName.'.md',
                    $this->humanBytes((int) filesize($file)),
                    $this->humanBytes($limit)
                ));
            }
        }

        foreach ($manifest['skills'] as $skillName) {
            $file = $packageDir.'/'.self::SKILLS_DIR.'/'.$skillName.'/SKILL.md';
            if (is_file($file) && filesize($file) > $limit) {
                throw new RuntimeException(sprintf(
                    '技能文件 %s/SKILL.md 体积 %s 超出数据库 content 列容量 %s，请先升级应用以扩容该列',
                    $skillName,
                    $this->humanBytes((int) filesize($file)),
                    $this->humanBytes($limit)
                ));
            }
        }
    }

    /**
     * 读取 content 列的实际容量上限（字节）。
     *
     * MySQL：按列类型取 TEXT 64KB / MEDIUMTEXT 16MB / LONGTEXT 4GB；
     * 其他驱动（SQLite 等）无长度限制，返回 0 表示不限制。
     *
     * @return int 上限字节数，0 表示不限制
     */
    protected function contentColumnLimit(): int
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return 0;
        }

        try {
            $type = strtolower((string) (DB::select("SHOW COLUMNS FROM `app_cmspro_aidev_rules` WHERE Field = 'content'")[0]->Type ?? ''));
        } catch (\Throwable $e) {
            // 列查询失败时不阻断同步，交由数据库自身报错兜底
            return 0;
        }

        return match (true) {
            str_contains($type, 'longtext') => 4294967295,
            str_contains($type, 'mediumtext') => 16777215,
            str_contains($type, 'tinytext') => 255,
            str_contains($type, 'text') => 65535,
            default => 0,
        };
    }

    /**
     * 字节数humanize（仅用于错误提示）。
     */
    protected function humanBytes(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 1).'MB';
        }
        if ($bytes >= 1024) {
            return round($bytes / 1024, 1).'KB';
        }

        return $bytes.'B';
    }

    /**
     * 下载发布包到指定路径。
     *
     * @throws RuntimeException 下载失败时
     */
    protected function downloadPackage(string $version, string $targetPath): void
    {
        $url = $this->apiUrl('/api/versionsvr/assistant-rules/download/'.rawurlencode($version));

        $response = $this->httpClient()->timeout(120)->get($url);
        if (! $response->successful()) {
            throw new RuntimeException('规则技能包下载失败（HTTP '.$response->status().'）');
        }

        $body = $response->body();
        if ($body === '') {
            throw new RuntimeException('规则技能包下载内容为空');
        }

        File::put($targetPath, $body);

        // 校验下载物确为 ZIP（PK 魔数），避免把错误页面当成包处理
        $handle = fopen($targetPath, 'rb');
        $magic = $handle ? fread($handle, 2) : '';
        if ($handle) {
            fclose($handle);
        }
        if ($magic !== 'PK') {
            throw new RuntimeException('规则技能包下载内容不是有效的 ZIP 压缩包');
        }
    }

    /**
     * 解包 ZIP 到目标目录（防 Zip Slip）。
     */
    protected function extractZip(string $zipPath, string $targetDir): void
    {
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CHECKCONS) !== true) {
            throw new RuntimeException('规则技能包压缩包损坏或无法打开');
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryName = (string) $zip->getNameIndex($i);
            if (str_contains($entryName, '..')
                || str_starts_with($entryName, '/')
                || preg_match('/^[A-Za-z]:/', $entryName) === 1) {
                $zip->close();
                throw new RuntimeException('规则技能包包含非法的路径条目');
            }
        }

        if ($zip->extractTo($targetDir) !== true) {
            $zip->close();
            throw new RuntimeException('规则技能包解包失败');
        }
        $zip->close();
    }

    /**
     * 扫描包结构，返回规则文件与技能目录清单（按固定目录约定）。
     *
     * @return array{rules: array<int,string>, skills: array<int,string>}
     */
    protected function scanPackage(string $packageDir): array
    {
        $rules = [];
        $skills = [];

        foreach (glob($packageDir.'/'.self::RULES_DIR.'/*.md') ?: [] as $file) {
            $name = pathinfo($file, PATHINFO_FILENAME);
            if (in_array(strtolower($name), ['readme', 'index'], true)) {
                continue;
            }
            $rules[] = $name;
        }

        foreach (glob($packageDir.'/'.self::SKILLS_DIR.'/*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (is_file($dir.'/SKILL.md')) {
                $skills[] = basename($dir);
            }
        }

        sort($rules);
        sort($skills);

        return ['rules' => $rules, 'skills' => $skills];
    }

    /**
     * 备份全部内置规则与技能内容到 storage，返回备份目录。
     */
    protected function backupBuiltins(): string
    {
        $stamp = date('Ymd_His');
        $backupDir = storage_path(self::BACKUP_DIR.'/'.$stamp);
        if (! File::isDirectory($backupDir)) {
            File::makeDirectory($backupDir, 0755, true);
        }

        $rules = Rule::where('is_builtin', 1)->get(['name', 'source', 'content', 'priority', 'enabled']);
        $skills = Skill::where('is_builtin', 1)->get(['name', 'trigger_condition', 'description', 'content', 'priority', 'enabled']);

        File::put(
            $backupDir.'/rules.json',
            json_encode($rules->toArray(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        );
        File::put(
            $backupDir.'/skills.json',
            json_encode($skills->toArray(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        );

        return $backupDir;
    }

    /**
     * 清空全部内置规则与技能（is_builtin=1）。
     *
     * 说明：仅清空数据库记录，不动应用自带的 Skills/ 目录。规则包未覆盖的技能
     * 其磁盘目录保留（内容惰性、不再注入对话），避免大幅改动应用包内文件。
     * 为防止应用升级时 seedRulesAndSkills() 从磁盘把这些技能重新种回，
     * Install 侧以 rules_package_version 非空作为「本站点已纳入规则包管理」的
     * 标记并跳过种子（见 Install::seedRulesAndSkills）。
     *
     * @return array{0:int,1:int}  [删除的规则数, 删除的技能数]
     */
    protected function purgeBuiltins(): array
    {
        $deletedRules = Rule::where('is_builtin', 1)->delete();
        $deletedSkills = Skill::where('is_builtin', 1)->delete();

        return [$deletedRules, $deletedSkills];
    }

    /**
     * 全量写入规则（规则标识取文件名，展示名取正文首个 H1，缺失时回落文件名）。
     *
     * @param  array<int,string>  $ruleNames
     * @return int  写入数量
     */
    protected function importRules(string $packageDir, array $ruleNames): int
    {
        $now = date('Y-m-d H:i:s');
        $count = 0;

        foreach ($ruleNames as $index => $ruleName) {
            $file = $packageDir.'/'.self::RULES_DIR.'/'.$ruleName.'.md';
            if (! is_file($file)) {
                continue;
            }
            $content = (string) file_get_contents($file);
            if (trim($content) === '') {
                continue;
            }

            Rule::create([
                'name' => $this->extractTitle($content, $ruleName),
                'source' => $ruleName.'.md',
                'content' => $content,
                // 规则包内文件按名称排序即为既定顺序，越靠前优先级越高
                'priority' => 100 - $index,
                'enabled' => 1,
                'is_builtin' => 1,
            ]);
            $count++;
        }

        return $count;
    }

    /**
     * 全量写入技能（技能标识取目录名，触发条件与描述取 SKILL.md frontmatter）。
     *
     * 技能目录下除 SKILL.md 外的附属文件（references/ 等）落盘到应用 Skills/ 目录下，
     * 便于 AI 按相对路径读取。
     *
     * @param  array<int,string>  $skillNames
     * @return int  写入数量
     */
    protected function importSkills(string $packageDir, array $skillNames): int
    {
        $count = 0;

        foreach ($skillNames as $index => $skillName) {
            $skillDir = $packageDir.'/'.self::SKILLS_DIR.'/'.$skillName;
            $skillFile = $skillDir.'/SKILL.md';
            if (! is_file($skillFile)) {
                continue;
            }
            $content = (string) file_get_contents($skillFile);
            if (trim($content) === '') {
                continue;
            }

            $meta = $this->parseSkillFrontmatter($content);

            Skill::create([
                'name' => $skillName,
                'trigger_condition' => $meta['description'],
                'description' => $meta['description'],
                'content' => $content,
                'priority' => 100 - $index,
                'enabled' => 1,
                'is_builtin' => 1,
            ]);

            // 附属文件落盘（含 SKILL.md 本身，保持目录结构完整）
            $this->publishSkillFiles($skillDir, $skillName);
            $count++;
        }

        return $count;
    }

    /**
     * 把技能目录内容落盘到应用 Skills/<技能名>/（整目录覆盖）。
     */
    protected function publishSkillFiles(string $skillDir, string $skillName): void
    {
        $targetDir = base_path('app/Apps/CmsproAidev/'.self::SKILLS_BASE.'/'.$skillName);
        if (File::isDirectory($targetDir)) {
            File::deleteDirectory($targetDir);
        }
        File::makeDirectory($targetDir, 0755, true);

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($skillDir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $item) {
            if (! $item->isFile()) {
                continue;
            }
            $relative = str_replace('\\', '/', substr($item->getPathname(), strlen($skillDir) + 1));
            $target = $targetDir.'/'.$relative;
            $targetFolder = dirname($target);
            if (! File::isDirectory($targetFolder)) {
                File::makeDirectory($targetFolder, 0755, true);
            }
            File::copy($item->getPathname(), $target);
        }
    }

    /**
     * 将开发信息（站点地址/账号）回填至包内规则文件的「当前开发信息」段。
     *
     * 规则包内该段为占位符模板（本包不内置任何环境地址与账号），而各站点的
     * 实际环境信息存于 dev_settings。同步写入规则后按实际值重写该段，
     * 使 AI 对话时能按本站点真实环境工作，且不受包内占位符影响。
     */
    public function applyDevInfoToRules(): void
    {
        $setting = DevSetting::fetch();
        if (! $setting->isConfigured()) {
            return;
        }

        $section = '### 当前开发信息'."\n"
            .'- 开发环境访问地址：'.trim((string) $setting->site_url)."\n"
            .'- 开发环境后台账号：'.($this->orPlaceholder((string) $setting->admin_account))."\n"
            .'- 开发环境前端账号：'.$this->orPlaceholder((string) $setting->frontend_account);

        foreach (Rule::where('is_builtin', 1)->get(['id', 'content']) as $rule) {
            $newContent = preg_replace_callback(self::DEV_SECTION_PATTERN, fn () => $section, (string) $rule->content, 1, $count);
            if ($count === 1) {
                Rule::where('id', $rule->id)->update([
                    'content' => $newContent,
                    'update_time' => date('Y-m-d H:i:s'),
                ]);
            }
        }
    }

    /**
     * 从 Markdown 正文提取展示标题（首个 H1），缺失时回落给定默认名。
     */
    protected function extractTitle(string $content, string $fallback): string
    {
        if (preg_match('/^#\s+(.+)$/m', $content, $matches) === 1) {
            $title = trim($matches[1]);
            if ($title !== '') {
                return mb_substr($title, 0, 100);
            }
        }

        return $fallback;
    }

    /**
     * 解析技能 SKILL.md 的 frontmatter，提取 description。
     *
     * @return array{description:string}
     */
    protected function parseSkillFrontmatter(string $content): array
    {
        $description = '';

        // frontmatter：文件开头的 --- 或 *** 包裹块
        $stripped = ltrim($content);
        if (preg_match('/^(?:---|\*\*\*)\s*\n(.*?)\n(?:---|\*\*\*|-{10,})/s', $stripped, $matches) === 1) {
            $front = $matches[1];
            if (preg_match('/^description:\s*["\']?(.+?)["\']?\s*$/m', $front, $descMatch) === 1) {
                $description = trim($descMatch[1], " \t\"'");
            }
        }

        // 回落：正文首个非标题非空行
        if ($description === '') {
            $lines = preg_split('/\r?\n/', $content) ?: [];
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#') || str_starts_with($line, '---') || str_starts_with($line, '***')) {
                    continue;
                }
                $description = mb_substr($line, 0, 255);
                break;
            }
        }

        return ['description' => mb_substr($description, 0, 255)];
    }

    /**
     * 账号为空时显示「未配置」，保持段落结构完整供 AI 阅读。
     */
    protected function orPlaceholder(string $value): string
    {
        $value = trim($value);

        return $value !== '' ? $value : '未配置';
    }

    /**
     * 比较远端版本是否比本地新。
     */
    protected function isNewer(string $remote, string $local): bool
    {
        // 纯数字版本号（如 20261021001）直接字符串比较；否则按语义版本比较
        if (ctype_digit($remote) && ctype_digit($local)) {
            return strlen($remote) === strlen($local)
                ? strcmp($remote, $local) > 0
                : (int) $remote > (int) $local;
        }

        if ($local === '') {
            return true;
        }

        return version_compare($remote, $local, '>');
    }

    /**
     * 构造公共 API 完整地址（默认指向官方版本服务 v5.cmspro.cn）。
     */
    protected function apiUrl(string $path): string
    {
        return rtrim((string) config('apps.market.api_url', 'https://v5.cmspro.cn'), '/').$path;
    }

    /**
     * 构造 HTTP 客户端（沿用系统既有约定：关闭 TLS 校验以兼容部分自签环境）。
     */
    protected function httpClient()
    {
        return Http::withOptions(['verify' => false])
            ->withHeaders(['Accept' => 'application/json'])
            ->timeout(30);
    }
}