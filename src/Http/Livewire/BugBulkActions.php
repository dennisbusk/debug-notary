<?php

namespace Dennisbusk\DebugNotary\Http\Livewire;

use Dennisbusk\DebugNotary\Http\Concerns\AuthorizesDebugNotaryAccess;
use Dennisbusk\DebugNotary\Models\BugMuteRule;
use Dennisbusk\DebugNotary\Models\RecordedBug;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;

class BugBulkActions extends Component
{
    use AuthorizesDebugNotaryAccess;

    public array $selected = [];

    public bool $allMatchingSelected = false;

    public array $filters = [];

    public bool $showMuteDialog = false;

    public string $muteType = '';

    public ?int $createdMuteRuleCount = null;

    public function openMuteDialog(): void
    {
        $this->resetValidation('muteType');
        $this->reset('muteType', 'createdMuteRuleCount');
        $this->showMuteDialog = true;
    }

    public function createMuteRules(): void
    {
        $this->authorizeDebugNotaryAccess();

        if ($this->selected === [] && ! $this->allMatchingSelected) {
            return;
        }

        $type = $this->muteType;
        $column = match ($type) {
            BugMuteRule::TYPE_MESSAGE => 'message',
            BugMuteRule::TYPE_USER => 'user_id',
            BugMuteRule::TYPE_FILE => 'file',
            BugMuteRule::TYPE_ROLE => 'user_role',
            default => null,
        };

        if ($column === null || ! Schema::hasTable((new BugMuteRule)->getTable())) {
            $this->addError('muteType', __('debug-notary::messages.'.($column === null
                ? 'bulk_mute_choose_type' : 'mute_rules_migration_required')));

            return;
        }

        $bugs = $this->allMatchingSelected
            ? $this->matchingBugs()
            : RecordedBug::query()->whereIn('id', $this->selected);
        $mode = $type === BugMuteRule::TYPE_MESSAGE ? 'exact' : null;
        $count = (new BugMuteRule)->getConnection()->transaction(function () use ($bugs, $type, $column, $mode) {
            $known = [];
            foreach (BugMuteRule::query()->where('type', $type)->where('match_mode', $mode)
                ->where('is_active', true)->cursor() as $rule) {
                $known[serialize([$rule->value, $rule->line])] = true;
            }

            $count = 0;
            foreach ($bugs->lazyById(500, 'id') as $bug) {
                $value = (string) $bug->{$column};
                $line = $type === BugMuteRule::TYPE_FILE && $bug->line !== null ? (int) $bug->line : null;
                $key = serialize([$value, $line]);
                if (trim($value) === '' || isset($known[$key])) {
                    continue;
                }

                BugMuteRule::create([
                    'type' => $type,
                    'value' => $value,
                    'match_mode' => $mode,
                    'line' => $line,
                    'is_active' => true,
                ]);
                $known[$key] = true;
                $count++;
            }

            return $count;
        });

        $this->reset('showMuteDialog');
        $this->createdMuteRuleCount = $count;
        if (method_exists($this, 'dispatch')) {
            $this->dispatch('bulkMuteRulesCreated')->to(BugMuteRules::class);
        } else {
            $this->emit('bulkMuteRulesCreated');
        }
        if ($count > 0) {
            $this->reset('selected', 'allMatchingSelected');
            if (method_exists($this, 'dispatch')) {
                $this->dispatch('muteRulesChanged');
            } else {
                $this->emit('muteRulesChanged');
            }
        }
    }

    protected $listeners
        = [
            'selectionUpdated' => 'updateSelection',
        ];

    public function boot(): void
    {
        $this->authorizeDebugNotaryAccess();
    }

    public function updateSelection($selected, $allMatchingSelected, $filters)
    {
        $this->selected = $selected;
        $this->allMatchingSelected = $allMatchingSelected;
        $this->filters = $filters;
    }

    public function selectAllMatching()
    {
        if (method_exists($this, 'dispatch')) {
            $this->dispatch('selectAllMatching');
        } elseif (method_exists($this, 'emitUp')) {
            $this->emitUp('selectAllMatching');
        } else {
            $this->emit('selectAllMatching');
        }
    }

    public function clearSelection()
    {
        if (method_exists($this, 'dispatch')) {
            $this->dispatch('clearSelection');
        } elseif (method_exists($this, 'emitUp')) {
            $this->emitUp('clearSelection');
        } else {
            $this->emit('clearSelection');
        }
    }

    public function deleteSelected()
    {
        if (empty($this->selected) && ! $this->allMatchingSelected) {
            return;
        }

        if ($this->allMatchingSelected) {
            $this->deleteAllMatching();

            return;
        }

        $count = BugMuteRule::excludeMuted(RecordedBug::whereIn('id', $this->selected))->delete();
        if (method_exists($this, 'dispatch')) {
            $this->dispatch('bugsDeleted');
        } elseif (method_exists($this, 'emit')) {
            $this->emit('bugsDeleted');
        }
        $this->reset(['selected', 'allMatchingSelected']);
        session()->flash('message', __('debug-notary::messages.bugs_deleted', ['count' => $count]));
    }

    public function deleteAllMatching()
    {
        $query = $this->matchingBugs();
        $count = $query->count();
        $query->delete();

        if (method_exists($this, 'dispatch')) {
            $this->dispatch('bugsDeleted');
        } elseif (method_exists($this, 'emit')) {
            $this->emit('bugsDeleted');
        }
        $this->reset(['selected', 'allMatchingSelected']);
        session()->flash('message', __('debug-notary::messages.bugs_deleted', ['count' => $count]));
    }

    protected function matchingBugs()
    {
        $query = RecordedBug::query()
            ->when($this->filters['search'] ?? null, function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('message', 'like', '%'.$search.'%')
                        ->orWhere('file', 'like', '%'.$search.'%')
                        ->orWhere('user_note', 'like', '%'.$search.'%');
                });
            })
            ->when($this->filters['tag'] ?? null, function ($query, $tag) {
                $query->whereJsonContains('tags', $tag);
            })
            ->when($this->filters['severity'] ?? null, function ($query, $severity) {
                $query->where('severity', $severity);
            })
            ->when($this->filters['logType'] ?? null, function ($query, $logType) {
                $query->where('log_type', $logType);
            })
            ->when($this->filters['status'] ?? null, function ($query, $status) {
                $query->where('status', $status);
            });

        return BugMuteRule::excludeMuted($query);
    }

    public function render()
    {
        return view('debug-notary::livewire.bug-bulk-actions');
    }
}
