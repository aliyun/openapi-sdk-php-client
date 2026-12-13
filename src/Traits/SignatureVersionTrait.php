<?php

namespace AlibabaCloud\Client\Traits;

trait SignatureVersionTrait
{
    private $signatureVersion;
    private $signatureEndpointSuffix;

    public function setSignatureVersion($version)
    {
        if (!in_array($version, ['v1', 'v3', 'v4'], true)) {
            throw new \InvalidArgumentException('Signature version must be v1, v3 or v4');
        }
        $this->signatureVersion = $version;
        return $this;
    }

    public function getSignatureVersion()
    {
        return $this->signatureVersion;
    }

    public function setEndpointSuffix($suffix)
    {
        $this->signatureEndpointSuffix = $suffix;
        return $this;
    }

    public function getEndpointSuffix()
    {
        return $this->signatureEndpointSuffix;
    }
}
