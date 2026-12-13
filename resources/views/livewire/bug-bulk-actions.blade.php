<div>
    @if($createdMuteRuleCount !== null)
        <p role="status" class="mb-4 text-sm text-green-700 dark:text-green-300">{{ __('debug-notary::messages.bulk_mute_created', ['count' => $createdMuteRuleCount]) }}</p>
    @endif
    @if(count($selected) > 0 || $allMatchingSelected)
        <div class="mb-4 space-y-3">
            @if(!$allMatchingSelected && count($selected) > 0)
                <div class="p-3 bg-indigo-50 dark:bg-indigo-900/30 border border-indigo-200 dark:border-indigo-800 rounded-lg text-sm text-indigo-700 dark:text-indigo-300 text-center">
                    {{ __('debug-notary::messages.all_on_page_selected', ['count' => count($selected)]) }}
                    <button type="button"
                            wire:click="$parent.selectAllMatching"
                            class="font-bold underline ml-1 hover:text-indigo-900 dark:hover:text-indigo-100">
                        {{ __('debug-notary::messages.select_all_matching', ['total' => '']) }}
                    </button>
                </div>
            @endif

            @if($allMatchingSelected)
                <div class="p-3 bg-indigo-50 dark:bg-indigo-900/30 border border-indigo-200 dark:border-indigo-800 rounded-lg text-sm text-indigo-700 dark:text-indigo-300 text-center">
                    {{ __('debug-notary::messages.all_matching_selected', ['total' => '']) }}
                    <button type="button"
                            wire:click="$parent.clearSelection"
                            class="font-bold underline ml-1 hover:text-indigo-900 dark:hover:text-indigo-100">
                        {{ __('debug-notary::messages.clear_selection') }}
                    </button>
                </div>
            @endif

            <div class="flex items-center gap-2">
                <button type="button" wire:click="openMuteDialog" class="px-4 py-2 rounded-md bg-indigo-600 text-white text-sm">
                    {{ __('debug-notary::messages.mute_rule_create') }}
                </button>
                <button type="button"
                        wire:click="deleteSelected"
                        wire:confirm="{{ __('debug-notary::messages.confirm_delete', ['count' => $allMatchingSelected ? 'all' : count($selected)]) }}"
                        class="inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-md shadow-sm text-white bg-red-600 hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500 transition-colors duration-150">
                    <svg class="-ml-1 mr-2 h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                    </svg>
                    @if($allMatchingSelected)
                        {{ __('debug-notary::messages.delete_all_matching', ['total' => '']) }}
                    @else
                        {{ __('debug-notary::messages.delete_selected', ['count' => count($selected)]) }}
                    @endif
                </button>
            </div>
            @if($showMuteDialog)
                <dialog wire:key="bulk-mute-dialog" x-data x-init="$el.showModal()" wire:cancel.prevent="$set('showMuteDialog', false)"
                        aria-labelledby="bulk-mute-title" class="m-auto w-full max-w-md rounded-xl p-5 shadow-xl backdrop:bg-black/50 dark:bg-gray-800 dark:text-white">
                    <form wire:submit.prevent="createMuteRules" class="space-y-4">
                        <h2 id="bulk-mute-title" class="font-bold">{{ __('debug-notary::messages.mute_rule_create') }}</h2>
                        <p class="text-sm">{{ __('debug-notary::messages.bulk_mute_help') }}</p>
                        <label class="block text-sm">
                            {{ __('debug-notary::messages.mute_rule_type') }}
                            <select wire:model="muteType" required class="block w-full rounded-md dark:bg-gray-700">
                                <option value="">{{ __('debug-notary::messages.bulk_mute_choose_type') }}</option>
                                @foreach(['message', 'user', 'file', 'role'] as $type)
                                    <option value="{{ $type }}">{{ __('debug-notary::messages.mute_rule_'.$type) }}</option>
                                @endforeach
                            </select>
                        </label>
                        @error('muteType') <p role="alert" class="text-sm text-red-600">{{ $message }}</p> @enderror
                        <div class="flex justify-end gap-3">
                            <button type="button" wire:click="$set('showMuteDialog', false)">{{ __('debug-notary::messages.bulk_mute_cancel') }}</button>
                            <button type="submit" wire:loading.attr="disabled" class="px-4 py-2 rounded-md bg-indigo-600 text-white">
                                {{ __('debug-notary::messages.bulk_mute_submit') }}
                            </button>
                        </div>
                    </form>
                </dialog>
            @endif
        </div>
    @endif
</div>
