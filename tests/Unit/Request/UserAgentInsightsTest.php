<?php

namespace AlibabaCloud\Example\V20200101;

class Generated extends \AlibabaCloud\Client\Request\RpcRequest
{
    // A customer with this method must remain loadable.
    private function sdkProductVersion($context)
    {
        return $context;
    }
}

namespace AlibabaCloud\Example;

class SdkProductVersion
{
    public static $version;

    public static function get()
    {
        return self::$version;
    }
}

namespace AlibabaCloud\Client\Tests\Unit\Request;

use AlibabaCloud\Client\AlibabaCloud;
use AlibabaCloud\Client\Request\RpcRequest;
use AlibabaCloud\Client\Request\UserAgentInsights;
use AlibabaCloud\Client\Credentials\StsCredential;
use AlibabaCloud\Example\SdkProductVersion;
use PHPUnit\Framework\TestCase;

class CustomerRequest extends \AlibabaCloud\Example\V20200101\Generated
{
}

class UserAgentInsightsTest extends TestCase
{
    public function testCredentials()
    {
        $sts = new StsCredential('ak', 'sk', 'token');
        $client = AlibabaCloud::accessKeyClient('ak', 'sk');
        self::assertSame('u', UserAgentInsights::path($client, null));
        self::assertSame('p,a', UserAgentInsights::path($client, $client->getCredential()));
        $client->sdkCredentialSource('s');
        self::assertSame('s,t', UserAgentInsights::path($client, $sts));
        self::assertSame('u,g,a', UserAgentInsights::path($client, new \stdClass()));
        $client = AlibabaCloud::bearerTokenClient('token');
        self::assertSame('p,b', UserAgentInsights::path($client, $client->getCredential()));
        self::assertSame('i,f,t', UserAgentInsights::path(AlibabaCloud::ecsRamRoleClient('role'), $sts));
        $client = AlibabaCloud::ramRoleArnClient('ak', 'sk', 'role', 'session');
        self::assertSame('p,a,r,t', UserAgentInsights::path($client, $sts));
        $client = AlibabaCloud::rsaKeyPairClient('key', __FILE__);
        self::assertSame('k,q,y', UserAgentInsights::path($client, $sts));
    }

    public function testProductAndEscaping()
    {
        $product = new CustomerRequest();
        SdkProductVersion::$version = '7.11.9+build';
        $ua = UserAgentInsights::format($product, 'y', 'p,t', 'l', [
            ['ok' => 'kept', 'team' => 'old'], ['ok' => "bad\t", 'team' => '汉(%)\\', 'invalid' => "\xff"]
        ], ['caller']);
        self::assertStringStartsWith('AlibabaCloud', $ua);
        self::assertStringEndsWith(
            ';ac=y;cp=p,t;ep=l;pv=7.11.9+build) acuc/0.1 (ok/kept team/%E6%B1%89%28%25%29%5C caller)',
            $ua
        );
        foreach (['n', '', null, "bad\n", str_repeat('x', 129)] as $invalid) {
            SdkProductVersion::$version = $invalid;
            self::assertStringEndsWith(';pv=u)', UserAgentInsights::format($product, 'n', 'p,t', 's', [], []));
        }
        self::assertStringEndsWith(';ep=u)', UserAgentInsights::format(new \stdClass(), 'n', 'p,a', 'u', [], []));
        self::assertStringEndsWith(';pv=n)', UserAgentInsights::format(new RpcRequest(), 'n', 'p,a', 'p', [], []));
    }
}
