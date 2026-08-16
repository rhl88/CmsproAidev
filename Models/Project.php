<?php

namespace App\Apps\CmsproAidev\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    protected $table = 'app_cmspro_aidev_projects';

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    protected $fillable = ['name', 'app_id', 'description', 'status'];

    protected $casts = [
        'status' => 'integer',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'project_id');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(Session::class, 'project_id');
    }
}
