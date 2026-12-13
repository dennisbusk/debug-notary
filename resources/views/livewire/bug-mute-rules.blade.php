<div class="bg-white dark:bg-gray-800 shadow-sm rounded-xl border border-gray-200 dark:border-gray-700 p-5 space-y-4">
    <div>
        <h3 class="text-sm font-bold text-gray-900 dark:text-white">{{ __('debug-notary::messages.mute_rules') }}</h3>
        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('debug-notary::messages.mute_rules_help') }}</p>
    </div>

    @if(session()->has('muteRuleMessage'))
        <div class="p-3 bg-green-100 border border-green-200 text-green-700 rounded-lg text-sm">
            {{ session('muteRuleMessage') }}
        </div>
    @endif

    @if(session()->has('muteRuleError'))
        <div class="p-3 bg-amber-100 border border-amber-200 text-amber-700 rounded-lg text-sm">
            {{ session('muteRuleError') }}
        </div>
    @endif

    @if(! $rulesAvailable)
        <p class="text-sm text-amber-700 dark:text-amber-400">{{ __('debug-notary::messages.mute_rules_migration_required') }}</p>
    @else
        <form wire:submit="save" class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <label class="text-xs font-medium text-gray-600 dark:text-gray-300">
                {{ __('debug-notary::messages.mute_rule_type') }}
                <select wire:model.live="type" class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-sm dark:text-white">
                    <option value="message">{{ __('debug-notary::messages.mute_rule_message') }}</option>
                    <option value="user">{{ __('debug-notary::messages.mute_rule_user') }}</option>
                    <option value="file">{{ __('debug-notary::messages.mute_rule_file') }}</option>
                    <option value="role">{{ __('debug-notary::messages.mute_rule_role') }}</option>
                </select>
                @error('type') <span class="text-red-600">{{ $message }}</span> @enderror
            </label>

            @if($type === 'message')
                <label class="text-xs font-medium text-gray-600 dark:text-gray-300">
                    {{ __('debug-notary::messages.mute_rule_match_mode') }}
                    <select wire:model="matchMode" class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-sm dark:text-white">
                        <option value="contains">{{ __('debug-notary::messages.mute_rule_contains') }}</option>
                        <option value="wildcard">{{ __('debug-notary::messages.mute_rule_wildcard') }}</option>
                        <option value="exact">{{ __('debug-notary::messages.mute_rule_exact') }}</option>
                    </select>
                    @error('matchMode') <span class="text-red-600">{{ $message }}</span> @enderror
                </label>
            @endif

            <label class="text-xs font-medium text-gray-600 dark:text-gray-300 {{ $type === 'message' ? 'md:col-span-2' : '' }}">
                {{ __('debug-notary::messages.mute_rule_value') }}
                <input type="text" wire:model="value" maxlength="10000" required
                       class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-sm dark:text-white">
                @error('value') <span class="text-red-600">{{ $message }}</span> @enderror
            </label>

            @if($type === 'file')
                <label class="text-xs font-medium text-gray-600 dark:text-gray-300">
                    {{ __('debug-notary::messages.mute_rule_line_optional') }}
                    <input type="number" wire:model="line" min="0"
                           class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-sm dark:text-white">
                    @error('line') <span class="text-red-600">{{ $message }}</span> @enderror
                </label>
            @endif

            <div class="md:col-span-2">
                <button type="submit" class="px-3 py-2 rounded-md bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-500">
                    {{ __('debug-notary::messages.mute_rule_create') }}
                </button>
            </div>
        </form>

        <div class="space-y-2">
            @forelse($rules as $rule)
                <div wire:key="bug-mute-rule-{{ $rule->id }}" class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-200 dark:border-gray-700 pt-3">
                    <div class="min-w-0 text-sm">
                        <span class="font-semibold text-gray-700 dark:text-gray-200">{{ __('debug-notary::messages.mute_rule_'.$rule->type) }}</span>
                        <span class="ml-1 break-all font-mono text-xs text-gray-600 dark:text-gray-400">{{ $rule->value }}</span>
                        @if($rule->type === 'message')
                            <span class="ml-1 text-xs text-gray-500">({{ __('debug-notary::messages.mute_rule_'.$rule->match_mode) }})</span>
                        @elseif($rule->type === 'file' && $rule->line !== null)
                            <span class="ml-1 text-xs text-gray-500">:{{ $rule->line }}</span>
                        @endif
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="button" wire:click="toggleRule({{ $rule->id }})"
                                class="text-xs font-semibold {{ $rule->is_active ? 'text-amber-700 dark:text-amber-400' : 'text-green-700 dark:text-green-400' }}">
                            {{ $rule->is_active ? __('debug-notary::messages.mute_rule_disable') : __('debug-notary::messages.mute_rule_enable') }}
                        </button>
                        <button type="button" wire:click="deleteRule({{ $rule->id }})"
                                wire:confirm="{{ __('debug-notary::messages.confirm_delete_mute_rule') }}"
                                class="text-xs font-semibold text-red-600 hover:text-red-500">
                            {{ __('debug-notary::messages.delete') }}
                        </button>
                    </div>
                </div>
            @empty
                <p class="border-t border-gray-200 dark:border-gray-700 pt-3 text-sm text-gray-500">{{ __('debug-notary::messages.mute_rules_empty') }}</p>
            @endforelse
        </div>
    @endif
</div>