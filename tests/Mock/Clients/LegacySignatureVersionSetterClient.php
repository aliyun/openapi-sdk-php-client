<?php

namespace AlibabaCloud\Client\Tests\Mock\Clients;

use AlibabaCloud\Client\Clients\AccessKeyClient;

class LegacySignatureVersionSetterClient extends AccessKeyClient
{
    public $businessVersion;

    public function setSignatureVersion(string $version): self
    {
        $this->businessVersion = $version;

        return $this;
    }
}
