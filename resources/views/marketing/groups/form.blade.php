<x-layouts::app :title="$mode === 'create' ? 'Create Group' : 'Edit Group'">
    <div class="cm">
        @include('marketing.campaigns.navigation')
        <h1>{{ $mode === 'create' ? 'New group' : 'Edit group' }}</h1>
        <section class="cm-editor cm-panel cm-pad">
            <form method="POST" action="{{ $mode === 'create' ? route('marketing.groups.store') : route('marketing.groups.update', $group) }}" class="space-y-5">
                @csrf
                @if($mode === 'edit')
                    @method('PATCH')
                @endif

                @if($mode === 'create' && $initialProfileId > 0)
                    <input type="hidden" name="initial_profile_id" value="{{ $initialProfileId }}">
                @endif

                <div>
                    <label class="text-xs uppercase tracking-[0.2em] text-zinc-500">Name</label>
                    <input type="text" name="name" required value="{{ old('name', $group->name) }}"
                           class="mt-1 w-full rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-950">
                </div>

                <div>
                    <label class="text-xs uppercase tracking-[0.2em] text-zinc-500">Description</label>
                    <textarea name="description" rows="3"
                              class="mt-1 w-full rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-950">{{ old('description', $group->description) }}</textarea>
                </div>

                <label class="inline-flex items-center gap-2 text-sm text-zinc-800">
                    <input type="checkbox" name="is_internal" value="1" @checked((bool) old('is_internal', $group->is_internal))
                           class="rounded border-zinc-300 bg-zinc-50">
                    Internal group for direct staff messages
                </label>

                <div class="flex flex-wrap gap-3">
                    <button type="submit" class="cm-btn primary">
                        {{ $mode === 'create' ? 'Create Group' : 'Save Group' }}
                    </button>
                    <a href="{{ $mode === 'create' ? route('marketing.groups') : route('marketing.groups.show', $group) }}" wire:navigate
                       class="inline-flex rounded-full border border-zinc-300 bg-zinc-50 px-4 py-2 text-sm font-semibold text-zinc-800">
                        Cancel
                    </a>
                </div>
            </form>
        </section>
    </div>
</x-layouts::app>

