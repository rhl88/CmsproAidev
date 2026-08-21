<?php

namespace App\Apps\CmsproAidev\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * AI代码符号索引模型
 *
 * 存储项目 PHP 文件的类/方法等符号定义（名称、签名、行号），
 * 供 code_search 符号模式快速定位，避免全文件扫描。
 */
class CodeSymbol extends Model
{
    protected $table = 'app_cmspro_aidev_code_index';

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    protected $fillable = ['project_id', 'file_path', 'symbol_type', 'symbol_name', 'signature', 'line_no'];

    protected $casts = [
        'project_id' => 'integer',
        'line_no' => 'integer',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];
}