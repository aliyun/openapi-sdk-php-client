<?php

namespace AlibabaCloud\Client\Tests\Feature\Product;

use AlibabaCloud\Client\AlibabaCloud;
use PHPUnit\Framework\TestCase;

class StsTest extends TestCase
{
    public function testGetCallerIdentityByCore()
    {
        AlibabaCloud::accessKeyClient(\getenv('ACCESS_KEY_ID'), \getenv('ACCESS_KEY_SECRET'))
            ->regionId('cn-hangzhou')
            ->name(__METHOD__);

        try {
            $result = AlibabaCloud::rpc()
                ->client(__METHOD__)
                ->product('Sts')
                ->version('2015-04-01')
                ->method('POST')
                ->action('GetCallerIdentity')
                ->scheme('https')
                ->host('sts.cn-hangzhou.aliyuncs.com')
                ->connectTimeout(25)
                ->timeout(30)
                ->request();

            self::assertSame(200, $result->getStatusCode());
            self::assertNotEmpty($result['AccountId']);
            self::assertNotEmpty($result['PrincipalId']);
            self::assertNotEmpty($result['RequestId']);
        } finally {
            AlibabaCloud::del(__METHOD__);
        }
    }
}
