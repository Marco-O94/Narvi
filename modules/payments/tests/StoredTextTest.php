<?php

namespace Narvi\Payments\Tests;

use App\StoredText;
use Tests\TestCase;

/**
 * What is stored in English, in the language of who reads the panel.
 */
class StoredTextTest extends TestCase
{
    public function test_a_stored_text_is_said_in_the_language_of_the_panel(): void
    {
        $texts = [
            'Klarna cannot pay this.' => 'Questo non si può pagare con Klarna.',
            'Stripe did not answer.' => 'Stripe non ha risposto.',
            'PayPal could not answer, with the status 503.' => 'PayPal non è riuscito a rispondere, con lo stato 503.',
            // Of the two that fit, the one with the codes.
            'Stripe refused it, with the status 400: card_error, card_declined.' => 'Stripe ha rifiutato la richiesta, con lo stato 400: card_error, card_declined.',
            'Stripe could not give the money back: expired_or_canceled_card.' => 'Stripe non è riuscito a restituire il denaro: expired_or_canceled_card.',
            // Several sentences: one that nobody translated stays.
            'PayPal knows the keys and the webhook. This is the real PayPal. The last signed message came on 2026-12-24 10:30 UTC.' => 'PayPal riconosce le chiavi e il webhook. Questo è il PayPal reale. L\'ultimo messaggio firmato è arrivato il 2026-12-24 10:30 UTC.',
            'Stripe knows the key. Something else.' => 'Stripe riconosce la chiave. Something else.',
            'Written by a person' => 'Written by a person',
        ];

        foreach ($texts as $english => $italian) {
            app()->setLocale('en');
            $this->assertSame($english, StoredText::inPanel($english));
            app()->setLocale('it');
            $this->assertSame($italian, StoredText::inPanel($english));
        }
    }
}
