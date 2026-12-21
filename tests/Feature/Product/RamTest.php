<?php

namespace AlibabaCloud\Client\Tests\Feature\Product;

use AlibabaCloud\Client\AlibabaCloud;
use PHPUnit\Framework\TestCase;

class RamTest extends TestCase
{
    public function testRamByCore()
    {
        AlibabaCloud::stsClient('fixture-id', 'fixture-secret', 'fixture-token')
            ->regionId('cn-hangzhou')
            ->name(__METHOD__);
        AlibabaCloud::mockResponse(200, [], [
            'AccessKeys' => ['AccessKey' => [['AccessKeyId' => 'fixture-key', 'Status' => 'Active']]],
        ]);

        try {
            $result = AlibabaCloud::rpc()
                ->client(__METHOD__)
                ->product('Ram')
                ->host('ram.aliyuncs.com')
                ->version('2015-05-01')
                ->method('POST')
                ->action('ListAccessKeys')
                ->scheme('https')
                ->request();

            $sent = AlibabaCloud::getMock()->getLastRequest();
            self::assertSame('POST', $sent->getMethod());
            self::assertSame('ram.aliyuncs.com', $sent->getUri()->getHost());
            parse_str((string) $sent->getBody(), $query);
            self::assertSame('ListAccessKeys', $query['Action']);
            self::assertSame('2015-05-01', $query['Version']);
            self::assertSame('fixture-token', $query['SecurityToken']);
            self::assertNotEmpty($query['Signature']);
            self::assertSame('fixture-key', $result['AccessKeys']['AccessKey'][0]['AccessKeyId']);
        } finally {
            AlibabaCloud::cancelMock();
            AlibabaCloud::del(__METHOD__);
        }
    }
}
