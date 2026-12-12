{{--
    Shared error page. Reads nothing from the database, so it still renders
    when the database is the reason for the error.

    A reason is shown under the heading only when the code threw it as a
    ShownToUserHttpException, which marks the message as written for users.
    Every other exception keeps the default text: framework messages (for
    example about a missing route or record, a policy refusal, or throttling)
    and plain abort() messages can contain internal details.
--}}
@php
    $reason = isset($exception)
        && $exception instanceof \App\Exceptions\ShownToUserHttpException
        && trim($exception->getMessage()) !== ''
        ? $exception->getMessage()
        : $message;
@endphp
<x-layouts::auth :title="$title">
    <main class="flex min-h-full flex-col px-4 py-6 sm:px-6">
        <div class="flex items-center justify-between">
            <a href="{{ url('/') }}" class="flex items-center gap-3 font-semibold tracking-tight">
                <x-brand-logo-fallback class="size-9 rounded-lg" />
                <span>{{ config('app.name') }}</span>
            </a>
            <x-theme-toggle />
        </div>

        <div class="mx-auto flex w-full max-w-md flex-1 flex-col justify-center py-10">
            <p class="text-sm font-semibold text-primary-700 dark:text-primary-400">Error {{ $code }}</p>
            <h1 class="mt-2 text-3xl font-semibold tracking-tight text-zinc-900 dark:text-white">{{ $title }}</h1>
            <p class="mt-3 text-zinc-600 dark:text-zinc-400">{{ $reason }}</p>

            <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                <a href="{{ url('/home') }}" class="inline-flex justify-center rounded-xl bg-primary-600 px-4 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-700">Go to my applications</a>
                @if ($help ?? true)
                    <a href="{{ url('/support/new') }}" class="inline-flex justify-center rounded-xl px-4 py-3 text-sm font-semibold text-zinc-700 ring-1 ring-zinc-300 transition hover:bg-zinc-50 dark:text-zinc-200 dark:ring-zinc-700 dark:hover:bg-zinc-800">Get IT help</a>
                @endif
            </div>
        </div>
    </main>
</x-layouts::auth>
