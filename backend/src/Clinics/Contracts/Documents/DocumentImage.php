<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Contracts\Documents;

/** An image for a document, carried inline: the renderer loads nothing from outside (ADR-0008 §3). */
final readonly class DocumentImage
{
    public function __construct(
        public string $mediaType,
        public string $bytes,
    ) {}

    /** For the src of an img in the document's HTML. */
    public function dataUri(): string
    {
        return 'data:'.$this->mediaType.';base64,'.base64_encode($this->bytes);
    }
}
