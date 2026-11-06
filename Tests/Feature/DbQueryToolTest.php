<?php

namespace App\Apps\CmsproAidev\Tests\Feature;

use App\Apps\CmsproAidev\Services\ToolService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * db_query 只读防护测试（v2.11.9）
 * 覆盖：正常 SELECT 放行（自动追加 LIMIT）、写语句拒绝、多语句拒绝、
 *       INTO OUTFILE / DUMPFILE 导出文件拒绝（纵深防御，含大小写与换行变体）
 */
class DbQueryToolTest extends TestCase
{
    use RefreshDatabase;

    /** 与 ToolService::executeDbQuery 的导出防护拒绝文案保持一致 */
    private const EXPORT_DENIED_MESSAGE = '禁止使用 INTO OUTFILE / DUMPFILE（只读查询不允许导出到文件）';

    protected function setUp(): void
    {
        parent::setUp();
        (new \App\Apps\CmsproAidev\Install)->createTables();
    }

    private function execute(string $sql): array
    {
        return app(ToolService::class)->executeTool('db_query', ['sql' => $sql], 0);
    }

    public function test_allows_normal_select(): void
    {
        $result = $this->execute('SELECT count(*) AS c FROM app_cmspro_aidev_sessions');
        $this->assertTrue($result['success']);
        $this->assertSame(1, $result['row_count']);
    }

    public function test_auto_appends_limit_to_select(): void
    {
        $result = $this->execute('SELECT 1 AS one');
        $this->assertTrue($result['success']);
        $this->assertStringContainsStringIgnoringCase('LIMIT', $result['sql']);
    }

    public function test_rejects_write_statements(): void
    {
        $statements = [
            'UPDATE app_cmspro_aidev_sessions SET title = "x"',
            'DELETE FROM app_cmspro_aidev_sessions',
            'DROP TABLE app_cmspro_aidev_sessions',
            'INSERT INTO app_cmspro_aidev_sessions (title) VALUES ("x")',
        ];
        foreach ($statements as $sql) {
            $result = $this->execute($sql);
            $this->assertFalse($result['success'], "应拒绝写语句：{$sql}");
        }
    }

    public function test_rejects_multiple_statements(): void
    {
        $result = $this->execute('SELECT 1; SELECT 2');
        $this->assertFalse($result['success']);
    }

    public function test_rejects_into_outfile(): void
    {
        $result = $this->execute("SELECT * FROM app_cmspro_aidev_sessions INTO OUTFILE '/tmp/dump.txt'");
        $this->assertFalse($result['success']);
        $this->assertSame(self::EXPORT_DENIED_MESSAGE, $result['error']);
    }

    public function test_rejects_into_dumpfile(): void
    {
        $result = $this->execute("SELECT * FROM app_cmspro_aidev_sessions INTO DUMPFILE '/tmp/dump.bin'");
        $this->assertFalse($result['success']);
        $this->assertSame(self::EXPORT_DENIED_MESSAGE, $result['error']);
    }

    public function test_rejects_into_outfile_case_and_newline_variants(): void
    {
        $variants = [
            "SELECT * FROM app_cmspro_aidev_sessions\ninto\noutfile '/tmp/x'",
            "select * from app_cmspro_aidev_sessions Into OutFile '/tmp/x'",
            "SELECT * FROM app_cmspro_aidev_sessions into dumpfile '/tmp/x'",
        ];
        foreach ($variants as $sql) {
            $result = $this->execute($sql);
            $this->assertFalse($result['success'], "应拦截导出文件变体：{$sql}");
            $this->assertSame(self::EXPORT_DENIED_MESSAGE, $result['error'], "应命中防护文案：{$sql}");
        }
    }
}
