@props(['label' => 'Screenshots or files', 'files' => []])

{{-- File input for components using App\Livewire\Concerns\PicksAttachments. --}}
<div {{ $attributes }}>
    @if ($label)
        <label for="attachments" class="block text-sm font-medium text-zinc-800 dark:text-zinc-200">{{ $label }} <span class="font-normal text-zinc-500">(up to 3, 5 MB each)</span></label>
    @endif
    <input wire:model="attachments" id="attachments" type="file" multiple accept=".png,.jpg,.jpeg,.webp,.pdf" @unless ($label) aria-label="Attach files" @endunless
           @class(['block w-full text-sm text-zinc-600 file:mr-3 file:rounded-lg file:border-0 file:bg-zinc-100 file:px-3 file:py-2 file:text-sm file:font-medium file:text-zinc-700 hover:file:bg-zinc-200 dark:text-zinc-400 dark:file:bg-zinc-800 dark:file:text-zinc-200', 'mt-2' => $label])>
    <p class="mt-1 text-xs text-zinc-500" wire:loading wire:target="attachments">Uploading…</p>

    @if (count($files))
        <ul class="mt-3 space-y-2 text-sm" aria-label="Attached files">
            @foreach ($files as $index => $file)
                <li wire:key="attachment-{{ $index }}-{{ $file->getFilename() }}" class="flex items-center justify-between gap-3 rounded-lg px-3 py-2 ring-1 ring-zinc-200 dark:ring-zinc-700">
                    <span class="flex min-w-0 items-center gap-2">
                        <x-heroicon-o-paper-clip class="size-4 shrink-0 text-zinc-400" />
                        <span class="truncate">{{ $file->getClientOriginalName() }}</span>
                    </span>
                    <button type="button" wire:click="removeAttachment({{ $index }})"
                            class="shrink-0 rounded-md px-2 py-1 text-xs font-medium text-zinc-600 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-800">
                        Remove<span class="sr-only"> {{ $file->getClientOriginalName() }}</span>
                    </button>
                </li>
            @endforeach
        </ul>
    @endif

    @error('attachments') <p class="mt-2 text-sm text-primary-700 dark:text-primary-400" role="alert">{{ $message }}</p> @enderror
    @error('attachments.*') <p class="mt-2 text-sm text-primary-700 dark:text-primary-400" role="alert">{{ $message }}</p> @enderror
</div>
