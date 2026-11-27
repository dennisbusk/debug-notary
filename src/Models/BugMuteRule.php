<?php

namespace Dennisbusk\DebugNotary\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Throwable;

class BugMuteRule extends Model
{
    public const TYPE_MESSAGE = 'message';

    public const TYPE_USER = 'user';

    public const TYPE_FILE = 'file';

    public const TYPE_ROLE = 'role';

    protected $fillable = [
        'type',
        'value',
        'match_mode',
        'line',
        'is_active',
    ];

    protected $casts = [
        'line' => 'integer',
        'is_active' => 'boolean',
    ];

    public static function matches(string $message, ?string $file, ?int $line, array $userContext): bool
    {
        try {
            if (! Schema::hasTable((new static)->getTable())) {
                return false;
            }

            $rules = static::query()
                ->where('is_active', true)
                ->get(['type', 'value', 'match_mode', 'line']);

            foreach ($rules as $rule) {
                $matches = match ($rule->type) {
                    self::TYPE_MESSAGE => match ($rule->match_mode) {
                        'exact' => $message === $rule->value,
                        'contains' => $rule->value !== '' && str_contains($message, $rule->value),
                        default => false,
                    },
                    self::TYPE_USER => isset($userContext['user_id'])
                        && $userContext['user_id'] !== ''
                        && (string) $userContext['user_id'] === $rule->value,
                    self::TYPE_FILE => $file !== null
                        && $file === $rule->value
                        && ($rule->line === null || $line === $rule->line),
                    self::TYPE_ROLE => isset($userContext['user_role'])
                        && $userContext['user_role'] !== ''
                        && (string) $userContext['user_role'] === $rule->value,
                    default => false,
                };

                if ($matches) {
                    return true;
                }
            }
        } catch (Throwable) {
            // Recording must keep working if mute rules are not installed yet.
        }

        return false;
    }
}