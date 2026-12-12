<x-layouts::auth title="Sign-in problem">
    <x-auth-shell :settings="app(\App\Domain\Settings\GeneralSettings::class)">
        <div class="grid size-12 place-items-center rounded-2xl bg-primary-50 text-primary-700 dark:bg-primary-950 dark:text-primary-300">
            <x-heroicon-o-exclamation-triangle class="size-6" />
        </div>
        <h1 class="mt-6 text-2xl font-semibold tracking-tight text-zinc-900 dark:text-white">Something went wrong</h1>
        <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">{{ $message }}</p>
        <a href="{{ route('home') }}" class="mt-8 flex w-full justify-center rounded-xl bg-primary-600 px-4 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-700">Go to my applications</a>
        <a href="{{ route('support.new') }}" class="mt-3 flex w-full justify-center rounded-xl px-4 py-3 text-sm font-semibold text-zinc-700 ring-1 ring-zinc-300 transition hover:bg-zinc-50 dark:text-zinc-200 dark:ring-zinc-700 dark:hover:bg-zinc-800">Get IT help</a>
        @isset($reference)
            <p class="mt-6 text-xs text-zinc-500">Reference for the helpdesk: <code>{{ $reference }}</code></p>
        @endisset
    </x-auth-shell>
</x-layouts::auth>
