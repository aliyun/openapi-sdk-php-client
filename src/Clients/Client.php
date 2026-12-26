<?php

namespace AlibabaCloud\Client\Clients;

use AlibabaCloud\Client\Request\Request;
use AlibabaCloud\Client\Traits\HttpTrait;
use AlibabaCloud\Client\Traits\RegionTrait;
use AlibabaCloud\Client\Credentials\StsCredential;
use AlibabaCloud\Client\Signature\ShaHmac1Signature;
use AlibabaCloud\Client\Signature\SignatureInterface;
use AlibabaCloud\Client\Signature\ShaHmac256Signature;
use AlibabaCloud\Client\Signature\BearerTokenSignature;
use AlibabaCloud\Client\Credentials\AccessKeyCredential;
use AlibabaCloud\Client\Credentials\CredentialsInterface;
use AlibabaCloud\Client\Credentials\EcsRamRoleCredential;
use AlibabaCloud\Client\Credentials\RamRoleArnCredential;
use AlibabaCloud\Client\Credentials\RsaKeyPairCredential;
use AlibabaCloud\Client\Credentials\BearerTokenCredential;
use AlibabaCloud\Client\Signature\ShaHmac256WithRsaSignature;

/**
 * Custom Client.
 *
 * @package   AlibabaCloud\Client\Clients
 */
class Client
{
    use HttpTrait;
    use \AlibabaCloud\Client\Traits\SignatureVersionTrait;
    use RegionTrait;
    use ManageTrait;

    /**
     * @var CredentialsInterface|AccessKeyCredential|BearerTokenCredential|StsCredential|EcsRamRoleCredential|RamRoleArnCredential|RsaKeyPairCredential
     */
    private $credential;
    private $sdkCredentialSource = 'p';

    /** @internal Record only a known input source, never any credential material. */
    public function sdkCredentialSource($source = null)
    {
        if ($source === 'e' || $source === 's') {
            $this->sdkCredentialSource = $source;
        }
        return $this->sdkCredentialSource;
    }

    /**
     * @var SignatureInterface
     */
    private $signature;

    /**
     * Self constructor.
     *
     * @param CredentialsInterface $credential
     * @param SignatureInterface   $signature
     */
    public function __construct(CredentialsInterface $credential, SignatureInterface $signature)
    {
        $this->setSysSignatureVersion('v1');
        $this->credential                 = $credential;
        $this->signature                  = $signature;
        $this->options['connect_timeout'] = Request::CONNECT_TIMEOUT;
        $this->options['timeout']         = Request::TIMEOUT;
        $this->options['verify']          = false;
    }

    /**
     * @return AccessKeyCredential|BearerTokenCredential|CredentialsInterface|EcsRamRoleCredential|RamRoleArnCredential|RsaKeyPairCredential|StsCredential
     */
    public function getCredential()
    {
        return $this->credential;
    }

    /**
     * @return SignatureInterface|BearerTokenSignature|ShaHmac1Signature|ShaHmac256Signature|ShaHmac256WithRsaSignature
     */
    public function getSignature()
    {
        return $this->signature;
    }
}
