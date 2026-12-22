<?php

namespace AlibabaCloud\Client\Tests\Feature\Credentials;

use AlibabaCloud\Client\AlibabaCloud;
use AlibabaCloud\Client\Exception\ServerException;
use AlibabaCloud\Client\Tests\Mock\Services\CCC\ListPhoneNumbersRequest;
use AlibabaCloud\Client\Tests\Mock\Services\Cdn\DescribeCdnServiceRequest;
use AlibabaCloud\Client\Tests\Mock\Services\Ecs\DescribeAccessPointsRequest;
use PHPUnit\Framework\TestCase;

class BearerTokenCredentialTest extends TestCase
{
    const CLIENT_NAME = 'feature-rpc-bearer-client';
    const TOKEN = 'fixture-bearer-token';

    /** @before */
    protected function initialize()
    {
        AlibabaCloud::bearerTokenClient(self::TOKEN)->regionId('cn-hangzhou')->name(self::CLIENT_NAME);
    }

    /** @after */
    protected function finalize()
    {
        AlibabaCloud::cancelMock();
        AlibabaCloud::del(self::CLIENT_NAME);
    }

    public function testCCC()
    {
        AlibabaCloud::mockResponse(401, [], [
            'Code' => 'InvalidBearerTokenException',
            'Message' => 'Bearer token has expired.',
            'RequestId' => 'fixture-expired-token',
        ]);

        try {
            (new ListPhoneNumbersRequest())
                ->client(self::CLIENT_NAME)
                ->withInstanceId('fixture-instance')
                ->withOutboundOnly(true)
                ->scheme('https')
                ->host('ccc.example.test')
                ->request();
            self::fail('Expected the SDK to report the gateway error.');
        } catch (ServerException $e) {
            self::assertSame(401, $e->getCode());
            self::assertSame('InvalidBearerTokenException', $e->getErrorCode());
            self::assertSame('fixture-expired-token', $e->getRequestId());
        }

        $sent = AlibabaCloud::getMock()->getLastRequest();
        parse_str((string)$sent->getBody(), $form);
        self::assertSame('POST', $sent->getMethod());
        self::assertSame('ListPhoneNumbers', $form['Action']);
        self::assertSame(self::TOKEN, $form['BearerToken']);
        self::assertSame('BEARERTOKEN', $form['SignatureType']);
        self::assertArrayNotHasKey('AccessKeyId', $form);
    }

    public function testEcs()
    {
        $this->assertUnsupportedBearerToken(new DescribeAccessPointsRequest(), 'ecs.example.test');
    }

    public function testCdn()
    {
        $this->assertUnsupportedBearerToken(new DescribeCdnServiceRequest(), 'cdn.example.test');
    }

    private function assertUnsupportedBearerToken($request, $host)
    {
        AlibabaCloud::mockResponse(400, [], [
            'Code' => 'UnsupportedSignatureType',
            'Message' => 'This signature type is not supported.',
        ]);
        $this->expectException(ServerException::class);
        $this->expectExceptionMessage('UnsupportedSignatureType: This signature type is not supported.');
        $request->client(self::CLIENT_NAME)->host($host)->request();
    }
}
