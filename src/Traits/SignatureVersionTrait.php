<?php

namespace AlibabaCloud\Client\Traits;

trait SignatureVersionTrait
{
    private $signatureVersion;
    private $signatureEndpointSuffix;

    public function setSysSignatureVersion($version)
    {
        if (!in_array($version, ['v1', 'v3', 'v4'], true)) {
            throw new \InvalidArgumentException('Signature version must be v1, v3 or v4');
        }
        $this->signatureVersion = $version;
        return $this;
    }

    public function getSysSignatureVersion()
    {
        return $this->signatureVersion;
    }

    public function setSysEndpointSuffix($suffix)
    {
        $this->signatureEndpointSuffix = $suffix;
        return $this;
    }

    public function getSysEndpointSuffix()
    {
        return $this->signatureEndpointSuffix;
    }
}
