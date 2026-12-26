<?php

namespace AlibabaCloud\Client\Tests\Mock\Clients;

use AlibabaCloud\Client\Clients\Client;

class LegacyEndpointSuffixClient extends Client
{
    public $legacySuffix;

    public function setEndpointSuffix(string $suffix): self
    {
        $this->legacySuffix = $suffix;
        return $this;
    }
}
