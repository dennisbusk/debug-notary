<?php

namespace Dennisbusk\DebugNotary\Models;

use Illuminate\Database\Eloquent\Builder;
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
        foreach (static::activeRules() as $rule) {
            if ($rule->matchesContext($message, $file, $line, $userContext)) {
                return true;
            }
        }

        return false;
    }

    public static function excludeMuted(Builder $query): Builder
    {
        $rules = static::activeRules();
        if ($rules === []) {
            return $query;
        }

        $hidden = [];
        $candidates = (clone $query)->reorder()->select('id', 'message', 'file', 'line', 'user_id', 'user_role');
        foreach ($candidates->lazyById(500) as $bug) {
            foreach ($rules as $rule) {
                if ($rule->matchesContext((string) $bug->message, $bug->file, $bug->line === null ? null : (int) $bug->line, [
                    'user_id' => $bug->user_id,
                    'user_role' => $bug->user_role,
                ])) {
                    $hidden[] = $bug->id;
                    break;
                }
            }
        }

        return $hidden === [] ? $query : $query->whereIntegerNotInRaw('id', $hidden);
    }

    private static function activeRules(): array
    {
        try {
            if (Schema::hasTable((new static)->getTable())) {
                return static::query()->where('is_active', true)->get(['type', 'value', 'match_mode', 'line'])->all();
            }
        } catch (Throwable) {
            // Recording must keep working if mute rules are not installed yet.
        }

        return [];
    }

    private function matchesContext(string $message, ?string $file, ?int $line, array $userContext): bool
    {
        return match ($this->type) {
            self::TYPE_MESSAGE => match ($this->match_mode) {
                'exact' => $message === $this->value,
                'contains' => $this->value !== '' && str_contains($message, $this->value),
                'wildcard' => $this->matchesWildcard($message),
                default => false,
            },
            self::TYPE_USER => isset($userContext['user_id']) && $userContext['user_id'] !== ''
                && (string) $userContext['user_id'] === $this->value,
            self::TYPE_FILE => $file !== null && $file === $this->value
                && ($this->line === null || $line === $this->line),
            self::TYPE_ROLE => isset($userContext['user_role']) && $userContext['user_role'] !== ''
                && (string) $userContext['user_role'] === $this->value,
            default => false,
        };
    }

    private function matchesWildcard(string $message): bool
    {
        $parts = explode('*', $this->value);
        if (count($parts) === 1) {
            return $message === $this->value;
        }

        $prefix = array_shift($parts);
        $suffix = array_pop($parts);
        $offset = strlen($prefix);
        $end = strlen($message) - strlen($suffix);
        if ($offset > $end || ! str_starts_with($message, $prefix) || ! str_ends_with($message, $suffix)) {
            return false;
        }

        foreach ($parts as $part) {
            $position = strpos($message, $part, $offset);
            if ($position === false || ($offset = $position + strlen($part)) > $end) {
                return false;
            }
        }

        return true;
    }
}