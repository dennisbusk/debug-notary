<?php

namespace Dennisbusk\DebugNotary\Http\Livewire;

use Dennisbusk\DebugNotary\Http\Concerns\AuthorizesDebugNotaryAccess;
use Dennisbusk\DebugNotary\Models\BugMuteRule;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Throwable;

class BugMuteRules extends Component
{
    use AuthorizesDebugNotaryAccess;

    protected $listeners = ['bulkMuteRulesCreated' => '$refresh'];

    public string $type = BugMuteRule::TYPE_MESSAGE;

    public string $value = '';

    public string $matchMode = 'contains';

    public ?string $line = null;

    public ?string $sourceMessage = null;

    public ?string $sourceUserId = null;

    public ?string $sourceUserRole = null;

    public ?string $sourceFile = null;

    public ?int $sourceLine = null;

    public function boot(): void
    {
        $this->authorizeDebugNotaryAccess();
    }

    public function mount(
        ?string $sourceMessage = null,
        int|string|null $sourceUserId = null,
        ?string $sourceUserRole = null,
        ?string $sourceFile = null,
        ?int $sourceLine = null
    ): void {
        $this->sourceMessage = $sourceMessage;
        $this->sourceUserId = $sourceUserId !== null ? (string) $sourceUserId : null;
        $this->sourceUserRole = $sourceUserRole;
        $this->sourceFile = $sourceFile;
        $this->sourceLine = $sourceLine;
        $this->value = $sourceMessage ?? '';
    }

    public function updatedType(string $type): void
    {
        $this->authorizeDebugNotaryAccess();

        if (! in_array($type, [
            BugMuteRule::TYPE_MESSAGE,
            BugMuteRule::TYPE_USER,
            BugMuteRule::TYPE_FILE,
            BugMuteRule::TYPE_ROLE,
        ], true)) {
            return;
        }

        $this->value = match ($type) {
            BugMuteRule::TYPE_MESSAGE => $this->sourceMessage ?? '',
            BugMuteRule::TYPE_USER => $this->sourceUserId !== null ? (string) $this->sourceUserId : '',
            BugMuteRule::TYPE_FILE => $this->sourceFile ?? '',
            BugMuteRule::TYPE_ROLE => $this->sourceUserRole ?? '',
        };
        $this->line = $type === BugMuteRule::TYPE_FILE && $this->sourceLine !== null
            ? (string) $this->sourceLine
            : null;
        $this->matchMode = $type === BugMuteRule::TYPE_MESSAGE ? 'contains' : 'exact';
    }

    public function save(): void
    {
        $this->authorizeDebugNotaryAccess();

        if (! $this->hasMuteRulesTable()) {
            session()->flash('muteRuleError', __('debug-notary::messages.mute_rules_migration_required'));

            return;
        }

        $this->line = $this->line === '' ? null : $this->line;

        $validated = $this->validate([
            'type' => ['required', Rule::in([
                BugMuteRule::TYPE_MESSAGE,
                BugMuteRule::TYPE_USER,
                BugMuteRule::TYPE_FILE,
                BugMuteRule::TYPE_ROLE,
            ])],
            'value' => ['required', 'string', 'max:10000'],
            'matchMode' => ['required_if:type,message', Rule::in(['exact', 'contains', 'wildcard'])],
            'line' => ['nullable', 'integer', 'min:0'],
        ]);

        BugMuteRule::create([
            'type' => $validated['type'],
            'value' => $validated['value'],
            'match_mode' => $validated['type'] === BugMuteRule::TYPE_MESSAGE ? $validated['matchMode'] : null,
            'line' => $validated['type'] === BugMuteRule::TYPE_FILE && $validated['line'] !== null
                ? (int) $validated['line']
                : null,
            'is_active' => true,
        ]);

        $this->value = '';
        $this->line = null;
        $this->resetValidation();
        session()->flash('muteRuleMessage', __('debug-notary::messages.mute_rule_created'));
        $this->notifyRulesChanged();
    }

    public function toggleRule(int $ruleId): void
    {
        $this->authorizeDebugNotaryAccess();

        if (! $this->hasMuteRulesTable()) {
            return;
        }

        $rule = BugMuteRule::findOrFail($ruleId);
        $rule->update(['is_active' => ! $rule->is_active]);
        session()->flash('muteRuleMessage', __('debug-notary::messages.mute_rule_updated'));
        $this->notifyRulesChanged();
    }

    public function deleteRule(int $ruleId): void
    {
        $this->authorizeDebugNotaryAccess();

        if (! $this->hasMuteRulesTable()) {
            return;
        }

        BugMuteRule::findOrFail($ruleId)->delete();
        session()->flash('muteRuleMessage', __('debug-notary::messages.mute_rule_deleted'));
        $this->notifyRulesChanged();
    }

    private function notifyRulesChanged(): void
    {
        if (method_exists($this, 'dispatch')) {
            $this->dispatch('muteRulesChanged');
        } else {
            $this->emit('muteRulesChanged');
        }
    }

    public function render()
    {
        $rulesAvailable = $this->hasMuteRulesTable();
        $rules = $rulesAvailable
            ? BugMuteRule::query()->orderByDesc('id')->get()
            : collect();

        return view('debug-notary::livewire.bug-mute-rules', [
            'rules' => $rules,
            'rulesAvailable' => $rulesAvailable,
        ]);
    }

    private function hasMuteRulesTable(): bool
    {
        try {
            return Schema::hasTable((new BugMuteRule)->getTable());
        } catch (Throwable) {
            return false;
        }
    }
}