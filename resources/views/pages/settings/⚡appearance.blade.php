<?php

use Livewire\Component;

new class extends Component
{
    //
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    @php
        $prefs = (array) (auth()->user()?->ui_preferences ?? []);
    @endphp

    <x-pages::settings.layout :heading="__('Workspace layout')" :subheading="__('Choose the width of your dashboards and the spacing of your tables.')">
        @if(session('status'))<p role="status" class="mb-3">{{ session('status') }}</p>@endif
        <form method="POST" action="{{ route('ui.preferences.update') }}" class="mt-6 space-y-4">
            @csrf

            <div class="rounded-2xl border border-zinc-200 bg-white p-4">
                <div class="space-y-1">
                    <label class="flex min-h-11 cursor-pointer items-center justify-between gap-3 text-sm text-zinc-700 dark:text-zinc-200">
                        <span>Wide layout (wider dashboards)</span>
                        <input type="checkbox" name="wide_layout" value="1" @checked(!empty($prefs['wide_layout'])) class="rounded border-zinc-300 bg-white text-emerald-600" />
                    </label>
                    <label class="flex min-h-11 cursor-pointer items-center justify-between gap-3 text-sm text-zinc-700 dark:text-zinc-200">
                        <span>Compact tables</span>
                        <input type="checkbox" name="compact_tables" value="1" @checked(!empty($prefs['compact_tables'])) class="rounded border-zinc-300 bg-white text-emerald-600" />
                    </label>
                </div>
            </div>

            <flux:button type="submit" variant="primary">
                {{ __('Save layout') }}
            </flux:button>
        </form>
    </x-pages::settings.layout>
</section>
