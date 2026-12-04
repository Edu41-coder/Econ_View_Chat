<?php

declare(strict_types=1);

namespace App\Services;

/** Claude respondió sin texto útil, pero la pregunta ya gastó búsquedas y tokens. */
final class ChatUsedException extends ChatException
{
    /** @param array{searches: int, input_tokens: int, output_tokens: int} $usage */
    public function __construct(string $message, public readonly array $usage)
    {
        parent::__construct($message);
    }
}
