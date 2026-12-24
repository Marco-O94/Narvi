<?php

namespace Narvi\Core\Modules;

/**
 * An integration whose service sends messages to the site. The panel shows the address to copy also before it is connected, because a service may give its
 * secret only to whoever typed the address there.
 */
interface ReceivesMessages extends IntegrationAdapter
{
    /**
     * The whole address, without a secret in it.
     */
    public function messagesAt(): string;

    /**
     * Where the address goes at the service, and which messages to choose there.
     */
    public function messagesHint(): string;
}
