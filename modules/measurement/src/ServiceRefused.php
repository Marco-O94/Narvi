<?php

namespace Narvi\Measurement;

use Illuminate\Http\Client\Response;
use RuntimeException;

/**
 * Another service did not do what was asked. The message is in plain words, for the panel and without a secret.
 */
class ServiceRefused extends RuntimeException
{
    /**
     * @param  string  $said  where the answer holds the words of the service
     */
    public static function answer(string $title, Response $answer, string $said): self
    {
        $words = $answer->json($said);

        return new self(match ($answer->status()) {
            401, 403 => "$title refused the key. ",
            429 => "$title received too many questions, and wants to wait. ",
            default => "$title answered with the status {$answer->status()}. ",
        }.(is_string($words) && $words !== '' ? "It said: $words" : ''));
    }
}
