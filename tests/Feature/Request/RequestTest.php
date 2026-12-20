<?php

namespace AlibabaCloud\Client\Tests\Feature\Request;

use AlibabaCloud\Client\AlibabaCloud;
use AlibabaCloud\Client\Exception\ServerException;
use AlibabaCloud\Client\Tests\Mock\Services\CS\DescribeClusterServicesRequest;
use PHPUnit\Framework\TestCase;

class RequestTest extends TestCase
{
    const CLIENT_NAME = 'feature-roa-client';
    const BEARER_CLIENT_NAME = 'feature-roa-bearer-client';

    /** @before */
    protected function initialize()
    {
        AlibabaCloud::accessKeyClient('fixture-key', 'fixture-secret')
            ->regionId('cn-hangzhou')
            ->name(self::CLIENT_NAME);
    }

    /** @after */
    protected function finalize()
    {
        AlibabaCloud::cancelMock();
        AlibabaCloud::del(self::CLIENT_NAME);
    }

    public function testConstruct()
    {
        AlibabaCloud::mockResponse(200, [], ['RequestId' => 'fixture-request']);

        $result = (new DescribeClusterServicesRequest(['query' => ['PageSize' => 10]]))
            ->client(self::CLIENT_NAME)
            ->host('cs.example.test')
            ->withClusterId('fixture-cluster')
            ->request();

        $sent = AlibabaCloud::getMock()->getLastRequest();
        self::assertSame('GET', $sent->getMethod());
        self::assertSame('/clusters/fixture-cluster/services', $sent->getUri()->getPath());
        parse_str($sent->getUri()->getQuery(), $query);
        self::assertSame('10', $query['PageSize']);
        self::assertSame('fixture-request', $result['RequestId']);
    }

    public function testWithBearerTokenCredential()
    {
        AlibabaCloud::bearerTokenClient('fixture-bearer-token')
            ->name(self::BEARER_CLIENT_NAME)
            ->regionId('cn-hangzhou');
        AlibabaCloud::mockResponse(200, [], ['RequestId' => 'fixture-request']);

        try {
            (new DescribeClusterServicesRequest())
                ->client(self::BEARER_CLIENT_NAME)
                ->host('cs.example.test')
                ->withClusterId('fixture-cluster')
                ->request();

            $sent = AlibabaCloud::getMock()->getLastRequest();
            self::assertSame('fixture-bearer-token', $sent->getHeaderLine('x-acs-bearer-token'));
            self::assertSame('BEARERTOKEN', $sent->getHeaderLine('x-acs-signature-type'));
        } finally {
            AlibabaCloud::del(self::BEARER_CLIENT_NAME);
        }
    }

    public function testInvalidUrl()
    {
        AlibabaCloud::mockResponse(404, [], [
            'Code' => 'InvalidAction.NotFound',
            'Message' => 'Specified API is not found.',
            'RequestId' => 'fixture-not-found',
        ]);
        $this->expectException(ServerException::class);
        $this->expectExceptionMessage('InvalidAction.NotFound: Specified API is not found.');

        (new DescribeClusterServicesRequest())
            ->client(self::CLIENT_NAME)
            ->host('cs.example.test')
            ->pathPattern('/missing/[ClusterId]')
            ->withClusterId('fixture-cluster')
            ->request();
    }

    public function testROA()
    {
        AlibabaCloud::mockResponse(200, [], ['RequestId' => 'fixture-request']);

        (new DescribeClusterServicesRequest())
            ->client(self::CLIENT_NAME)
            ->scheme('https')
            ->host('cs.example.test')
            ->withClusterId('fixture-cluster')
            ->request();

        $sent = AlibabaCloud::getMock()->getLastRequest();
        self::assertSame('https', $sent->getUri()->getScheme());
        self::assertSame('cs.example.test', $sent->getUri()->getHost());
        self::assertSame('2015-12-15', $sent->getHeaderLine('x-acs-version'));
        self::assertSame(0, strpos($sent->getHeaderLine('Authorization'), 'acs fixture-key:'));
    }

    public function testAccept()
    {
        $roa = AlibabaCloud::roa()->accept('accept');
        $rpc = AlibabaCloud::rpc()->accept('accept');

        self::assertSame('accept', $roa->options['headers']['Accept']);
        self::assertSame('accept', $rpc->options['headers']['Accept']);
    }
}
