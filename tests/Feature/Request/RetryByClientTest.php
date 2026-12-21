<?php

namespace AlibabaCloud\Client\Tests\Feature\Request;

use Exception;
use AlibabaCloud\Client\Support\Stringy;
use PHPUnit\Framework\TestCase;
use AlibabaCloud\Client\AlibabaCloud;
use AlibabaCloud\Client\Exception\ClientException;

/**
 * Class RetryByClientTest
 *
 * @package   AlibabaCloud\Client\Tests\Feature\Request
 * @coversDefaultClass \AlibabaCloud\Client\Request\RpcRequest
 */
class RetryByClientTest extends TestCase
{

    /**
     * @before
     */
    protected function initialize()
    {
        parent::setUp();
        AlibabaCloud::forgetHistory();
        AlibabaCloud::rememberHistory();
        for ($i = 0; $i < 4; $i++) {
            AlibabaCloud::mockRequestException('cURL error 28: operation timed out',
                new \GuzzleHttp\Psr7\Request('POST', 'https://cdn.example.invalid/'));
        }
    }

    /**
     * @throws ClientException
     * @throws Exception
     */
    public function testNoRetry()
    {

        AlibabaCloud::accessKeyClient(
            'fixture-ACCESS_KEY_ID',
            'fixture-ACCESS_KEY_SECRET'
        )->asDefaultClient()->regionId('cn-hangzhou');

        try {
            AlibabaCloud::rpc()
                        ->method('POST')
                        ->product('Cdn')
                        ->version('2014-11-11')
                        ->action('DescribeCdnService')
                        ->connectTimeout(0.001)
                        ->timeout(0.001)
                        ->request();
        } catch (Exception $exception) {
            self::assertTrue(Stringy::contains($exception->getMessage(), 'timed'));
            self::assertEquals(1, AlibabaCloud::countHistory());
        }
    }

    /**
     * @throws ClientException
     * @throws Exception
     */
    public function testRetryWithTimeout()
    {

        AlibabaCloud::accessKeyClient(
            'fixture-ACCESS_KEY_ID',
            'fixture-ACCESS_KEY_SECRET'
        )->asDefaultClient()->regionId('cn-hangzhou');

        try {
            AlibabaCloud::rpc()
                        ->method('POST')
                        ->product('Cdn')
                        ->version('2014-11-11')
                        ->action('DescribeCdnService')
                        ->connectTimeout(0.001)
                        ->timeout(0.001)
                        ->retryByClient(3, ['timed'])
                        ->request();
        } catch (Exception $exception) {
            self::assertTrue(Stringy::contains($exception->getMessage(), 'timed'));
            self::assertEquals(4, AlibabaCloud::countHistory());
        }
    }

    /**
     * @throws ClientException
     * @throws Exception
     */
    public function testRetryWithCode()
    {

        AlibabaCloud::accessKeyClient(
            'fixture-ACCESS_KEY_ID',
            'fixture-ACCESS_KEY_SECRET'
        )->asDefaultClient()->regionId('cn-hangzhou');

        try {
            AlibabaCloud::rpc()
                        ->method('POST')
                        ->product('Cdn')
                        ->version('2014-11-11')
                        ->action('DescribeCdnService')
                        ->connectTimeout(0.001)
                        ->timeout(0.001)
                        ->retryByClient(3, [], [0])
                        ->request();
        } catch (Exception $exception) {
            self::assertTrue(Stringy::contains($exception->getMessage(), 'timed'));
            self::assertEquals(4, AlibabaCloud::countHistory());
        }
    }

    /**
     * @throws ClientException
     * @throws Exception
     */
    public function testRetryWithFalse()
    {

        AlibabaCloud::accessKeyClient(
            'fixture-ACCESS_KEY_ID',
            'fixture-ACCESS_KEY_SECRET'
        )->asDefaultClient()->regionId('cn-hangzhou');

        try {
            AlibabaCloud::rpc()
                        ->method('POST')
                        ->product('Cdn')
                        ->version('2014-11-11')
                        ->action('DescribeCdnService')
                        ->connectTimeout(0.001)
                        ->timeout(0.001)
                        ->retryByClient(3, [])
                        ->request();
        } catch (Exception $exception) {
            self::assertTrue(Stringy::contains($exception->getMessage(), 'timed'));
            self::assertEquals(1, AlibabaCloud::countHistory());
        }
    }

    /** @after */
    protected function clearResponses()
    {
        AlibabaCloud::cancelMock();
        AlibabaCloud::forgetHistory();
    }
}
