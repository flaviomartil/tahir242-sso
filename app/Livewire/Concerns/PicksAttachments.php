<?php

namespace App\Livewire\Concerns;

use Illuminate\Support\Facades\Validator;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Up to three screenshots or PDFs on a form. Each file is checked as soon as
 * it is chosen: a wrong one is dropped with a message naming it, instead of
 * staying in the list and failing every later submit. The chosen files are
 * listed with a remove button (see the attachment-picker component).
 *
 * @property array<int, TemporaryUploadedFile> $attachments
 */
trait PicksAttachments
{
    use WithFileUploads;

    public const int MAX_ATTACHMENTS = 3;

    /** @var array<int, string> */
    public const array ATTACHMENT_RULES = ['file', 'max:5120', 'mimes:png,jpg,jpeg,webp,pdf'];

    /** @var array<int, TemporaryUploadedFile> */
    public array $attachments = [];

    public function updatedAttachments(): void
    {
        $this->resetErrorBag(['attachments', 'attachments.*']);

        $rejected = [];
        $kept = [];

        foreach ($this->attachments as $file) {
            $valid = $file instanceof TemporaryUploadedFile
                && Validator::make(['file' => $file], ['file' => self::ATTACHMENT_RULES])->passes();

            if ($valid) {
                $kept[] = $file;
            } else {
                $rejected[] = $file instanceof TemporaryUploadedFile ? $file->getClientOriginalName() : __('a file');
            }
        }

        if (count($kept) > self::MAX_ATTACHMENTS) {
            $kept = array_slice($kept, 0, self::MAX_ATTACHMENTS);
            $this->addError('attachments', __('Only the first :count files were kept.', ['count' => self::MAX_ATTACHMENTS]));
        }

        if ($rejected !== []) {
            $this->addError('attachments.*', __('Not attached: :names. Use PNG, JPG, WebP or PDF files up to 5 MB.', ['names' => implode(', ', $rejected)]));
        }

        $this->attachments = $kept;
    }

    public function removeAttachment(int $index): void
    {
        unset($this->attachments[$index]);
        $this->attachments = array_values($this->attachments);
        $this->resetErrorBag(['attachments', 'attachments.*']);
    }

    /** @return array<string, array<int, mixed>> */
    protected function attachmentRules(): array
    {
        return [
            'attachments' => ['array', 'max:'.self::MAX_ATTACHMENTS],
            'attachments.*' => self::ATTACHMENT_RULES,
        ];
    }

    /** @return array<string, string> */
    protected function attachmentAttributes(): array
    {
        return ['attachments' => 'files', 'attachments.*' => 'file'];
    }
}
