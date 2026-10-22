<?php

namespace App\Apps\CmsproAidev\Support;

use App\Apps\CmsproAidev\Services\ProjectService;

/**
 * 工具路径解析器（自 ToolService 拆出，优化点 6 纯重构）
 *
 * 职责：
 * 1. 项目根路径解析（resolveProjectPath）；
 * 2. 路径安全校验与解析（resolveSecurePath）：防路径穿越，确保最终路径在 Laravel 项目根内；
 * 3. app/Apps/CmsproAidev/ 自我保护边界（isSelfAppPath）；
 * 4. 敏感文件黑名单（isSensitiveFile）：禁止密钥/凭证泄露到对话记录。
 */
class ToolPathResolver
{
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
    public function isSensitiveFile(string $fullPath): bool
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
     * 判断路径是否落在 AI 助手自身应用目录（app/Apps/CmsproAidev/）内
     *
     * 自我保护：AI 不得修改/删除自身应用文件，防止破坏自己的工具体系导致失控
     *
     * @param string $normalizedFull 已规范化（DIRECTORY_SEPARATOR）的绝对路径
     * @param string $normalizedApps 已规范化的 app/Apps/ 绝对前缀（含尾分隔符）
     */
    public function isSelfAppPath(string $normalizedFull, string $normalizedApps): bool
    {
        $selfPrefix = $normalizedApps . 'CmsproAidev' . DIRECTORY_SEPARATOR;
        return str_starts_with($normalizedFull, $selfPrefix);
    }
    /**
     * 解析项目根路径
     */
    public function resolveProjectPath(int $projectId): ?string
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
    public function resolveSecurePath(string $rootPath, string $relativePath): ?string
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
    }}
