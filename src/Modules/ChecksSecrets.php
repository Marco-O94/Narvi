<?php

namespace Narvi\Core\Modules;

/**
 * An integration that can tell a wrong secret by its look, such as the one of another kind, or one that does not go with those that are stored.
 */
interface ChecksSecrets extends IntegrationAdapter
{
    /**
     * @param  array<string, string>  $secrets  those that a person just typed
     * @param  array<string, string>  $saved  those that are stored and stay unless a new one was typed
     * @return array<string, string> what is wrong, by the name of the secret. Never repeat the secret
     */
    public function secretErrors(array $secrets, array $saved): array;
}
