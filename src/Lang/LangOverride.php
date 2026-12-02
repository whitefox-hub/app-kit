<?php

namespace Odenis\AppKit\Lang;

use Illuminate\Database\Eloquent\Model;

class LangOverride extends Model
{
    protected $table = 'lang_overrides';

    protected $fillable = ['component_key', 'locale', 'key', 'value', 'base', 'updated_by'];

    protected function casts(): array
    {
        return ['value' => 'json', 'base' => 'json'];
    }
}
