<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * Shape only of the logo upload: one image in "file", multipart (ADR-0017 §2).
 * Size and type are checked by the use case, by the content.
 */
final class ClinicLogoUploadRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['file' => ['nullable', 'file']];
    }

    public function upload(): ?UploadedFile
    {
        $file = $this->file('file');

        return $file instanceof UploadedFile ? $file : null;
    }
}
