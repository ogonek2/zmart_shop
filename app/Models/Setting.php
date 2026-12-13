<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'key',
        'display_name',
        'value',
        'details',
        'type',
        'order',
        'group',
    ];

    public static function getValue(string $key, mixed $default = null): mixed
    {
        $cached = Cache::remember("setting.{$key}", 60, function () use ($key) {
            return static::query()->where('key', $key)->value('value');
        });

        return $cached !== null ? $cached : $default;
    }

    public static function setValue(string $key, mixed $value): void
    {
        static::query()->updateOrCreate(
            ['key' => $key],
            [
                'display_name' => $key,
                'value' => (string) $value,
                'type' => 'text',
                'order' => 0,
                'group' => 'Site',
            ]
        );

        Cache::forget("setting.{$key}");
        Cache::forget('price.usd_uah_rate');
    }
}
