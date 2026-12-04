<div class="overflow-hidden rounded-2xl border border-zinc-200 bg-white text-zinc-950">
    <img src="{{ asset('images/onboarding/workspace-watercolor.webp') }}" alt="" width="1200" height="400" class="h-20 w-full object-cover sm:h-24">
    <div class="space-y-2 p-4">
        <label for="workspace-theme" class="block text-sm font-semibold">Workspace theme</label>
        <select id="workspace-theme" name="workspace_theme" class="block min-h-11 w-full rounded-xl border border-zinc-300 bg-white px-3 text-base text-zinc-950">
            <option value="inherit">Use workspace brand</option>
            @foreach(config('workspace_appearance') as $key => $palette)
                <option value="{{ $key }}" @selected(old('workspace_theme', $draftAnswers['workspace_theme'] ?? null) === $key)>{{ $palette['name'] }}</option>
            @endforeach
        </select>
        @error('workspace_theme')<p role="alert" class="text-sm text-red-700">{{ $message }}</p>@enderror
    </div>
</div>
